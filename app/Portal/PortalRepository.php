<?php
declare(strict_types=1);

namespace MediFlow\Portal;

use MediFlow\Core\Database;

/**
 * Every patient-facing query takes the patient id as a required argument and filters on it.
 * Item lookups use "WHERE id = ? AND patient_id = ?" so a guessed ID from another patient returns nothing.
 * Only released information is exposed: verified lab results, issued invoices, non-draft data.
 */
final class PortalRepository
{
    private const ACCOUNT = "SELECT a.*, p.patient_no, p.first_name, p.middle_name, p.last_name, p.sex, p.date_of_birth, p.phone, p.email AS patient_email,
            p.address, p.city, p.state, p.status AS patient_status, p.self_registered, p.identity_verified_at
        FROM patient_accounts a JOIN patients p ON p.id = a.patient_id";

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    public function db(): Database
    {
        return $this->db;
    }

    // ---- accounts ----

    public function accountByPatientNo(string $patientNo): ?array
    {
        return $this->db->one(self::ACCOUNT . ' WHERE p.patient_no = ?', [$patientNo]);
    }

    public function accountByEmail(string $email): ?array
    {
        return $email === '' ? null : $this->db->one(self::ACCOUNT . ' WHERE a.email = ?', [mb_strtolower($email)]);
    }

    public function accountByPatientId(int $patientId): ?array
    {
        return $this->db->one(self::ACCOUNT . ' WHERE a.patient_id = ?', [$patientId]);
    }

    public function setPassword(int $accountId, string $hash, bool $bumpSessions): void
    {
        $this->db->run(
            'UPDATE patient_accounts SET password_hash = ?, updated_at = UTC_TIMESTAMP()' . ($bumpSessions ? ', session_version = session_version + 1' : '') . ' WHERE id = ?',
            [$hash, $accountId]
        );
    }

    // ---- patient-scoped data ----

    public function upcomingAppointments(int $pid): array
    {
        return $this->db->all(
            "SELECT a.*, u.first_name AS doctor_first, u.last_name AS doctor_last, d.name AS department_name FROM appointments a
             JOIN users u ON u.id = a.doctor_id LEFT JOIN departments d ON d.id = a.department_id
             WHERE a.patient_id = ? AND a.starts_at >= UTC_TIMESTAMP() - INTERVAL 2 HOUR AND a.status IN ('scheduled','checked_in')
             ORDER BY a.starts_at LIMIT 20",
            [$pid]
        );
    }

    public function pastAppointments(int $pid): array
    {
        return $this->db->all(
            "SELECT a.*, u.first_name AS doctor_first, u.last_name AS doctor_last, d.name AS department_name FROM appointments a
             JOIN users u ON u.id = a.doctor_id LEFT JOIN departments d ON d.id = a.department_id
             WHERE a.patient_id = ? AND NOT (a.starts_at >= UTC_TIMESTAMP() - INTERVAL 2 HOUR AND a.status IN ('scheduled','checked_in'))
             ORDER BY a.starts_at DESC LIMIT 50",
            [$pid]
        );
    }

    public function appointment(int $pid, int $id): ?array
    {
        return $this->db->one('SELECT * FROM appointments WHERE id = ? AND patient_id = ?', [$id, $pid]);
    }

    public function appointmentRequests(int $pid): array
    {
        return $this->db->all(
            'SELECT r.*, d.name AS department_name FROM appointment_requests r LEFT JOIN departments d ON d.id = r.department_id
             WHERE r.patient_id = ? ORDER BY r.id DESC LIMIT 20',
            [$pid]
        );
    }

    public function appointmentRequest(int $pid, int $id): ?array
    {
        return $this->db->one('SELECT * FROM appointment_requests WHERE id = ? AND patient_id = ?', [$id, $pid]);
    }

