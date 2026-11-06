<?php
declare(strict_types=1);

namespace MediFlow\Inpatient;

use MediFlow\Auth\Auth;
use MediFlow\Billing\BillingService;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Admissions, bed management and discharge.
 *
 * Rules:
 *  - one open admission per patient and per bed (also enforced by unique indexes, so concurrent clicks can't double-book);
 *  - a bed must be "available" to receive a patient; a vacated bed goes to "cleaning" until staff mark it available;
 *  - single-sex wards refuse the other sex unless the clinician records an override reason;
 *  - each night in hospital is billed once (origin "bed:<admission>:<date>"), at the rate of the ward the patient was in
 *    when that night was charged: nights are charged daily by the scheduler, at every bed move, and at discharge.
 *    A same-day admission and discharge counts as one night.
 */
final class InpatientService
{
    public const WARD_TYPES = ['general' => 'General', 'private' => 'Private', 'icu' => 'Intensive care', 'maternity' => 'Maternity',
        'paediatric' => 'Paediatric', 'surgical' => 'Surgical', 'isolation' => 'Isolation', 'other' => 'Other'];
    public const GENDERS = ['mixed' => 'Mixed', 'female' => 'Female only', 'male' => 'Male only'];
    public const DISCHARGE_TYPES = ['home' => 'Discharged home', 'referred' => 'Referred to another facility', 'against_advice' => 'Left against medical advice',
        'transferred_out' => 'Transferred out', 'deceased' => 'Deceased'];
    public const BED_STATUS = ['available' => 'Available', 'occupied' => 'Occupied', 'cleaning' => 'Being cleaned', 'out_of_service' => 'Out of service'];

    public function __construct(private ?InpatientRepository $repo = null)
    {
        $this->repo ??= new InpatientRepository();
    }

    // ---------- wards & beds ----------

    public function saveWard(?array $ward, array $d): int
    {
        $db = $this->repo->db();
        if ($db->value('SELECT id FROM wards WHERE name = ? AND id <> ?', [$d['name'], (int) ($ward['id'] ?? 0)])) {
            throw new RuntimeException('Another ward already has that name.');
        }
        $row = ['name' => $d['name'], 'code' => $d['code'] ?: null, 'type' => $d['type'], 'gender' => $d['gender'],
            'department_id' => $d['department_id'] ? (int) $d['department_id'] : null, 'daily_rate_minor' => (int) $d['rate_minor'],
            'is_active' => $d['is_active'] ? 1 : 0, 'updated_at' => now_utc()];
        if ($ward) {
            if (!$row['is_active'] && $db->value("SELECT 1 FROM admissions WHERE ward_id = ? AND status = 'admitted'", [(int) $ward['id']])) {
                throw new RuntimeException('Move or discharge the patients on this ward before closing it.');
            }
            $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
            $db->run("UPDATE wards SET $sets WHERE id = ?", [...array_values($row), (int) $ward['id']]);
            AuditLogger::log('ward.updated', (int) $ward['id'], 'ward');
            return (int) $ward['id'];
        }
        $id = $db->insert('wards', $row + ['created_at' => now_utc()]);
        AuditLogger::log('ward.created', $id, 'ward');
        return $id;
    }

    /** Add beds "<prefix><n>" numbered from the next free number. Returns how many were added. */
    public function addBeds(array $ward, int $count, string $prefix): int
    {
        if ($count < 1 || $count > 200) {
            throw new RuntimeException('Add between 1 and 200 beds at a time.');
        }
        $prefix = mb_substr(preg_replace('/[^A-Za-z0-9 \-]/', '', $prefix), 0, 20);
        $db = $this->repo->db();
        $existing = array_flip($db->run('SELECT label FROM beds WHERE ward_id = ?', [(int) $ward['id']])->fetchAll(\PDO::FETCH_COLUMN));
        $added = 0;
        for ($n = 1; $added < $count && $n < 10000; $n++) {
            $label = $prefix . $n;
            if (isset($existing[$label])) {
                continue;
            }
            $db->insert('beds', ['ward_id' => (int) $ward['id'], 'label' => $label, 'status' => 'available', 'created_at' => now_utc(), 'updated_at' => now_utc()]);
            $added++;
        }
        AuditLogger::log('ward.beds_added', (int) $ward['id'], 'ward', ['count' => $added]);
        return $added;
    }

    public function setBedStatus(int $bedId, string $status, string $notes = ''): void
    {
        if (!in_array($status, ['available', 'cleaning', 'out_of_service'], true)) {
            throw new RuntimeException('Choose a valid bed status.');
        }
        $db = $this->repo->db();
        $db->transaction(function () use ($db, $bedId, $status, $notes) {
            $bed = $db->one('SELECT * FROM beds WHERE id = ? FOR UPDATE', [$bedId]) ?? throw new RuntimeException('Bed not found.');
            if ($bed['status'] === 'occupied') {
                throw new RuntimeException('This bed has a patient in it. Move or discharge the patient first.');
            }
            $db->run('UPDATE beds SET status = ?, notes = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$status, mb_substr(trim($notes), 0, 255) ?: null, $bedId]);
        });
        AuditLogger::log('bed.status', $bedId, 'bed', ['status' => $status]);
    }

    // ---------- admission lifecycle ----------

    public function admit(array $patient, array $d): int
    {
        if ($patient['status'] !== 'active') {
            throw new RuntimeException('Only active patient records can be admitted.');
        }
        $db = $this->repo->db();
        try {
            $id = $db->transaction(function () use ($db, $patient, $d) {
                $bed = $db->one("SELECT b.*, w.gender, w.is_active, w.name AS ward_name FROM beds b JOIN wards w ON w.id = b.ward_id WHERE b.id = ? FOR UPDATE", [(int) $d['bed_id']])
                    ?? throw new RuntimeException('Choose a bed.');
                if ($bed['status'] !== 'available' || !(int) $bed['is_active']) {
                    throw new RuntimeException("Bed {$bed['label']} on {$bed['ward_name']} is not available. Choose another.");
                }
                $this->checkGender($patient, $bed, (string) ($d['gender_override'] ?? ''));
                if ($db->value("SELECT 1 FROM admissions WHERE patient_id = ? AND status = 'admitted'", [(int) $patient['id']])) {
                    throw new RuntimeException('This patient is already admitted.');
                }
                $id = $db->insert('admissions', [
                    'ref' => 'ADM-' . str_pad((string) Sequence::next('admission', $db), 6, '0', STR_PAD_LEFT),
                    'patient_id' => (int) $patient['id'], 'ward_id' => (int) $bed['ward_id'], 'bed_id' => (int) $bed['id'],
                    'admitting_doctor_id' => (int) $d['doctor_id'], 'department_id' => $d['department_id'] ? (int) $d['department_id'] : null,
                    'consultation_id' => !empty($d['consultation_id']) ? (int) $d['consultation_id'] : null,
                    'admitted_at' => now_utc(), 'reason' => $d['reason'], 'provisional_diagnosis' => $d['provisional_diagnosis'] ?: null,
                    'expected_discharge' => $d['expected_discharge'] ?: null, 'created_by' => Auth::id(), 'created_at' => now_utc(), 'updated_at' => now_utc(),
                ]);
                $db->run("UPDATE beds SET status = 'occupied', updated_at = UTC_TIMESTAMP() WHERE id = ?", [(int) $bed['id']]);
                $db->insert('bed_moves', ['admission_id' => $id, 'from_bed_id' => null, 'to_bed_id' => (int) $bed['id'], 'from_ward_id' => null,
                    'to_ward_id' => (int) $bed['ward_id'], 'reason' => 'Admission', 'moved_by' => Auth::id(), 'moved_at' => now_utc()]);
                return $id;
            });
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) { // unique index on open admission / open bed
                throw new RuntimeException('That bed or patient was just taken by another admission. Refresh and try again.');
            }
            throw $e;
        }
        AuditLogger::log('inpatient.admitted', (int) $patient['id'], 'patient', ['admission_id' => $id]);
        return $id;
    }

    public function move(array $adm, int $toBedId, string $reason, string $genderOverride = ''): void
    {
        if ($adm['status'] !== 'admitted') {
            throw new RuntimeException('Only current inpatients can be moved.');
        }
        $this->chargeNights($adm, false); // nights so far at the current ward's rate
        $db = $this->repo->db();
        $patient = $db->one('SELECT * FROM patients WHERE id = ?', [(int) $adm['patient_id']]);
        $db->transaction(function () use ($db, $adm, $toBedId, $reason, $patient, $genderOverride) {
            $bed = $db->one("SELECT b.*, w.gender, w.is_active, w.name AS ward_name FROM beds b JOIN wards w ON w.id = b.ward_id WHERE b.id = ? FOR UPDATE", [$toBedId])
                ?? throw new RuntimeException('Choose a bed.');
            if ($bed['status'] !== 'available' || !(int) $bed['is_active']) {
                throw new RuntimeException("Bed {$bed['label']} is not available.");
            }
            $this->checkGender($patient, $bed, $genderOverride);
            if ($adm['bed_id']) {
                $db->run("UPDATE beds SET status = 'cleaning', updated_at = UTC_TIMESTAMP() WHERE id = ?", [(int) $adm['bed_id']]);
            }
            $db->run('UPDATE admissions SET ward_id = ?, bed_id = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [(int) $bed['ward_id'], $toBedId, (int) $adm['id']]);
            $db->run("UPDATE beds SET status = 'occupied', updated_at = UTC_TIMESTAMP() WHERE id = ?", [$toBedId]);
            $db->insert('bed_moves', ['admission_id' => (int) $adm['id'], 'from_bed_id' => $adm['bed_id'] ? (int) $adm['bed_id'] : null, 'to_bed_id' => $toBedId,
                'from_ward_id' => (int) $adm['ward_id'], 'to_ward_id' => (int) $bed['ward_id'], 'reason' => mb_substr(trim($reason), 0, 255) ?: null,
                'moved_by' => Auth::id(), 'moved_at' => now_utc()]);
        });
        AuditLogger::log('inpatient.moved', (int) $adm['patient_id'], 'patient', ['admission_id' => (int) $adm['id'], 'to_bed' => $toBedId]);
    }

    public function discharge(array $adm, array $d): ?int
    {
        if ($adm['status'] !== 'admitted') {
            throw new RuntimeException('This admission is not open.');
        }
        if (!isset(self::DISCHARGE_TYPES[$d['type']])) {
            throw new RuntimeException('Choose the discharge outcome.');
        }
        if (mb_strlen(trim($d['summary'])) < 10) {
            throw new RuntimeException('Write a discharge summary (diagnosis, treatment given, condition on discharge).');
        }
        $this->chargeNights($adm, true);
        $db = $this->repo->db();
        $docId = null;
        $db->transaction(function () use ($db, $adm, $d, &$docId) {
            $db->run("UPDATE admissions SET status = 'discharged', discharged_at = UTC_TIMESTAMP(), discharge_type = ?, discharge_summary = ?, discharge_instructions = ?,
                      follow_up_date = ?, discharged_by = ?, updated_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'admitted'",
                [$d['type'], trim($d['summary']), trim((string) $d['instructions']) ?: null, $d['follow_up_date'] ?: null, Auth::id(), (int) $adm['id']]);
            if ($adm['bed_id']) {
                $db->run("UPDATE beds SET status = 'cleaning', updated_at = UTC_TIMESTAMP() WHERE id = ?", [(int) $adm['bed_id']]);
            }
            if ($d['type'] === 'deceased') {
                $db->run("UPDATE patients SET status = 'deceased', updated_at = UTC_TIMESTAMP() WHERE id = ?", [(int) $adm['patient_id']]);
            }
            $body = "Admitted: " . fmt_datetime($adm['admitted_at']) . " to " . $adm['ward_name'] . "\nDischarged: " . fmt_datetime(now_utc())
                . "\nOutcome: " . self::DISCHARGE_TYPES[$d['type']] . "\nReason for admission: " . $adm['reason']
                . ($adm['provisional_diagnosis'] ? "\nProvisional diagnosis: " . $adm['provisional_diagnosis'] : '')
                . "\n\nSummary\n" . trim($d['summary'])
                . (trim((string) $d['instructions']) !== '' ? "\n\nInstructions\n" . trim($d['instructions']) : '')
                . ($d['follow_up_date'] ? "\n\nFollow-up: " . $d['follow_up_date'] : '');
            $docId = (new \MediFlow\Clinical\DocumentService())->issue([
                'patient_id' => (int) $adm['patient_id'], 'type' => 'discharge_summary', 'admission_id' => (int) $adm['id'],
                'title' => 'Discharge summary — ' . $adm['ref'], 'recipient' => null, 'body' => $body, 'valid_from' => null, 'valid_to' => null,
                'shared_with_patient' => $d['type'] !== 'deceased',
            ]);
        });
        AuditLogger::log('inpatient.discharged', (int) $adm['patient_id'], 'patient', ['admission_id' => (int) $adm['id'], 'type' => $d['type']]);
        if ($d['type'] !== 'deceased') {
            \MediFlow\Portal\Notifier::patient((int) $adm['patient_id'], 'document', 'Your discharge summary is available', null, '/portal/documents');
        }
        return $docId;
    }

    /** Admitted in error: allowed only before any night has been billed. */
    public function cancel(array $adm, string $reason): void
    {
        if ($adm['status'] !== 'admitted') {
            throw new RuntimeException('This admission is not open.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Give the reason for cancelling.');
        }
        $db = $this->repo->db();
        if ($db->value("SELECT 1 FROM invoice_items WHERE origin LIKE ?", ['bed:' . (int) $adm['id'] . ':%'])) {
            throw new RuntimeException('Nights have already been billed for this admission — discharge it instead.');
        }
        $db->transaction(function () use ($db, $adm, $reason) {
            $db->run("UPDATE admissions SET status = 'cancelled', cancel_reason = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?", [mb_substr(trim($reason), 0, 255), (int) $adm['id']]);
            if ($adm['bed_id']) {
                $db->run("UPDATE beds SET status = 'available', updated_at = UTC_TIMESTAMP() WHERE id = ?", [(int) $adm['bed_id']]);
            }
        });
        AuditLogger::log('inpatient.cancelled', (int) $adm['patient_id'], 'patient', ['admission_id' => (int) $adm['id']]);
    }

    /**
     * Charge every night not yet billed: nights are the local dates from the admission date up to yesterday
     * (or, at discharge, up to the day before discharge — minimum one night).
     */
    public function chargeNights(array $adm, bool $atDischarge): int
    {
        $rate = (int) ($this->repo->db()->value('SELECT daily_rate_minor FROM wards WHERE id = ?', [(int) $adm['ward_id']]) ?? 0);
        $ward = (string) $this->repo->db()->value('SELECT name FROM wards WHERE id = ?', [(int) $adm['ward_id']]);
        $start = utc_to_local($adm['admitted_at'])->setTime(0, 0);
        $end = local_now()->setTime(0, 0); // nights strictly before today
        if ($atDischarge && $end <= $start) {
            $end = $start->modify('+1 day'); // same-day stay counts as one night
        }
        $n = 0;
        for ($d = $start; $d < $end; $d = $d->modify('+1 day')) {
            BillingService::chargeQuietly((int) $adm['patient_id'], 'bed:' . (int) $adm['id'] . ':' . $d->format('Y-m-d'), 'admission',
                "Bed — $ward, night of " . $d->format('j M Y'), 1, $rate);
            $n++;
        }
        return $n;
    }

    /** Scheduler: bill the nights that have passed for every current inpatient. */
    public function chargeAllOpen(): int
    {
        $n = 0;
        foreach ($this->repo->current() as $adm) {
            $n += $this->chargeNights($adm, false);
        }
        return $n;
    }

    private function checkGender(array $patient, array $bed, string $override): void
    {
        if ($bed['gender'] !== 'mixed' && in_array($patient['sex'], ['female', 'male'], true) && $patient['sex'] !== $bed['gender']) {
            if (mb_strlen(trim($override)) < 5) {
                throw new RuntimeException("{$bed['ward_name']} is a " . self::GENDERS[$bed['gender']] . ' ward. To place this patient there anyway, record the clinical reason in the override field.');
            }
            AuditLogger::log('inpatient.gender_override', (int) $patient['id'], 'patient', ['bed' => (int) $bed['id']]);
        }
    }
}
