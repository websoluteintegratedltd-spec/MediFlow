<?php
declare(strict_types=1);

/**
 * Migrations must survive being interrupted. DDL auto-commits, so a migration that fails part-way leaves its first
 * statements applied; re-running it (installer retry, or an update after fixing the cause) must finish the job
 * instead of failing on "Duplicate column". Uses a scratch database next to the target's own (needs CREATE DATABASE).
 *
 *   php tests/migration_resume.php --base=... --root=...
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

use MediFlow\Core\Config;
use MediFlow\Core\Migrator;

$scratch = 'mf_migration_resume_' . bin2hex(random_bytes(3));
$dsn = 'mysql:host=' . Config::get('db.host') . ';port=' . Config::get('db.port', 3306) . ';charset=utf8mb4';
$root = new PDO($dsn, (string) Config::get('db.user'), (string) Config::get('db.pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec("CREATE DATABASE `$scratch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
register_shutdown_function(static fn () => $root->exec("DROP DATABASE IF EXISTS `$scratch`"));
$pdo = new PDO($dsn . ";dbname=$scratch", (string) Config::get('db.user'), (string) Config::get('db.pass'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$migrations = $o['root'] . '/database/migrations';

T::section('Every migration is interrupted, then re-run');
$files = glob($migrations . '/*.sql');
sort($files);
foreach ($files as $file) {
    $statements = Migrator::split((string) file_get_contents($file));
    // Apply the first half of the file directly, as if the run had died there…
    foreach (array_slice($statements, 0, intdiv(count($statements), 2)) as $st) {
        $pdo->exec($st);
    }
    // …then let the migrator run this file (and nothing after it) from the top.
    $dir = sys_get_temp_dir() . '/mf-resume-' . getmypid();
    @mkdir($dir);
    array_map('unlink', glob("$dir/*.sql") ?: []);
    foreach ($files as $f) {
        if (strcmp(basename($f), basename($file)) <= 0) {
            copy($f, "$dir/" . basename($f));
        }
    }
    try {
        $m = new Migrator($pdo, $dir);
        $done = $m->migrate();
        T::ok(in_array(substr(basename($file), 0, 4), $done, true), basename($file) . ' completes after an interruption (' . count($m->skipped) . ' statement(s) already applied)');
    } catch (Throwable $e) {
        T::ok(false, basename($file) . ' completes after an interruption', $e->getMessage());
    }
}
array_map('unlink', glob("$dir/*.sql") ?: []);
@rmdir($dir);

T::section('Resulting schema is complete');
$cols = static fn (string $t) => $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);
T::ok(in_array('open_bed', $cols('admissions'), true) && in_array('email', $cols('patient_accounts'), true), 'columns from the last migration exist');
$rule = $pdo->query("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = '$scratch' AND CONSTRAINT_NAME = 'fk_adm_bed'")->fetchColumn();
T::ok($rule === 'RESTRICT', 'bed foreign key is RESTRICT (MySQL 8 forbids SET NULL under a stored generated column)', (string) $rule);
T::ok((int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn() === count($files), 'every migration recorded exactly once');
T::finish();
