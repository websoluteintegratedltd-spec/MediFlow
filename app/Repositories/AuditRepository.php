<?php
declare(strict_types=1);

namespace MediFlow\Repositories;

use MediFlow\Core\Database;

final class AuditRepository
{
    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    /** @return array{rows: array, total: int} */
    public function search(array $filters, int $page, int $perPage = 50): array
    {
        $where = [];
        $params = [];
        if (!empty($filters['action'])) {
            $where[] = 'a.action LIKE ?';
            $params[] = $filters['action'] . '%';
        }
        if (!empty($filters['user'])) {
            $where[] = '(u.email LIKE ? OR CONCAT(u.first_name, " ", u.last_name) LIKE ?)';
            $params[] = '%' . $filters['user'] . '%';
            $params[] = '%' . $filters['user'] . '%';
        }
        if (!empty($filters['from'])) {
            $where[] = 'a.created_at >= ?';
            $params[] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where[] = 'a.created_at <= ?';
            $params[] = $filters['to'] . ' 23:59:59.999999';
        }
        $sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $from = "FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id $sqlWhere";

        $total = (int) $this->db->value("SELECT COUNT(*) $from", $params);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $this->db->all(
            "SELECT a.id, a.action, a.entity_type, a.entity_id, a.ip, a.meta, a.created_at,
                    u.first_name, u.last_name, u.email
             $from ORDER BY a.id DESC LIMIT $perPage OFFSET $offset",
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    public function actions(): array
    {
        return $this->db->run('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function countSince(string $action, string $interval = '1 DAY'): int
    {
        $allowed = ['1 DAY' => 'INTERVAL 1 DAY', '7 DAY' => 'INTERVAL 7 DAY'];
        return (int) $this->db->value(
            'SELECT COUNT(*) FROM audit_logs WHERE action = ? AND created_at >= UTC_TIMESTAMP() - ' . ($allowed[$interval] ?? 'INTERVAL 1 DAY'),
            [$action]
        );
    }

    public function recent(int $limit = 8): array
    {
        return $this->db->all(
            'SELECT a.action, a.created_at, a.entity_type, u.first_name, u.last_name
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT ' . (int) $limit
        );
    }
}
