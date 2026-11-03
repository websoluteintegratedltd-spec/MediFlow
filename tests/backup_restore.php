<?php
declare(strict_types=1);

/**
 * Backup and restoration: set passphrase → back up → restore test (with passphrase) → change data → CLI restore →
 * data is back to the backup point and the application works. DESTRUCTIVE: test installations only.
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

use MediFlow\Core\Database;

$db = Database::instance();
$pass = 'Test Backup Phrase 2026 Q';
$h = new Http($o['base']);
T::section('Back up through the Backups page');
T::ok($h->login($o['admin'] ?? '', $o['password'] ?? ''), 'administrator signs in');
if (!setting('backup.key_enc')) {
    $h->submit('/system/backups', '/system/backups/passphrase', ['passphrase' => $pass, 'passphrase_confirmation' => $pass, 'understood' => '1']);
    T::ok(str_contains($h->flash(), 'passphrase saved'), 'backup passphrase set', $h->flash());
}
$h->submit('/system/backups', '/system/backups/run');
$b = $db->one("SELECT * FROM backups ORDER BY id DESC LIMIT 1");
T::ok(($b['status'] ?? '') === 'ok', 'encrypted backup created', $h->flash());
$file = $o['root'] . '/storage/backups/' . $b['file'];
T::ok(is_file($file) && !str_contains((string) file_get_contents($file, false, null, 0, 1 << 20), 'CREATE TABLE'), 'backup file is encrypted (no readable SQL)');
$h->submit('/system/backups', '/system/backups/' . (int) $b['id'] . '/verify', ['passphrase' => $pass]);
T::ok(str_contains($h->flash(), 'Restore test passed'), 'restore test with the passphrase passes', $h->flash());

T::section('Restore from the command line');
$before = (int) $db->value('SELECT COUNT(*) FROM patients');
$db->insert('patients', ['uuid' => '00000000-0000-4000-8000-00000000beef', 'patient_no' => 'AFTER-BACKUP', 'first_name' => 'After', 'last_name' => 'Backup', 'sex' => 'unknown', 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
T::ok((int) $db->value('SELECT COUNT(*) FROM patients') === $before + 1, 'a record is added after the backup');
$php = PHP_BINARY;
$proc = proc_open([$php, $o['root'] . '/bin/restore.php', 'restore', $file, '--with-uploads'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $o['root'], ['MEDIFLOW_BACKUP_PASSPHRASE' => $pass] + getenv());
fwrite($pipes[0], "RESTORE\n");
fclose($pipes[0]);
$out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
$code = proc_close($proc);
T::ok($code === 0 && str_contains($out, 'Restore complete'), 'bin/restore.php completes', trim(substr($out, -300)));
$db2 = new PDO('mysql:host=' . MediFlow\Core\Config::get('db.host') . ';port=' . MediFlow\Core\Config::get('db.port') . ';dbname=' . MediFlow\Core\Config::get('db.name'), (string) MediFlow\Core\Config::get('db.user'), (string) MediFlow\Core\Config::get('db.pass'));
T::ok((int) $db2->query('SELECT COUNT(*) FROM patients')->fetchColumn() === $before, 'database is back to the backup point');
T::ok($db2->query("SELECT status FROM backups WHERE id = " . (int) $b['id'])->fetchColumn() === 'ok', 'restored backup history is consistent');
$h = new Http($o['base']);
T::ok($h->login($o['admin'] ?? '', $o['password'] ?? ''), 'sign-in works after restore');
$h->get('/patients');
T::ok($h->status === 200, 'records accessible after restore');
foreach (glob($o['root'] . '/storage/backups/db-pre-restore-*') ?: [] as $f) {
    unlink($f); // the unencrypted safety copy — the docs tell operators to delete it once satisfied
}
@unlink($o['root'] . '/config/env.php.from-backup');
T::finish();
