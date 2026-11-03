<?php
declare(strict_types=1);

namespace WSL;

/** Web Solute staff console: plans, licences, releases and the check-in log. */
final class Admin
{
    public static function handle(string $path, string $method): void
    {
        self::session();
        if ($method === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['_token'] ?? ''))) {
            self::abort(403, 'Form expired — go back, refresh and try again.');
        }
        if ($path === '/login') {
            $method === 'POST' ? self::login() : self::render('login', ['title' => 'Sign in']);
            return;
        }
        if (empty($_SESSION['admin_id'])) {
            self::redirect('/login');
        }
        if ($path === '/logout' && $method === 'POST') {
            admin_log('logout');
            session_destroy();
            self::redirect('/login');
        }
        match (true) {
            $path === '/' => self::render('dashboard', [
                'title' => 'Dashboard',
                'counts' => q("SELECT (SELECT COUNT(*) FROM licences WHERE status='active') a, (SELECT COUNT(*) FROM licences WHERE expires_on < UTC_DATE()) x,
                                (SELECT COUNT(*) FROM licences WHERE expires_on BETWEEN UTC_DATE() AND UTC_DATE() + INTERVAL 30 DAY) s,
                                (SELECT MAX(version) FROM releases WHERE is_published = 1) v")->fetch(),
                'checkins' => q('SELECT c.*, l.hospital_name FROM checkins c LEFT JOIN licences l ON l.id = c.licence_id ORDER BY c.id DESC LIMIT 25')->fetchAll(),
            ]),
            $path === '/plans' && $method === 'GET' => self::render('plans', ['title' => 'Plans & prices', 'plans' => q('SELECT * FROM plans ORDER BY id')->fetchAll()]),
            $path === '/plans' && $method === 'POST' => self::savePlan(),
            $path === '/licences' && $method === 'GET' => self::render('licences', ['title' => 'Licences', 'rows' => q('SELECT l.*, p.name AS plan_name FROM licences l JOIN plans p ON p.id = l.plan_id ORDER BY l.id DESC')->fetchAll(), 'plans' => q('SELECT * FROM plans WHERE is_active = 1 ORDER BY id')->fetchAll()]),
            $path === '/licences' && $method === 'POST' => self::createLicence(),
            (bool) preg_match('#^/licences/(\d+)$#', $path, $m) && $method === 'GET' => self::showLicence((int) $m[1]),
            (bool) preg_match('#^/licences/(\d+)$#', $path, $m) && $method === 'POST' => self::updateLicence((int) $m[1]),
            $path === '/releases' && $method === 'GET' => self::render('releases', ['title' => 'Releases', 'rows' => q('SELECT * FROM releases ORDER BY id DESC')->fetchAll()]),
            $path === '/releases' && $method === 'POST' => self::uploadRelease(),
            (bool) preg_match('#^/releases/(\d+)/publish$#', $path, $m) && $method === 'POST' => self::togglePublish((int) $m[1]),
            default => self::abort(404, 'Not found'),
        };
    }

    // ---------- auth ----------

    private static function login(): void
    {
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        if (!rate_ok('login:' . client_ip(), 10, 900)) {
            self::render('login', ['title' => 'Sign in', 'error' => 'Too many attempts. Wait 15 minutes.']);
            return;
        }
        $a = q('SELECT * FROM admins WHERE email = ? AND is_active = 1', [$email])->fetch();
        $hash = $a['password_hash'] ?? password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        if (!$a || !password_verify((string) ($_POST['password'] ?? ''), $hash)) {
            admin_log('login_failed', $email);
            self::render('login', ['title' => 'Sign in', 'error' => 'Incorrect email or password.']);
            return;
        }
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $a['id'];
        $_SESSION['admin_name'] = $a['name'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        q('UPDATE admins SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$a['id']]);
        admin_log('login');
        self::redirect('/');
    }

    // ---------- plans ----------

    private static function savePlan(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $price = trim((string) ($_POST['price'] ?? ''));
        if ($price !== '' && !preg_match('/^\d{1,10}(\.\d{1,2})?$/', str_replace(',', '', $price))) {
            self::flash('error', 'Enter a valid price, or leave blank for "by quotation".');
            self::redirect('/plans');
        }
        $minor = $price === '' ? null : (int) round((float) str_replace(',', '', $price) * 100);
        $modules = implode(',', array_filter(array_map(static fn ($m) => preg_replace('/[^a-z_]/', '', strtolower(trim($m))), explode(',', (string) ($_POST['modules'] ?? ''))))) ;
        q('UPDATE plans SET name = ?, monthly_price_minor = ?, user_limit = ?, modules = ?, support_level = ?, is_active = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [mb_substr(trim((string) $_POST['name']), 0, 100), $minor, max(0, (int) $_POST['user_limit']), $modules, mb_substr(trim((string) ($_POST['support_level'] ?? '')), 0, 255) ?: null, isset($_POST['is_active']) ? 1 : 0, $id]);
        admin_log('plan_updated', "plan $id");
        self::flash('success', 'Plan saved. Existing licences keep their terms until renewed.');
        self::redirect('/plans');
    }

    // ---------- licences ----------

    private static function createLicence(): void
    {
        $d = $_POST;
        $err = self::validateLicence($d, true);
        if ($err) {
            self::flash('error', $err);
            self::redirect('/licences');
        }
        $key = Licences::newKey();
        $ref = 'LIC-' . strtoupper(bin2hex(random_bytes(4)));
        q('INSERT INTO licences (licence_ref, key_hash, key_hint, installation_id, hospital_name, contact_name, contact_email, contact_phone, plan_id, user_limit, modules, starts_on, expires_on, grace_days, support_until, notes, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [
            $ref, Licences::hashKey($key), substr($key, 0, 8), strtolower(trim($d['installation_id'])), trim($d['hospital_name']),
            trim((string) ($d['contact_name'] ?? '')) ?: null, trim((string) ($d['contact_email'] ?? '')) ?: null, trim((string) ($d['contact_phone'] ?? '')) ?: null,
            (int) $d['plan_id'], ($d['user_limit'] ?? '') !== '' ? (int) $d['user_limit'] : null, null,
            $d['starts_on'], $d['expires_on'], (int) ($d['grace_days'] ?: 30), ($d['support_until'] ?? '') ?: null, trim((string) ($d['notes'] ?? '')) ?: null,
        ]);
        $id = (int) db()->lastInsertId();
        admin_log('licence_created', "$ref for {$d['hospital_name']}");
        $_SESSION['new_key'] = ['id' => $id, 'key' => $key];
        self::redirect('/licences/' . $id);
    }

    private static function showLicence(int $id): void
    {
        $l = Licences::find($id) ?? self::abort(404, 'Licence not found');
        $newKey = null;
        if (($_SESSION['new_key']['id'] ?? 0) === $id) {
            $newKey = $_SESSION['new_key']['key'];
            unset($_SESSION['new_key']);
        }
        self::render('licence', [
            'title' => $l['hospital_name'], 'l' => $l, 'newKey' => $newKey,
            'token' => Licences::token($l, $newKey ?? ''), 'updates' => Licences::updatesAllowed($l),
            'plans' => q('SELECT * FROM plans ORDER BY id')->fetchAll(),
            'checkins' => q('SELECT * FROM checkins WHERE licence_id = ? ORDER BY id DESC LIMIT 20', [$id])->fetchAll(),
        ]);
    }

    private static function updateLicence(int $id): void
    {
        $l = Licences::find($id) ?? self::abort(404, 'Licence not found');
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'suspend' || $action === 'reactivate') {
            q('UPDATE licences SET status = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$action === 'suspend' ? 'suspended' : 'active', $id]);
            admin_log('licence_' . $action, $l['licence_ref']);
            self::flash('success', $action === 'suspend' ? 'Suspended. The hospital loses updates only — never access to its data.' : 'Reactivated.');
        } elseif ($action === 'new_key') {
            $key = Licences::newKey();
            q('UPDATE licences SET key_hash = ?, key_hint = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [Licences::hashKey($key), substr($key, 0, 8), $id]);
            admin_log('licence_key_regenerated', $l['licence_ref']);
            $_SESSION['new_key'] = ['id' => $id, 'key' => $key];
        } else {
            $d = $_POST + ['installation_id' => $l['installation_id']];
            if ($err = self::validateLicence($d, false)) {
                self::flash('error', $err);
                self::redirect('/licences/' . $id);
            }
            q('UPDATE licences SET hospital_name = ?, contact_name = ?, contact_email = ?, contact_phone = ?, plan_id = ?, user_limit = ?, starts_on = ?, expires_on = ?, grace_days = ?, support_until = ?, notes = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [
                trim($d['hospital_name']), trim((string) $d['contact_name']) ?: null, trim((string) $d['contact_email']) ?: null, trim((string) $d['contact_phone']) ?: null,
                (int) $d['plan_id'], ($d['user_limit'] ?? '') !== '' ? (int) $d['user_limit'] : null, $d['starts_on'], $d['expires_on'], (int) ($d['grace_days'] ?: 30),
                ($d['support_until'] ?? '') ?: null, trim((string) $d['notes']) ?: null, $id,
            ]);
            admin_log('licence_updated', $l['licence_ref'] . ' until ' . $d['expires_on']);
            self::flash('success', 'Licence updated. The hospital receives the new terms at its next online check, or send them the licence text below.');
        }
        self::redirect('/licences/' . $id);
    }

    private static function validateLicence(array $d, bool $new): ?string
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', trim((string) ($d['installation_id'] ?? '')))) {
            return 'Enter the installation ID shown on the hospital\'s Licence page.';
        }
        if (trim((string) ($d['hospital_name'] ?? '')) === '') {
            return 'Enter the hospital name.';
        }
        if (!q('SELECT 1 FROM plans WHERE id = ?', [(int) ($d['plan_id'] ?? 0)])->fetchColumn()) {
            return 'Choose a plan.';
        }
        foreach (['starts_on', 'expires_on'] as $k) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d[$k] ?? ''))) {
                return 'Enter valid start and expiry dates.';
            }
        }
        if ($d['expires_on'] <= $d['starts_on']) {
            return 'The expiry date must be after the start date.';
        }
        if ($new && q('SELECT 1 FROM licences WHERE installation_id = ? AND status = ?', [strtolower(trim($d['installation_id'])), 'active'])->fetchColumn()) {
            return 'An active licence already exists for this installation. Renew it instead.';
        }
        return null;
    }

    // ---------- releases ----------

    private static function uploadRelease(): void
    {
        $pkg = $_FILES['package'] ?? null;
        $man = json_decode((string) @file_get_contents($_FILES['manifest']['tmp_name'] ?? ''), true);
        if (!$pkg || ($pkg['error'] ?? 1) !== UPLOAD_ERR_OK || !is_array($man) || ($man['type'] ?? '') !== 'mediflow.release') {
            self::flash('error', 'Upload the .tar.gz package and the matching .manifest.json from tools/build-release.php.');
            self::redirect('/releases');
        }
        if (filesize($pkg['tmp_name']) !== (int) $man['size'] || !hash_equals((string) $man['sha256'], hash_file('sha256', $pkg['tmp_name']))) {
            self::flash('error', 'The package does not match its manifest (size or SHA-256).');
            self::redirect('/releases');
        }
        if (!preg_match('/^\d+\.\d+\.\d+(-(alpha|beta|rc)\.\d+)?$/', (string) $man['version']) || q('SELECT 1 FROM releases WHERE version = ?', [$man['version']])->fetchColumn()) {
            self::flash('error', 'Invalid version, or this version was already uploaded.');
            self::redirect('/releases');
        }
        $dir = rtrim((string) cfg('release_dir'), '/');
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            self::abort(500, 'release_dir is not writable');
        }
        $file = 'mediflow-' . $man['version'] . '.tar.gz';
        move_uploaded_file($pkg['tmp_name'], "$dir/$file");
        $man['filename'] = $file;
        $token = Signature::sign($man, signing_key());
        q('INSERT INTO releases (version, min_from_version, notes, filename, size, sha256, manifest_token, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [$man['version'], $man['min_from_version'], $man['notes'] ?? null, $file, (int) $man['size'], $man['sha256'], $token]);
        admin_log('release_uploaded', $man['version']);
        self::flash('success', "Release {$man['version']} uploaded and signed. It is NOT published yet — test it first, then publish.");
        self::redirect('/releases');
    }

    private static function togglePublish(int $id): void
    {
        $r = q('SELECT * FROM releases WHERE id = ?', [$id])->fetch() ?: self::abort(404, 'Release not found');
        q('UPDATE releases SET is_published = 1 - is_published WHERE id = ?', [$id]);
        admin_log($r['is_published'] ? 'release_unpublished' : 'release_published', $r['version']);
        self::flash('success', $r['is_published'] ? 'Unpublished.' : "Release {$r['version']} is now offered to licensed installations.");
        self::redirect('/releases');
    }

    // ---------- helpers ----------

    private static function session(): void
    {
        session_name((string) cfg('session_name', 'WSLSESSID'));
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => is_https(), 'path' => base_path() . '/']);
        session_start();
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        if (isset($_SESSION['last']) && time() - $_SESSION['last'] > 3600) {
            session_unset();
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        $_SESSION['last'] = time();
    }

    public static function render(string $view, array $data): void
    {
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        $flash = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        extract($data);
        ob_start();
        include WSL_ROOT . '/views/' . $view . '.php';
        $content = ob_get_clean();
        include WSL_ROOT . '/views/layout.php';
    }

    private static function flash(string $type, string $msg): void
    {
        $_SESSION['flash'][] = [$type, $msg];
    }

    private static function redirect(string $to): never
    {
        header('Location: ' . u($to));
        exit;
    }

    private static function abort(int $code, string $msg): never
    {
        http_response_code($code);
        echo e($msg);
        exit;
    }
}
