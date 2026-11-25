<?php
declare(strict_types=1);

/**
 * Run the acceptance suites in order against a FRESH TEST installation.
 *
 *   php tests/run_all.php --base=URL --root=PATH --admin=EMAIL --password=PW [--with-performance] [--with-backup]
 *
 * The journey creates records, the matrix and Paystack tests use them, the backup test restores the database
 * (destructive), and the performance test adds ~20,000 synthetic patients (slow), so the last two are opt-in.
 * The update/rollback test needs signed packages and is run separately (see tests/README.md).
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
$args = array_slice($argv, 1);
$pass = array_values(array_filter($args, static fn ($a) => !str_starts_with($a, '--with-')));
$suites = ['migration_resume', 'e2e_journey', 'accounts', 'inpatient_insurance', 'records', 'permission_matrix', 'security_sweep', 'paystack_verification', 'crawl'];
if (in_array('--with-backup', $args, true)) {
    $suites[] = 'backup_restore';
}
if (in_array('--with-performance', $args, true)) {
    $suites[] = 'performance';
}
$root = '';
foreach ($pass as $a) {
    if (str_starts_with($a, '--root=')) {
        $root = rtrim(substr($a, 7), '/\\');
    }
}
$logSizes = [];
foreach (glob($root . '/storage/logs/*.log') ?: [] as $f) {
    $logSizes[$f] = filesize($f);
}
$summary = [];
$failed = false;
foreach ($suites as $s) {
    echo "\n######## $s\n";
    $cmd = array_merge([PHP_BINARY, __DIR__ . "/$s.php"], $pass);
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    $code = proc_close($p);
    echo $out;
    preg_match('/(\d+) passed, (\d+) failed/', $out, $m);
    $summary[] = sprintf('%-24s %s', $s, $m ? "{$m[1]} passed, {$m[2]} failed" : "did not finish (exit $code)");
    $failed = $failed || $code !== 0;
}
// Any PHP warning/error the application logged during the run is a failure, even if every assertion passed.
$newLog = '';
foreach (glob($root . '/storage/logs/*.log') ?: [] as $f) {
    $newLog .= (string) file_get_contents($f, false, null, $logSizes[$f] ?? 0);
}
preg_match_all('/PHP (Warning|Notice|Deprecated|Fatal error)|Exception/', $newLog, $hits);
$summary[] = sprintf('%-24s %s', 'application error log', $hits[0] ? count($hits[0]) . ' new warning/error line(s) — see storage/logs' : 'clean');
$failed = $failed || (bool) $hits[0];
echo "\n======== Summary\n" . implode("\n", $summary) . "\n";
exit($failed ? 1 : 0);
