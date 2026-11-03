<?php
declare(strict_types=1);

namespace MediFlow\Clinical;

use MediFlow\Core\Database;

final class LabRepository
{
    private const ORDER_SELECT = "SELECT o.*, p.patient_no, p.first_name AS patient_first, p.last_name AS patient_last, p.sex AS patient_sex,
            p.date_of_birth AS patient_dob, u.first_name AS requester_first, u.last_name AS requester_last, c.ref AS consultation_ref,
            (SELECT COUNT(*) FROM lab_results r WHERE r.lab_order_id = o.id AND r.status <> 'cancelled') AS test_count,
            (SELECT COUNT(*) FROM lab_results r WHERE r.lab_order_id = o.id AND r.status = 'verified') AS verified_count,
            (SELECT COUNT(*) FROM lab_results r WHERE r.lab_order_id = o.id AND r.status = 'entered') AS awaiting_count,
            (SELECT GROUP_CONCAT(r.test_name ORDER BY r.id SEPARATOR ', ') FROM lab_results r WHERE r.lab_order_id = o.id AND r.status <> 'cancelled') AS test_names
        FROM lab_orders o
        JOIN patients p ON p.id = o.patient_id
        JOIN users u ON u.id = o.requested_by
        LEFT JOIN consultations c ON c.id = o.consultation_id";

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    // ---- catalogue ----

    public function tests(bool $activeOnly = false): array
    {
        return $this->db->all('SELECT * FROM lab_tests' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY category, name');
    }

    public function testsGrouped(): array
    {
        $out = [];
        foreach ($this->tests(true) as $t) {
            $out[$t['category']][] = $t;
        }
        return $out;
    }

    public function test(int $id): ?array
    {
        return $this->db->one('SELECT * FROM lab_tests WHERE id = ?', [$id]);
    }

    public function codeExists(string $code, ?int $except = null): bool
    {
        return (bool) $this->db->value('SELECT 1 FROM lab_tests WHERE code = ? AND id <> ?', [$code, $except ?? 0]);
    }

    public function saveTest(?int $id, array $row): int
    {
        if ($id) {
            $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
            $this->db->run("UPDATE lab_tests SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), $id]);
            return $id;
        }
        return $this->db->insert('lab_tests', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
    }

    // ---- orders ----

    public function order(int $id): ?array
    {
        return $this->db->one(self::ORDER_SELECT . ' WHERE o.id = ?', [$id]);
    }

    public function results(int $orderId): array
    {
        return $this->db->all(
            "SELECT r.*, t.result_type, t.choices, t.critical_low, t.critical_high, t.specimen,
                    CONCAT(e.first_name, ' ', e.last_name) AS entered_by_name, CONCAT(v.first_name, ' ', v.last_name) AS verified_by_name
             FROM lab_results r JOIN lab_tests t ON t.id = r.lab_test_id
             LEFT JOIN users e ON e.id = r.entered_by LEFT JOIN users v ON v.id = r.verified_by
             WHERE r.lab_order_id = ? ORDER BY r.id",
            [$orderId]
        );
    }

    public function result(int $orderId, int $resultId): ?array
    {
        return $this->db->one('SELECT r.*, t.result_type, t.choices, t.critical_low, t.critical_high FROM lab_results r JOIN lab_tests t ON t.id = r.lab_test_id WHERE r.id = ? AND r.lab_order_id = ?', [$resultId, $orderId]);
    }

    /** @return array{rows: array, total: int} */
    public function worklist(array $f, int $page, int $perPage = 30): array
    {
        $where = [];
        $params = [];
        if ($f['status'] === 'open') {
            $where[] = "o.status IN ('requested','collected','in_progress')";
        } elseif ($f['status'] === 'awaiting_verification') {
            $where[] = "EXISTS (SELECT 1 FROM lab_results r WHERE r.lab_order_id = o.id AND r.status = 'entered')";
        } elseif ($f['status'] !== '') {
            $where[] = 'o.status = ?';
            $params[] = $f['status'];
        }
        if ($f['priority'] !== '') {
            $where[] = 'o.priority = ?';
            $params[] = $f['priority'];
        }
        if ($f['q'] !== '') {
            $where[] = "(o.ref = ? OR p.patient_no = ? OR CONCAT(p.first_name, ' ', p.last_name) LIKE ?)";
            array_push($params, strtoupper($f['q']), strtoupper($f['q']), '%' . $f['q'] . '%');
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $total = (int) $this->db->value("SELECT COUNT(*) FROM lab_orders o JOIN patients p ON p.id = o.patient_id $w", $params);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $this->db->all(
            self::ORDER_SELECT . " $w ORDER BY o.status IN ('completed','cancelled'), FIELD(o.priority, 'stat','urgent','routine'), o.created_at LIMIT $perPage OFFSET $offset",
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    public function forPatient(int $patientId, ?int $consultationId = null): array
    {
        $sql = self::ORDER_SELECT . ' WHERE o.patient_id = ?';
        $params = [$patientId];
        if ($consultationId !== null) {
            $sql .= ' AND o.consultation_id = ?';
            $params[] = $consultationId;
        }
        return $this->db->all($sql . ' ORDER BY o.created_at DESC LIMIT 50', $params);
    }

    public function insertOrder(array $row): int
    {
        return $this->db->insert('lab_orders', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
    }

    public function insertResult(array $row): int
    {
        return $this->db->insert('lab_results', $row);
    }

    public function updateOrder(int $id, array $row): void
    {
        $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
        $this->db->run("UPDATE lab_orders SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), $id]);
    }

    public function updateResult(int $id, array $row): void
    {
        $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
        $this->db->run("UPDATE lab_results SET $sets WHERE id = ?", [...array_values($row), $id]);
    }

    public function counts(): array
    {
        return [
            'pending'  => (int) $this->db->value("SELECT COUNT(*) FROM lab_orders WHERE status IN ('requested','collected','in_progress')"),
            'awaiting' => (int) $this->db->value("SELECT COUNT(*) FROM lab_results WHERE status = 'entered'"),
            'urgent'   => (int) $this->db->value("SELECT COUNT(*) FROM lab_orders WHERE status IN ('requested','collected','in_progress') AND priority IN ('urgent','stat')"),
        ];
    }
}
