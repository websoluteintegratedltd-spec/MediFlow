<?php
declare(strict_types=1);

namespace MediFlow\Auth;

use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Security;
use MediFlow\Portal\PatientAccounts;
use MediFlow\Repositories\UserRepository;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Mailer;
use RuntimeException;

/**
 * Staff "forgotten password" by email (only when the hospital has configured email). Tokens are single-use, valid
 * for 60 minutes and stored only as SHA-256 hashes. Resetting signs the person out everywhere; two-factor sign-in, if on,
 * is still required afterwards — a mailbox alone never bypasses it.
 */
final class PasswordReset
{
    public const MINUTES = 60;

    public static function available(): bool
    {
        return Mailer::enabled();
    }

    /** Same visible result whether or not the email belongs to an account (no account discovery). */
    public function request(string $email): void
    {
        $limiter = new RateLimiter();
        $key = 'staff:reset:' . Request::ip();
        if ($limiter->lockedFor($key) > 0 || !self::available()) {
            return;
        }
        $limiter->hit($key, 5, 3600, 3600);
        $user = (new UserRepository())->findByEmail(mb_strtolower(trim($email)));
        if (!$user || $user['status'] !== 'active' || !(int) $user['role_is_staff']) {
            return;
        }
        $db = Database::instance();
        $db->run('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND used_at IS NULL', [(int) $user['id']]);
        $token = bin2hex(random_bytes(32));
        $db->insert('password_resets', [
            'user_id' => (int) $user['id'], 'token_hash' => hash('sha256', $token), 'expires_at' => gmdate('Y-m-d H:i:s', time() + self::MINUTES * 60),
            'created_ip' => Request::ip(), 'created_at' => now_utc(),
        ]);
        Mailer::send((string) $user['email'], 'staff_reset', 'Reset your MediFlow password',
            "Hello {$user['first_name']},\n\nUse this link within " . self::MINUTES . " minutes to choose a new password for " . hospital_name() . " (MediFlow):\n"
            . PatientAccounts::link('/password/reset/' . $token) . "\n\nIf you did not ask for this, tell your administrator — your password has not changed.");
        AuditLogger::log('auth.reset_requested', (int) $user['id'], 'user', [], (int) $user['id']);
    }

    public function userForToken(string $token): ?array
    {
        $row = Database::instance()->one('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at >= UTC_TIMESTAMP()', [hash('sha256', $token)]);
        $user = $row ? (new UserRepository())->find((int) $row['user_id']) : null;
        return $user && $user['status'] === 'active' ? $user + ['_reset_id' => (int) $row['id']] : null;
    }

    public function reset(string $token, string $password, string $confirm): void
    {
        $user = $this->userForToken($token) ?? throw new RuntimeException('This reset link has expired or was already used. Ask for a new one.');
        if ($password !== $confirm) {
            throw new RuntimeException('The passwords do not match.');
        }
        if ($err = PasswordPolicy::check($password, [$user['first_name'], $user['last_name'], strstr($user['email'], '@', true), hospital_name()])) {
            throw new RuntimeException($err);
        }
        $db = Database::instance();
        $db->transaction(function () use ($db, $user, $password) {
            $db->run('UPDATE password_resets SET used_at = UTC_TIMESTAMP() WHERE id = ?', [$user['_reset_id']]);
            (new UserRepository())->updatePassword((int) $user['id'], Security::hashPassword($password), true);
            $db->run('UPDATE users SET must_change_password = 0 WHERE id = ?', [(int) $user['id']]);
        });
        AuditLogger::log('auth.password_reset', (int) $user['id'], 'user', [], (int) $user['id']);
    }
}
