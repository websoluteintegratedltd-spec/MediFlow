<?php
/**
 * MediFlow scheduler. Run every 15 minutes from cron (cPanel → Cron Jobs):
 *   * /15 * * * * php /home/USER/mediflow/bin/cron.php >/dev/null 2>&1   (no space after the first "*")
 *
 * Each run: an encrypted backup if one is due, and retention housekeeping once a day.
 * Safe to run more often; a lock prevents overlapping runs. CLI only.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use MediFlow\Backup\BackupManager;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Privacy\Retention;
use MediFlow\Services\SettingsService;

if (!Config::isInstalled()) {
    fwrite(STDERR, "MediFlow is not installed.\n");
    exit(1);
}

$log = static fn (string $m) => print(gmdate('Y-m-d H:i:s') . " UTC  $m\n");
$exit = 0;

try {
    if (BackupManager::due()) {
        $id = BackupManager::run('scheduled', null);
        $b = Database::instance()->one('SELECT status, error, size FROM backups WHERE id = ?', [$id]);
        $log($b['status'] === 'ok' ? "Backup #$id OK ({$b['size']} bytes)" : "Backup #$id FAILED: {$b['error']}");
        $exit = $b['status'] === 'ok' ? 0 : 2;
    } else {
        $log(BackupManager::configured() ? 'No backup due.' : 'Backups not configured (set a passphrase in Backups).');
    }

    // Bill the bed nights that have passed for current inpatients (idempotent: each night is charged once).
    $nights = (new \MediFlow\Inpatient\InpatientService())->chargeAllOpen();
    if ($nights) {
        $log("Inpatient nights checked: $nights");
    }

    $lastHk = (string) setting('system.housekeeping_last_run', '');
    if ($lastHk === '' || strtotime($lastHk . ' UTC') < time() - 86400) {
        $done = Retention::housekeeping();
        SettingsService::setMany(['system.housekeeping_last_run' => now_utc()]);
        $log('Housekeeping: ' . json_encode($done));
    }
} catch (\Throwable $e) {
    $log('ERROR: ' . $e->getMessage());
    error_log('[MediFlow cron] ' . $e->getMessage());
    $exit = 1;
}

SettingsService::setMany(['system.cron_last_run' => now_utc()]);
exit($exit);
