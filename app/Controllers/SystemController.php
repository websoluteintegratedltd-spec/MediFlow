<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Migrator;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Services\AuditLogger;

/**
 * Applies database migrations shipped with new code. Interim tool until the full signed-update
 * mechanism (Phase 7), which will add an automatic pre-update backup and rollback.
 */
final class SystemController extends Controller
{
    public function showUpdate(Request $request): void
    {
        $this->requireUpdater();
        $m = new Migrator(Database::instance()->pdo());
        $this->view('system/update', [
            'pageTitle' => 'Database update',
            'pending'   => $m->pending(),
            'applied'   => $m->applied(),
            'version'   => Config::get('app.version'),
        ]);
    }

    public function runUpdate(Request $request): void
    {
        $this->requireUpdater();
        if ($request->input('backup_confirmed') !== '1') {
            $this->failBack(['backup_confirmed' => 'Confirm that a current database backup exists before updating.']);
        }
        try {
            $done = (new Migrator(Database::instance()->pdo()))->migrate();
        } catch (\Throwable $e) {
            error_log('[MediFlow update] ' . $e->getMessage());
            AuditLogger::log('system.migration_failed', null, 'system', ['error' => mb_substr($e->getMessage(), 0, 200)]);
            Session::flash('error', 'The database update failed: ' . $e->getMessage() . ' If the application does not work, restore your latest backup (docs/BACKUP_RESTORE.md). The error details are in storage/logs.');
            Response::redirect('/system/update');
        }
        AuditLogger::log('system.migrated', null, 'system', ['versions' => $done, 'app_version' => Config::get('app.version')]);
        Session::flash('success', $done ? 'Database updated (' . implode(', ', $done) . ').' : 'The database was already up to date.');
        Response::redirect('/dashboard');
    }

    /** Checked manually (not via route middleware) because the pending-migration guard must still reach this page. */
    private function requireUpdater(): void
    {
        if (!Auth::check()) {
            Response::redirect('/login');
        }
        if (!Auth::can('updates.manage')) {
            Response::abort(403);
        }
    }
}
