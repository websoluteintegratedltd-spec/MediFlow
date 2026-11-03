<?php
declare(strict_types=1);

namespace MediFlow\Install;

use MediFlow\Auth\PasswordPolicy;
use MediFlow\Controllers\Controller;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Security;
use MediFlow\Core\Session;
use MediFlow\Services\BrandingService;
use MediFlow\Services\SettingsService;

/**
 * Installation wizard: requirements → (installer key) → database → hospital → administrator → review → install.
 * Wizard state lives in the server-side session (private storage/sessions), never in the browser.
 */
final class InstallController extends Controller
{
    private const LAYOUT = 'layouts/install';

    private function state(): array
    {
        return $_SESSION['install'] ?? [];
    }

    private function put(string $key, mixed $value): void
    {
        $_SESSION['install'][$key] = $value;
    }

    /** Ensure the installer key was entered and earlier steps are complete. */
    private function guard(array $needs = []): void
    {
        $s = $this->state();
        if (empty($s['unlocked'])) {
            Response::redirect('/install');
        }
        $routes = ['db' => '/install/database', 'hospital' => '/install/hospital', 'admin' => '/install/admin'];
        foreach ($needs as $n) {
            if (empty($s[$n])) {
                Response::redirect($routes[$n]);
            }
        }
    }

    public function requirements(Request $request): void
    {
        $checks = Requirements::run();
        $keyError = null;
        try {
            Installer::installerKey();
        } catch (\RuntimeException $e) {
            $keyError = $e->getMessage();
        }
        $this->view('install/requirements', [
            'pageTitle' => 'System check',
            'step'      => 1,
            'checks'    => $checks,
            'passes'    => Requirements::passes($checks) && $keyError === null,
            'keyError'  => $keyError,
            'unlocked'  => !empty($this->state()['unlocked']),
        ], self::LAYOUT);
    }

    public function unlock(Request $request): void
    {
        if (!Requirements::passes(Requirements::run())) {
            Response::redirect('/install');
        }
        // Throttle key guessing with a simple session counter plus a delay (no DB exists yet).
        $_SESSION['install_attempts'] = ($_SESSION['install_attempts'] ?? 0) + 1;
        if ($_SESSION['install_attempts'] > 10) {
            sleep(2);
        }
        $given = strtoupper(preg_replace('/\s+/', '', (string) $request->input('installer_key', '')));
        if (!hash_equals(Installer::installerKey(), $given)) {
            $this->failBack(['installer_key' => 'That installer key is not correct. Copy it from /storage/install-key.php on your server.']);
        }
        Session::regenerate();
        $this->put('unlocked', true);
        Response::redirect('/install/database');
    }

    public function database(Request $request): void
    {
        $this->guard();
        $db = $this->state()['db'] ?? [];
        $this->view('install/database', [
            'pageTitle' => 'Database',
            'step'      => 2,
            'db'        => $db,
            'serverLabel' => $this->state()['db_label'] ?? null,
        ], self::LAYOUT);
    }

    public function saveDatabase(Request $request): void
    {
        $this->guard();
        $input = $request->only(['db_host', 'db_port', 'db_name', 'db_user']);
        $input['db_port'] = $input['db_port'] ?: '3306';
        $this->validate($input, [
            'db_host' => 'required|max:190',
            'db_port' => 'required|integer',
            'db_name' => 'required|max:64',
            'db_user' => 'required|max:80',
        ], ['db_host' => 'Database host', 'db_port' => 'Port', 'db_name' => 'Database name', 'db_user' => 'Database username']);

        if (!preg_match('/^[A-Za-z0-9_\-\.]+$/', $input['db_host']) || !preg_match('/^[A-Za-z0-9_]+$/', $input['db_name'])) {
            $this->failBack(['db_name' => 'Database host/name contain invalid characters.'], $input);
        }

        $db = [
            'host' => $input['db_host'], 'port' => (int) $input['db_port'], 'name' => $input['db_name'],
            'user' => $input['db_user'], 'pass' => $request->raw('db_pass'),
        ];
        try {
            [, $label] = Installer::testDatabase($db);
        } catch (\RuntimeException $e) {
            $this->failBack(['db_host' => $e->getMessage()], $input, $e->getMessage());
        }
        $this->put('db', $db);
        $this->put('db_label', $label);
        Session::flash('success', "Connected successfully to $label.");
        Response::redirect('/install/hospital');
    }

