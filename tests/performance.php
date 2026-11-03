<?php
declare(strict_types=1);

/**
 * Performance check with a realistic data volume. Seeds a TEST installation (never a live one) with synthetic,
 * clearly-fake records, then times the busiest pages as a signed-in administrator.
 *
 *   php tests/performance.php --base=... --root=... --admin=... --password=... [--patients=20000]
 *
 * Seeded per patient (on average): 3 appointments, 1.5 consultations, 1 lab order, 2 invoices with 2 lines, 1.5 payments,
 * 10 audit entries. Audit rows are bulk-inserted without the hash chain, so audit verification is meaningless on this DB.
 */

require __DIR__ . '/lib.php';
$o = opts();
$o2 = getopt('', ['patients::']);
$n = max(100, (int) ($o2['patients'] ?? 20000));
boot($o['root']);

use MediFlow\Core\Database;

$db = Database::instance();
$pdo = $db->pdo();

if ((int) $db->value("SELECT COUNT(*) FROM patients WHERE patient_no LIKE 'PERF-%'") < $n) {
    T::section("Seeding $n synthetic patients (test data only)");
    $t0 = microtime(true);
    $doctor = (int) $db->value("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'doctor' LIMIT 1") ?: ensure_user('doctor', 'perf-doctor@perf.test', 'Perf-Test-2026x');
    $start = (int) $db->value("SELECT COALESCE(MAX(id), 0) FROM patients");
    $now = time();
    $bulk = static function (string $table, array $cols, array $rows) use ($pdo): void {
        if (!$rows) {
            return;
        }
        $ph = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
        $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . '`) VALUES ' . implode(',', array_fill(0, count($rows), $ph));
        $pdo->prepare($sql)->execute(array_merge(...$rows));
    };
    $first = ['Ada', 'Chidi', 'Ngozi', 'Emeka', 'Fatima', 'Musa', 'Bisi', 'Tunde', 'Kemi', 'Ibrahim', 'Zainab', 'Obinna'];
    $last = ['Okafor', 'Bello', 'Adeyemi', 'Eze', 'Musa', 'Okoro', 'Lawal', 'Nwosu', 'Abubakar', 'Ogunleye'];
    $pdo->beginTransaction();
    for ($b = 0; $b < $n; $b += 500) {
        $P = $A = $C = $L = $I = $AU = [];
        for ($k = $b; $k < min($n, $b + 500); $k++) {
            $id = $start + $k + 1;
            $created = gmdate('Y-m-d H:i:s', $now - random_int(0, 5 * 365 * 86400));
            $P[] = [sprintf('%08x-0000-4000-8000-%012x', $id, $id), sprintf('PERF-%07d', $k + 1), $first[$k % 12], $last[$k % 10], ['female', 'male'][$k % 2],
                gmdate('Y-m-d', $now - random_int(1, 80) * 365 * 86400), '080' . str_pad((string) ($k % 100000000), 8, '0', STR_PAD_LEFT), 'active', $created, $created];
            for ($j = 0; $j < 3; $j++) {
                $t = $now + random_int(-400, 30) * 86400;
                $A[] = [sprintf('PA-%d-%d', $id, $j), $id, $doctor, gmdate('Y-m-d H:i:s', $t), gmdate('Y-m-d H:i:s', $t + 900), 'consultation', $t < $now ? 'completed' : 'scheduled', $created, $created];
            }
            if ($k % 2 === 0) {
                $C[] = [sprintf('PC-%d', $id), $id, $doctor, 'completed', 'Synthetic complaint', $created, $created, $created];
            }
            $L[] = [sprintf('PL-%d', $id), $id, $doctor, 'completed', $created, $created];
            for ($j = 0; $j < 2; $j++) {
                $I[] = [sprintf('PI-%d-%d', $id, $j), $id, 'paid', 'NGN', 500000, 500000, 500000, $created, $created, $created];
            }
            for ($j = 0; $j < 10; $j++) {
                $AU[] = [null, 'patient.viewed', 'patient', $id, '127.0.0.1', str_repeat('0', 64), hash('sha256', "$id-$j"), $created];
            }
        }
        $bulk('patients', ['uuid', 'patient_no', 'first_name', 'last_name', 'sex', 'date_of_birth', 'phone', 'status', 'created_at', 'updated_at'], $P);
        $bulk('appointments', ['ref', 'patient_id', 'doctor_id', 'starts_at', 'ends_at', 'type', 'status', 'created_at', 'updated_at'], $A);
        $bulk('consultations', ['ref', 'patient_id', 'doctor_id', 'status', 'presenting_complaint', 'started_at', 'created_at', 'updated_at'], $C);
        $bulk('lab_orders', ['ref', 'patient_id', 'requested_by', 'status', 'created_at', 'updated_at'], $L);
        $bulk('invoices', ['invoice_no', 'patient_id', 'status', 'currency', 'subtotal_minor', 'total_minor', 'paid_minor', 'issued_at', 'created_at', 'updated_at'], $I);
        $bulk('audit_logs', ['user_id', 'action', 'entity_type', 'entity_id', 'ip', 'prev_hash', 'hash', 'created_at'], $AU);
    }
    $pdo->exec("INSERT INTO invoice_items (invoice_id, category, description, quantity, unit_price_minor, line_total_minor, created_at)
                SELECT id, 'consultation', 'Synthetic charge', 1, 250000, 250000, created_at FROM invoices WHERE invoice_no LIKE 'PI-%'
                UNION ALL SELECT id, 'laboratory', 'Synthetic test', 1, 250000, 250000, created_at FROM invoices WHERE invoice_no LIKE 'PI-%'");
    $pdo->exec("INSERT INTO payments (receipt_no, invoice_id, patient_id, amount_minor, method, status, received_at, created_at)
                SELECT CONCAT('PR-', id), id, patient_id, 500000, 'cash', 'successful', created_at, created_at FROM invoices WHERE invoice_no LIKE 'PI-%'");
    $pdo->commit();
    printf("  seeded in %.1fs\n", microtime(true) - $t0);
}
foreach (['patients', 'appointments', 'consultations', 'lab_orders', 'invoices', 'invoice_items', 'payments', 'audit_logs'] as $t) {
    printf("  %-14s %9s rows\n", $t, number_format((int) $db->value("SELECT COUNT(*) FROM `$t`")));
}

T::section('Page timings (server + transfer, best of 3, signed-in administrator)');
$h = new Http($o['base']);
T::ok($h->login($o['admin'] ?? '', $o['password'] ?? ''), 'administrator signs in');
$pid = (int) $db->value("SELECT id FROM patients WHERE patient_no LIKE 'PERF-%' ORDER BY id DESC LIMIT 1");
$today = gmdate('Y-m-d');
$pages = [
    '/dashboard' => 1.0, '/patients' => 1.0, '/patients?q=Okafor' => 1.0, '/patients?q=PERF-0012345' => 1.0, "/patients/$pid" => 1.0,
    "/appointments?date=$today" => 1.0, '/billing' => 1.0, '/lab' => 1.0, '/reports' => 2.0,
    "/reports?from=" . gmdate('Y-m-d', time() - 365 * 86400) . "&to=$today" => 3.0, '/audit' => 1.5, '/privacy/retention' => 3.0,
];
$budgetMisses = 0;
foreach ($pages as $p => $budget) {
    $best = INF;
    for ($i = 0; $i < 3; $i++) {
        $t = microtime(true);
        $h->get($p);
        $best = min($best, microtime(true) - $t);
    }
    $ok = $h->status === 200 && $best <= $budget;
    T::ok($ok, sprintf('%-60s %6.0f ms (budget %4.0f ms)', $p, $best * 1000, $budget * 1000), $h->status !== 200 ? "HTTP {$h->status}" : 'over budget');
}
T::finish();
