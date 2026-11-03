<?php
declare(strict_types=1);

namespace MediFlow\Privacy;

use MediFlow\Core\Config;
use MediFlow\Core\Database;

/**
 * Machine-readable export of a patient's information (right of access / data portability).
 *
 * Two scopes:
 *  - "full"   (staff with privacy.manage + clinical.view, after verifying the requester): the whole record
 *             including clinical notes, for release according to hospital policy;
 *  - "portal" (the patient themself): exactly what the portal shows — demographics, appointments,
 *             VERIFIED results, prescriptions and issued bills — no unreleased or clinician-only content.
 */
final class PatientExport
{
    public static function build(int $patientId, string $scope): array
    {
        $db = Database::instance();
        $q = static fn (string $sql) => $db->all($sql, [$patientId]);
        $p = $db->one('SELECT patient_no, first_name, middle_name, last_name, sex, date_of_birth, phone, email, address, city, state, status, created_at FROM patients WHERE id = ?', [$patientId]);
        $out = [
            'export' => [
                'format' => 'mediflow.patient-export', 'format_version' => 1, 'scope' => $scope,
                'generated_at_utc' => gmdate('c'), 'hospital' => hospital_name(), 'software' => 'MediFlow ' . Config::get('app.version'),
                'note' => $scope === 'portal'
                    ? 'Information released to you in the patient portal. Ask the hospital for a complete copy of your record.'
                    : 'Complete record export prepared by the hospital.',
            ],
            'patient' => $p,
            'contacts' => $q('SELECT type, name, relationship, phone, address FROM patient_contacts WHERE patient_id = ?'),
            'appointments' => $q("SELECT a.ref, a.starts_at AS starts_at_utc, a.type, a.status, a.reason, CONCAT(u.first_name, ' ', u.last_name) AS doctor, d.name AS department
                                  FROM appointments a JOIN users u ON u.id = a.doctor_id LEFT JOIN departments d ON d.id = a.department_id WHERE a.patient_id = ? ORDER BY a.starts_at"),
            'laboratory_results' => $q("SELECT o.ref AS request, r.test_name, r.result_value, r.unit, r.ref_low, r.ref_high, r.reference_text, r.flag, r.comment, r.verified_at AS verified_at_utc, r.amended
                                        FROM lab_results r JOIN lab_orders o ON o.id = r.lab_order_id WHERE o.patient_id = ? AND r.status = 'verified' ORDER BY r.verified_at"),
            'prescriptions' => array_map(static function ($rx) use ($db) {
                $rx['items'] = $db->all('SELECT drug_name, strength, dosage_form, dose, route, frequency, duration, quantity, instructions FROM prescription_items WHERE prescription_id = ?', [$rx['id']]);
                unset($rx['id']);
                return $rx;
            }, $q("SELECT id, ref, status, created_at AS issued_at_utc FROM prescriptions WHERE patient_id = ? ORDER BY created_at")),
            'invoices' => $q("SELECT invoice_no, status, total_minor, paid_minor, issued_at AS issued_at_utc FROM invoices WHERE patient_id = ? AND status IN ('issued','partially_paid','paid') ORDER BY issued_at"),
            'payments' => $q("SELECT receipt_no, received_at AS received_at_utc, method, amount_minor, status FROM payments WHERE patient_id = ? ORDER BY received_at"),
            'consents' => $q('SELECT purpose, granted, method, created_at AS at_utc FROM patient_consents WHERE patient_id = ? ORDER BY id'),
        ];
        if ($scope === 'full') {
            $out['allergies'] = $q('SELECT allergen, category, reaction, severity, status, status_reason, created_at AS recorded_at_utc FROM allergies WHERE patient_id = ? ORDER BY id');
            $out['medical_history'] = $q('SELECT category, description, onset, status, created_at AS recorded_at_utc FROM medical_history WHERE patient_id = ? ORDER BY id');
            $out['consultations'] = $q("SELECT c.ref, c.started_at AS started_at_utc, c.status, c.presenting_complaint, c.history, c.examination, c.assessment, c.plan, c.follow_up_instructions, c.follow_up_date,
                                               CONCAT(u.first_name, ' ', u.last_name) AS clinician, c.amendment_count FROM consultations c JOIN users u ON u.id = c.doctor_id WHERE c.patient_id = ? ORDER BY c.started_at");
            $out['diagnoses'] = $q('SELECT code, description, type, certainty, status, created_at AS recorded_at_utc FROM diagnoses WHERE patient_id = ? ORDER BY id');
            $out['vital_signs'] = $q("SELECT recorded_at AS recorded_at_utc, temperature_c, pulse_bpm, resp_rate, bp_systolic, bp_diastolic, spo2, weight_kg, height_cm, bmi, pain_score, blood_glucose, notes, status FROM vital_signs WHERE patient_id = ? ORDER BY recorded_at");
            $out['clinical_notes'] = $q("SELECT note_type, body, status, created_at AS written_at_utc FROM clinical_notes WHERE patient_id = ? ORDER BY id");
            $out['treatment_plans'] = $q('SELECT title, goals, interventions, start_date, review_date, status FROM treatment_plans WHERE patient_id = ? ORDER BY id');
            $out['clinical_amendments'] = $q('SELECT entity_type, field, previous_value, new_value, reason, amended_at AS amended_at_utc FROM clinical_amendments WHERE patient_id = ? ORDER BY id');
            $out['documents'] = $q('SELECT category, title, original_name, mime, size_bytes, created_at AS uploaded_at_utc FROM patient_documents WHERE patient_id = ? AND deleted_at IS NULL');
        }
        return $out;
    }

    public static function send(int $patientId, string $scope, string $patientNo): never
    {
        $json = json_encode(self::build($patientId, $scope), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        header_remove('Pragma');
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9\-]/', '', $patientNo) . '-' . $scope . '-' . gmdate('Ymd') . '.json"');
        header('Cache-Control: private, no-store');
        echo $json;
        exit;
    }
}
