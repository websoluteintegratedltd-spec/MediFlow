<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Repositories\AppointmentRepository;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Consultation lifecycle:
 *   draft     — only the authoring clinician can edit;
 *   completed — signed and read-only; changes go through amend(), which records the previous text,
 *               the new text, who changed it and why in clinical_amendments.
 */
final class ConsultationService
{
    public const DX_TYPES = ['primary' => 'Primary', 'secondary' => 'Secondary'];
    public const DX_CERTAINTY = ['provisional' => 'Provisional', 'confirmed' => 'Confirmed'];

    public function __construct(
        private ?ConsultationRepository $repo = null,
        private ?ClinicalRepository $clinical = null,
    ) {
        $this->repo ??= new ConsultationRepository();
        $this->clinical ??= new ClinicalRepository();
    }

    /** Start (or resume) a consultation. With an appointment, the visit moves to "With doctor". */
    public function start(array $patient, ?array $appointment): int
    {
        ClinicalService::assertWritable($patient);
        if ($patient['status'] !== 'active') {
            throw new RuntimeException('Consultations can only be started for active patients.');
        }
        if ($appointment) {
            if ((int) $appointment['patient_id'] !== (int) $patient['id']) {
                throw new RuntimeException('The appointment belongs to another patient.');
            }
            if ($existing = $this->repo->findByAppointment((int) $appointment['id'])) {
                return (int) $existing['id'];
            }
            if (!in_array($appointment['status'], ['checked_in', 'in_progress'], true)) {
                throw new RuntimeException('Check the patient in before starting the consultation.');
            }
        }
        $db = Database::instance();
        $id = $db->transaction(function () use ($patient, $appointment, $db) {
            $id = $this->repo->insert([
                'ref'            => 'CON-' . str_pad((string) Sequence::next('consultation', $db), 6, '0', STR_PAD_LEFT),
                'patient_id'     => (int) $patient['id'],
                'appointment_id' => $appointment ? (int) $appointment['id'] : null,
                'doctor_id'      => (int) Auth::id(),
                'department_id'  => $appointment['department_id'] ?? (Auth::user()['department_id'] ?? null),
                'presenting_complaint' => $appointment['reason'] ?? null,
                'started_at'     => now_utc(),
            ]);
            if ($appointment && $appointment['status'] === 'checked_in') {
                (new AppointmentRepository($db))->update((int) $appointment['id'], ['status' => 'in_progress', 'updated_by' => Auth::id()]);
            }
            return $id;
        });
        AuditLogger::log('clinical.consultation_started', $id, 'consultation', ['patient_id' => (int) $patient['id']]);

        // Optional automatic consultation fee (configured on the billing price list).
        $sid = (string) setting('billing.consultation_service_id', '');
        if ($sid !== '' && ($svc = (new \MediFlow\Billing\BillingRepository())->service((int) $sid)) && $svc['is_active']) {
            \MediFlow\Billing\BillingService::chargeQuietly((int) $patient['id'], 'consultation:' . $id, 'consultation', $svc['name'], 1, (int) $svc['price_minor']);
        }
        return $id;
    }

    public function saveDraft(array $c, array $d): void
    {
        $this->assertAuthorDraft($c);
        $this->repo->update((int) $c['id'], $this->sections($d));
        AuditLogger::log('clinical.consultation_saved', (int) $c['id'], 'consultation');
    }

    public function complete(array $c, array $d): void
    {
        $this->assertAuthorDraft($c);
        $row = $this->sections($d);
        $hasDx = (bool) array_filter($this->clinical->diagnosesForConsultation((int) $c['id']), static fn ($x) => $x['status'] !== 'entered_in_error');
        if (trim((string) $row['presenting_complaint']) === '') {
            throw new RuntimeException('Record the presenting complaint before completing.');
        }
        if (!$hasDx && trim((string) $row['assessment']) === '') {
            throw new RuntimeException('Add at least one diagnosis or an assessment before completing.');
        }
        $db = Database::instance();
        $db->transaction(function () use ($c, $row, $db) {
            $this->repo->update((int) $c['id'], $row + ['status' => 'completed', 'completed_at' => now_utc()]);
            if ($c['appointment_id']) {
                $appt = (new AppointmentRepository($db))->find((int) $c['appointment_id']);
                if ($appt && in_array($appt['status'], ['checked_in', 'in_progress'], true)) {
                    (new AppointmentRepository($db))->update((int) $appt['id'], ['status' => 'completed', 'completed_at' => now_utc(), 'updated_by' => Auth::id()]);
                }
            }
        });
        AuditLogger::log('clinical.consultation_completed', (int) $c['id'], 'consultation');
    }

