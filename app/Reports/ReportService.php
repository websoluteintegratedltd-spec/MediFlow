<?php
declare(strict_types=1);

namespace MediFlow\Reports;

use DateTimeImmutable;
use MediFlow\Core\Database;

/**
 * Report catalogue. Each report declares the permissions a user must ALSO hold (on top of reports.view),
 * so e.g. a records officer can run registration statistics but never sees revenue, and nobody can export
 * data they could not open in the module itself. Reports are aggregates — no clinical free text.
 */
final class ReportService
{
    public const REPORTS = [
        'revenue'        => ['Revenue by day', 'Money collected per day and payment method.', ['billing.view']],
        'payments'       => ['Payments received', 'Every successful or reversed payment in the period.', ['billing.view']],
        'outstanding'    => ['Outstanding invoices', 'Issued invoices with a balance due (current, not period-based).', ['billing.view']],
        'registrations'  => ['Patient registrations', 'New patients registered per day.', ['patients.view']],
        'appointments'   => ['Appointments by doctor', 'Appointment outcomes per doctor.', ['appointments.view']],
        'consultations'  => ['Consultations by clinician', 'Consultations started, signed and amended per clinician.', ['clinical.view']],
        'lab'            => ['Laboratory workload', 'Tests requested and verified, with average turnaround.', ['lab.view']],
        'dispensing'     => ['Medicines dispensed', 'Quantity and value dispensed per medicine.', ['pharmacy.view']],
        'inventory'      => ['Inventory valuation', 'Current usable stock and value at cost (current, not period-based).', ['pharmacy.view']],
        'staff_activity' => ['Staff activity', 'Audit-log events per staff member.', ['audit.view']],
    ];

    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    /** @return array{columns: string[], rows: array<int, array<int, string|int>>, money: int[], totals: ?array} */
    public function run(string $key, string $from, string $to): array
    {
        $fromUtc = local_to_utc("$from 00:00");
        $toUtc = local_to_utc((new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00');
        return match ($key) {
            'revenue'        => $this->revenue($fromUtc, $toUtc, $from, $to),
            'payments'       => $this->payments($fromUtc, $toUtc),
            'outstanding'    => $this->outstanding(),
            'registrations'  => $this->perDay('SELECT created_at FROM patients WHERE created_at >= ? AND created_at < ?', $fromUtc, $toUtc, $from, $to, 'New patients'),
            'appointments'   => $this->appointments($fromUtc, $toUtc),
            'consultations'  => $this->consultations($fromUtc, $toUtc),
            'lab'            => $this->lab($fromUtc, $toUtc),
            'dispensing'     => $this->dispensing($fromUtc, $toUtc),
            'inventory'      => $this->inventory(),
            'staff_activity' => $this->staffActivity($fromUtc, $toUtc),
        };
    }

    private function revenue(string $fromUtc, string $toUtc, string $from, string $to): array
    {
        $methods = array_keys(\MediFlow\Billing\BillingService::METHODS); // one source of truth for the columns
        $days = $this->days($from, $to);
        $grid = array_fill_keys($days, array_fill_keys($methods, 0));
        foreach ($this->db->all("SELECT received_at, method, amount_minor FROM payments WHERE status = 'successful' AND received_at >= ? AND received_at < ?", [$fromUtc, $toUtc]) as $p) {
            $d = utc_to_local($p['received_at'])->format('Y-m-d');
            if (isset($grid[$d])) {
                $grid[$d][$p['method']] += (int) $p['amount_minor'];
            }
        }
        $rows = [];
        $tot = array_fill_keys($methods, 0);
        foreach ($grid as $d => $m) {
            $rows[] = [$d, ...array_values($m), array_sum($m)];
            foreach ($m as $k => $v) {
                $tot[$k] += $v;
            }
        }
        return ['columns' => ['Date', ...array_values(\MediFlow\Billing\BillingService::METHODS), 'Total'], 'rows' => $rows, 'money' => range(1, count($methods) + 1),
            'totals' => ['Total', ...array_values($tot), array_sum($tot)]];
    }

    private function payments(string $fromUtc, string $toUtc): array
    {
        $rows = [];
        $sum = 0;
        foreach ($this->db->all(
            "SELECT pm.receipt_no, pm.received_at, i.invoice_no, p.patient_no, pm.method, pm.reference, pm.amount_minor, pm.status, CONCAT(u.first_name, ' ', u.last_name) AS staff
             FROM payments pm JOIN invoices i ON i.id = pm.invoice_id JOIN patients p ON p.id = pm.patient_id LEFT JOIN users u ON u.id = pm.received_by
             WHERE pm.received_at >= ? AND pm.received_at < ? ORDER BY pm.received_at",
            [$fromUtc, $toUtc]
        ) as $r) {
            $rows[] = [$r['receipt_no'], utc_to_local($r['received_at'])->format('Y-m-d H:i'), $r['invoice_no'], $r['patient_no'], $r['method'], (string) $r['reference'], (int) $r['amount_minor'], $r['status'], $r['staff'] ?? 'Paystack'];
            $sum += $r['status'] === 'successful' ? (int) $r['amount_minor'] : 0;
        }
        return ['columns' => ['Receipt', 'Date', 'Invoice', 'Patient no.', 'Method', 'Reference', 'Amount', 'Status', 'Received by'], 'rows' => $rows, 'money' => [6],
            'totals' => ['Successful total', '', '', '', '', '', $sum, '', '']];
    }

    private function outstanding(): array
    {
        $rows = [];
        $sum = 0;
        foreach ($this->db->all(
            "SELECT i.invoice_no, i.issued_at, p.patient_no, CONCAT(p.first_name, ' ', p.last_name) AS name, p.phone, i.total_minor, i.paid_minor
             FROM invoices i JOIN patients p ON p.id = i.patient_id WHERE i.status IN ('issued','partially_paid') ORDER BY i.issued_at"
        ) as $r) {
            $bal = (int) $r['total_minor'] - (int) $r['paid_minor'];
            $age = $r['issued_at'] ? (new DateTimeImmutable($r['issued_at']))->diff(new DateTimeImmutable('now', new \DateTimeZone('UTC')))->days : 0;
            $rows[] = [$r['invoice_no'], $r['issued_at'] ? utc_to_local($r['issued_at'])->format('Y-m-d') : '', $age, $r['patient_no'], $r['name'], (string) $r['phone'], (int) $r['total_minor'], (int) $r['paid_minor'], $bal];
            $sum += $bal;
        }
        return ['columns' => ['Invoice', 'Issued', 'Days outstanding', 'Patient no.', 'Patient', 'Phone', 'Total', 'Paid', 'Balance'], 'rows' => $rows, 'money' => [6, 7, 8],
            'totals' => ['Total due', '', '', '', '', '', '', '', $sum]];
    }

    private function appointments(string $fromUtc, string $toUtc): array
    {
        $statuses = ['scheduled', 'checked_in', 'in_progress', 'completed', 'no_show', 'cancelled'];
        $data = [];
        foreach ($this->db->all(
            "SELECT CONCAT('Dr ', u.first_name, ' ', u.last_name) AS doctor, a.status, COUNT(*) AS n FROM appointments a JOIN users u ON u.id = a.doctor_id
             WHERE a.starts_at >= ? AND a.starts_at < ? GROUP BY doctor, a.status",
            [$fromUtc, $toUtc]
        ) as $r) {
            $data[$r['doctor']] ??= array_fill_keys($statuses, 0);
            $data[$r['doctor']][$r['status']] = (int) $r['n'];
        }
        $rows = [];
        foreach ($data as $doc => $s) {
            $total = array_sum($s);
            $attended = $s['completed'] + $s['checked_in'] + $s['in_progress'];
            $rows[] = [$doc, $total, ...array_values($s), $total - $s['cancelled'] > 0 ? round(100 * $s['no_show'] / ($total - $s['cancelled']), 1) . '%' : '—'];
        }
        return ['columns' => ['Doctor', 'Total', 'Scheduled', 'Checked in', 'With doctor', 'Completed', 'Did not attend', 'Cancelled', 'DNA rate'], 'rows' => $rows, 'money' => [], 'totals' => null];
    }

    private function consultations(string $fromUtc, string $toUtc): array
    {
        $rows = array_map(static fn ($r) => [$r['doctor'], (int) $r['started'], (int) $r['signed'], (int) $r['drafts'], (int) $r['amended']], $this->db->all(
            "SELECT CONCAT(u.first_name, ' ', u.last_name) AS doctor, COUNT(*) AS started, SUM(c.status = 'completed') AS signed,
                    SUM(c.status = 'draft') AS drafts, SUM(c.amendment_count > 0) AS amended
             FROM consultations c JOIN users u ON u.id = c.doctor_id WHERE c.started_at >= ? AND c.started_at < ? GROUP BY doctor ORDER BY started DESC",
            [$fromUtc, $toUtc]
        ));
        return ['columns' => ['Clinician', 'Started', 'Signed', 'Unsigned drafts', 'Amended'], 'rows' => $rows, 'money' => [], 'totals' => null];
    }

    private function lab(string $fromUtc, string $toUtc): array
    {
        $rows = array_map(static fn ($r) => [$r['test_name'], (int) $r['requested'], (int) $r['verified'], (int) $r['cancelled'], (int) $r['abnormal'], $r['avg_hours'] !== null ? round((float) $r['avg_hours'], 1) : '—'], $this->db->all(
            "SELECT r.test_name, COUNT(*) AS requested, SUM(r.status = 'verified') AS verified, SUM(r.status = 'cancelled') AS cancelled,
                    SUM(r.flag IN ('low','high','critical_low','critical_high','abnormal')) AS abnormal,
                    AVG(CASE WHEN r.verified_at IS NOT NULL AND o.collected_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, o.collected_at, r.verified_at) / 60 END) AS avg_hours
             FROM lab_results r JOIN lab_orders o ON o.id = r.lab_order_id WHERE o.created_at >= ? AND o.created_at < ? GROUP BY r.test_name ORDER BY requested DESC",
            [$fromUtc, $toUtc]
        ));
        return ['columns' => ['Test', 'Requested', 'Verified', 'Cancelled', 'Outside range', 'Avg. hours collection→verified'], 'rows' => $rows, 'money' => [], 'totals' => null];
    }

    private function dispensing(string $fromUtc, string $toUtc): array
    {
        $sum = 0;
        $rows = [];
        foreach ($this->db->all(
            "SELECT m.code, CONCAT(m.generic_name, ' ', COALESCE(m.strength, '')) AS name, m.unit, SUM(di.quantity) AS qty, SUM(di.quantity * di.unit_price_minor) AS value
             FROM dispensation_items di JOIN dispensations d ON d.id = di.dispensation_id JOIN medicines m ON m.id = di.medicine_id
             WHERE d.created_at >= ? AND d.created_at < ? GROUP BY m.id, m.code, name, m.unit ORDER BY qty DESC",
            [$fromUtc, $toUtc]
        ) as $r) {
            $rows[] = [$r['code'], trim($r['name']), (int) $r['qty'], $r['unit'], (int) $r['value']];
            $sum += (int) $r['value'];
        }
        return ['columns' => ['Code', 'Medicine', 'Quantity', 'Unit', 'Value at selling price'], 'rows' => $rows, 'money' => [4], 'totals' => ['Total', '', '', '', $sum]];
    }

    private function inventory(): array
    {
        $today = local_now()->format('Y-m-d');
        $sum = 0;
        $rows = [];
        foreach ($this->db->all(
            "SELECT m.code, CONCAT(m.generic_name, ' ', COALESCE(m.strength, '')) AS name, m.unit, m.reorder_level,
                    COALESCE(SUM(b.quantity_on_hand), 0) AS qty, COALESCE(SUM(b.quantity_on_hand * b.unit_cost_minor), 0) AS value, MIN(b.expiry_date) AS next_expiry
             FROM medicines m LEFT JOIN stock_batches b ON b.medicine_id = m.id AND b.status = 'available' AND b.expiry_date >= ? AND b.quantity_on_hand > 0
             WHERE m.is_active = 1 GROUP BY m.id, m.code, name, m.unit, m.reorder_level ORDER BY name",
            [$today]
        ) as $r) {
            $rows[] = [$r['code'], trim($r['name']), (int) $r['qty'], $r['unit'], (int) $r['reorder_level'], (int) $r['qty'] <= (int) $r['reorder_level'] ? 'Yes' : '', (string) $r['next_expiry'], (int) $r['value']];
            $sum += (int) $r['value'];
        }
        return ['columns' => ['Code', 'Medicine', 'Usable qty', 'Unit', 'Re-order level', 'Re-order now', 'Next expiry', 'Value at cost'], 'rows' => $rows, 'money' => [7], 'totals' => ['Total', '', '', '', '', '', '', $sum]];
    }

    private function staffActivity(string $fromUtc, string $toUtc): array
    {
        $rows = array_map(static fn ($r) => [$r['name'] ?? 'System / unknown', $r['email'] ?? '', (int) $r['events'], (int) $r['logins'], (int) $r['failed'], (int) $r['records_opened']], $this->db->all(
            "SELECT CONCAT(u.first_name, ' ', u.last_name) AS name, u.email, COUNT(*) AS events, SUM(a.action = 'auth.login') AS logins,
                    SUM(a.action = 'auth.login_failed') AS failed, SUM(a.action IN ('patient.viewed','clinical.chart_viewed')) AS records_opened
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE a.created_at >= ? AND a.created_at < ? GROUP BY a.user_id, name, u.email ORDER BY events DESC",
            [$fromUtc, $toUtc]
        ));
        return ['columns' => ['Staff member', 'Email', 'Events', 'Sign-ins', 'Failed sign-ins', 'Patient records opened'], 'rows' => $rows, 'money' => [], 'totals' => null];
    }

    private function perDay(string $sql, string $fromUtc, string $toUtc, string $from, string $to, string $label): array
    {
        $grid = array_fill_keys($this->days($from, $to), 0);
        foreach ($this->db->run($sql, [$fromUtc, $toUtc])->fetchAll(\PDO::FETCH_COLUMN) as $utc) {
            $d = utc_to_local($utc)->format('Y-m-d');
            if (isset($grid[$d])) {
                $grid[$d]++;
            }
        }
        $rows = array_map(static fn ($d, $n) => [$d, $n], array_keys($grid), $grid);
        return ['columns' => ['Date', $label], 'rows' => $rows, 'money' => [], 'totals' => ['Total', array_sum($grid)]];
    }

    private function days(string $from, string $to): array
    {
        $out = [];
        for ($d = new DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
            $out[] = $d->format('Y-m-d');
        }
        return $out;
    }
}