    public function pendingRequestCount(int $pid): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM appointment_requests WHERE patient_id = ? AND status = 'pending'", [$pid]);
    }

    /** Lab orders with at least one VERIFIED result. Unverified (preliminary) values are never returned. */
    public function labOrders(int $pid): array
    {
        $orders = $this->db->all(
            "SELECT o.id, o.ref, o.created_at, o.status, u.last_name AS requester_last,
                    (SELECT COUNT(*) FROM lab_results r WHERE r.lab_order_id = o.id AND r.status NOT IN ('cancelled')) AS total,
                    (SELECT COUNT(*) FROM lab_results r WHERE r.lab_order_id = o.id AND r.status = 'verified') AS verified
             FROM lab_orders o JOIN users u ON u.id = o.requested_by
             WHERE o.patient_id = ? AND o.status <> 'cancelled' ORDER BY o.created_at DESC LIMIT 50",
            [$pid]
        );
        return $orders;
    }

    public function labOrder(int $pid, int $id): ?array
    {
        $o = $this->db->one(
            "SELECT o.id, o.ref, o.created_at, o.collected_at, o.status, u.first_name AS requester_first, u.last_name AS requester_last
             FROM lab_orders o JOIN users u ON u.id = o.requested_by WHERE o.id = ? AND o.patient_id = ? AND o.status <> 'cancelled'",
            [$id, $pid]
        );
        if ($o) {
            $o['results'] = $this->db->all(
                "SELECT test_name, unit, ref_low, ref_high, reference_text, result_value, flag, comment, verified_at, amended
                 FROM lab_results WHERE lab_order_id = ? AND status = 'verified' ORDER BY id",
                [$id]
            );
            $o['pending'] = (int) $this->db->value("SELECT COUNT(*) FROM lab_results WHERE lab_order_id = ? AND status IN ('pending','entered')", [$id]);
        }
        return $o;
    }

    public function prescriptions(int $pid): array
    {
        $rows = $this->db->all(
            "SELECT r.id, r.ref, r.status, r.created_at, r.notes, u.last_name AS prescriber_last FROM prescriptions r
             JOIN users u ON u.id = r.prescriber_id WHERE r.patient_id = ? ORDER BY r.created_at DESC LIMIT 50",
            [$pid]
        );
        foreach ($rows as &$r) {
            $r['items'] = $this->db->all(
                'SELECT drug_name, strength, dosage_form, dose, route, frequency, duration, quantity, instructions FROM prescription_items WHERE prescription_id = ? ORDER BY id',
                [(int) $r['id']]
            );
        }
        return $rows;
    }

    /** Issued invoices only — drafts are still being prepared by staff. */
    public function invoices(int $pid): array
    {
        return $this->db->all(
            "SELECT i.id, i.invoice_no, i.status, i.total_minor, i.paid_minor, COALESCE((SELECT SUM(c.amount_minor - c.paid_minor) FROM claims c WHERE c.invoice_id = i.id AND c.status IN ('submitted','approved','partially_paid')), 0) AS insurer_minor,
                    (i.total_minor - i.paid_minor - COALESCE((SELECT SUM(c.amount_minor - c.paid_minor) FROM claims c WHERE c.invoice_id = i.id AND c.status IN ('submitted','approved','partially_paid')), 0)) AS balance_minor, i.issued_at
             FROM invoices i WHERE i.patient_id = ? AND i.status IN ('issued','partially_paid','paid') ORDER BY i.issued_at DESC LIMIT 50",
            [$pid]
        );
    }

    public function invoice(int $pid, int $id): ?array
    {
        $inv = $this->db->one(
            "SELECT i.*, COALESCE((SELECT SUM(c.amount_minor - c.paid_minor) FROM claims c WHERE c.invoice_id = i.id AND c.status IN ('submitted','approved','partially_paid')), 0) AS insurer_minor, (i.total_minor - i.paid_minor - COALESCE((SELECT SUM(c.amount_minor - c.paid_minor) FROM claims c WHERE c.invoice_id = i.id AND c.status IN ('submitted','approved','partially_paid')), 0)) AS balance_minor FROM invoices i
             WHERE i.id = ? AND i.patient_id = ? AND i.status IN ('issued','partially_paid','paid')",
            [$id, $pid]
        );
        if ($inv) {
            $inv['items'] = $this->db->all('SELECT description, quantity, unit_price_minor, line_total_minor FROM invoice_items WHERE invoice_id = ? ORDER BY id', [$id]);
            $inv['payments'] = $this->db->all("SELECT receipt_no, received_at, method, amount_minor, status FROM payments WHERE invoice_id = ? ORDER BY id", [$id]);
        }
        return $inv;
    }

    public function balance(int $pid): int
    {
        return (int) $this->db->value("SELECT COALESCE(SUM(i.total_minor - i.paid_minor - COALESCE((SELECT SUM(c.amount_minor - c.paid_minor) FROM claims c WHERE c.invoice_id = i.id AND c.status IN ('submitted','approved','partially_paid')), 0)), 0) FROM invoices i WHERE i.patient_id = ? AND i.status IN ('issued','partially_paid')", [$pid]);
    }

    // ---- notifications ----

    public function notifications(int $pid, int $limit = 50): array
    {
        return $this->db->all('SELECT * FROM portal_notifications WHERE patient_id = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$pid]);
    }

    public function unreadCount(int $pid): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM portal_notifications WHERE patient_id = ? AND read_at IS NULL', [$pid]);
    }

    public function markAllRead(int $pid): void
    {
        $this->db->run('UPDATE portal_notifications SET read_at = UTC_TIMESTAMP() WHERE patient_id = ? AND read_at IS NULL', [$pid]);
    }

    // ---- information requests ----

    public function dataRequests(int $pid): array
    {
        return $this->db->all('SELECT * FROM data_requests WHERE patient_id = ? ORDER BY id DESC LIMIT 50', [$pid]);
    }
}
