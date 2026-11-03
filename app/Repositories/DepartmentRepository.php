<?php
declare(strict_types=1);

namespace MediFlow\Repositories;

use MediFlow\Core\Database;

final class DepartmentRepository
{
    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function allWithCounts(): array
    {
        return $this->db->all(
            'SELECT d.*,
                (SELECT COUNT(*) FROM users u WHERE u.department_id = d.id AND u.deleted_at IS NULL AND u.status = \'active\') AS staff_count
             FROM departments d ORDER BY d.is_active DESC, d.name'
        );
    }

    /** id => name of active departments, for select boxes. */
    public function options(): array
    {
        return $this->db->run('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public function find(int $id): ?array
    {
        return $this->db->one('SELECT * FROM departments WHERE id = ?', [$id]);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM departments WHERE name = ? AND id <> ?', [$name, $exceptId ?? 0]);
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM departments WHERE code = ? AND id <> ?', [$code, $exceptId ?? 0]);
    }

    public function create(array $d): int
    {
        return $this->db->insert('departments', [
            'name' => $d['name'], 'code' => $d['code'] ?: null, 'description' => $d['description'] ?: null,
            'is_active' => 1, 'created_at' => now_utc(), 'updated_at' => now_utc(),
        ]);
    }

    public function update(int $id, array $d): void
    {
        $this->db->run(
            'UPDATE departments SET name = ?, code = ?, description = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [$d['name'], $d['code'] ?: null, $d['description'] ?: null, $id]
        );
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db->run('UPDATE departments SET is_active = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$active ? 1 : 0, $id]);
    }
}
