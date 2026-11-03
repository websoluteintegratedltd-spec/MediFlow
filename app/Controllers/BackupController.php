<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Auth\PasswordPolicy;
use MediFlow\Backup\BackupManager;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\SettingsService;

/** Encrypted full backups (backups.manage). Restores are done from the command line — see docs/BACKUP_RESTORE.md. */
final class BackupController extends Controller
{
    public function index(Request $request): void
    {
        $db = Database::instance();
        $this->view('system/backups', [
            'pageTitle' => 'Backups',
            'configured' => BackupManager::configured(),
            'rows' => $db->all("SELECT b.*, CONCAT(u.first_name, ' ', u.last_name) AS by_name FROM backups b LEFT JOIN users u ON u.id = b.created_by ORDER BY b.id DESC LIMIT 100"),
            'lastOk' => $db->value("SELECT MAX(started_at) FROM backups WHERE status = 'ok'"),
            'lastCron' => setting('system.cron_last_run'),
            'due' => BackupManager::due(),
        ]);
    }

    public function setPassphrase(Request $request): void
    {
        $pass = $request->raw('passphrase');
        $user = Auth::user();
        if (BackupManager::configured() && !password_verify($request->raw('password'), $user['password_hash'])) {
            $this->failBack(['password' => 'Your account password is incorrect.']);
        }
        if (mb_strlen($pass) < BackupManager::MIN_PASSPHRASE) {
            $this->failBack(['passphrase' => 'Use at least ' . BackupManager::MIN_PASSPHRASE . ' characters — a short sentence works well.']);
        }
        if ($pass !== $request->raw('passphrase_confirmation')) {
            $this->failBack(['passphrase' => 'The passphrases do not match.']);
        }
        if ($err = PasswordPolicy::check($pass, [hospital_name()])) {
            $this->failBack(['passphrase' => $err]);
        }
        if ($request->input('understood') !== '1') {
            $this->failBack(['understood' => 'Confirm that the passphrase has been stored safely.']);
        }
        BackupManager::setPassphrase($pass, Auth::id());
        Session::flash('success', 'Backup passphrase saved. New backups use it; older backups still need the passphrase they were made with.');
        Response::redirect('/system/backups');
    }

    public function saveSchedule(Request $request): void
    {
        $d = $this->validate($request->only(['frequency_hours', 'keep']), ['frequency_hours' => 'required|in:0,6,12,24,48,168', 'keep' => 'required|integer'], ['frequency_hours' => 'Frequency', 'keep' => 'Backups to keep']);
        SettingsService::setMany(['backup.frequency_hours' => $d['frequency_hours'], 'backup.keep' => (string) max(1, min(365, (int) $d['keep']))], Auth::id());
        AuditLogger::log('settings.updated', null, 'settings', ['keys' => ['backup.frequency_hours', 'backup.keep']]);
        Session::flash('success', 'Backup schedule saved.');
        Response::redirect('/system/backups');
    }

    public function run(Request $request): void
    {
        try {
            $id = BackupManager::run('manual', Auth::id());
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/system/backups');
        }
        $b = Database::instance()->one('SELECT status, error FROM backups WHERE id = ?', [$id]);
        Session::flash($b['status'] === 'ok' ? 'success' : 'error', $b['status'] === 'ok' ? 'Backup created. Download a copy and keep it off this server.' : 'Backup failed: ' . $b['error']);
        Response::redirect('/system/backups');
    }

    public function verify(Request $request, string $id): void
    {
        $pass = $request->raw('passphrase');
        $r = BackupManager::verify((int) $id, $pass !== '' ? $pass : null, Auth::id());
        Session::flash($r['ok'] ? 'success' : 'error', ($r['ok'] ? 'Restore test passed: ' : 'Restore test FAILED: ') . $r['note']);
        Response::redirect('/system/backups');
    }

    /** Downloads need the account password again: a backup holds every patient record. */
    public function download(Request $request, string $id): void
    {
        $b = Database::instance()->one("SELECT * FROM backups WHERE id = ? AND status = 'ok' AND file IS NOT NULL", [(int) $id]) ?? Response::abort(404);
        if (!password_verify($request->raw('password'), Auth::user()['password_hash'])) {
            AuditLogger::log('backup.download_denied', (int) $b['id'], 'backup');
            Session::flash('error', 'Your password is incorrect.');
            Response::redirect('/system/backups');
        }
        $path = BackupManager::path($b['file']);
        if (!is_file($path)) {
            Response::abort(404, 'The backup file is missing.');
        }
        AuditLogger::log('backup.downloaded', (int) $b['id'], 'backup');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($b['file']) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }
}