    /** Amend a signed consultation. Each changed section is recorded with its previous text. */
    public function amend(array $c, array $d, string $reason): int
    {
        if ($c['status'] !== 'completed') {
            throw new RuntimeException('Only completed consultations are amended. Edit the draft instead.');
        }
        if (!Auth::can('clinical.amend')) {
            throw new RuntimeException('You do not have permission to amend clinical records.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new RuntimeException('Give a reason for the amendment (at least 5 characters).');
        }
        // An unchanged follow-up date that is now in the past must not block amending other sections.
        $new = $this->sections($d, $c['follow_up_date']);
        $changed = [];
        foreach ($new as $field => $value) {
            if ((string) ($c[$field] ?? '') !== (string) ($value ?? '')) {
                $changed[$field] = $value;
            }
        }
        if (!$changed) {
            throw new RuntimeException('Nothing was changed.');
        }
        Database::instance()->transaction(function () use ($c, $changed, $reason) {
            foreach ($changed as $field => $value) {
                $this->clinical->addAmendment([
                    'patient_id' => (int) $c['patient_id'], 'entity_type' => 'consultation', 'entity_id' => (int) $c['id'],
                    'field' => $field, 'previous_value' => $c[$field], 'new_value' => $value,
                    'reason' => mb_substr($reason, 0, 255), 'amended_by' => (int) Auth::id(),
                ]);
            }
            $this->repo->update((int) $c['id'], $changed + ['amendment_count' => (int) $c['amendment_count'] + 1]);
        });
        AuditLogger::log('clinical.consultation_amended', (int) $c['id'], 'consultation', ['fields' => array_keys($changed)]);
        return count($changed);
    }

    /** Diagnoses can be added freely to a draft; adding one to a signed consultation is an amendment. */
    public function addDiagnosis(array $c, array $d, string $reason = ''): int
    {
        if ($c['status'] === 'draft') {
            $this->assertAuthorDraft($c);
        } elseif (!Auth::can('clinical.amend') || mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Adding a diagnosis to a completed consultation is an amendment: give a reason (at least 5 characters).');
        }
        $id = $this->clinical->insert('diagnoses', [
            'patient_id' => (int) $c['patient_id'], 'consultation_id' => (int) $c['id'], 'code' => $d['code'] ? strtoupper($d['code']) : null,
            'description' => $d['description'], 'type' => $d['type'], 'certainty' => $d['certainty'], 'recorded_by' => (int) Auth::id(),
        ]);
        if ($c['status'] === 'completed') {
            $this->clinical->addAmendment([
                'patient_id' => (int) $c['patient_id'], 'entity_type' => 'consultation', 'entity_id' => (int) $c['id'],
                'field' => 'diagnosis_added', 'previous_value' => null, 'new_value' => trim(($d['code'] ? $d['code'] . ' ' : '') . $d['description']),
                'reason' => mb_substr(trim($reason), 0, 255), 'amended_by' => (int) Auth::id(),
            ]);
            $this->repo->update((int) $c['id'], ['amendment_count' => (int) $c['amendment_count'] + 1]);
        }
        AuditLogger::log('clinical.diagnosis_added', (int) $c['id'], 'consultation', ['diagnosis_id' => $id]);
        return $id;
    }

    public function isAuthor(array $c): bool
    {
        return (int) $c['doctor_id'] === Auth::id();
    }

    private function assertAuthorDraft(array $c): void
    {
        if ($c['status'] !== 'draft') {
            throw new RuntimeException('This consultation is completed and signed. Use “Amend” to correct it.');
        }
        if (!$this->isAuthor($c)) {
            throw new RuntimeException('Only the clinician who started this consultation can edit the draft.');
        }
    }

    private function sections(array $d, ?string $keepFollowUp = null): array
    {
        $row = [];
        foreach (array_keys(ConsultationRepository::SECTIONS) as $k) {
            $v = trim((string) ($d[$k] ?? ''));
            $row[$k] = $v === '' ? null : mb_substr($v, 0, 20000);
        }
        $fu = trim((string) ($d['follow_up_date'] ?? ''));
        if ($fu !== '' && $fu !== $keepFollowUp && (!valid_date($fu) || $fu < local_now()->format('Y-m-d'))) {
            throw new RuntimeException('The follow-up date must be today or later.');
        }
        $row['follow_up_date'] = $fu ?: null;
        return $row;
    }
}
