<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Clinical documents issued to or about a patient: referral letters, medical certificates (fitness), sick notes,
 * medical reports and discharge summaries. Once issued a document is never edited — a mistake is corrected by
 * revoking it (with a reason, still visible in the record) and issuing a new one. Documents marked "share with patient"
 * appear in the patient portal; revoked documents disappear from the portal.
 */
final class DocumentService
{
    public const TYPES = [
        'referral' => 'Referral letter',
        'medical_certificate' => 'Medical certificate (fitness)',
        'sick_note' => 'Sick note (unfit for work/school)',
        'medical_report' => 'Medical report',
        'discharge_summary' => 'Discharge summary',
    ];

    public function issue(array $d): int
    {
        if (!isset(self::TYPES[$d['type']])) {
            throw new RuntimeException('Choose the document type.');
        }
        if (mb_strlen(trim($d['body'])) < 10) {
            throw new RuntimeException('Write the content of the document.');
        }
        if (in_array($d['type'], ['sick_note', 'medical_certificate'], true) && $d['valid_from'] && $d['valid_to'] && $d['valid_to'] < $d['valid_from']) {
            throw new RuntimeException('The end date is before the start date.');
        }
        if ($d['type'] === 'referral' && trim((string) $d['recipient']) === '') {
            throw new RuntimeException('Say who the referral is addressed to.');
        }
        $db = Database::instance();
        $id = $db->insert('clinical_documents', [
            'ref' => 'DOC-' . str_pad((string) Sequence::next('clinical_document', $db), 6, '0', STR_PAD_LEFT),
            'patient_id' => (int) $d['patient_id'], 'type' => $d['type'], 'admission_id' => $d['admission_id'] ?? null,
            'title' => mb_substr(trim($d['title']) ?: self::TYPES[$d['type']], 0, 190), 'recipient' => trim((string) $d['recipient']) ?: null,
            'body' => trim($d['body']), 'valid_from' => $d['valid_from'] ?: null, 'valid_to' => $d['valid_to'] ?: null,
            'shared_with_patient' => !empty($d['shared_with_patient']) ? 1 : 0, 'author_id' => (int) Auth::id(), 'issued_at' => now_utc(),
        ]);
        AuditLogger::log('document.issued', (int) $d['patient_id'], 'patient', ['document_id' => $id, 'type' => $d['type']]);
        if (!empty($d['shared_with_patient']) && $d['type'] !== 'discharge_summary') {
            \MediFlow\Portal\Notifier::patient((int) $d['patient_id'], 'document', 'A new document is available: ' . self::TYPES[$d['type']], null, '/portal/documents');
        }
        return $id;
    }

    public function revoke(array $doc, string $reason): void
    {
        if ($doc['status'] !== 'issued') {
            throw new RuntimeException('This document was already revoked.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new RuntimeException('Give the reason for revoking.');
        }
        Database::instance()->run("UPDATE clinical_documents SET status = 'revoked', revoked_reason = ?, revoked_at = UTC_TIMESTAMP(), revoked_by = ? WHERE id = ?",
            [mb_substr(trim($reason), 0, 255), Auth::id(), (int) $doc['id']]);
        AuditLogger::log('document.revoked', (int) $doc['patient_id'], 'patient', ['document_id' => (int) $doc['id']]);
    }

    public static function find(int $id): ?array
    {
        return Database::instance()->one("SELECT d.*, p.patient_no, p.first_name, p.middle_name, p.last_name, p.sex, p.date_of_birth, p.address,
                CONCAT(u.first_name, ' ', u.last_name) AS author_name, st.job_title AS author_title, st.license_no AS author_licence,
                CONCAT(r.first_name, ' ', r.last_name) AS revoked_by_name
            FROM clinical_documents d JOIN patients p ON p.id = d.patient_id JOIN users u ON u.id = d.author_id LEFT JOIN staff st ON st.user_id = u.id
            LEFT JOIN users r ON r.id = d.revoked_by WHERE d.id = ?", [$id]);
    }

    public static function forPatient(int $patientId, bool $portalOnly = false): array
    {
        return Database::instance()->all("SELECT d.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name FROM clinical_documents d JOIN users u ON u.id = d.author_id
            WHERE d.patient_id = ?" . ($portalOnly ? " AND d.shared_with_patient = 1 AND d.status = 'issued'" : '') . ' ORDER BY d.issued_at DESC LIMIT 100', [$patientId]);
    }
}
