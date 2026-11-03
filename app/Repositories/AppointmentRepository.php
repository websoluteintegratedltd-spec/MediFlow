<?php
declare(strict_types=1);

namespace MediFlow\Repositories;

use MediFlow\Core\Database;

final class AppointmentRepository
{
    private const SELECT = "SELECT a.*, p.patient_no, p.first_name AS patient_first, p.last_name AS patient_last, p.phone AS patient_phone,
            p.sex AS patient_sex, p.date_of_birth AS patient_dob, p.status AS patient_status,
            u.first_name AS doctor_first, u.last_name AS doctor_last, d.name AS department_name
        FROM appointments a
        JOIN patients p ON p.id = a.patient_id
        JOIN users u ON u.id = a.doctor_id
        LEFT JOIN departments d ON d.id = a.department_id";

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function find(int $id): ?array
    {
        return $this->db->one(self::SELECT . ' WHERE a.id = ?', [$id]);
    }

    /** All appointments starting in [fromUtc, toUtc). */
    public function between(string $fromUtc, string $toUtc, array $f = []): array
    {
        $where = ['a.starts_at >= ?', 'a.starts_at < ?'];
        $params = [$fromUtc, $toUtc];
        if (!empty($f['doctor'])) {
            $where[] = 'a.doctor_id = ?';
            $params[] = (int) $f['doctor'];
        }
        if (!empty($f['department'])) {
            $where[] = 'a.department_id = ?';
            $params[] = (int) $f['department'];
        }
        if (!empty($f['status'])) {
            $where[] = 'a.status = ?';
            $params[] = $f['status'];
        }
        return $this->db->all(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.starts_at, u.last_name', $params);
    }

    public function forPatient(int $patientId, int $limit = 50): array
    {
        return $this->db->all(self::SELECT . ' WHERE a.patient_id = ? ORDER BY a.starts_at DESC LIMIT ' . (int) $limit, [$patientId]);
    }

    /**
     * Active (non-cancelled, non-no-show) appointments that overlap [start, end) for a doctor or a patient.
     * FOR UPDATE takes next-key locks on the index range, so two concurrent bookings for the same slot serialise
     * inside the booking transaction instead of both succeeding.
     */
    public function overlapping(string $column, int $id, string $startUtc, string $endUtc, ?int $exceptId = null, bool $lock = false): ?array
    {
        $column = $column === 'patient_id' ? 'patient_id' : 'doctor_id';
        return $this->db->one(
            "SELECT id, ref, starts_at, ends_at FROM appointments
             WHERE $column = ? AND status NOT IN ('cancelled','no_show') AND starts_at < ? AND ends_at > ? AND id <> ?
             LIMIT 1" . ($lock ? ' FOR UPDATE' : ''),
            [$id, $endUtc, $startUtc, $exceptId ?? 0]
        );
    }

    /** [starts_at, ends_at] pairs for a doctor between two UTC instants (for slot calculation). */
    public function busy(int $doctorId, string $fromUtc, string $toUtc, ?int $exceptId = null): array
    {
        return $this->db->all(
            "SELECT starts_at, ends_at FROM appointments WHERE doctor_id = ? AND status NOT IN ('cancelled','no_show')
             AND starts_at < ? AND ends_at > ? AND id <> ?",
            [$doctorId, $toUtc, $fromUtc, $exceptId ?? 0]
        );
    }

    public function insert(array $row): int
    {
        return $this->db->insert('appointments', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
    }

    public function update(int $id, array $row): void
    {
        $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
        $this->db->run("UPDATE appointments SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), $id]);
    }

    public function countBetween(string $fromUtc, string $toUtc, ?int $doctorId = null, bool $activeOnly = true): int
    {
        $sql = 'SELECT COUNT(*) FROM appointments WHERE starts_at >= ? AND starts_at < ?';
        $params = [$fromUtc, $toUtc];
        if ($activeOnly) {
            $sql .= " AND status NOT IN ('cancelled','no_show')";
        }
        if ($doctorId) {
            $sql .= ' AND doctor_id = ?';
            $params[] = $doctorId;
        }
        return (int) $this->db->value($sql, $params);
    }

    /**
     * Appointment counts per hospital-local day. Bucketed in PHP rather than with CONVERT_TZ(),
     * because many shared hosts do not load MySQL's time-zone tables.
     * @return array<string,int> Y-m-d => count
     */
    public function dailyCounts(string $fromLocalDate, int $days, ?int $doctorId = null): array
    {
        $from = new \DateTimeImmutable($fromLocalDate, hospital_tz());
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $out[$from->modify("+$i day")->format('Y-m-d')] = 0;
        }
        $sql = "SELECT starts_at FROM appointments WHERE starts_at >= ? AND starts_at < ? AND status NOT IN ('cancelled')";
        $params = [local_to_utc($from->format('Y-m-d 00:00')), local_to_utc($from->modify("+$days day")->format('Y-m-d 00:00'))];
        if ($doctorId) {
            $sql .= ' AND doctor_id = ?';
            $params[] = $doctorId;
        }
        foreach ($this->db->run($sql, $params)->fetchAll(\PDO::FETCH_COLUMN) as $utc) {
            $k = utc_to_local($utc)->format('Y-m-d');
            if (isset($out[$k])) {
                $out[$k]++;
            }
        }
        return $out;
    }

    public function statusCounts(string $fromUtc, string $toUtc, ?int $doctorId = null): array
    {
        $sql = 'SELECT status, COUNT(*) FROM appointments WHERE starts_at >= ? AND starts_at < ?';
        $params = [$fromUtc, $toUtc];
        if ($doctorId) {
            $sql .= ' AND doctor_id = ?';
            $params[] = $doctorId;
        }
        return $this->db->run($sql . ' GROUP BY status', $params)->fetchAll(\PDO::FETCH_KEY_PAIR);
    }
}
