<?php
/**
 * Restore or inspect an encrypted MediFlow backup (.mfbak). Command line only.
 *
 *   php bin/restore.php inspect  <file.mfbak>                 decrypt, verify and show the manifest (changes nothing)
 *   php bin/restore.php extract  <file.mfbak> <empty-folder>   decrypt and unpack to a folder (changes nothing live)
 *   php bin/restore.php restore  <file.mfbak> [--with-uploads]   REPLACE the live database (and optionally uploads)
 *
 * The passphrase is read from the MEDIFLOW_BACKUP_PASSPHRASE environment variable or typed at the prompt.
 * config/env.php is never overwritten: a copy from the backup is written next to it as env.php.from-backup.
 * See docs/BACKUP_RESTORE.md for the full procedure (including restoring onto a new server).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use MediFlow\Backup\BackupCipher;
use MediFlow\Backup\BackupManager;
use MediFlow\Core\Config;
use MediFlow\Services\AuditLogger;
use MediFlow\Updates\BackupService;

function fail(string $m): never
{
    fwrite(STDERR, "Error: $m\n");
    exit(1);
}

function ask(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    if (DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec') && @shell_exec('stty -echo 2>/dev/null') !== null) {
        $v = (string) fgets(STDIN);
        @shell_exec('stty echo 2>/dev/null');
        fwrite(STDOUT, "\n");
    } else {
        $v = (string) fgets(STDIN);
    }
    return rtrim($v, "\r\n");
}

function rrmdir(string $d): void
{
    if (!is_dir($d)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($d);
}

[$cmd, $file] = [$argv[1] ?? '', $argv[2] ?? ''];
if (!in_array($cmd, ['inspect', 'extract', 'restore'], true) || $file === '') {
    fwrite(STDOUT, "Usage:\n  php bin/restore.php inspect <file.mfbak>\n  php bin/restore.php extract <file.mfbak> <empty-folder>\n  php bin/restore.php restore <file.mfbak> [--with-uploads]\n");
    exit(1);
}
if (!is_file($file)) {
    fail("File not found: $file");
}

$pass = getenv('MEDIFLOW_BACKUP_PASSPHRASE');
$pass = $pass !== false && $pass !== '' ? $pass : ask('Backup passphrase: ');
try {
    $key = BackupManager::keyFromPassphrase($file, $pass);
} catch (\Throwable $e) {
    fail($e->getMessage());
}

$work = BackupService::dir() . '/restore-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
mkdir($work, 0750, true);
register_shutdown_function(static fn () => rrmdir($work)); // runs on exit() too, unlike "finally"
$tar = $work . '/archive.tar.gz';
try {
    fwrite(STDOUT, "Decrypting and verifying every block...\n");
    BackupCipher::decryptFile($file, $tar, $key);
    $extractTo = $cmd === 'extract' ? rtrim((string) ($argv[3] ?? ''), '/\\') : $work . '/files';
    if ($cmd === 'extract') {
        if ($extractTo === '' || (is_dir($extractTo) && (new FilesystemIterator($extractTo))->valid())) {
            fail('Give an empty (or new) folder to extract into.');
        }
    }
    $report = BackupManager::inspectArchive($tar, $cmd === 'inspect' ? null : $extractTo);
    $m = $report['manifest'];
    fwrite(STDOUT, sprintf("OK. Backup of \"%s\" made %s with MediFlow %s (installation %s)\n  %d tables, %s rows, %d files\n",
        $m['hospital'], $m['created_at_utc'], $m['mediflow_version'], $m['installation_id'], $m['db_tables'], number_format((int) $m['db_rows']), count($m['files']) - 1));

    if ($cmd === 'inspect') {
        exit(0);
    }
    if ($cmd === 'extract') {
        fwrite(STDOUT, "Extracted to $extractTo (database.sql.gz can also be imported with the mysql client).\n");
        exit(0);
    }

    // ----- restore -----
    if (!Config::isInstalled()) {
        fail('This copy of MediFlow is not installed. Install it first (any hospital name/admin), then restore over it.');
    }
    if ($m['installation_id'] !== Config::get('app.installation_id')) {
        fwrite(STDOUT, "WARNING: this backup comes from a different installation ID ({$m['installation_id']}).\n");
    }
    if (version_compare((string) $m['mediflow_version'], (string) Config::get('app.version'), '>')) {
        fail("The backup was made with a newer MediFlow ({$m['mediflow_version']}). Update this copy first.");
    }
    $withUploads = in_array('--with-uploads', $argv, true);
    fwrite(STDOUT, "\nThis will REPLACE the entire live database" . ($withUploads ? ' and uploaded documents' : '') . " of this MediFlow installation.\n");
    fwrite(STDOUT, "A safety backup of the current database is taken first.\n");
    if (ask('Type RESTORE to continue: ') !== 'RESTORE') {
        fail('Cancelled.');
    }
    $safety = BackupService::dumpDatabase('pre-restore');
    fwrite(STDOUT, "Safety copy of current database: {$safety['path']}\n(unencrypted - delete it once you are satisfied with the restore)\n");
    BackupService::restoreDatabase($extractTo . '/database.sql.gz');
    // The dump was taken while this backup's own history row said "running": complete it from the file itself.
    if (preg_match('/-(\d+)\.mfbak$/', basename($file), $mm)) {
        \MediFlow\Core\Database::instance()->run("UPDATE backups SET status = 'ok', file = ?, size = ?, sha256 = ?, finished_at = started_at WHERE id = ? AND status = 'running'",
            [basename($file), filesize($file), hash_file('sha256', $file), (int) $mm[1]]);
    }
    \MediFlow\Core\Database::instance()->run("UPDATE backups SET status = 'failed', error = 'Interrupted before completion.' WHERE status = 'running'");
    fwrite(STDOUT, "Database restored.\n");
    if ($withUploads && is_dir($extractTo . '/uploads')) {
        $dest = Config::storagePath('uploads');
        $n = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractTo . '/uploads', FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen(str_replace('\\', '/', $extractTo . '/uploads')) + 1);
            $target = $dest . '/' . $rel;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0750, true);
            }
            copy($f->getPathname(), $target);
            $n++;
        }
        fwrite(STDOUT, "$n uploaded files restored.\n");
    }
    if (is_file($extractTo . '/config/env.php')) {
        copy($extractTo . '/config/env.php', MF_ROOT . '/config/env.php.from-backup');
        @chmod(MF_ROOT . '/config/env.php.from-backup', 0600);
        fwrite(STDOUT, "The backup's config was saved as config/env.php.from-backup (not applied). On a NEW server, copy its app.key and\n"
            . "installation_id into config/env.php so encrypted settings, the audit chain and the licence keep working. Then delete that file.\n");
    }
    AuditLogger::log('backup.restored', null, 'backup', ['file' => basename($file), 'uploads' => $withUploads, 'backup_created' => $m['created_at_utc']]);
    fwrite(STDOUT, "Restore complete. Sign in and check recent records. Run the database update page if the backup was from an older version.\n");
} catch (\Throwable $e) {
    fail($e->getMessage());
}
