<?php
declare(strict_types=1);

/**
 * Server-side permission matrix: every staff role × every GET page in app/routes.php.
 * Expected access is derived from the route's declared permissions and the role's permissions in the database,
 * so a route that forgets its "perm:" guard, or a role granted too much, shows up as a failure.
 * Run after e2e_journey.php so pages with {id} parameters have records to open.
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

use MediFlow\Core\Database;

$db = Database::instance();
$pw = 'Matrix-Test-2026x';

// ---- parse routes: [method, path, perms[], group]
$routes = [];
$group = 'public';
foreach (file($o['root'] . '/app/routes.php') as $line) {
    if (preg_match("/group\(\['([a-z_]+)'\]/", $line, $g)) {
        $group = $g[1];
    } elseif (preg_match('/^\}\);/', $line)) {
        $group = 'public';
    }
    if (preg_match("/->(get|post)\('([^']+)',\s*\[[^\]]+\](?:,\s*\['perm:([^']+)'\])?/", $line, $m)) {
        $routes[] = ['method' => strtoupper($m[1]), 'path' => $m[2], 'perms' => isset($m[3]) ? explode(',', $m[3]) : [], 'group' => $group];
    }
}

// ---- parameter values from existing records
$first = static fn (string $sql) => (string) ($db->value($sql) ?? '');
$params = [
    '/patients/{id}' => $first('SELECT MIN(id) FROM patients'), '/staff/{id}' => $first("SELECT MIN(u.id) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug <> 'super_admin'"),
    '/appointments/{id}' => $first('SELECT MIN(id) FROM appointments'), '/consultations/{id}' => $first('SELECT MIN(id) FROM consultations'),
    '/prescriptions/{id}' => $first('SELECT MIN(id) FROM prescriptions'), '/lab/orders/{id}' => $first('SELECT MIN(id) FROM lab_orders'),
    '/lab/tests/{id}' => $first('SELECT MIN(id) FROM lab_tests'), '/billing/invoices/{id}' => $first('SELECT MIN(id) FROM invoices'),
    '/billing/payments/{id}' => $first('SELECT MIN(id) FROM payments'), '/pharmacy/medicines/{id}' => $first('SELECT MIN(id) FROM medicines'),
    '/pharmacy/dispense/{id}' => $first('SELECT MIN(id) FROM prescriptions'), '/privacy/requests/{id}' => $first('SELECT MIN(id) FROM data_requests'),
    '/privacy/breaches/{id}' => $first('SELECT MIN(id) FROM breach_incidents'), '/roles/{id}' => $first("SELECT MIN(id) FROM roles WHERE slug <> 'super_admin'"),
    '/departments/{id}' => $first('SELECT MIN(id) FROM departments'),
    '/inpatients/{id}' => $first('SELECT MIN(id) FROM admissions'), '/letters/{id}' => $first('SELECT MIN(id) FROM clinical_documents'),
    '/insurance/claims/{id}' => $first('SELECT MIN(id) FROM claims'), '/system/updates/{id}' => $first('SELECT MIN(id) FROM update_runs'),
    '/records/{id}' => $first("SELECT MIN(id) FROM records WHERE status = 'active' AND confidentiality = 'normal'"),
    '/patients/{id}/documents/{doc}' => '', '{slug}' => 'privacy', '{kind}' => '',
];
$resolve = static function (string $path) use ($params): ?string {
    if (!str_contains($path, '{')) {
        return $path;
    }
    if (str_contains($path, '{slug}')) {
        return str_replace('{slug}', $params['{slug}'], $path);
    }
    foreach ($params as $prefix => $val) {
        if ($prefix[0] === '/' && str_starts_with($path, $prefix)) {
            if ($val === '' || substr_count($path, '{') > substr_count($prefix, '{')) {
                return null;
            }
            return str_replace(substr($prefix, strrpos($prefix, '/') + 1), $val, $path);
        }
    }
    return null;
};

$roles = $db->all('SELECT id, slug FROM roles WHERE is_staff = 1 ORDER BY id');
$rolePerms = [];
foreach ($roles as $r) {
    $rolePerms[$r['slug']] = array_flip(array_column($db->all('SELECT p.slug FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?', [$r['id']]), 'slug'));
}
// Pages with extra in-controller rules (documented, checked separately).
$skip = ['/system/update' => 'own updater check', '/patients/{id}/portal/slip' => 'shows a one-time slip from session only',
    '/reports/export' => 'download (checked in journey)', '/settings/payments' => 'Super Administrator only (secret keys) — checked below', '/branding/logo' => 'public asset'];

$checked = 0;
$skipped = [];
foreach ($roles as $r) {
    $email = 'matrix-' . $r['slug'] . '@matrix.test';
    ensure_user($r['slug'], $email, $pw);
    $db->run('UPDATE users SET mfa_enabled_at = NULL, mfa_secret_enc = NULL WHERE email = ?', [$email]);
    $h = new Http($o['base']);
    T::section("Role: {$r['slug']}");
    if (!T::ok($h->login($email, $pw), 'signs in')) {
        continue;
    }
    foreach ($routes as $rt) {
        if ($rt['method'] !== 'GET' || $rt['group'] !== 'auth' || isset($skip[$rt['path']])) {
            continue;
        }
        $url = $resolve($rt['path']);
        if ($url === null) {
            $skipped[$rt['path']] = true;
            continue;
        }
        $allowed = !$rt['perms'] || (bool) array_intersect($rt['perms'], array_keys($rolePerms[$r['slug']]));
        $h->get($url);
        $checked++;
        if ($allowed) {
            if ($h->status >= 500 || $h->status === 403) {
                T::ok(false, "{$r['slug']} GET $url should be allowed", "HTTP {$h->status}");
            } else {
                T::$pass++;
            }
        } else {
            if ($h->status !== 403) {
                T::ok(false, "{$r['slug']} GET $url should be FORBIDDEN", "HTTP {$h->status}");
            } else {
                T::$pass++;
            }
        }
    }
    echo "  ($checked checks so far)\n";
}

T::section('Super-Administrator-only pages');
foreach ($roles as $r) {
    $h = new Http($o['base']);
    $h->login('matrix-' . $r['slug'] . '@matrix.test', $pw);
    $h->get('/settings/payments');
    $want = $r['slug'] === 'super_admin' ? 200 : 403;
    T::ok($h->status === $want, "{$r['slug']} → /settings/payments = $want", "HTTP {$h->status}");
    $h->get('/staff/1/edit'); // the installing Super Administrator
    $can = $r['slug'] === 'super_admin';
    T::ok($can ? $h->status === 200 : $h->status === 403, "{$r['slug']} " . ($can ? 'can' : 'cannot') . ' edit a Super Administrator account', "HTTP {$h->status}");
}

T::section('Unauthenticated access');
$anon = new Http($o['base']);
foreach ($routes as $rt) {
    if ($rt['method'] === 'GET' && $rt['group'] === 'auth' && ($url = $resolve($rt['path'])) !== null) {
        $anon->get($url);
        if (!($anon->status === 302 && str_contains((string) $anon->location, '/login'))) {
            T::ok(false, "anonymous GET $url must redirect to sign-in", "HTTP {$anon->status}");
        } else {
            T::$pass++;
        }
    }
}
echo "  anonymous checks done\n";
if ($skipped) {
    echo "\nNot checked (no record to open): " . implode(', ', array_keys($skipped)) . "\n";
}
T::finish();
