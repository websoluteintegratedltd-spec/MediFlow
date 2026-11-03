<?php
declare(strict_types=1);

/**
 * Update and rollback test through the real Software updates page:
 *   licence → upload signed package → install → verify → roll back (code + database) → verify → install again.
 * Optionally a deliberately broken package (--broken=...tar.gz --broken-token=...) must roll back automatically.
 *
 *   php tests/update_rollback.php --base=... --root=... --admin=... --password=... \
 *       --package=dist/mediflow-X.tar.gz --token=dist/mediflow-X.manifest.token --signing-key=test-signing.pem
 *
 * Uses a TEST signing key matching the target's config/licence_public.pem. Never point it at a live hospital.
 */

require __DIR__ . '/lib.php';
$o = opts() + getopt('', ['package:', 'token:', 'signing-key:', 'broken::', 'broken-token::']);
boot($o['root']);

use MediFlow\Core\Database;
use MediFlow\Licensing\Signature;

$db = Database::instance();
$liveVersion = static function () use ($o): string {
    $src = (string) file_get_contents($o['root'] . '/config/app.php');
    return preg_match("/'version'\s*=>\s*'([^']+)'/", $src, $m) ? $m[1] : '?';
};
$fingerprint = static fn () => implode(',', array_map(static fn ($t) => $t . '=' . $db->value("SELECT COUNT(*) FROM `$t`"), ['patients', 'appointments', 'consultations', 'invoices', 'payments', 'users']));
$manifest = json_decode((string) file_get_contents(str_replace('.manifest.token', '.manifest.json', $o['token'])), true);
$target = $manifest['version'];

$h = new Http($o['base']);
T::section('Licence (test key)');
T::ok($h->login($o['admin'] ?? '', $o['password'] ?? ''), 'administrator signs in');
$priv = openssl_pkey_get_private((string) file_get_contents($o['signing-key']));
$licence = Signature::sign([
    'type' => 'mediflow.licence', 'licence_id' => 'TEST-LIC-1', 'licence_key' => 'TEST-KEY', 'installation_id' => (string) MediFlow\Core\Config::get('app.installation_id'),
    'hospital_name' => hospital_name(), 'plan' => 'test', 'plan_name' => 'Test plan', 'modules' => [], 'user_limit' => 0,
    'starts_on' => gmdate('Y-m-d', time() - 86400), 'expires_on' => gmdate('Y-m-d', time() + 365 * 86400), 'grace_days' => 14,
    'support_until' => gmdate('Y-m-d', time() + 365 * 86400), 'status' => 'active', 'issued_at' => gmdate('c'),
], $priv);
$h->submit('/system/licence', '/system/licence/install', ['token' => $licence]);
$h->get('/system/licence');
T::ok(str_contains($h->body, 'Active'), 'test licence installed and active', $h->flash());

$install = static function (string $pkg, string $tokenFile, string $version) use ($h): void {
    $h->get('/system/updates');
    $h->post('/system/updates/upload', ['package' => new CURLFile($pkg, 'application/gzip', basename($pkg)), 'manifest' => trim((string) file_get_contents($tokenFile))], true);
    T::ok(str_contains($h->flash(), 'verified'), "package $version uploaded and signature verified", $h->flash());
    $h->post('/system/updates/apply', ['version' => $version, 'confirm' => '1'], true);
};

T::section("Install $target");
$from = $liveVersion();
$before = $fingerprint();
$install($o['package'], $o['token'], $target);
T::ok($liveVersion() === $target, "running version is now $target (was $from)", $h->flash());
$run = $db->one('SELECT * FROM update_runs ORDER BY id DESC LIMIT 1');
T::ok(($run['status'] ?? '') === 'succeeded', 'update run recorded as succeeded', (string) ($run['status'] ?? ''));
T::ok($fingerprint() === $before, 'patient and financial data unchanged by the update', $fingerprint());
$h->get('/dashboard');
T::ok($h->status === 200, 'application works after the update');
T::ok(!is_file($o['root'] . '/storage/maintenance.flag') && !is_file($o['root'] . '/storage/maintenance.json'), 'maintenance mode ended');

T::section('Roll back (code and database)');
$h->get('/system/updates');
$h->post('/system/updates/' . (int) $run['id'] . '/rollback', ['with_database' => '1'], true);
T::ok($liveVersion() === $from, "rolled back to $from", $h->flash());
T::ok($fingerprint() === $before, 'data intact after rollback');
$h = new Http($o['base']); // the rollback restores the database, so sign in again
T::ok($h->login($o['admin'] ?? '', $o['password'] ?? ''), 'sign-in works after rollback');
$h->get('/patients');
T::ok($h->status === 200, 'records accessible after rollback');

if (!empty($o['broken'])) {
    T::section('Broken package rolls back automatically');
    $h->submit('/system/licence', '/system/licence/install', ['token' => $licence]);
    $bm = json_decode((string) file_get_contents(str_replace('.manifest.token', '.manifest.json', $o['broken-token'])), true);
    $install($o['broken'], $o['broken-token'], $bm['version']);
    T::ok($liveVersion() === $from, "failed update left $from running", $h->flash());
    $run = $db->one('SELECT * FROM update_runs ORDER BY id DESC LIMIT 1');
    T::ok(($run['status'] ?? '') === 'failed_rolled_back', 'run recorded as failed and rolled back', (string) ($run['status'] ?? ''));
    T::ok(!$db->value("SHOW TABLES LIKE 'rollback_probe'"), 'database changes from the broken migration were rolled back');
    T::ok($fingerprint() === $before, 'data intact after the failed update');
    $h->get('/dashboard');
    T::ok($h->status === 200, 'application works after the automatic rollback');
}

T::section("Install $target again");
$h->submit('/system/licence', '/system/licence/install', ['token' => $licence]);
$install($o['package'], $o['token'], $target);
T::ok($liveVersion() === $target, "running $target");
T::ok($fingerprint() === $before, 'data intact');
T::finish();
