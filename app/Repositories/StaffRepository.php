<?php
declare(strict_types=1);

namespace MediFlow\Repositories;

use MediFlow\Core\Database;

/** Staff = users (login, role) + staff (employment details). */
final class StaffRepository
{
    private const SELECT = 'SELECT u.id, u.uuid, u.role_id, u.department_id, u.first_name, u.last_name, u.email, u.phone, u.status,
            u.must_change_password, u.last_login_at, u.created_at, u.updated_at,
            r.slug AS role_slug, r.name AS role_name, d.name AS department_name,
            s.staff_no, s.job_title, s.specialization, s.license_no, s.employment_type, s.date_joined
        FROM users u
        JOIN roles r ON r.id = u.role_id
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN staff s ON s.user_id = u.id';

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    /** @return array{rows: array, total: int} */
    public function search(array $f, int $page, int $perPage = 25): array
    {
        $where = ['u.deleted_at IS NULL', 'r.is_staff = 1'];
        $params = [];
        if ($f['q'] !== '') {
            $where[] = "(CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR s.staff_no LIKE ?)";
            $like = '%' . $f['q'] . '%';
            array_push($params, $like, $like, $like);
        }
        if ($f['role'] !== '') {
            $where[] = 'r.slug = ?';
            $params[] = $f['role'];
        }
        if ($f['department'] !== '') {
            $where[] = 'u.department_id = ?';
            $params[] = (int) $f['department'];
        }
        if ($f['status'] !== '') {
            $where[] = 'u.status = ?';
            $params[] = $f['status'];
        }
        $w = 'WHERE ' . implode(' AND ', $where);
        $base = 'FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN staff s ON s.user_id = u.id ' . $w;
        $total = (int) $this->db->value("SELECT COUNT(*) $base", $params);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $this->db->all(self::SELECT . " $w ORDER BY u.status = 'active' DESC, u.last_name, u.first_name LIMIT $perPage OFFSET $offset", $params);
        return ['rows' => $rows, 'total' => $total];
    }

    public function find(int $id): ?array
    {
        return $this->db->one(self::SELECT . ' WHERE u.id = ? AND u.deleted_at IS NULL', [$id]);
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM users WHERE email = ? AND id <> ?', [mb_strtolower($email), $exceptId ?? 0]);
    }

    public function staffNoExists(string $no, ?int $exceptId = null): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM staff WHERE staff_no = ? AND user_id <> ?', [$no, $exceptId ?? 0]);
    }

    public function countActiveWithRole(string $slug): int
    {
        return (int) $this->db->value(
            "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = ? AND u.status = 'active' AND u.deleted_at IS NULL",
            [$slug]
        );
    }

    public function insertUser(array $u): int
    {
        return $this->db->insert('users', $u + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
    }

    public function upsertStaff(int $userId, array $s): void
    {
        $this->db->run(
            'INSERT INTO staff (user_id, staff_no, job_title, specialization, license_no, employment_type, date_joined, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE staff_no = VALUES(staff_no), job_title = VALUES(job_title), specialization = VALUES(specialization),
               license_no = VALUES(license_no), employment_type = VALUES(employment_type), date_joined = VALUES(date_joined), updated_at = UTC_TIMESTAMP()',
            [$userId, $s['staff_no'], $s['job_title'] ?: null, $s['specialization'] ?: null, $s['license_no'] ?: null, $s['employment_type'], $s['date_joined'] ?: null]
        );
    }

    public function updateUser(int $id, array $u): void
    {
        $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($u)));
        $this->db->run("UPDATE users SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($u), $id]);
    }

    /** Active users holding the doctor role, for appointment booking. id => display name */
    public function doctorOptions(): array
    {
        $rows = $this->db->all(
            "SELECT u.id, u.first_name, u.last_name, s.specialization, d.name AS department_name
             FROM users u JOIN roles r ON r.id = u.role_id LEFT JOIN staff s ON s.user_id = u.id LEFT JOIN departments d ON d.id = u.department_id
             WHERE r.slug = 'doctor' AND u.status = 'active' AND u.deleted_at IS NULL ORDER BY u.last_name, u.first_name"
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['id']] = 'Dr ' . $r['first_name'] . ' ' . $r['last_name'] . ($r['specialization'] ? ' — ' . $r['specialization'] : '');
        }
        return $out;
    }

    public function isActiveDoctor(int $id): bool
    {
        return (bool) $this->db->value(
            "SELECT 1 FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.slug = 'doctor' AND u.status = 'active' AND u.deleted_at IS NULL",
            [$id]
        );
    }

    public function staffRoles(): array
    {
        return $this->db->all('SELECT id, slug, name FROM roles WHERE is_staff = 1 ORDER BY id');
    }
}
