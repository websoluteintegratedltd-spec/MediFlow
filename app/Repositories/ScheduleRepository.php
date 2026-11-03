<?php
declare(strict_types=1);

namespace MediFlow\Repositories;

use MediFlow\Core\Database;

final class ScheduleRepository
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function forUser(int $userId): array
    {
        return $this->db->all(
            'SELECT s.*, d.name AS department_name FROM staff_schedules s LEFT JOIN departments d ON d.id = s.department_id
             WHERE s.user_id = ? ORDER BY s.weekday, s.start_time',
            [$userId]
        );
    }

    public function forUserDay(int $userId, int $weekday): array
    {
        return $this->db->all('SELECT * FROM staff_schedules WHERE user_id = ? AND weekday = ? ORDER BY start_time', [$userId, $weekday]);
    }

    public function overlaps(int $userId, int $weekday, string $start, string $end): bool
    {
        return (bool) $this->db->value(
            'SELECT 1 FROM staff_schedules WHERE user_id = ? AND weekday = ? AND start_time < ? AND end_time > ?',
            [$userId, $weekday, $end, $start]
        );
    }

    public function add(int $userId, array $d): int
    {
        return $this->db->insert('staff_schedules', [
            'user_id' => $userId, 'weekday' => (int) $d['weekday'], 'start_time' => $d['start_time'], 'end_time' => $d['end_time'],
            'slot_minutes' => (int) $d['slot_minutes'], 'department_id' => $d['department_id'] ?: null, 'created_at' => now_utc(),
        ]);
    }

    public function delete(int $userId, int $id): bool
    {
        return $this->db->run('DELETE FROM staff_schedules WHERE id = ? AND user_id = ?', [$id, $userId])->rowCount() > 0;
    }

    /** Doctors with a schedule block on the given ISO weekday. */
    public function doctorsWorking(int $weekday): array
    {
        return $this->db->all(
            "SELECT DISTINCT u.id, u.first_name, u.last_name, st.specialization,
                    MIN(s.start_time) AS first_start, MAX(s.end_time) AS last_end
             FROM staff_schedules s
             JOIN users u ON u.id = s.user_id
             JOIN roles r ON r.id = u.role_id
             LEFT JOIN staff st ON st.user_id = u.id
             WHERE s.weekday = ? AND r.slug = 'doctor' AND u.status = 'active' AND u.deleted_at IS NULL
             GROUP BY u.id, u.first_name, u.last_name, st.specialization
             ORDER BY first_start, u.last_name",
            [$weekday]
        );
    }
}
