<?php
declare(strict_types=1);

namespace MediFlow\Backup;

use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Crypto;
use MediFlow\Services\SettingsService;
use MediFlow\Updates\BackupService;
use MediFlow\Updates\Tar;
use RuntimeException;

/**
 * Encrypted full backups: database + uploaded documents + config/env.php, in one .mfbak file.
 *
 * Key handling: the hospital chooses a backup passphrase. MediFlow stores only the PBKDF2-derived key,
 * itself encrypted with this installation's app key, so scheduled backups can run unattended. A copied
 * backup file is useless without the passphrase; restoring onto a new server needs the passphrase.
 * Neither MediFlow nor Web Solute can recover a lost passphrase.
 */
final class BackupManager
{
    public const MIN_PASSPHRASE = 12;

    public static function configured(): bool
    {
        return (bool) setting('backup.key_enc');
    }

    public static function setPassphrase(string $passphrase, ?int $userId): void
    {
        $salt = random_bytes(16);
        $iter = BackupCipher::DEFAULT_ITERATIONS;
        $key = BackupCipher::deriveMasterKey($passphrase, $salt, $iter);
        SettingsService::setMany([
            'backup.kdf_salt' => base64_encode($salt), 'backup.kdf_iterations' => (string) $iter,
            'backup.key_enc' => Crypto::encrypt($key), 'backup.passphrase_set_at' => now_utc(),
        ], $userId);
        AuditLogger::log('backup.passphrase_set', null, 'settings');
    }

