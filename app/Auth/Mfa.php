<?php
declare(strict_types=1);

namespace MediFlow\Auth;

use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Crypto;

/**
 * Optional two-factor sign-in for staff (authenticator-app codes + one-time recovery codes).
 * The TOTP secret is stored AES-256-GCM encrypted with the installation key; recovery codes only as HMACs.
 * Hospitals can make it mandatory per role (setting security.mfa_required_roles, comma-separated role slugs).
 */
final class Mfa
{
    public const RECOVERY_CODES = 10;

    public static function enabled(array $user): bool
    {
        return !empty($user['mfa_enabled_at']) && !empty($user['mfa_secret_enc']);
    }

    public static function requiredRoles(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) setting('security.mfa_required_roles', '')))));
    }

    public static function requiredFor(array $user): bool
    {
        return in_array((string) $user['role_slug'], self::requiredRoles(), true);
    }

    /** Confirm enrolment with a first valid code. Returns the plain recovery codes (shown once). */
    public static function enable(int $userId, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, $code);
        if ($step === null) {
            return null;
        }
        $codes = self::newRecoveryCodes();
        Database::instance()->run('UPDATE users SET mfa_secret_enc = ?, mfa_enabled_at = UTC_TIMESTAMP(), mfa_recovery = ?, mfa_last_step = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [Crypto::encrypt($secret), json_encode(array_map([self::class, 'hashCode'], $codes)), $step, $userId]);
        AuditLogger::log('auth.mfa_enabled', $userId, 'user');
        return $codes;
    }

    /**
     * Check a sign-in code: an authenticator code (replay-protected) or an unused recovery code (consumed).
     * @return 'totp'|'recovery'|null
     */
    public static function verify(array $user, string $input): ?string
    {
        $secret = Crypto::decrypt($user['mfa_secret_enc'] ?? null);
        if ($secret === null) {
            return null;
        }
        $db = Database::instance();
        $digits = preg_replace('/\s+/', '', $input);
        if (preg_match('/^\d{6}$/', (string) $digits)) {
            $step = Totp::verify($secret, (string) $digits, $user['mfa_last_step'] !== null ? (int) $user['mfa_last_step'] : null);
            // Conditional update: if two requests race with the same code, only one can advance the step.
            if ($step !== null && $db->run('UPDATE users SET mfa_last_step = ? WHERE id = ? AND (mfa_last_step IS NULL OR mfa_last_step < ?)', [$step, (int) $user['id'], $step])->rowCount() === 1) {
                return 'totp';
            }
            return null;
        }
        $hash = self::hashCode($input);
        $stored = json_decode((string) $user['mfa_recovery'], true) ?: [];
        foreach ($stored as $i => $h) {
            if (hash_equals($h, $hash)) {
                unset($stored[$i]);
                $n = $db->run('UPDATE users SET mfa_recovery = ? WHERE id = ? AND mfa_recovery = ?', [json_encode(array_values($stored)), (int) $user['id'], $user['mfa_recovery']])->rowCount();
                if ($n === 1) {
                    AuditLogger::log('auth.mfa_recovery_used', (int) $user['id'], 'user', ['remaining' => count($stored)], (int) $user['id']);
                    return 'recovery';
                }
                return null;
            }
        }
        return null;
    }

    public static function remainingRecovery(array $user): int
    {
        return count(json_decode((string) ($user['mfa_recovery'] ?? ''), true) ?: []);
    }

    public static function regenerateRecovery(int $userId): array
    {
        $codes = self::newRecoveryCodes();
        Database::instance()->run('UPDATE users SET mfa_recovery = ? WHERE id = ?', [json_encode(array_map([self::class, 'hashCode'], $codes)), $userId]);
        AuditLogger::log('auth.mfa_recovery_regenerated', $userId, 'user');
        return $codes;
    }

    /** Turn off for a user (their own choice, or an administrator reset for a lost phone). */
    public static function disable(int $userId, string $action = 'auth.mfa_disabled'): void
    {
        Database::instance()->run('UPDATE users SET mfa_secret_enc = NULL, mfa_enabled_at = NULL, mfa_recovery = NULL, mfa_last_step = NULL, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$userId]);
        AuditLogger::log($action, $userId, 'user');
    }

    /** Recovery codes: 10 characters from an unambiguous alphabet (~50 bits each), shown as xxxxx-xxxxx. */
    private static function newRecoveryCodes(): array
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $codes = [];
        while (count($codes) < self::RECOVERY_CODES) {
            $c = '';
            for ($i = 0; $i < 10; $i++) {
                $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[] = substr($c, 0, 5) . '-' . substr($c, 5);
        }
        return $codes;
    }

    private static function hashCode(string $code): string
    {
        $norm = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code));
        return hash_hmac('sha256', 'mfa-recovery|' . $norm, (string) Config::get('app.key', ''));
    }
}
