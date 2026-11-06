<?php
declare(strict_types=1);

namespace MediFlow\Billing;

use MediFlow\Core\Database;

final class BillingRepository
{
    private const INVOICE_SELECT = "SELECT i.*, (i.total_minor - i.paid_minor) AS balance_minor,
            p.patient_no, p.first_name AS patient_first, p.last_name AS patient_last, p.phone AS patient_phone, p.email AS patient_email,
            p.sex AS patient_sex, p.date_of_birth AS patient_dob, p.status AS patient_status
        FROM invoices i JOIN patients p ON p.id = i.patient_id";

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function db(): Database
    {
        return $this->db;
    }

    public function invoice(int $id, bool $lock = false): ?array
    {
        return $this->db->one(self::INVOICE_SELECT . ' WHERE i.id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    }

    public function openDraftFor(int $patientId, bool $lock = true): ?array
    {
        return $this->db->one("SELECT * FROM invoices WHERE patient_id = ? AND status = 'draft' ORDER BY id DESC LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), [$patientId]);
    }

    public function items(int $invoiceId): array
    {
        return $this->db->all("SELECT ii.*, CONCAT(u.first_name, ' ', u.last_name) AS added_by_name FROM invoice_items ii LEFT JOIN users u ON u.id = ii.added_by WHERE ii.invoice_id = ? ORDER BY ii.id", [$invoiceId]);
    }

    public function item(int $invoiceId, int $itemId): ?array
    {
        return $this->db->one('SELECT * FROM invoice_items WHERE id = ? AND invoice_id = ?', [$itemId, $invoiceId]);
    }

    public function itemByOrigin(string $origin): ?array
    {
        return $this->db->one('SELECT ii.*, i.status AS invoice_status FROM invoice_items ii JOIN invoices i ON i.id = ii.invoice_id WHERE ii.origin = ?', [$origin]);
    }

    public function discounts(int $invoiceId): array
    {
        return $this->db->all(
            "SELECT d.*, CONCAT(r.first_name, ' ', r.last_name) AS requested_by_name, CONCAT(x.first_name, ' ', x.last_name) AS decided_by_name
             FROM invoice_discounts d JOIN users r ON r.id = d.requested_by LEFT JOIN users x ON x.id = d.decided_by
             WHERE d.invoice_id = ? ORDER BY d.id",
            [$invoiceId]
        );
    }

    public function discount(int $invoiceId, int $id): ?array
    {
        return $this->db->one('SELECT * FROM invoice_discounts WHERE id = ? AND invoice_id = ?', [$id, $invoiceId]);
    }

    public function payments(int $invoiceId): array
    {
        return $this->db->all(
            "SELECT pm.*, CONCAT(u.first_name, ' ', u.last_name) AS received_by_name, CONCAT(r.first_name, ' ', r.last_name) AS reversed_by_name
             FROM payments pm LEFT JOIN users u ON u.id = pm.received_by LEFT JOIN users r ON r.id = pm.reversed_by
             WHERE pm.invoice_id = ? ORDER BY pm.id",
            [$invoiceId]
        );
    }

    public function payment(int $id): ?array
    {
        return $this->db->one(
            "SELECT pm.*, i.invoice_no, i.total_minor, i.paid_minor, p.patient_no, p.first_name AS patient_first, p.last_name AS patient_last,
                    CONCAT(u.first_name, ' ', u.last_name) AS received_by_name
             FROM payments pm JOIN invoices i ON i.id = pm.invoice_id JOIN patients p ON p.id = pm.patient_id LEFT JOIN users u ON u.id = pm.received_by
             WHERE pm.id = ?",
            [$id]
        );
    }

    /** @return array{rows: array, total: int} */
    public function search(array $f, int $page, int $perPage = 30): array
    {
        $where = [];
        $params = [];
        if ($f['status'] === 'outstanding') {
            $where[] = "i.status IN ('issued','partially_paid')";
        } elseif ($f['status'] !== '') {
            $where[] = 'i.status = ?';
            $params[] = $f['status'];
        }
        if ($f['q'] !== '') {
            $where[] = "(i.invoice_no = ? OR p.patient_no = ? OR CONCAT(p.first_name, ' ', p.last_name) LIKE ?)";
            array_push($params, strtoupper($f['q']), strtoupper($f['q']), '%' . $f['q'] . '%');
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $total = (int) $this->db->value("SELECT COUNT(*) FROM invoices i JOIN patients p ON p.id = i.patient_id $w", $params);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $this->db->all(self::INVOICE_SELECT . " $w ORDER BY i.id DESC LIMIT $perPage OFFSET $offset", $params);
        return ['rows' => $rows, 'total' => $total];
    }

    public function forPatient(int $patientId): array
    {
        return $this->db->all(self::INVOICE_SELECT . ' WHERE i.patient_id = ? ORDER BY i.id DESC LIMIT 50', [$patientId]);
    }

    public function insertInvoice(array $row): int
    {
        return $this->db->insert('invoices', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
    }

    public function updateInvoice(int $id, array $row): void
    {
        $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
        $this->db->run("UPDATE invoices SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), $id]);
    }

    /** Recompute stored totals and status from lines, approved discounts and successful payments. */
    /** Money still expected from insurers on open claims for this invoice. */
    public function pendingClaims(int $invoiceId): int
    {
        return (int) $this->db->value("SELECT COALESCE(SUM(amount_minor - paid_minor), 0) FROM claims WHERE invoice_id = ? AND status IN ('submitted','approved','partially_paid')", [$invoiceId]);
    }

    public function recalc(int $invoiceId): array
    {
        $inv = $this->db->one('SELECT status FROM invoices WHERE id = ?', [$invoiceId]);
        $subtotal = (int) $this->db->value('SELECT COALESCE(SUM(line_total_minor), 0) FROM invoice_items WHERE invoice_id = ?', [$invoiceId]);
        $discount = (int) $this->db->value("SELECT COALESCE(SUM(amount_minor), 0) FROM invoice_discounts WHERE invoice_id = ? AND status = 'approved'", [$invoiceId]);
        $discount = min($discount, $subtotal);
        $total = $subtotal - $discount;
        $paid = (int) $this->db->value("SELECT COALESCE(SUM(amount_minor), 0) FROM payments WHERE invoice_id = ? AND status = 'successful'", [$invoiceId]);
        $status = $inv['status'];
        if (!in_array($status, ['draft', 'cancelled'], true)) {
            $status = $paid <= 0 ? ($total === 0 ? 'paid' : 'issued') : ($paid >= $total ? 'paid' : 'partially_paid');
        }
        $this->updateInvoice($invoiceId, ['subtotal_minor' => $subtotal, 'discount_minor' => $discount, 'total_minor' => $total, 'paid_minor' => $paid, 'status' => $status]);
        return ['subtotal' => $subtotal, 'discount' => $discount, 'total' => $total, 'paid' => $paid, 'status' => $status];
    }

    public function services(bool $activeOnly = false): array
    {
        return $this->db->all('SELECT * FROM billable_services' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY category, name');
    }

    public function service(int $id): ?array
    {
        return $this->db->one('SELECT * FROM billable_services WHERE id = ?', [$id]);
    }

    public function counts(): array
    {
        return [
            'outstanding_count' => (int) $this->db->value("SELECT COUNT(*) FROM invoices WHERE status IN ('issued','partially_paid')"),
            'outstanding_minor' => (int) $this->db->value("SELECT COALESCE(SUM(total_minor - paid_minor), 0) FROM invoices WHERE status IN ('issued','partially_paid')"),
            'pending_discounts' => (int) $this->db->value("SELECT COUNT(*) FROM invoice_discounts WHERE status = 'pending'"),
        ];
    }

    /** Successful payments between UTC instants, summed per payment method. */
    public function collectedByMethod(string $fromUtc, string $toUtc): array
    {
        return $this->db->run(
            "SELECT method, COALESCE(SUM(amount_minor), 0) FROM payments WHERE status = 'successful' AND received_at >= ? AND received_at < ? GROUP BY method",
            [$fromUtc, $toUtc]
        )->fetchAll(\PDO::FETCH_KEY_PAIR);
    }
}
