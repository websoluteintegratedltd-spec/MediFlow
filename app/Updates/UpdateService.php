<?php
declare(strict_types=1);

namespace MediFlow\Updates;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Migrator;
use MediFlow\Licensing\LicenceService;
use MediFlow\Licensing\WebSoluteClient;
use MediFlow\Services\AuditLogger;
use RuntimeException;

/**
 * Safe update process:
 *   preflight → maintenance on → verified DB backup → verified code backup → install files → migrate
 *   → health checks → maintenance off.
 * Any failure after files start changing triggers an automatic rollback (code restored, files added by the
 * release removed, database restored). Backups are kept so an administrator can also roll back later.
 * config/env.php, storage/ and the root .htaccess are never touched.
 */
final class UpdateService
{
    private array $log = [];

    public static function maintenanceFile(): string
    {
        return Config::storagePath('maintenance.json');
    }

    public static function maintenance(): ?array
    {
        $f = self::maintenanceFile();
        return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: ['since' => '?']) : null;
    }

    public static function incomingDir(): string
    {
        $d = Config::storagePath('updates');
        if (!is_dir($d)) {
            mkdir($d, 0750, true);
        }
        return $d;
    }

    // ---------- obtaining a release ----------

    /** Ask Web Solute whether a newer release exists. Returns the verified manifest or null. */
    public function checkOnline(?WebSoluteClient $client = null): ?array
    {
        $client ??= new WebSoluteClient();
        try {
            $res = $client->post('/api/v1/updates/check');
            if (empty($res['available']) || empty($res['manifest'])) {
                LicenceService::logCheck('updates', 'up_to_date', 'No newer release.');
                return null;
            }
            $m = Package::verifyManifest((string) $res['manifest']);
            $m['_token'] = (string) $res['manifest'];
            LicenceService::logCheck('updates', 'available', 'Release ' . $m['version'] . ' available.');
            return $m;
        } catch (\Throwable $e) {
            LicenceService::logCheck('updates', 'failed', $e->getMessage());
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage());
        }
    }

    public function downloadOnline(array $manifest, ?WebSoluteClient $client = null): string
    {
        $client ??= new WebSoluteClient();
        $dest = self::incomingDir() . '/mediflow-' . $manifest['version'] . '.tar.gz';
        $client->download('/api/v1/updates/download?version=' . rawurlencode($manifest['version']), $dest, (int) $manifest['size'] + 1024);
        file_put_contents($dest . '.manifest', $manifest['_token']);
        return $dest;
    }

    /** Store a manually uploaded package + manifest after verifying them. */
    public function acceptUpload(array $packageFile, string $manifestToken): string
    {
        $m = Package::verifyManifest($manifestToken);
        if (($packageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($packageFile['tmp_name'])) {
            throw new RuntimeException('The package file did not upload. Check the server upload limit.');
        }
        $dest = self::incomingDir() . '/mediflow-' . $m['version'] . '.tar.gz';
        if (!move_uploaded_file($packageFile['tmp_name'], $dest)) {
            throw new RuntimeException('Could not store the uploaded package.');
        }
        file_put_contents($dest . '.manifest', trim($manifestToken));
        try {
            Package::open($m, $dest); // verify size, hash and contents now, not later
        } catch (\Throwable $e) {
            @unlink($dest);
            @unlink($dest . '.manifest');
            throw $e;
        }
        AuditLogger::log('system.update_uploaded', null, 'update', ['version' => $m['version']]);
        return $dest;
    }

    /** Packages waiting in storage/updates with a valid manifest. */
    public function staged(): array
    {
        $out = [];
        foreach (glob(self::incomingDir() . '/mediflow-*.tar.gz') ?: [] as $p) {
            try {
                $m = Package::verifyManifest((string) @file_get_contents($p . '.manifest'));
                $out[$m['version']] = ['path' => $p, 'manifest' => $m];
            } catch (\Throwable) {
            }
        }
        uksort($out, 'version_compare');
        return $out;
    }

    // ---------- preflight ----------

    /** @return array<int, array{0:string,1:bool,2:string}> [check, ok, detail] */
    public function preflight(array $manifest, string $path): array
    {
        $cur = Package::currentVersion();
        $checks = [];
        $add = static function (string $name, bool $ok, string $detail) use (&$checks) {
            $checks[] = [$name, $ok, $detail];
        };
        $status = LicenceService::status();
        $add('Licence allows updates', $status['updates_allowed'], $status['label'] . ($status['updates_allowed'] ? '' : ' — renew to receive updates'));
        $add('Newer version', version_compare($manifest['version'], $cur, '>'), "Installed $cur → package {$manifest['version']}");
        $add('Upgrade path', version_compare($cur, (string) $manifest['min_from_version'], '>='), 'Requires at least ' . $manifest['min_from_version']);
        $add('PHP version', version_compare(PHP_VERSION, (string) ($manifest['php_min'] ?? '8.2.0'), '>='), 'Server ' . PHP_VERSION . ', needs ' . ($manifest['php_min'] ?? '8.2.0'));
        try {
            $pkg = Package::open($manifest, $path);
            $add('Package integrity', true, count($pkg->entries) . ' files, SHA-256 verified, paths checked');
        } catch (\Throwable $e) {
            $add('Package integrity', false, $e->getMessage());
        }
        try {
            Database::instance()->value('SELECT 1');
            $add('Database reachable', true, 'OK');
        } catch (\Throwable $e) {
            $add('Database reachable', false, $e->getMessage());
        }
        $free = @disk_free_space(MF_ROOT);
        $need = 3 * (int) $manifest['size'] + 50 * 1024 * 1024;
        $add('Disk space', $free === false || $free > $need, $free === false ? 'Could not be measured' : round($free / 1048576) . ' MB free');
        $unwritable = [];
        foreach (['app', 'views', 'public', 'database/migrations', 'config', Config::storagePath('backups')] as $d) {
            $abs = str_starts_with($d, '/') || preg_match('#^[A-Za-z]:#', $d) ? $d : MF_ROOT . '/' . $d;
            if (!is_writable($abs)) {
                $unwritable[] = $d;
            }
        }
        $add('File permissions', !$unwritable, $unwritable ? 'Not writable: ' . implode(', ', $unwritable) : 'All release folders writable');
        $add('No update already running', self::maintenance() === null, self::maintenance() ? 'Maintenance mode is on' : 'OK');
        return $checks;
    }

    // ---------- apply ----------

    /** @return array{run_id:int, status:string, log:string[]} */
    public function apply(array $manifest, string $path, string $source): array
    {
        foreach ($this->preflight($manifest, $path) as [$name, $ok, $detail]) {
            if (!$ok) {
                throw new RuntimeException("Pre-update check failed — $name: $detail");
            }
        }
        // Load every class this request still needs BEFORE files are replaced, so the whole update runs on one
        // consistent (old) code version instead of mixing in classes autoloaded from the new release.
        foreach ([Migrator::class, BackupService::class, Package::class, Tar::class, AuditLogger::class, \MediFlow\Services\SettingsService::class,
            \MediFlow\Core\Response::class, \MediFlow\Core\Session::class, \MediFlow\Core\Csrf::class, \MediFlow\Core\View::class] as $c) {
            class_exists($c);
        }
        $db = Database::instance();
        $from = Package::currentVersion();
        $runId = $db->insert('update_runs', [
            'from_version' => $from, 'to_version' => $manifest['version'], 'source' => $source, 'status' => 'running',
            'package_sha256' => $manifest['sha256'], 'started_by' => Auth::id(), 'started_at' => now_utc(),
        ]);
        $this->note("Update $from → {$manifest['version']} started ($source).");
        $token = bin2hex(random_bytes(16));
        file_put_contents(self::maintenanceFile(), json_encode(['since' => now_utc(), 'run_id' => $runId, 'health_token' => $token]));
        $this->note('Maintenance mode on.');

        $dbBackup = $codeBackup = null;
        $created = [];
        $phase = 'backup';
        try {
            $dbb = BackupService::dumpDatabase('pre-update-' . $from);
            $dbBackup = $dbb['path'];
            $this->note("Database backup verified: {$dbb['tables']} tables, {$dbb['rows']} rows → " . basename($dbBackup));
            $cb = BackupService::archiveCode($from);
            $codeBackup = $cb['path'];
            $this->note("Code backup verified: {$cb['files']} files → " . basename($codeBackup));
            $db->run('UPDATE update_runs SET db_backup = ?, code_backup = ? WHERE id = ?', [basename($dbBackup), basename($codeBackup), $runId]);

            $phase = 'files';
            $pkg = Package::open($manifest, $path);
            $n = $pkg->installInto(MF_ROOT, $created);
            if (function_exists('opcache_reset')) {
                opcache_reset();
            }
            $this->note("Installed $n files (" . count($created) . ' new). config/env.php and storage/ untouched.');

            $phase = 'migrate';
            $done = (new Migrator($db->pdo()))->migrate();
            $this->note($done ? 'Database migrations applied: ' . implode(', ', $done) : 'No database migrations in this release.');

            $phase = 'health';
            $this->healthCheck($manifest['version'], $token);
        } catch (\Throwable $e) {
            $this->note('FAILED during ' . $phase . ': ' . $e->getMessage());
            return $this->rollbackAfterFailure($runId, $phase, $dbBackup, $codeBackup, $created, $from, $manifest['version'], $source, $manifest['sha256']);
        }

        @unlink(self::maintenanceFile());
        $this->note('Health checks passed. Maintenance mode off. Update complete.');
        $this->finish($runId, 'succeeded');
        AuditLogger::log('system.updated', $runId, 'update', ['from' => $from, 'to' => $manifest['version'], 'source' => $source]);
        @unlink($path);
        @unlink($path . '.manifest');
        return ['run_id' => $runId, 'status' => 'succeeded', 'log' => $this->log];
    }

    /** Manual roll back of a completed update to the code (and optionally database) captured before it. */
    public function rollback(int $runId, bool $restoreDatabase): array
    {
        $db = Database::instance();
        $run = $db->one('SELECT * FROM update_runs WHERE id = ?', [$runId]) ?? throw new RuntimeException('Update run not found.');
        if ($run['status'] !== 'succeeded') {
            throw new RuntimeException('Only a successful update can be rolled back.');
        }
        if ((int) $db->value("SELECT COUNT(*) FROM update_runs WHERE id > ? AND status = 'succeeded'", [$runId]) > 0) {
            throw new RuntimeException('A later update exists. Roll back the most recent update first.');
        }
        $code = BackupService::dir() . '/' . $run['code_backup'];
        $dump = BackupService::dir() . '/' . $run['db_backup'];
        if (!is_file($code) || ($restoreDatabase && !is_file($dump))) {
            throw new RuntimeException('The backup files for this update are no longer available.');
        }
        file_put_contents(self::maintenanceFile(), json_encode(['since' => now_utc(), 'run_id' => $runId, 'rollback' => true]));
        $this->log = array_filter(explode("\n", (string) $run['log']));
        $this->note('Manual rollback to ' . $run['from_version'] . ($restoreDatabase ? ' including database (changes since the update are lost)' : ' (code only)') . ' started by user #' . Auth::id() . '.');
        $current = BackupService::managedFiles(MF_ROOT);
        $backupFiles = array_flip(Package::archiveList($code));
        Package::restoreArchive($code, MF_ROOT);
        foreach (array_keys($current) as $rel) {
            if (!isset($backupFiles[$rel])) {
                @unlink(MF_ROOT . '/' . $rel); // added by the release being rolled back
            }
        }
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
        $log = $this->log;
        if ($restoreDatabase) {
            BackupService::restoreDatabase($dump);
            $this->ensureRunRow($run);
        }
        @unlink(self::maintenanceFile());
        $this->log = $log;
        $this->note('Rollback complete.');
        $this->finish($runId, 'rolled_back');
        AuditLogger::log('system.update_rolled_back', $runId, 'update', ['to' => $run['from_version'], 'database' => $restoreDatabase]);
        return ['run_id' => $runId, 'status' => 'rolled_back', 'log' => $this->log];
    }

    public function history(): array
    {
        return Database::instance()->all("SELECT r.*, CONCAT(u.first_name, ' ', u.last_name) AS started_by_name FROM update_runs r LEFT JOIN users u ON u.id = r.started_by ORDER BY r.id DESC LIMIT 20");
    }

    // ---------- internals ----------

    private function healthCheck(string $version, string $token): void
    {
        if (!preg_match("/'version'\s*=>\s*'([0-9.]+)'/", (string) file_get_contents(MF_ROOT . '/config/app.php'), $m) || $m[1] !== $version) {
            throw new RuntimeException('Version check failed after installing files.');
        }
        $pending = (new Migrator(Database::instance()->pdo()))->pending();
        if ($pending) {
            throw new RuntimeException('Migrations still pending: ' . implode(', ', array_keys($pending)));
        }
        foreach (['public/index.php', 'app/bootstrap.php', 'app/routes.php', 'app/Core/App.php'] as $f) {
            if (!is_file(MF_ROOT . '/' . $f)) {
                throw new RuntimeException("Core file missing: $f");
            }
        }
        // Live request through the web server: proves the new code boots and serves the sign-in page.
        $url = rtrim((string) Config::get('app.url', ''), '/') . '/login';
        if (function_exists('curl_init') && str_starts_with($url, 'http')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ['X-MediFlow-Health: ' . $token], CURLOPT_SSL_VERIFYPEER => false]);
            $body = (string) curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code === 0) {
                $this->note('Warning: the live sign-in check could not connect to ' . $url . ' (server loopback may be blocked). Other checks passed.');
            } elseif ($code !== 200 || !str_contains($body, 'name="password"')) {
                throw new RuntimeException("Live check of the sign-in page failed (HTTP $code).");
            } else {
                $this->note('Live check: sign-in page served by the new version (HTTP 200).');
            }
        }
    }

    private function rollbackAfterFailure(int $runId, string $phase, ?string $dbBackup, ?string $codeBackup, array $created, string $from, string $to, string $source, string $sha): array
    {
        $status = 'failed_rolled_back';
        try {
            if (in_array($phase, ['files', 'migrate', 'health'], true)) {
                Package::restoreArchive($codeBackup, MF_ROOT);
                foreach ($created as $rel) {
                    @unlink(MF_ROOT . '/' . $rel);
                }
                if (function_exists('opcache_reset')) {
                    opcache_reset();
                }
                $this->note('Code restored from backup; ' . count($created) . ' file(s) added by the failed release removed.');
            }
            if (in_array($phase, ['migrate', 'health'], true)) {
                BackupService::restoreDatabase($dbBackup);
                $this->note('Database restored from the pre-update backup.');
                $this->ensureRunRow([
                    'id' => $runId, 'from_version' => $from, 'to_version' => $to, 'source' => $source,
                    'package_sha256' => $sha, 'db_backup' => $dbBackup ? basename($dbBackup) : null, 'code_backup' => $codeBackup ? basename($codeBackup) : null,
                    'started_by' => Auth::id(), 'started_at' => now_utc(),
                ]);
            }
        } catch (\Throwable $e) {
            $status = 'failed_rollback_error';
            $this->note('ROLLBACK ERROR: ' . $e->getMessage() . ' — restore manually from ' . basename((string) $codeBackup) . ' and ' . basename((string) $dbBackup) . ' (see docs/UPDATES.md).');
        }
        // Never leave the hospital locked out: maintenance mode always ends, even if rollback had problems.
        @unlink(self::maintenanceFile());
        $this->note('Maintenance mode off.');
        $this->finish($runId, $status);
        AuditLogger::log('system.update_failed', $runId, 'update', ['from' => $from, 'to' => $to, 'phase' => $phase, 'status' => $status]);
        return ['run_id' => $runId, 'status' => $status, 'log' => $this->log];
    }

    /**
     * After a database restore the history row may or may not exist (the backup is taken just after the row
     * is created, but an older backup used by a manual rollback can predate it). Re-create it only if missing.
     */
    private function ensureRunRow(array $run): void
    {
        $db = Database::instance();
        if ($db->value('SELECT 1 FROM update_runs WHERE id = ?', [(int) $run['id']])) {
            return;
        }
        $db->insert('update_runs', array_intersect_key($run, array_flip(['id', 'from_version', 'to_version', 'source', 'package_sha256', 'db_backup', 'code_backup', 'started_by', 'started_at'])) + ['status' => 'running']);
    }

    private function note(string $line): void
    {
        $this->log[] = '[' . gmdate('H:i:s') . '] ' . $line;
    }

    private function finish(int $runId, string $status): void
    {
        Database::instance()->run('UPDATE update_runs SET status = ?, log = ?, finished_at = UTC_TIMESTAMP() WHERE id = ?', [$status, implode("\n", $this->log), $runId]);
    }
}
