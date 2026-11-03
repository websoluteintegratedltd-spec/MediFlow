<?php
declare(strict_types=1);

namespace MediFlow\Repositories;

use MediFlow\Core\Database;

final class RoleRepository
{
    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function allWithCounts(): array
    {
        return $this->db->all(
            'SELECT r.*,
                (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id AND u.deleted_at IS NULL) AS user_count,
                (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS perm_count
             FROM roles r ORDER BY r.id'
        );
    }

    public function find(int $id): ?array
    {
        return $this->db->one('SELECT * FROM roles WHERE id = ?', [$id]);
    }

    public function permissionsGrouped(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT id, slug, module, description FROM permissions ORDER BY module, id') as $p) {
            $out[$p['module']][] = $p;
        }
        return $out;
    }

    public function permissionIds(int $roleId): array
    {
        return array_map('intval', $this->db->run('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$roleId])->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function matrix(): array
    {
        $m = [];
        foreach ($this->db->all('SELECT role_id, permission_id FROM role_permissions') as $r) {
            $m[(int) $r['role_id']][(int) $r['permission_id']] = true;
        }
        return $m;
    }

    /** Replace a role's permissions atomically; returns [added slugs, removed slugs]. */
    public function syncPermissions(int $roleId, array $permissionIds): array
    {
        return $this->db->transaction(function (Database $db) use ($roleId, $permissionIds) {
            $valid = array_map('intval', $db->run('SELECT id FROM permissions')->fetchAll(\PDO::FETCH_COLUMN));
            $new = array_values(array_intersect(array_map('intval', $permissionIds), $valid));
            $old = $this->permissionIds($roleId);
            $add = array_diff($new, $old);
            $del = array_diff($old, $new);
            foreach ($add as $pid) {
                $db->run('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$roleId, $pid]);
            }
            foreach ($del as $pid) {
                $db->run('DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?', [$roleId, $pid]);
            }
            $db->run('UPDATE roles SET updated_at = UTC_TIMESTAMP() WHERE id = ?', [$roleId]);
            $slugs = fn (array $ids) => $ids ? $db->run('SELECT slug FROM permissions WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->fetchAll(\PDO::FETCH_COLUMN) : [];
            return [$slugs($add), $slugs($del)];
        });
    }
}