    public function hospital(Request $request): void
    {
        $this->guard(['db']);
        $saved = $this->state()['hospital'] ?? ['currency' => 'NGN', 'timezone' => 'Africa/Lagos', 'date_format' => 'd M Y'];
        $values = [];
        foreach (array_keys(SettingsService::profileFields()) as $f) {
            $values[$f] = old($f, (string) ($saved[$f] ?? ''));
        }
        $this->view('install/hospital', [
            'pageTitle' => 'Hospital profile',
            'step'      => 3,
            'values'    => $values,
            'hasLogo'   => !empty($this->state()['logo']),
        ], self::LAYOUT);
    }

    public function saveHospital(Request $request): void
    {
        $this->guard(['db']);
        $fields = SettingsService::profileFields();
        $rules = $labels = [];
        foreach ($fields as $f => [, $rule, $label]) {
            $rules[$f] = $rule;
            $labels[$f] = $label;
        }
        $input = $this->validate($request->only(array_keys($fields)), $rules, $labels);

        if ($file = $request->file('logo')) {
            try {
                BrandingService::deleteLogo($this->state()['logo'] ?? null);
                $this->put('logo', BrandingService::storeLogo($file));
            } catch (\RuntimeException $e) {
                $this->failBack(['logo' => $e->getMessage()], $input);
            }
        }
        $this->put('hospital', $input);
        Response::redirect('/install/admin');
    }

    public function admin(Request $request): void
    {
        $this->guard(['db', 'hospital']);
        $a = $this->state()['admin'] ?? [];
        $this->view('install/admin', [
            'pageTitle' => 'Administrator',
            'step'      => 4,
            'admin'     => $a,
        ], self::LAYOUT);
    }

    public function saveAdmin(Request $request): void
    {
        $this->guard(['db', 'hospital']);
        $input = $request->only(['first_name', 'last_name', 'email']);
        $this->validate($input, [
            'first_name' => 'required|max:80',
            'last_name'  => 'required|max:80',
            'email'      => 'required|email|max:190',
        ]);
        $password = $request->raw('password');
        if ($password !== $request->raw('password_confirmation')) {
            $this->failBack(['password' => 'The passwords do not match.'], $input);
        }
        $err = PasswordPolicy::check($password, [$input['first_name'], $input['last_name'], strstr($input['email'], '@', true), $this->state()['hospital']['hospital_name'] ?? '']);
        if ($err) {
            $this->failBack(['password' => $err], $input);
        }
        // Store only the hash in the session — the plain password never persists.
        $this->put('admin', $input + ['password_hash' => Security::hashPassword($password)]);
        Response::redirect('/install/review');
    }

    public function review(Request $request): void
    {
        $this->guard(['db', 'hospital', 'admin']);
        $s = $this->state();
        $this->view('install/review', [
            'pageTitle' => 'Review & install',
            'step'      => 5,
            's'         => $s,
        ], self::LAYOUT);
    }

    public function run(Request $request): void
    {
        $this->guard(['db', 'hospital', 'admin']);
        if ($request->input('confirm') !== '1') {
            $this->failBack(['confirm' => 'Please confirm you are authorised to install MediFlow for this facility.']);
        }
        $s = $this->state();
        try {
            Installer::install($s);
        } catch (\Throwable $e) {
            error_log('[MediFlow install] ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            Session::flash('error', 'Installation failed: ' . $e->getMessage());
            Response::redirect('/install/review');
        }

        $email = $s['admin']['email'];
        $hospital = $s['hospital']['hospital_name'];
        unset($_SESSION['install'], $_SESSION['install_attempts']);
        Session::regenerate();

        // Installed now: the installer routes are gone, so render the completion page directly.
        $this->view('install/complete', [
            'pageTitle' => 'Installation complete',
            'step'      => 6,
            'email'     => $email,
            'hospital'  => $hospital,
        ], self::LAYOUT);
    }
}
