<?php
declare(strict_types=1);

namespace MediFlow\Portal;

use MediFlow\Auth\PasswordPolicy;
use MediFlow\Auth\RateLimiter;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Security;
use MediFlow\Core\Validator;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Mailer;
use MediFlow\Services\PatientService;
use RuntimeException;

/**
 * Patient self sign-up, email verification, password reset and sign-in email.
 *
 * Safety rule: signing up ALWAYS creates a new, empty patient record. It never attaches the person to an existing
 * record, even if the name, date of birth, phone or email match — otherwise anyone who knows those details could read
 * someone else's medical history. Front-desk staff confirm identity and, if the person was already a patient, link
 * the portal account to the existing record (PatientLink).
 */
final class PatientAccounts
{
    public const VERIFY_HOURS = 48;
    public const RESET_MINUTES = 60;

    public static function signupEnabled(): bool
    {
        return PortalAuth::enabled() && setting('portal.self_signup', '1') === '1';
    }

    /** Verification is required whenever the hospital can actually send email. */
    public static function verificationRequired(): bool
    {
        return Mailer::enabled();
    }

    /** @return array{patient_id:int, patient_no:string, verify:bool} */
    public function signup(array $d, string $password, string $confirm): array
    {
        $limiter = new RateLimiter();
        $key = 'portal:signup:' . Request::ip();
        if ($limiter->lockedFor($key) > 0) {
            throw new RuntimeException('Too many sign-ups from this network. Please try again later or register at the front desk.');
        }
        $v = Validator::make($d, [
            'first_name' => 'required|max:80', 'last_name' => 'required|max:80', 'sex' => 'required|in:female,male,intersex,unknown',
            'date_of_birth' => 'required|date|not_future', 'phone' => 'required|phone|max:30', 'email' => 'required|email|max:190',
        ], ['date_of_birth' => 'Date of birth']);
        if ($v->fails()) {
            throw new ValidationFailed($v->errors());
        }
        if (($d['agree'] ?? '') !== '1') {
            throw new ValidationFailed(['agree' => 'Please confirm that the details are yours and that you accept how the hospital uses them.']);
        }
        if ($password !== $confirm) {
            throw new ValidationFailed(['password' => 'The passwords do not match.']);
        }
        if ($err = PasswordPolicy::check($password, [$d['first_name'], $d['last_name'], strstr($d['email'], '@', true)])) {
            throw new ValidationFailed(['password' => $err]);
        }
        $email = mb_strtolower(trim($d['email']));
        $limiter->hit($key, 5, 3600, 3600);
        $repo = new PortalRepository();
        if ($repo->accountByEmail($email)) {
            // Don't create a second account; tell the owner by email when possible.
            if (Mailer::enabled()) {
                Mailer::send($email, 'signup_existing', 'Your patient portal account', "Someone tried to create a new patient portal account with this email address at " . hospital_name()
                    . ".\n\nIf it was you, you already have an account. Sign in, or reset your password here:\n" . self::link('/portal/forgot') . "\n\nIf it was not you, you can ignore this message.");
            }
            throw new ValidationFailed(['email' => 'An account already uses this email address. Sign in, or use "Forgotten password".']);
        }
        $verify = self::verificationRequired();
        $db = Database::instance();
        $token = bin2hex(random_bytes(32));
        [$pid, $no] = $db->transaction(function () use ($d, $email, $password, $verify, $token, $db) {
            [$pid, $no] = (new PatientService())->register([
                'first_name' => trim($d['first_name']), 'middle_name' => '', 'last_name' => trim($d['last_name']), 'sex' => $d['sex'],
                'date_of_birth' => $d['date_of_birth'], 'phone' => trim($d['phone']), 'email' => $email,
            ]);
            $db->run('UPDATE patients SET self_registered = 1 WHERE id = ?', [$pid]);
            $db->insert('patient_accounts', [
                'patient_id' => $pid, 'email' => $email, 'password_hash' => Security::hashPassword($password),
                'status' => $verify ? 'unverified' : 'active', 'source' => 'self',
                'verify_hash' => $verify ? hash('sha256', $token) : null,
                'verify_expires' => $verify ? gmdate('Y-m-d H:i:s', time() + self::VERIFY_HOURS * 3600) : null,
                'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            return [$pid, $no];
        });
        AuditLogger::log('portal.self_signup', $pid, 'patient', ['portal' => true, 'verification' => $verify]);
        if ($verify) {
            self::sendVerification($email, $d['first_name'], $token);
        } else {
            PortalAuth::login($repo->accountByPatientId($pid));
        }
        return ['patient_id' => $pid, 'patient_no' => $no, 'verify' => $verify];
    }

    public function verifyEmail(string $token): bool
    {
        $db = Database::instance();
        $acct = $db->one("SELECT * FROM patient_accounts WHERE verify_hash = ? AND verify_expires >= UTC_TIMESTAMP()", [hash('sha256', $token)]);
        if (!$acct) {
            return false;
        }
        $db->run("UPDATE patient_accounts SET email_verified_at = UTC_TIMESTAMP(), verify_hash = NULL, verify_expires = NULL,
                  status = IF(status = 'unverified', 'active', status), updated_at = UTC_TIMESTAMP() WHERE id = ?", [(int) $acct['id']]);
        AuditLogger::log('portal.email_verified', (int) $acct['patient_id'], 'patient', ['portal' => true]);
        return true;
    }

    public function resendVerification(string $email): void
    {
        $acct = (new PortalRepository())->accountByEmail(mb_strtolower(trim($email)));
        if ($acct && $acct['status'] === 'unverified' && Mailer::enabled()) {
            $token = bin2hex(random_bytes(32));
            Database::instance()->run('UPDATE patient_accounts SET verify_hash = ?, verify_expires = ? WHERE id = ?',
                [hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + self::VERIFY_HOURS * 3600), (int) $acct['id']]);
            self::sendVerification((string) $acct['email'], (string) $acct['first_name'], $token);
        }
    }

    /** Always behaves the same whether or not the address exists (no account discovery). */
    public function requestReset(string $email): void
    {
        $limiter = new RateLimiter();
        $key = 'portal:reset:' . Request::ip();
        if ($limiter->lockedFor($key) > 0) {
            return;
        }
        $limiter->hit($key, 5, 3600, 3600);
        $acct = (new PortalRepository())->accountByEmail(mb_strtolower(trim($email)));
        if (!$acct || !in_array($acct['status'], ['active', 'unverified'], true) || $acct['patient_status'] !== 'active' || !Mailer::enabled()) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        Database::instance()->run('UPDATE patient_accounts SET reset_hash = ?, reset_expires = ? WHERE id = ?',
            [hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + self::RESET_MINUTES * 60), (int) $acct['id']]);
        Mailer::send((string) $acct['email'], 'portal_reset', 'Reset your patient portal password',
            "Hello {$acct['first_name']},\n\nUse this link within " . self::RESET_MINUTES . " minutes to choose a new password for your " . hospital_name() . " patient portal:\n"
            . self::link('/portal/reset/' . $token) . "\n\nIf you did not ask for this, ignore this message — your password has not changed.");
        AuditLogger::log('portal.reset_requested', (int) $acct['patient_id'], 'patient', ['portal' => true]);
    }

    public function accountForReset(string $token): ?array
    {
        return Database::instance()->one("SELECT a.*, p.first_name, p.last_name, p.patient_no FROM patient_accounts a JOIN patients p ON p.id = a.patient_id
                                          WHERE a.reset_hash = ? AND a.reset_expires >= UTC_TIMESTAMP()", [hash('sha256', $token)]);
    }

    public function resetPassword(string $token, string $password, string $confirm): void
    {
        $acct = $this->accountForReset($token) ?? throw new RuntimeException('This reset link has expired or was already used. Ask for a new one.');
        if ($password !== $confirm) {
            throw new RuntimeException('The passwords do not match.');
        }
        if ($err = PasswordPolicy::check($password, [$acct['first_name'], $acct['last_name'], $acct['patient_no']])) {
            throw new RuntimeException($err);
        }
        // A working reset link proves control of the mailbox, so it also verifies the email address.
        Database::instance()->run("UPDATE patient_accounts SET password_hash = ?, reset_hash = NULL, reset_expires = NULL, session_version = session_version + 1,
                                   email_verified_at = COALESCE(email_verified_at, UTC_TIMESTAMP()), status = IF(status = 'unverified', 'active', status),
                                   updated_at = UTC_TIMESTAMP() WHERE id = ?", [Security::hashPassword($password), (int) $acct['id']]);
        AuditLogger::log('portal.password_reset', (int) $acct['patient_id'], 'patient', ['portal' => true]);
    }

    /** Signed-in patient sets or changes the email used to sign in and to receive reset links. */
    public function changeEmail(array $p, string $email, string $password): bool
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            throw new RuntimeException('Enter a valid email address.');
        }
        if (!password_verify($password, (string) $p['password_hash'])) {
            throw new RuntimeException('Your current password is incorrect.');
        }
        $other = (new PortalRepository())->accountByEmail($email);
        if ($other && (int) $other['patient_id'] !== (int) $p['patient_id']) {
            throw new RuntimeException('That email address is already used by another account.');
        }
        $verify = Mailer::enabled();
        $token = bin2hex(random_bytes(32));
        Database::instance()->run('UPDATE patient_accounts SET email = ?, email_verified_at = NULL, verify_hash = ?, verify_expires = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [$email, $verify ? hash('sha256', $token) : null, $verify ? gmdate('Y-m-d H:i:s', time() + self::VERIFY_HOURS * 3600) : null, (int) $p['id']]);
        AuditLogger::log('portal.email_changed', (int) $p['patient_id'], 'patient', ['portal' => true]);
        if ($verify) {
            self::sendVerification($email, (string) $p['first_name'], $token);
        }
        return $verify;
    }

    private static function sendVerification(string $email, string $first, string $token): void
    {
        Mailer::send($email, 'portal_verify', 'Confirm your email address',
            "Hello $first,\n\nPlease confirm your email address for the " . hospital_name() . " patient portal by opening this link within " . self::VERIFY_HOURS . " hours:\n"
            . self::link('/portal/verify/' . $token) . "\n\nIf you did not create an account, ignore this message.");
    }

    /** Absolute links come only from the configured app.url — never from the request's Host header (link poisoning). */
    public static function link(string $path): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');
        if ($base === '') {
            throw new RuntimeException('app.url is not set in config/env.php, so email links cannot be created safely.');
        }
        return $base . '/' . ltrim($path, '/');
    }
}
