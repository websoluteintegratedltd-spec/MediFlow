<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Auth\Auth;
use MediFlow\Services\AuditLogger;
use RuntimeException;

/**
 * Patient-chart entries. Nothing here edits or deletes a saved clinical fact: corrections are made by
 * marking an entry "entered in error" (kept, struck through, with reason and who/when in the audit log).
 */
final class ClinicalService
{
    public const ALLERGY_CATEGORIES = ['drug' => 'Medicine', 'food' => 'Food', 'environmental' => 'Environmental', 'other' => 'Other'];
    public const SEVERITY = ['life_threatening' => 'Life-threatening', 'severe' => 'Severe', 'moderate' => 'Moderate', 'mild' => 'Mild', 'unknown' => 'Unknown'];
    public const HISTORY_CATEGORIES = ['condition' => 'Medical condition', 'surgical' => 'Surgical history', 'family' => 'Family history', 'social' => 'Social history', 'obstetric' => 'Obstetric history', 'medication' => 'Regular medication', 'other' => 'Other'];
    public const NOTE_TYPES = ['progress' => 'Progress note', 'nursing' => 'Nursing note', 'procedure' => 'Procedure note', 'addendum' => 'Addendum', 'other' => 'Other'];

    /** Plausibility limits — reject typos (e.g. 370 °C), not clinical judgement. */
    public const VITAL_LIMITS = [
        'temperature_c' => [25, 45, 'Temperature (°C)'],
        'pulse_bpm'     => [20, 250, 'Pulse (bpm)'],
        'resp_rate'     => [4, 80, 'Respiratory rate'],
        'bp_systolic'   => [50, 260, 'Systolic BP'],
        'bp_diastolic'  => [20, 180, 'Diastolic BP'],
        'spo2'          => [50, 100, 'SpO₂ (%)'],
        'weight_kg'     => [0.3, 400, 'Weight (kg)'],
        'height_cm'     => [25, 250, 'Height (cm)'],
        'pain_score'    => [0, 10, 'Pain score'],
        'blood_glucose' => [1, 50, 'Blood glucose (mmol/L)'],
    ];

    public function __construct(private ?ClinicalRepository $repo = null)
    {
        $this->repo ??= new ClinicalRepository();
    }

    public static function assertWritable(array $patient): void
    {
        if ($patient['status'] === 'archived') {
            throw new RuntimeException('This record is archived. Restore it before adding clinical entries.');
        }
    }

    public function addAllergy(array $patient, array $d): int
    {
        self::assertWritable($patient);
        $id = $this->repo->insert('allergies', [
            'patient_id' => (int) $patient['id'], 'allergen' => $d['allergen'], 'category' => $d['category'],
            'reaction' => $d['reaction'] ?: null, 'severity' => $d['severity'], 'recorded_by' => Auth::id(),
        ]);
        AuditLogger::log('clinical.allergy_added', (int) $patient['id'], 'patient', ['allergy_id' => $id]);
        return $id;
    }

    public function addHistory(array $patient, array $d): int
    {
        self::assertWritable($patient);
        $id = $this->repo->insert('medical_history', [
            'patient_id' => (int) $patient['id'], 'category' => $d['category'], 'description' => $d['description'],
            'onset' => $d['onset'] ?: null, 'recorded_by' => Auth::id(),
        ]);
        AuditLogger::log('clinical.history_added', (int) $patient['id'], 'patient', ['history_id' => $id]);
        return $id;
    }

    /** @param array<string,string> $d raw form values */
    public function recordVitals(array $patient, array $d, ?int $consultationId = null, ?int $appointmentId = null): int
    {
        self::assertWritable($patient);
        $row = [];
        $any = false;
        foreach (self::VITAL_LIMITS as $k => [$min, $max, $label]) {
            $v = trim((string) ($d[$k] ?? ''));
            if ($v === '') {
                $row[$k] = null;
                continue;
            }
            if (!is_numeric($v) || (float) $v < $min || (float) $v > $max) {
                throw new RuntimeException("$label must be a number between $min and $max.");
            }
            $row[$k] = $v;
            $any = true;
        }
        if (!$any) {
            throw new RuntimeException('Enter at least one measurement.');
        }
        if (($row['bp_systolic'] === null) !== ($row['bp_diastolic'] === null)) {
            throw new RuntimeException('Enter both systolic and diastolic blood pressure.');
        }
        if ($row['bp_systolic'] !== null && (int) $row['bp_systolic'] <= (int) $row['bp_diastolic']) {
            throw new RuntimeException('Systolic pressure must be higher than diastolic.');
        }
        // BMI from this weight and this (or the most recent) height.
        $height = $row['height_cm'] !== null ? (float) $row['height_cm'] : $this->repo->latestHeight((int) $patient['id']);
        $row['bmi'] = ($row['weight_kg'] !== null && $height) ? round((float) $row['weight_kg'] / (($height / 100) ** 2), 1) : null;

        $recordedAt = now_utc();
        if (!empty($d['recorded_at_date']) && !empty($d['recorded_at_time'])) {
            $local = $d['recorded_at_date'] . ' ' . $d['recorded_at_time'];
            if (!valid_date($d['recorded_at_date']) || !preg_match('/^\d{2}:\d{2}$/', $d['recorded_at_time'])) {
                throw new RuntimeException('Enter a valid date and time of measurement.');
            }
            $recordedAt = local_to_utc($local);
            if ($recordedAt > now_utc()) {
                throw new RuntimeException('The time of measurement cannot be in the future.');
            }
        }
        $id = $this->repo->insert('vital_signs', $row + [
            'patient_id' => (int) $patient['id'], 'consultation_id' => $consultationId, 'appointment_id' => $appointmentId,
            'recorded_at' => $recordedAt, 'notes' => mb_substr((string) ($d['notes'] ?? ''), 0, 255) ?: null, 'recorded_by' => Auth::id(),
        ]);
        AuditLogger::log('clinical.vitals_recorded', (int) $patient['id'], 'patient', ['vitals_id' => $id]);
        return $id;
    }