    /** Run a backup now. Returns the backups row id (status ok or failed — failures are recorded, not hidden). */
    public static function run(string $kind, ?int $userId): int
    {
        if (!self::configured()) {
            throw new RuntimeException('Set a backup passphrase first.');
        }
        $db = Database::instance();
        $dir = BackupService::dir();
        $lock = fopen($dir . '/.backup.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another backup is already running.');
        }
        // A run that died (server restart, PHP timeout) never reached "finally"; we hold the lock, so nothing else is running.
        $db->run("UPDATE backups SET status = 'failed', error = 'Interrupted before completion.', finished_at = UTC_TIMESTAMP() WHERE status = 'running'");
        $id = $db->insert('backups', ['kind' => $kind, 'status' => 'running', 'created_by' => $userId, 'started_at' => now_utc()]);
        $tmp = [];
        try {
            @set_time_limit(0);
            $dump = BackupService::dumpDatabase('full');
            $tmp[] = $dump['path'];
            $files = ['database.sql.gz' => $dump['path']];
            $envFile = MF_ROOT . '/config/env.php';
            if (is_file($envFile)) {
                $files['config/env.php'] = $envFile;
            }
            $uploads = Config::storagePath('uploads');
            if (is_dir($uploads)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uploads, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if ($f->isFile() && !$f->isLink() && $f->getFilename() !== '.htaccess') {
                        $rel = 'uploads/' . ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($uploads))), '/');
                        $files[$rel] = $f->getPathname();
                    }
                }
            }
            $manifest = [
                'format' => 'mediflow.backup', 'format_version' => 1, 'created_at_utc' => gmdate('c'),
                'mediflow_version' => Config::get('app.version'), 'installation_id' => Config::get('app.installation_id'),
                'hospital' => hospital_name(), 'db_tables' => $dump['tables'], 'db_rows' => $dump['rows'],
                'files' => array_map(static fn ($abs) => ['sha256' => hash_file('sha256', $abs), 'size' => filesize($abs)], $files),
            ];
            $manifestPath = $dir . '/tmp-manifest-' . $id . '.json';
            file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $tmp[] = $manifestPath;
            $tarPath = $dir . '/tmp-' . $id . '.tar.gz';
            $tmp[] = $tarPath;
            Tar::create(['manifest.json' => $manifestPath] + $files, $tarPath);

            $name = 'mediflow-backup-' . gmdate('Ymd-His') . '-' . $id . '.mfbak';
            $size = BackupCipher::encryptFile($tarPath, $dir . '/' . $name, self::masterKey(), base64_decode((string) setting('backup.kdf_salt')), (int) setting('backup.kdf_iterations'));
            @chmod($dir . '/' . $name, 0640);
            $db->run("UPDATE backups SET status = 'ok', file = ?, size = ?, sha256 = ?, db_tables = ?, db_rows = ?, files = ?, finished_at = UTC_TIMESTAMP() WHERE id = ?",
                [$name, $size, hash_file('sha256', $dir . '/' . $name), $dump['tables'], $dump['rows'], count($files) - 1, $id]);
            AuditLogger::log('backup.created', $id, 'backup', ['kind' => $kind, 'size' => $size]);
            self::prune();
        } catch (\Throwable $e) {
            $db->run("UPDATE backups SET status = 'failed', error = ?, finished_at = UTC_TIMESTAMP() WHERE id = ?", [mb_substr($e->getMessage(), 0, 250), $id]);
            AuditLogger::log('backup.failed', $id, 'backup', ['error' => mb_substr($e->getMessage(), 0, 120)]);
            error_log('[MediFlow backup] ' . $e->getMessage());
        } finally {
            foreach ($tmp as $t) {
                @unlink($t);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $id;
    }

    /** A scheduled backup is due when the last successful one is older than backup.frequency_hours (0 = off). */
    public static function due(): bool
    {
        $hours = (int) setting('backup.frequency_hours', '24');
        if ($hours <= 0 || !self::configured()) {
            return false;
        }
        $last = Database::instance()->value("SELECT MAX(started_at) FROM backups WHERE status = 'ok'");
        return !$last || strtotime($last . ' UTC') < time() - $hours * 3600 + 300; // 5-minute tolerance for cron jitter
    }

    /**
     * Restore test: decrypt every block, unpack the archive, check every file against the manifest and that the
     * SQL dump is complete. With a passphrase it also proves the hospital's passphrase opens the file.
     */
    public static function verify(int $id, ?string $passphrase, ?int $userId): array
    {
        $db = Database::instance();
        $b = $db->one('SELECT * FROM backups WHERE id = ?', [$id]);
        $path = $b && $b['file'] ? self::path($b['file']) : null;
        if (!$path || !is_file($path)) {
            throw new RuntimeException('Backup file not found.');
        }
        $tarPath = BackupService::dir() . '/tmp-verify-' . $id . '-' . bin2hex(random_bytes(4)) . '.tar.gz';
        try {
            if (!hash_equals((string) $b['sha256'], hash_file('sha256', $path))) {
                throw new RuntimeException('File checksum does not match the value recorded when it was made.');
            }
            $key = $passphrase !== null ? self::keyFromPassphrase($path, $passphrase) : self::masterKey();
            BackupCipher::decryptFile($path, $tarPath, $key);
            $report = self::inspectArchive($tarPath);
            $note = ($passphrase !== null ? 'Passphrase OK. ' : '') . sprintf('%d tables, %d files verified.', $report['db_tables'], count($report['manifest']['files']) - 1);
            $db->run('UPDATE backups SET verified_at = UTC_TIMESTAMP(), verify_ok = 1, verify_note = ? WHERE id = ?', [$note, $id]);
            AuditLogger::log('backup.verified', $id, 'backup', ['ok' => true, 'passphrase' => $passphrase !== null]);
            return ['ok' => true, 'note' => $note];
        } catch (\Throwable $e) {
            $db->run('UPDATE backups SET verified_at = UTC_TIMESTAMP(), verify_ok = 0, verify_note = ? WHERE id = ?', [mb_substr($e->getMessage(), 0, 250), $id]);
            AuditLogger::log('backup.verified', $id, 'backup', ['ok' => false, 'passphrase' => $passphrase !== null]);
            return ['ok' => false, 'note' => $e->getMessage()];
        } finally {
            @unlink($tarPath);
        }
    }

    /** Unpack a decrypted archive in memory-safe steps and validate it. Used by verify() and bin/restore.php. */
    public static function inspectArchive(string $tarPath, ?string $extractTo = null): array
    {
        $manifest = null;
        $seen = [];
        $sqlTables = 0;
        $sqlComplete = false;
        foreach (Tar::read($tarPath) as $rel => $data) {
            if ($rel === 'manifest.json') {
                $manifest = json_decode($data, true);
                continue;
            }
            if (!is_array($manifest) || !isset($manifest['files'][$rel])) {
                throw new RuntimeException("Unexpected file in backup: $rel");
            }
            if (!hash_equals($manifest['files'][$rel]['sha256'], hash('sha256', $data))) {
                throw new RuntimeException("Checksum mismatch for $rel");
            }
            if ($rel === 'database.sql.gz') {
                $sql = gzdecode($data);
                if ($sql === false) {
                    throw new RuntimeException('The database dump does not decompress.');
                }
                $sqlTables = preg_match_all('/^CREATE TABLE/m', $sql);
                $sqlComplete = str_contains($sql, "\n-- end of backup");
                unset($sql);
            }
            if ($extractTo !== null) {
                if (str_contains($rel, '..') || str_starts_with($rel, '/')) {
                    throw new RuntimeException("Unsafe path in backup: $rel");
                }
                $target = $extractTo . '/' . $rel;
                if (!is_dir(dirname($target))) {
                    mkdir(dirname($target), 0750, true);
                }
                file_put_contents($target, $data);
            }
            $seen[$rel] = true;
        }
        if (!is_array($manifest)) {
            throw new RuntimeException('The backup has no manifest.');
        }
        $missing = array_diff(array_keys($manifest['files']), array_keys($seen));
        if ($missing) {
            throw new RuntimeException('Files missing from backup: ' . implode(', ', array_slice($missing, 0, 5)));
        }
        if (!$sqlComplete || $sqlTables !== (int) $manifest['db_tables']) {
            throw new RuntimeException("The database dump is incomplete ($sqlTables of {$manifest['db_tables']} tables).");
        }
        return ['manifest' => $manifest, 'db_tables' => $sqlTables];
    }

    public static function keyFromPassphrase(string $path, string $passphrase): string
    {
        $h = BackupCipher::readHeader($path);
        return BackupCipher::deriveMasterKey($passphrase, $h['salt'], $h['iterations']);
    }

    /** Keep the newest backup.keep successful backups; older files are deleted (their history rows stay). */
    public static function prune(): int
    {
        $keep = max(1, (int) setting('backup.keep', '14'));
        $db = Database::instance();
        $old = $db->all("SELECT id, file FROM backups WHERE status = 'ok' AND file IS NOT NULL ORDER BY started_at DESC, id DESC LIMIT 1000 OFFSET $keep");
        foreach ($old as $b) {
            @unlink(self::path($b['file']));
            $db->run("UPDATE backups SET file = NULL, verify_note = CONCAT(COALESCE(verify_note, ''), ' [file removed by retention]') WHERE id = ?", [$b['id']]);
        }
        return count($old);
    }

    public static function path(string $file): string
    {
        return BackupService::dir() . '/' . basename($file);
    }

    private static function masterKey(): string
    {
        $key = Crypto::decrypt((string) setting('backup.key_enc'));
        if ($key === null || strlen($key) !== 32) {
            throw new RuntimeException('The stored backup key cannot be read (was the app key changed?). Set the backup passphrase again.');
        }
        return $key;
    }
}
