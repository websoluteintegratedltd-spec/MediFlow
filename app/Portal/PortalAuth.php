<?php
declare(strict_types=1);

namespace MediFlow\Portal;

use MediFlow\Auth\RateLimiter;
use MediFlow\Core\Config;
use MediFlow\Core\Csrf;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Security;
use MediFlow\Core\Session;
use MediFlow\Services\AuditLogger;

/**
 * Patient-portal authentication. Deliberately separate from staff Auth:
 *  - accounts live in patient_accounts (never in `users`), so no staff role/permission can apply;
 *  - session keys are portal_* (staff use uid/sv), so one can never be mistaken for the other;
 *  - every portal query is scoped by the patient id held in the session, never one from the URL.
 */
final class PortalAuth
{
    public const GENERIC_ERROR = 'The email / patient number or password is incorrect, or portal access is not active.';

    private static ?array $patient = null;
    private static bool $resolved = false;

    public static function enabled(): bool
    {
        return setting('portal.enabled', '1') === '1';
    }

    /**
     * Sign in with the patient number OR the account's email address.
     * @return array{ok:bool, error?:string, unverified?:bool}
     */
    public static function attempt(string $identifier, string $password): array
    {
        $identifier = trim($identifier);
        $byEmail = str_contains($identifier, '@');
        $patientNo = $byEmail ? mb_strtolower($identifier) : strtoupper($identifier);
        $ip = Request::ip();
        $limiter = new RateLimiter();
        $acctKey = 'portal:acct:' . hash('sha256', $patientNo . '|' . $ip);
        $ipKey = 'portal:ip:' . $ip;
        $wait = max($limiter->lockedFor($acctKey), $limiter->lockedFor($ipKey));
        if ($wait > 0) {
            return ['ok' => false, 'error' => 'Too many attempts. Please wait ' . (int) ceil($wait / 60) . ' minute(s) and try again.'];
        }

        $repo = new PortalRepository();
        $acct = $byEmail ? $repo->accountByEmail($patientNo) : $repo->accountByPatientNo($patientNo);
        $hash = $acct['password_hash'] ?? Security::hashPassword(bin2hex(random_bytes(8)));
        $valid = $hash !== null && password_verify($password, $hash);

        if ($acct && $valid && $acct['status'] === 'unverified') {
            return ['ok' => false, 'unverified' => true, 'error' => 'Please confirm your email address first — use the link we sent you. You can ask for a new link below.'];
        }
        if (!$acct || !$valid || $acct['status'] !== 'active' || $acct['patient_status'] !== 'active') {
            $cfg = (array) Config::get('security');
            $limiter->hit($acctKey, (int) $cfg['login_max_attempts_account'], (int) $cfg['login_window_seconds'], (int) $cfg['login_lockout_seconds']);
            $limiter->hit($ipKey, (int) $cfg['login_max_attempts_ip'], (int) $cfg['login_window_seconds'], (int) $cfg['login_lockout_seconds']);
            AuditLogger::log('portal.login_failed', $acct ? (int) $acct['patient_id'] : null, $acct ? 'patient' : null, ['portal' => true]);
            return ['ok' => false, 'error' => self::GENERIC_ERROR];
        }
        if (password_needs_rehash($acct['password_hash'], Security::passwordAlgo())) {
            (new PortalRepository())->setPassword((int) $acct['id'], Security::hashPassword($password), false);
        }
        $limiter->clear($acctKey);
        self::login($acct);
        Database::instance()->run('UPDATE patient_accounts SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [(int) $acct['id']]);
        AuditLogger::log('portal.login', (int) $acct['patient_id'], 'patient', ['portal' => true]);
        return ['ok' => true];
    }

    public static function login(array $acct): void
    {
        Session::regenerate();
        Csrf::rotate();
        Session::put('portal_pid', (int) $acct['patient_id']);
        Session::put('portal_sv', (int) $acct['session_version']);
        Session::put('portal_ua', hash('sha256', Request::userAgent()));
        self::$resolved = false;
    }

    public static function logout(): void
    {
        if ($pid = self::patientId()) {
            AuditLogger::log('portal.logout', $pid, 'patient', ['portal' => true]);
        }
        Session::forget('portal_pid');
        Session::forget('portal_sv');
        Session::forget('portal_ua');
        Session::regenerate();
        self::$patient = null;
        self::$resolved = true;
    }

    /** The signed-in patient (with account fields), re-validated every request. */
    public static function patient(): ?array
    {
        if (self::$resolved) {
            return self::$patient;
        }
        self::$resolved = true;
        $pid = (int) Session::get('portal_pid', 0);
        if ($pid === 0) {
            return null;
        }
        $p = (new PortalRepository())->accountByPatientId($pid);
        $ok = $p && $p['status'] === 'active' && $p['patient_status'] === 'active'
            && (int) $p['session_version'] === (int) Session::get('portal_sv')
            && hash_equals((string) Session::get('portal_ua', ''), hash('sha256', Request::userAgent()));
        if (!$ok) {
            Session::forget('portal_pid');
            Session::forget('portal_sv');
            return self::$patient = null;
        }
        return self::$patient = $p;
    }

    public static function patientId(): ?int
    {
        return isset(self::patient()['patient_id']) ? (int) self::patient()['patient_id'] : null;
    }
}
