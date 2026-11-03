<?php
declare(strict_types=1);

namespace MediFlow\Pharmacy;

use MediFlow\Core\Database;

/**
 * "Usable" stock = batches that are available (not quarantined/recalled) and not past expiry.
 * Expiry is compared with the hospital's local date, which callers pass in as $today.
 */
final class PharmacyRepository
{
    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function db(): Database
    {
        return $this->db;
    }

    /** Medicines with usable / expiring / blocked quantities. */
    public function medicines(string $q, string $filter, string $today, string $soon): array
    {
        $where = [];
        $params = [$today, $today, $soon, $today];
        if ($q !== '') {
            $where[] = '(m.code = ? OR m.generic_name LIKE ? OR m.brand_name LIKE ?)';
            array_push($params, strtoupper($q), '%' . $q . '%', '%' . $q . '%');
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $rows = $this->db->all(
            "SELECT m.*,
                COALESCE(SUM(CASE WHEN b.status = 'available' AND b.expiry_date >= ? THEN b.quantity_on_hand END), 0) AS usable,
                COALESCE(SUM(CASE WHEN b.status = 'available' AND b.expiry_date >= ? AND b.expiry_date <= ? THEN b.quantity_on_hand END), 0) AS expiring_soon,
                COALESCE(SUM(CASE WHEN b.quantity_on_hand > 0 AND (b.status <> 'available' OR b.expiry_date < ?) THEN b.quantity_on_hand END), 0) AS blocked
             FROM medicines m LEFT JOIN stock_batches b ON b.medicine_id = m.id
             $w GROUP BY m.id ORDER BY m.generic_name, m.strength",
            $params
        );
        return array_values(array_filter($rows, static fn ($m) => match ($filter) {
            'low'      => $m['is_active'] && (int) $m['usable'] <= (int) $m['reorder_level'],
            'expiring' => (int) $m['expiring_soon'] > 0,
            'blocked'  => (int) $m['blocked'] > 0,
            default    => true,
        }));
    }

    public function medicine(int $id): ?array
    {
        return $this->db->one('SELECT * FROM medicines WHERE id = ?', [$id]);
    }

    public function activeMedicines(): array
    {
        return $this->db->all('SELECT * FROM medicines WHERE is_active = 1 ORDER BY generic_name, strength');
    }

    public function batches(int $medicineId): array
    {
        return $this->db->all(
            'SELECT b.*, s.name AS supplier_name, r.ref AS receipt_ref FROM stock_batches b
             LEFT JOIN stock_receipts r ON r.id = b.receipt_id LEFT JOIN suppliers s ON s.id = r.supplier_id
             WHERE b.medicine_id = ? ORDER BY b.quantity_on_hand = 0, b.expiry_date, b.id',
            [$medicineId]
        );
    }

    public function batch(int $id, bool $lock = false): ?array
    {
        return $this->db->one('SELECT * FROM stock_batches WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    }

    /** First-expiry-first-out usable batches, locked for the dispensing transaction. */
    public function fefo(int $medicineId, string $today): array
    {
        return $this->db->all(
            "SELECT * FROM stock_batches WHERE medicine_id = ? AND status = 'available' AND expiry_date >= ? AND quantity_on_hand > 0
             ORDER BY expiry_date, id FOR UPDATE",
            [$medicineId, $today]
        );
    }

    public function usable(int $medicineId, string $today): int
    {
        return (int) $this->db->value("SELECT COALESCE(SUM(quantity_on_hand), 0) FROM stock_batches WHERE medicine_id = ? AND status = 'available' AND expiry_date >= ?", [$medicineId, $today]);
    }

    public function movements(int $medicineId, int $limit = 100): array
    {
        return $this->db->all(
            "SELECT mv.*, b.batch_no, CONCAT(u.first_name, ' ', u.last_name) AS user_name FROM stock_movements mv
             JOIN stock_batches b ON b.id = mv.batch_id JOIN users u ON u.id = mv.user_id
             WHERE mv.medicine_id = ? ORDER BY mv.id DESC LIMIT " . (int) $limit,
            [$medicineId]
        );
    }

    public function movement(int $medicineId, int $batchId, string $type, int $qty, ?string $ref, ?string $reason, int $userId): void
    {
        $this->db->insert('stock_movements', [
            'medicine_id' => $medicineId, 'batch_id' => $batchId, 'type' => $type, 'quantity' => $qty,
            'reference' => $ref, 'reason' => $reason, 'user_id' => $userId, 'created_at' => now_utc(),
        ]);
    }

    public function suppliers(bool $activeOnly = false): array
    {
        return $this->db->all('SELECT * FROM suppliers' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY name');
    }

    public function supplier(int $id): ?array
    {
        return $this->db->one('SELECT * FROM suppliers WHERE id = ?', [$id]);
    }

    public function receipts(int $limit = 50): array
    {
        return $this->db->all(
            "SELECT r.*, s.name AS supplier_name, CONCAT(u.first_name, ' ', u.last_name) AS received_by_name,
                    (SELECT COUNT(*) FROM stock_batches b WHERE b.receipt_id = r.id) AS batch_count
             FROM stock_receipts r LEFT JOIN suppliers s ON s.id = r.supplier_id JOIN users u ON u.id = r.received_by
             ORDER BY r.id DESC LIMIT " . (int) $limit
        );
    }

    /** Prescriptions waiting at the pharmacy, oldest first. */
    public function queue(): array
    {
        return $this->db->all(
            "SELECT r.*, p.patient_no, p.first_name AS patient_first, p.last_name AS patient_last, u.last_name AS prescriber_last,
                    (SELECT COUNT(*) FROM prescription_items i WHERE i.prescription_id = r.id) AS item_count
             FROM prescriptions r JOIN patients p ON p.id = r.patient_id JOIN users u ON u.id = r.prescriber_id
             WHERE r.status IN ('active','partially_dispensed') ORDER BY r.created_at LIMIT 200"
        );
    }

    /** Quantity already dispensed per prescription item. */
    public function dispensedPerItem(int $prescriptionId): array
    {
        return $this->db->run(
            'SELECT di.prescription_item_id, SUM(di.quantity) FROM dispensation_items di JOIN dispensations d ON d.id = di.dispensation_id
             WHERE d.prescription_id = ? GROUP BY di.prescription_item_id',
            [$prescriptionId]
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public function dispensations(int $prescriptionId): array
    {
        $rows = $this->db->all(
            "SELECT d.*, CONCAT(u.first_name, ' ', u.last_name) AS dispensed_by_name FROM dispensations d JOIN users u ON u.id = d.dispensed_by
             WHERE d.prescription_id = ? ORDER BY d.id",
            [$prescriptionId]
        );
        foreach ($rows as &$d) {
            $d['items'] = $this->db->all(
                'SELECT di.*, m.generic_name, m.strength, m.unit, b.batch_no, b.expiry_date FROM dispensation_items di
                 JOIN medicines m ON m.id = di.medicine_id JOIN stock_batches b ON b.id = di.batch_id WHERE di.dispensation_id = ?',
                [(int) $d['id']]
            );
        }
        return $rows;
    }

    public function counts(string $today, string $soon): array
    {
        $low = count($this->medicines('', 'low', $today, $soon));
        return [
            'queue'    => (int) $this->db->value("SELECT COUNT(*) FROM prescriptions WHERE status IN ('active','partially_dispensed')"),
            'low'      => $low,
            'expiring' => (int) $this->db->value("SELECT COUNT(*) FROM stock_batches WHERE status = 'available' AND quantity_on_hand > 0 AND expiry_date BETWEEN ? AND ?", [$today, $soon]),
            'expired'  => (int) $this->db->value("SELECT COUNT(*) FROM stock_batches WHERE quantity_on_hand > 0 AND expiry_date < ?", [$today]),
        ];
    }
}
