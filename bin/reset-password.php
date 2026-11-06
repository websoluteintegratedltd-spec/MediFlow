<?php
/**
 * Emergency staff password reset from the server command line — for when the only Super Administrator is locked out
 * and no other administrator can help. Needs shell access to the server (SSH or cPanel Terminal), which proves you
 * control the installation. No contact with Web Solute is needed.
 *
 *   php bin/reset-password.php admin@yourhospital.com [--disable-2fa]
 *
 * Prints a one-time temporary password; the person must choose a new one at next sign-in. Signs out all their sessions.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Security;
use MediFlow\Repositories\UserRepository;
use MediFlow\Services\AuditLogger;

if (!Config::isInstalled()) {
    fwrite(STDERR, "MediFlow is not installed.\n");
    exit(1);
}
$email = mb_strtolower(trim((string) ($argv[1] ?? '')));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDOUT, "Usage: php bin/reset-password.php staff@email [--disable-2fa]\n\nStaff accounts:\n");
    foreach (Database::instance()->all("SELECT u.email, r.name AS role, u.status FROM users u JOIN roles r ON r.id = u.role_id WHERE u.deleted_at IS NULL AND r.is_staff = 1 ORDER BY r.id, u.id") as $u) {
        fwrite(STDOUT, sprintf("  %-40s %-30s %s\n", $u['email'], $u['role'], $u['status']));
    }
    exit(1);
}
$repo = new UserRepository();
$user = $repo->findByEmail($email);
if (!$user) {
    fwrite(STDERR, "No staff account with that email.\n");
    exit(1);
}
$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
do {
    $temp = '';
    for ($i = 0; $i < 14; $i++) {
        $temp .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
} while (!preg_match('/[a-z]/', $temp) || !preg_match('/[A-Z]/', $temp) || !preg_match('/\d/', $temp));

$db = Database::instance();
$repo->updatePassword((int) $user['id'], Security::hashPassword($temp), true);
$db->run("UPDATE users SET must_change_password = 1, status = IF(status = 'suspended', status, 'active') WHERE id = ?", [(int) $user['id']]);
$db->run('DELETE FROM rate_limits'); // clear any sign-in lockout
if (in_array('--disable-2fa', $argv, true)) {
    \MediFlow\Auth\Mfa::disable((int) $user['id'], 'auth.mfa_reset_cli');
}
AuditLogger::log('auth.password_reset_cli', (int) $user['id'], 'user', ['mfa_cleared' => in_array('--disable-2fa', $argv, true)]);
fwrite(STDOUT, "Temporary password for {$user['email']} ({$user['role_name']}): $temp\nThey must change it at next sign-in. All their sessions were signed out.\n");