    /**
     * Readings outside typical adult ranges, shown as prompts for attention — not a diagnosis
     * and not validated for children or pregnancy.
     * @return string[]
     */
    public static function vitalFlags(array $v): array
    {
        $f = [];
        if ($v['temperature_c'] !== null && (float) $v['temperature_c'] >= 38.0) { $f[] = 'Temp ≥ 38 °C'; }
        if ($v['temperature_c'] !== null && (float) $v['temperature_c'] < 35.0) { $f[] = 'Temp < 35 °C'; }
        if ($v['spo2'] !== null && (int) $v['spo2'] < 94) { $f[] = 'SpO₂ < 94%'; }
        if ($v['bp_systolic'] !== null && ((int) $v['bp_systolic'] >= 140 || (int) $v['bp_diastolic'] >= 90)) { $f[] = 'BP ≥ 140/90'; }
        if ($v['bp_systolic'] !== null && (int) $v['bp_systolic'] < 90) { $f[] = 'Systolic < 90'; }
        if ($v['pulse_bpm'] !== null && ((int) $v['pulse_bpm'] > 100 || (int) $v['pulse_bpm'] < 50)) { $f[] = 'Pulse ' . ((int) $v['pulse_bpm'] > 100 ? '> 100' : '< 50'); }
        if ($v['resp_rate'] !== null && ((int) $v['resp_rate'] > 24 || (int) $v['resp_rate'] < 10)) { $f[] = 'Resp. rate abnormal'; }
        return $f;
    }

    public function addNote(array $patient, string $type, string $body, ?int $consultationId = null): int
    {
        self::assertWritable($patient);
        if (!isset(self::NOTE_TYPES[$type])) {
            $type = 'other';
        }
        if (mb_strlen(trim($body)) < 3) {
            throw new RuntimeException('The note is empty.');
        }
        $id = $this->repo->insert('clinical_notes', [
            'patient_id' => (int) $patient['id'], 'consultation_id' => $consultationId, 'note_type' => $type,
            'body' => mb_substr($body, 0, 20000), 'author_id' => (int) Auth::id(),
        ]);
        AuditLogger::log('clinical.note_added', (int) $patient['id'], 'patient', ['note_id' => $id, 'type' => $type]);
        return $id;
    }

    /** Mark an entry entered-in-error (allergies may also be made inactive, history resolved). */
    public function changeStatus(array $patient, string $kind, int $id, string $status, string $reason): void
    {
        $row = $this->repo->row($kind, (int) $patient['id'], $id) ?? throw new RuntimeException('Entry not found.');
        $allowed = match ($kind) {
            'allergy'   => ['inactive', 'entered_in_error', 'active'],
            'history'   => ['resolved', 'entered_in_error', 'active'],
            'diagnosis' => ['resolved', 'entered_in_error'],
            'plan'      => ['completed', 'cancelled'],
            default     => ['entered_in_error'],
        };
        if (!in_array($status, $allowed, true) || $row['status'] === 'entered_in_error') {
            throw new RuntimeException('That change is not allowed for this entry.');
        }
        if (mb_strlen(trim($reason)) < 3) {
            throw new RuntimeException('Give a reason for this change.');
        }
        // Only the author (or someone with amendment rights) may withdraw a note or vitals entry.
        $owner = (int) ($row['author_id'] ?? $row['recorded_by'] ?? $row['created_by'] ?? 0);
        if (in_array($kind, ['note', 'vitals'], true) && $owner !== Auth::id() && !Auth::can('clinical.amend')) {
            throw new RuntimeException('Only the author or a clinician with amendment rights can withdraw this entry.');
        }
        $table = ClinicalRepository::ERRORABLE[$kind][0] ?? 'treatment_plans';
        $this->repo->setStatus($table, $id, $status, mb_substr($reason, 0, 255));
        AuditLogger::log('clinical.' . $kind . '_status_changed', (int) $patient['id'], 'patient', ['entry_id' => $id, 'from' => $row['status'], 'to' => $status]);
    }

    public function addPlan(array $patient, array $d, ?int $consultationId = null): int
    {
        self::assertWritable($patient);
        $id = $this->repo->insert('treatment_plans', [
            'patient_id' => (int) $patient['id'], 'consultation_id' => $consultationId, 'title' => $d['title'],
            'goals' => $d['goals'] ?: null, 'interventions' => $d['interventions'], 'start_date' => $d['start_date'],
            'review_date' => $d['review_date'] ?: null, 'created_by' => (int) Auth::id(),
        ]);
        AuditLogger::log('clinical.plan_added', (int) $patient['id'], 'patient', ['plan_id' => $id]);
        return $id;
    }
}
