<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Licensing\LicenceService;
use MediFlow\Updates\Package;
use MediFlow\Updates\UpdateService;

final class UpdateController extends Controller
{
    public function index(Request $request): void
    {
        $svc = new UpdateService();
        $staged = $svc->staged();
        $version = (string) $request->query('version', '');
        $preflight = isset($staged[$version]) ? $svc->preflight($staged[$version]['manifest'], $staged[$version]['path']) : null;
        $this->view('system/updates', [
            'pageTitle' => 'Software updates',
            'current'   => Package::currentVersion(),
            'licence'   => LicenceService::status(),
            'staged'    => $staged,
            'version'   => $version,
            'preflight' => $preflight,
            'history'   => $svc->history(),
            'result'    => Session::get('_update_result'),
            'maintenance' => UpdateService::maintenance(),
        ]);
        Session::forget('_update_result');
    }

    public function check(Request $request): void
    {
        $svc = new UpdateService();
        try {
            $m = $svc->checkOnline();
            if (!$m) {
                Session::flash('success', 'MediFlow is up to date (' . Package::currentVersion() . ').');
                Response::redirect('/system/updates');
            }
            if (!LicenceService::status()['updates_allowed']) {
                Session::flash('warning', 'Version ' . $m['version'] . ' is available, but your licence does not currently include updates.');
                Response::redirect('/system/updates');
            }
            $svc->downloadOnline($m);
            Session::flash('success', 'Version ' . $m['version'] . ' downloaded and verified. Review the checks below before installing.');
            Response::redirect('/system/updates?version=' . rawurlencode($m['version']));
        } catch (\RuntimeException $e) {
            Session::flash('error', 'Update check failed: ' . $e->getMessage());
            Response::redirect('/system/updates');
        }
    }

    public function upload(Request $request): void
    {
        $file = $request->file('package');
        $manifest = trim((string) $request->input('manifest', ''));
        if (!$file || $manifest === '') {
            Session::flash('error', 'Choose the package file (.tar.gz) and paste its signed manifest.');
            Response::redirect('/system/updates');
        }
        try {
            $path = (new UpdateService())->acceptUpload($file, $manifest);
            $v = Package::verifyManifest($manifest)['version'];
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/system/updates');
        }
        Session::flash('success', "Package $v verified. Review the checks below before installing.");
        Response::redirect('/system/updates?version=' . rawurlencode($v));
    }

    public function apply(Request $request): void
    {
        $svc = new UpdateService();
        $staged = $svc->staged();
        $v = (string) $request->input('version', '');
        if (!isset($staged[$v])) {
            Response::abort(404);
        }
        if ($request->input('confirm') !== '1') {
            Session::flash('error', 'Confirm that staff have been told about the short maintenance window.');
            Response::redirect('/system/updates?version=' . rawurlencode($v));
        }
        @set_time_limit(600);
        ignore_user_abort(true); // finish (or roll back) even if the browser disconnects
        try {
            $r = $svc->apply($staged[$v]['manifest'], $staged[$v]['path'], (string) $request->input('source', 'manual') === 'online' ? 'online' : 'manual');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/system/updates?version=' . rawurlencode($v));
        }
        Session::put('_update_result', $r);
        Session::flash($r['status'] === 'succeeded' ? 'success' : 'error', $r['status'] === 'succeeded'
            ? "Updated to $v."
            : 'The update failed and was rolled back automatically. MediFlow is running the previous version. See the log below.');
        Response::redirect('/system/updates');
    }

    public function rollback(Request $request, string $id): void
    {
        @set_time_limit(600);
        ignore_user_abort(true);
        try {
            $r = (new UpdateService())->rollback((int) $id, $request->input('with_database') === '1');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/system/updates');
        }
        Session::put('_update_result', $r);
        Session::flash('success', 'Rolled back.');
        Response::redirect('/system/updates');
    }
}
