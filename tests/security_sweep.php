<?php
declare(strict_types=1);

/**
 * Security sweep: CSRF on every POST route, security headers, private paths, cookie flags, error disclosure,
 * login throttling and the Paystack webhook signature check.
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

$routes = [];
foreach (file($o['root'] . '/app/routes.php') as $line) {
    if (preg_match("/->post\('([^']+)'/", $line, $m)) {
        $routes[] = preg_replace('/\{[a-z]+\}/', '1', $m[1]);
    }
}

T::section('CSRF: every POST without a token is rejected (signed-in staff session)');
$admin = new Http($o['base']);
T::ok($admin->login($o['admin'] ?? '', $o['password'] ?? ''), 'administrator signs in');
foreach ($routes as $path) {
    if ($path === '/webhooks/paystack') {
        continue;
    }
    $admin->post($path, ['x' => '1'], false, false);
    if ($admin->status !== 403) {
        T::ok(false, "POST $path without token", "HTTP {$admin->status}");
    } else {
        T::$pass++;
    }
    $admin->post($path, ['_token' => 'forged-token'], false, false);
    if ($admin->status !== 403) {
        T::ok(false, "POST $path with forged token", "HTTP {$admin->status}");
    } else {
        T::$pass++;
    }
}
echo '  ' . count($routes) . " POST routes checked twice\n";
$admin->get('/dashboard');
T::ok($admin->status === 200, 'session still valid after rejected requests');

T::section('Response headers');
$anon = new Http($o['base']);
$anon->get('/login');
$h = $anon->headers;
T::ok(str_contains($h['content-security-policy'] ?? '', "default-src 'self'") && str_contains($h['content-security-policy'] ?? '', 'nonce-'), 'CSP with nonce');
T::ok(($h['x-frame-options'] ?? '') === 'DENY', 'X-Frame-Options DENY');
T::ok(($h['x-content-type-options'] ?? '') === 'nosniff', 'nosniff');
T::ok(isset($h['referrer-policy']) && isset($h['permissions-policy']), 'Referrer-Policy and Permissions-Policy');
T::ok(str_contains($h['cache-control'] ?? '', 'no-store'), 'pages not cached');
T::ok(!isset($h['x-powered-by']), 'no X-Powered-By');
$cookie = $h['set-cookie'] ?? '';
T::ok(str_contains($cookie, 'HttpOnly') && str_contains($cookie, 'SameSite=Lax'), 'session cookie HttpOnly + SameSite', $cookie);

T::section('Private paths are not web-accessible');
foreach (['/config/env.php', '/config/app.php', '/storage/logs/', '/storage/backups/', '/app/bootstrap.php', '/bin/cron.php', '/database/migrations/0001_initial.sql',
          '/views/layouts/app.php', '/docs/SECURITY.md', '/storage/install-key.php', '/.htaccess', '/README.md', '/tests/lib.php', '/tools/keygen.php'] as $p) {
    $anon->get($p);
    T::ok(in_array($anon->status, [403, 404], true), "$p blocked", "HTTP {$anon->status}");
}

T::section('Errors do not disclose internals');
$anon->get('/patients/../../config/env.php');
T::ok(!str_contains($anon->body, 'app_key') && !str_contains($anon->body, 'password'), 'traversal does not leak config');
$admin->get("/patients/1'%20OR%201=1");
T::ok(in_array($admin->status, [404], true) && !preg_match('/SQLSTATE|PDOException|Stack trace|\.php:\d+/', $admin->body), 'malformed id: 404 without stack trace', "HTTP {$admin->status}");
$admin->get('/patients?q=' . rawurlencode("' UNION SELECT password_hash FROM users-- "));
T::ok($admin->status === 200 && !preg_match('/\$argon2id\$|SQLSTATE/', $admin->body), 'search input is parameterised');

T::section('Login throttling');
$t = new Http($o['base'], 'MediFlow-tests/throttle');
for ($i = 0; $i < 6; $i++) {
    $t->get('/login');
    $t->post('/login', ['email' => 'nobody@throttle.test', 'password' => 'wrong-' . $i]);
}
$t->get('/login', true);
T::ok(str_contains($t->body, 'Too many sign-in attempts'), 'account+IP locked after repeated failures');
MediFlow\Core\Database::instance()->run("DELETE FROM rate_limits"); // don't lock out later tests

T::section('Paystack webhook');
$ch = curl_init($o['base'] . '/webhooks/paystack');
curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{"event":"charge.success","data":{"reference":"x"}}', CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Paystack-Signature: ' . str_repeat('0', 128)]]);
curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
T::ok(in_array($code, [400, 401, 403, 404], true), 'unsigned/forged webhook rejected', "HTTP $code");

T::finish();
