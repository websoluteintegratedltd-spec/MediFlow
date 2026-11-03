<?php
declare(strict_types=1);

namespace MediFlow\Repositories;

use MediFlow\Core\Database;

final class UserRepository
{
    private const SELECT = 'SELECT u.*, r.slug AS role_slug, r.name AS role_name, r.is_staff AS role_is_staff, d.name AS department_name
        FROM users u
        JOIN roles r ON r.id = u.role_id
        LEFT JOIN departments d ON d.id = u.department_id';

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function find(int $id): ?array
    {
        return $this->db->one(self::SELECT . ' WHERE u.id = ? AND u.deleted_at IS NULL', [$id]);
    }

    public function findByEmail(string $email): ?array
    {
        return $this->db->one(self::SELECT . ' WHERE u.email = ? AND u.deleted_at IS NULL', [mb_strtolower($email)]);
    }

    public function permissions(int $roleId): array
    {
        return $this->db->run(
            'SELECT p.slug FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?',
            [$roleId]
        )->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function recordLogin(int $id, string $ip): void
    {
        $this->db->run('UPDATE users SET last_login_at = UTC_TIMESTAMP(), last_login_ip = ? WHERE id = ?', [$ip, $id]);
    }

    public function updatePassword(int $id, string $hash, bool $bumpSessions = false): void
    {
        $this->db->run(
            'UPDATE users SET password_hash = ?, must_change_password = 0, password_changed_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP()'
            . ($bumpSessions ? ', session_version = session_version + 1' : '') . ' WHERE id = ?',
            [$hash, $id]
        );
    }

    public function rehash(int $id, string $hash): void
    {
        $this->db->run('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $id]);
    }

    public function bumpSessionVersion(int $id): int
    {
        $this->db->run('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$id]);
        return (int) $this->db->value('SELECT session_version FROM users WHERE id = ?', [$id]);
    }

    public function updateProfile(int $id, array $data): void
    {
        $this->db->run(
            'UPDATE users SET first_name = ?, last_name = ?, phone = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [$data['first_name'], $data['last_name'], $data['phone'] ?: null, $id]
        );
    }
}
