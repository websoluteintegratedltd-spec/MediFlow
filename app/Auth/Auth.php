<?php
declare(strict_types=1);

namespace MediFlow\Auth;

use MediFlow\Core\Config;
use MediFlow\Core\Csrf;
use MediFlow\Core\Request;
use MediFlow\Core\Security;
use MediFlow\Core\Session;
use MediFlow\Repositories\UserRepository;
use MediFlow\Services\AuditLogger;

/**
 * Staff authentication. The user row is re-loaded on every request so deactivation, role changes
 * and "log out everywhere" (session_version bump) take effect immediately.
 */
final class Auth
{
    public const GENERIC_ERROR = 'The email or password is incorrect, or the account is not active.';

    private static ?array $user = null;
    private static ?array $permissions = null;
    private static bool $resolved = false;

    /** @return array{ok:bool, error?:string, retry_after?:int} */
    public static function attempt(string $email, string $password): array
    {
        $email   = mb_strtolower(trim($email));
        $ip      = Request::ip();
        $limiter = new RateLimiter();
        $acctKey = 'login:acct:' . hash('sha256', $email . '|' . $ip);
        $ipKey   = 'login:ip:' . $ip;

        $wait = max($limiter->lockedFor($acctKey), $limiter->lockedFor($ipKey));
        if ($wait > 0) {
            AuditLogger::log('auth.login_throttled', null, null, ['email_hash' => substr(hash('sha256', $email), 0, 16)]);
            return ['ok' => false, 'error' => 'Too many sign-in attempts. Please wait ' . (int) ceil($wait / 60) . ' minute(s) and try again.', 'retry_after' => $wait];
        }

        $repo = new UserRepository();
        $user = $repo->findByEmail($email);

        // Always run a hash verification so response time does not reveal whether the email exists.
        $hash  = $user['password_hash'] ?? Security::hashPassword(bin2hex(random_bytes(8)));
        $valid = password_verify($password, $hash);

        if (!$user || !$valid || $user['status'] !== 'active' || !(int) $user['role_is_staff']) {
            $cfg = (array) Config::get('security');
            $limiter->hit($acctKey, (int) $cfg['login_max_attempts_account'], (int) $cfg['login_window_seconds'], (int) $cfg['login_lockout_seconds']);
            $limiter->hit($ipKey, (int) $cfg['login_max_attempts_ip'], (int) $cfg['login_window_seconds'], (int) $cfg['login_lockout_seconds']);
            AuditLogger::log('auth.login_failed', $user['id'] ?? null, $user ? 'user' : null, [
                'reason' => !$user ? 'unknown_account' : (!$valid ? 'bad_password' : 'inactive_or_non_staff'),
            ]);
            if (random_int(1, 50) === 1) {
                $limiter->prune();
            }
            return ['ok' => false, 'error' => self::GENERIC_ERROR];
        }

        if (password_needs_rehash($user['password_hash'], Security::passwordAlgo())) {
            $repo->rehash((int) $user['id'], Security::hashPassword($password));
        }

        $limiter->clear($acctKey);
        self::login($user);
        $repo->recordLogin((int) $user['id'], $ip);
        AuditLogger::log('auth.login', (int) $user['id'], 'user', [], (int) $user['id']);
        return ['ok' => true];
    }

    public static function login(array $user): void
    {
        Session::regenerate(); // prevents session fixation
        Csrf::rotate();
        Session::put('uid', (int) $user['id']);
        Session::put('sv', (int) $user['session_version']);
        Session::put('ua', hash('sha256', Request::userAgent()));
        self::$resolved = false;
    }

    public static function logout(): void
    {
        if ($id = self::id()) {
            AuditLogger::log('auth.logout', $id, 'user', [], $id);
        }
        Session::destroy();
        self::$user = null;
        self::$permissions = null;
        self::$resolved = true;
    }

    /** Invalidate every session of this user (other devices included) and keep the current one alive. */
    public static function logoutEverywhere(): void
    {
        $id = self::id();
        if (!$id) {
            return;
        }
        $v = (new UserRepository())->bumpSessionVersion($id);
        Session::regenerate();
        Session::put('sv', $v);
        AuditLogger::log('auth.logout_all', $id, 'user', [], $id);
    }

    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }
        self::$resolved = true;
        $uid = (int) Session::get('uid', 0);
        if ($uid === 0) {
            return null;
        }
        $user = (new UserRepository())->find($uid);
        $valid = $user
            && $user['status'] === 'active'
            && (int) $user['role_is_staff'] === 1
            && (int) $user['session_version'] === (int) Session::get('sv')
            && hash_equals((string) Session::get('ua', ''), hash('sha256', Request::userAgent()));
        if (!$valid) {
            Session::destroy();
            Session::start();
            return self::$user = null;
        }
        return self::$user = $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        return self::user()['id'] ?? null;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        if (self::$permissions === null) {
            self::$permissions = array_flip((new UserRepository())->permissions((int) $user['role_id']));
        }
        return isset(self::$permissions[$permission]);
    }

    public static function permissions(): array
    {
        self::can('_');
        return array_keys(self::$permissions ?? []);
    }
}
