<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Licensing\LicenceService;
use MediFlow\Licensing\WebSoluteClient;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\SettingsService;
use MediFlow\Updates\UpdateService;

final class LicenceController extends Controller
{
    public function show(Request $request): void
    {
        $this->view('system/licence', [
            'pageTitle'  => 'Licence',
            'status'     => LicenceService::status(),
            'installId'  => Config::get('app.installation_id'),
            'serverUrl'  => (string) setting('licence.server_url', ''),
            'licenceKey' => (string) setting('licence.key', ''),
            'lastCheck'  => setting('licence.last_online_check'),
            'checks'     => Database::instance()->all("SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) AS by_name FROM licence_checks c LEFT JOIN users u ON u.id = c.checked_by ORDER BY c.id DESC LIMIT 15"),
            'metadata'   => WebSoluteClient::metadata(),
        ]);
    }

    public function saveConnection(Request $request): void
    {
        $url = rtrim(trim((string) $request->input('server_url', '')), '/');
        $key = strtoupper(trim((string) $request->input('licence_key', '')));
        if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $url) && !preg_match('#^http://(localhost|127\.0\.0\.1)(:\d+)?(/|$)#i', $url))) {
            $this->failBack(['server_url' => 'Enter the https:// address provided by Web Solute.'], ['server_url' => $url, 'licence_key' => $key]);
        }
        if ($key !== '' && !preg_match('/^MFL(-[A-Z0-9]{4}){4}$/', $key)) {
            $this->failBack(['licence_key' => 'A licence key looks like MFL-XXXX-XXXX-XXXX-XXXX.'], ['server_url' => $url, 'licence_key' => $key]);
        }
        SettingsService::setMany(['licence.server_url' => $url ?: null, 'licence.key' => $key ?: null], Auth::id());
        AuditLogger::log('licence.connection_updated', null, 'licence', ['server_set' => $url !== '', 'key_set' => $key !== '']);
        Session::flash('success', 'Saved.');
        Response::redirect('/system/licence');
    }

    public function checkOnline(Request $request): void
    {
        try {
            $lic = LicenceService::refreshOnline();
            Session::flash('success', 'Licence refreshed from Web Solute: ' . ($lic['plan_name'] ?? $lic['plan'] ?? '') . ', valid until ' . $lic['expires_on'] . '.');
        } catch (\RuntimeException $e) {
            $msg = $e->getMessage();
            Session::flash('error', 'Online check failed: ' . $msg . (str_contains($msg, 'working normally') ? '' : ' MediFlow keeps working normally.'));
        }
        Response::redirect('/system/licence');
    }

    public function install(Request $request): void
    {
        try {
            $lic = LicenceService::install((string) $request->input('token', ''));
        } catch (\RuntimeException $e) {
            $this->failBack(['token' => $e->getMessage()], [], $e->getMessage());
        }
        Session::flash('success', 'Licence installed: ' . ($lic['plan_name'] ?? $lic['plan'] ?? '') . ', valid until ' . $lic['expires_on'] . '.');
        Response::redirect('/system/licence');
    }
}
