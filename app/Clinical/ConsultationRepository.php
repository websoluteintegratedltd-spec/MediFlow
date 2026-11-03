<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Core\Database;

final class ConsultationRepository
{
    public const SECTIONS = [
        'presenting_complaint'   => 'Presenting complaint',
        'history'                => 'History of presenting illness',
        'examination'            => 'Examination & observations',
        'assessment'             => 'Assessment',
        'plan'                   => 'Plan',
        'follow_up_instructions' => 'Follow-up instructions',
    ];

    private const SELECT = "SELECT c.*, p.patient_no, p.first_name AS patient_first, p.last_name AS patient_last, p.sex AS patient_sex,
            p.date_of_birth AS patient_dob, p.status AS patient_status,
            u.first_name AS doctor_first, u.last_name AS doctor_last, d.name AS department_name, a.ref AS appointment_ref
        FROM consultations c
        JOIN patients p ON p.id = c.patient_id
        JOIN users u ON u.id = c.doctor_id
        LEFT JOIN departments d ON d.id = c.department_id
        LEFT JOIN appointments a ON a.id = c.appointment_id";

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function find(int $id): ?array
    {
        return $this->db->one(self::SELECT . ' WHERE c.id = ?', [$id]);
    }

    public function findByAppointment(int $appointmentId): ?array
    {
        return $this->db->one(self::SELECT . ' WHERE c.appointment_id = ?', [$appointmentId]);
    }

    public function forPatient(int $patientId, int $limit = 50): array
    {
        return $this->db->all(
            self::SELECT . ' WHERE c.patient_id = ? ORDER BY c.started_at DESC LIMIT ' . (int) $limit,
            [$patientId]
        );
    }

    public function forDoctor(int $doctorId, ?string $status, int $limit = 50): array
    {
        $sql = self::SELECT . ' WHERE c.doctor_id = ?';
        $params = [$doctorId];
        if ($status) {
            $sql .= ' AND c.status = ?';
            $params[] = $status;
        }
        return $this->db->all($sql . ' ORDER BY c.started_at DESC LIMIT ' . (int) $limit, $params);
    }

    public function insert(array $row): int
    {
        return $this->db->insert('consultations', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
    }

    public function update(int $id, array $row): void
    {
        $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
        $this->db->run("UPDATE consultations SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), $id]);
    }

    public function countDrafts(int $doctorId): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM consultations WHERE doctor_id = ? AND status = 'draft'", [$doctorId]);
    }
}
