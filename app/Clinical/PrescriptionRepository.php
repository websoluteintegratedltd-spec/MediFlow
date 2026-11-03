<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Core\Database;

final class PrescriptionRepository
{
    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function find(int $id): ?array
    {
        $rx = $this->db->one(
            "SELECT r.*, p.patient_no, p.first_name AS patient_first, p.last_name AS patient_last, p.sex AS patient_sex, p.date_of_birth AS patient_dob,
                    u.first_name AS prescriber_first, u.last_name AS prescriber_last, s.license_no AS prescriber_license, c.ref AS consultation_ref
             FROM prescriptions r JOIN patients p ON p.id = r.patient_id JOIN users u ON u.id = r.prescriber_id
             LEFT JOIN staff s ON s.user_id = u.id LEFT JOIN consultations c ON c.id = r.consultation_id WHERE r.id = ?",
            [$id]
        );
        if ($rx) {
            $rx['items'] = $this->items($id);
        }
        return $rx;
    }

    public function items(int $prescriptionId): array
    {
        return $this->db->all('SELECT * FROM prescription_items WHERE prescription_id = ? ORDER BY id', [$prescriptionId]);
    }

    public function forPatient(int $patientId, ?int $consultationId = null): array
    {
        $sql = "SELECT r.*, u.first_name AS prescriber_first, u.last_name AS prescriber_last FROM prescriptions r
                JOIN users u ON u.id = r.prescriber_id WHERE r.patient_id = ?";
        $params = [$patientId];
        if ($consultationId !== null) {
            $sql .= ' AND r.consultation_id = ?';
            $params[] = $consultationId;
        }
        $rows = $this->db->all($sql . ' ORDER BY r.created_at DESC LIMIT 50', $params);
        foreach ($rows as &$r) {
            $r['items'] = $this->items((int) $r['id']);
        }
        return $rows;
    }

    public function insert(array $rx, array $items): int
    {
        $id = $this->db->insert('prescriptions', $rx + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
        foreach ($items as $it) {
            $this->db->insert('prescription_items', $it + ['prescription_id' => $id]);
        }
        return $id;
    }

    public function cancel(int $id, int $userId, string $reason): void
    {
        $this->db->run(
            "UPDATE prescriptions SET status = 'cancelled', cancel_reason = ?, cancelled_by = ?, cancelled_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = ?",
            [$reason, $userId, $id]
        );
    }
}
