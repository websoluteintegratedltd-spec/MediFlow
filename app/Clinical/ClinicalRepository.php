<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Core\Database;

/**
 * Patient-chart data: allergies, history, vitals, notes, diagnoses, treatment plans, amendments.
 * Clinical SQL lives only in MediFlow\Clinical — administrative code never queries these tables.
 */
final class ClinicalRepository
{
    /** Tables that support "entered in error" and their status/when columns. */
    public const ERRORABLE = [
        'allergy'   => ['allergies', 'status'],
        'history'   => ['medical_history', 'status'],
        'vitals'    => ['vital_signs', 'status'],
        'note'      => ['clinical_notes', 'status'],
        'diagnosis' => ['diagnoses', 'status'],
    ];

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function db(): Database
    {
        return $this->db;
    }

    // ---- allergies & history ----

    public function allergies(int $patientId, bool $includeAll = false): array
    {
        return $this->db->all(
            "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS recorded_by_name FROM allergies a
             LEFT JOIN users u ON u.id = a.recorded_by WHERE a.patient_id = ?" . ($includeAll ? '' : " AND a.status = 'active'") .
            " ORDER BY a.status = 'active' DESC, FIELD(a.severity, 'life_threatening','severe','moderate','mild','unknown'), a.allergen",
            [$patientId]
        );
    }

    public function history(int $patientId): array
    {
        return $this->db->all(
            "SELECT h.*, CONCAT(u.first_name, ' ', u.last_name) AS recorded_by_name FROM medical_history h
             LEFT JOIN users u ON u.id = h.recorded_by WHERE h.patient_id = ? ORDER BY h.status = 'active' DESC, h.category, h.id DESC",
            [$patientId]
        );
    }

    public function insert(string $table, array $row): int
    {
        $now = now_utc();
        $row += ['created_at' => $now];
        if (in_array($table, ['allergies', 'medical_history', 'diagnoses', 'treatment_plans'], true)) {
            $row += ['updated_at' => $now];
        }
        return $this->db->insert($table, $row);
    }

    /** Fetch one chart row, scoped to the patient so IDs from another patient's chart cannot be used. */
    public function row(string $kind, int $patientId, int $id): ?array
    {
        [$table] = self::ERRORABLE[$kind] ?? ($kind === 'plan' ? ['treatment_plans'] : [null]);
        if (!$table) {
            return null;
        }
        return $this->db->one("SELECT * FROM `$table` WHERE id = ? AND patient_id = ?", [$id, $patientId]);
    }

    public function setStatus(string $table, int $id, string $status, ?string $reason): void
    {
        $hasUpdated = in_array($table, ['allergies', 'medical_history', 'diagnoses', 'treatment_plans'], true);
        $this->db->run(
            "UPDATE `$table` SET status = ?, status_reason = ?" . ($hasUpdated ? ', updated_at = UTC_TIMESTAMP()' : '') . ' WHERE id = ?',
            [$status, $reason, $id]
        );
    }

    // ---- vitals ----

    public function vitals(int $patientId, int $limit = 20): array
    {
        return $this->db->all(
            "SELECT v.*, CONCAT(u.first_name, ' ', u.last_name) AS recorded_by_name FROM vital_signs v
             JOIN users u ON u.id = v.recorded_by WHERE v.patient_id = ? ORDER BY v.recorded_at DESC LIMIT " . (int) $limit,
            [$patientId]
        );
    }

    public function latestHeight(int $patientId): ?float
    {
        $h = $this->db->value("SELECT height_cm FROM vital_signs WHERE patient_id = ? AND status = 'valid' AND height_cm IS NOT NULL ORDER BY recorded_at DESC LIMIT 1", [$patientId]);
        return $h === null ? null : (float) $h;
    }

    // ---- notes ----

    public function notes(int $patientId, ?int $consultationId = null): array
    {
        $sql = "SELECT n.*, CONCAT(u.first_name, ' ', u.last_name) AS author_name, r.name AS author_role FROM clinical_notes n
                JOIN users u ON u.id = n.author_id JOIN roles r ON r.id = u.role_id WHERE n.patient_id = ?";
        $params = [$patientId];
        if ($consultationId !== null) {
            $sql .= ' AND n.consultation_id = ?';
            $params[] = $consultationId;
        }
        return $this->db->all($sql . ' ORDER BY n.created_at DESC LIMIT 100', $params);
    }

    // ---- diagnoses ----

    public function diagnosesForConsultation(int $consultationId): array
    {
        return $this->db->all('SELECT * FROM diagnoses WHERE consultation_id = ? ORDER BY type, id', [$consultationId]);
    }

    /** Problem list: active diagnoses across all consultations. */
    public function activeDiagnoses(int $patientId): array
    {
        return $this->db->all(
            "SELECT d.*, c.ref AS consultation_ref, c.started_at FROM diagnoses d JOIN consultations c ON c.id = d.consultation_id
             WHERE d.patient_id = ? AND d.status = 'active' ORDER BY d.created_at DESC",
            [$patientId]
        );
    }

    // ---- treatment plans ----

    public function plans(int $patientId): array
    {
        return $this->db->all(
            "SELECT t.*, CONCAT(u.first_name, ' ', u.last_name) AS created_by_name FROM treatment_plans t
             JOIN users u ON u.id = t.created_by WHERE t.patient_id = ? ORDER BY t.status = 'active' DESC, t.start_date DESC",
            [$patientId]
        );
    }

    // ---- amendments ----

    public function addAmendment(array $row): void
    {
        $this->db->insert('clinical_amendments', $row + ['amended_at' => now_utc()]);
    }

    public function amendments(string $entityType, int $entityId): array
    {
        return $this->db->all(
            "SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) AS amended_by_name FROM clinical_amendments a
             JOIN users u ON u.id = a.amended_by WHERE a.entity_type = ? AND a.entity_id = ? ORDER BY a.id DESC",
            [$entityType, $entityId]
        );
    }
}
