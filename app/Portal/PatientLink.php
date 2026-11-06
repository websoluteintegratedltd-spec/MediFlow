<?php
declare(strict_types=1);

namespace MediFlow\Portal;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use RuntimeException;

/**
 * Front-desk handling of online (self) registrations, after checking photo ID in person:
 *  - confirm identity: the self-created record is genuine and becomes a normal record;
 *  - link: the person was ALREADY a patient. The portal account moves to the existing record, the few things the
 *    patient created online (requests, consents, notifications, information requests, booked appointments) move with it,
 *    and the duplicate is archived. Refused once the duplicate holds any clinical or billing data, so records are
 *    never silently merged — those cases need a clinician/records officer to review.
 */
final class PatientLink
{
    /** Tables whose rows may be moved; everything else must be empty on the self-created record. */
    private const MOVABLE = ['appointment_requests', 'appointments', 'patient_consents', 'portal_notifications', 'data_requests', 'patient_contacts'];
    private const MUST_BE_EMPTY = ['consultations', 'vital_signs', 'allergies', 'diagnoses', 'clinical_notes', 'medical_history', 'treatment_plans',
        'lab_orders', 'prescriptions', 'dispensations', 'invoices', 'payments', 'patient_documents', 'admissions', 'clinical_documents', 'patient_coverages'];

    public static function pending(array $patient): bool
    {
        return (int) ($patient['self_registered'] ?? 0) === 1 && empty($patient['identity_verified_at']) && $patient['status'] === 'active';
    }

    public function confirmIdentity(array $patient, string $evidence): void
    {
        if (!self::pending($patient)) {
            throw new RuntimeException('This record does not need an identity check.');
        }
        $this->requireEvidence($evidence);
        Database::instance()->run('UPDATE patients SET identity_verified_at = UTC_TIMESTAMP(), identity_verified_by = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [Auth::id(), (int) $patient['id']]);
        AuditLogger::log('patient.identity_verified', (int) $patient['id'], 'patient', ['evidence' => mb_substr($evidence, 0, 80)]);
    }

    /** @return string the existing patient's number */
    public function linkToExisting(array $self, string $existingNo, string $evidence): array
    {
        if (!self::pending($self)) {
            throw new RuntimeException('Only an unconfirmed online registration can be linked.');
        }
        $this->requireEvidence($evidence);
        $db = Database::instance();
        $target = $db->one('SELECT * FROM patients WHERE patient_no = ?', [strtoupper(trim($existingNo))]);
        if (!$target || (int) $target['id'] === (int) $self['id']) {
            throw new RuntimeException('No other patient has that number.');
        }
        if ($target['status'] !== 'active') {
            throw new RuntimeException('That patient record is not active.');
        }
        if ($db->value('SELECT 1 FROM patient_accounts WHERE patient_id = ?', [(int) $target['id']])) {
            throw new RuntimeException('That patient already has a portal account. Disable one of them first, or ask the patient which to keep.');
        }
        foreach (self::MUST_BE_EMPTY as $t) {
            if ($db->value("SELECT 1 FROM `$t` WHERE patient_id = ? LIMIT 1", [(int) $self['id']])) {
                throw new RuntimeException("The online record already has $t entries, so it cannot be merged automatically. Ask the medical records officer to review both records.");
            }
        }
        $db->transaction(function () use ($db, $self, $target) {
            foreach (self::MOVABLE as $t) {
                $db->run("UPDATE `$t` SET patient_id = ? WHERE patient_id = ?", [(int) $target['id'], (int) $self['id']]);
            }
            $db->run('UPDATE patient_accounts SET patient_id = ?, session_version = session_version + 1, updated_at = UTC_TIMESTAMP() WHERE patient_id = ?', [(int) $target['id'], (int) $self['id']]);
            $db->run("UPDATE patients SET status = 'archived', archived_at = UTC_TIMESTAMP(), archived_by = ?, archive_reason = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?",
                [Auth::id(), 'Duplicate online registration, linked to ' . $target['patient_no'], (int) $self['id']]);
            $db->run('UPDATE patients SET identity_verified_at = COALESCE(identity_verified_at, UTC_TIMESTAMP()), identity_verified_by = COALESCE(identity_verified_by, ?), updated_at = UTC_TIMESTAMP() WHERE id = ?',
                [Auth::id(), (int) $target['id']]);
        });
        AuditLogger::log('patient.portal_linked', (int) $target['id'], 'patient', ['from_patient' => (int) $self['id'], 'evidence' => mb_substr($evidence, 0, 80)]);
        return $target;
    }

    private function requireEvidence(string $evidence): void
    {
        if (mb_strlen(trim($evidence)) < 4) {
            throw new RuntimeException('Record which photo ID you checked (e.g. "National ID card", "Driver\'s licence").');
        }
    }
}
