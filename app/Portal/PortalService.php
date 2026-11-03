<?php
declare(strict_types=1);

namespace MediFlow\Portal;

use MediFlow\Auth\Auth;
use MediFlow\Auth\PasswordPolicy;
use MediFlow\Auth\RateLimiter;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Security;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Sequence;
use RuntimeException;

/**
 * Portal account lifecycle and patient self-service actions.
 *
 * Activation without email: staff generate a one-time activation code (shown once, printed for the patient).
 * The patient proves identity with patient number + code (+ date of birth when on file), then sets a password.
 * Codes are stored only as an HMAC, expire after 72 hours, are single-use and rate-limited.
 */
final class PortalService
{
    public const ACTIVATION_HOURS = 72;
    public const REQUEST_TYPES = [
        'access' => 'A copy of my personal information', 'correction' => 'Correct inaccurate information',
        'deletion' => 'Delete my information (where the law allows)', 'portability' => 'Transfer my information to another provider',
        'objection' => 'Object to or restrict a use of my information', 'other' => 'Other question about my information',
    ];

    public function __construct(private ?PortalRepository $repo = null)
    {
        $this->repo ??= new PortalRepository();
    }

    // ---------- staff side ----------

    /** Create or re-issue an activation code. Returns the plain code (shown once). */
    public function invite(array $patient): string
    {
        if ($patient['status'] !== 'active') {
            throw new RuntimeException('Portal access can only be given to active patient records.');
        }
        $code = self::readableCode();
        $db = $this->repo->db();
        $existing = $this->repo->accountByPatientId((int) $patient['id']);
        $expires = gmdate('Y-m-d H:i:s', time() + self::ACTIVATION_HOURS * 3600);
        if ($existing) {
            // Re-issuing doubles as "reset password": the old password stops working and all portal sessions end.
            $db->run(
                "UPDATE patient_accounts SET status = 'invited', password_hash = NULL, activation_hash = ?, activation_expires = ?,
                 session_version = session_version + 1, invited_by = ?, disabled_reason = NULL, updated_at = UTC_TIMESTAMP() WHERE id = ?",
                [self::hashCode($code), $expires, Auth::id(), (int) $existing['id']]
            );
        } else {
            $db->insert('patient_accounts', [
                'patient_id' => (int) $patient['id'], 'status' => 'invited', 'activation_hash' => self::hashCode($code),
                'activation_expires' => $expires, 'invited_by' => Auth::id(), 'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
        }
        AuditLogger::log($existing ? 'portal.access_reissued' : 'portal.invited', (int) $patient['id'], 'patient');
        return $code;
    }

    public function disable(array $patient, string $reason): void
    {
        $acct = $this->repo->accountByPatientId((int) $patient['id']) ?? throw new RuntimeException('This patient has no portal account.');
        if (mb_strlen(trim($reason)) < 3) {
            throw new RuntimeException('Give a reason.');
        }
        $this->repo->db()->run(
            "UPDATE patient_accounts SET status = 'disabled', activation_hash = NULL, session_version = session_version + 1, disabled_reason = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?",
            [mb_substr(trim($reason), 0, 255), (int) $acct['id']]
        );
        AuditLogger::log('portal.disabled', (int) $patient['id'], 'patient');
    }

    // ---------- patient side ----------

    /** Verify identity + code and set the first password. */
    public function activate(string $patientNo, string $code, string $dob, string $password, string $confirm): void
    {
        $limiter = new RateLimiter();
        $key = 'portal:activate:' . Request::ip();
        if ($limiter->lockedFor($key) > 0) {
            throw new RuntimeException('Too many attempts. Please wait 15 minutes, or ask the hospital for help.');
        }
        $acct = $this->repo->accountByPatientNo(strtoupper(trim($patientNo)));
        $codeOk = $acct && $acct['status'] === 'invited' && $acct['activation_hash']
            && hash_equals((string) $acct['activation_hash'], self::hashCode($code))
            && $acct['activation_expires'] >= now_utc() && $acct['patient_status'] === 'active';
        $dobOk = $acct && (!$acct['date_of_birth'] || $acct['date_of_birth'] === $dob);
        if (!$codeOk || !$dobOk) {
            $limiter->hit($key, 8, 900, 900);
            AuditLogger::log('portal.activation_failed', $acct ? (int) $acct['patient_id'] : null, $acct ? 'patient' : null, ['portal' => true]);
            throw new RuntimeException('Those details do not match an active invitation. Check the patient number, date of birth and code, or ask the hospital for a new code.');
        }
        if ($password !== $confirm) {
            throw new RuntimeException('The passwords do not match.');
        }
        if ($err = PasswordPolicy::check($password, [$acct['first_name'], $acct['last_name'], $acct['patient_no']])) {
            throw new RuntimeException($err);
        }
        $this->repo->db()->run(
            "UPDATE patient_accounts SET status = 'active', password_hash = ?, activation_hash = NULL, activation_expires = NULL, updated_at = UTC_TIMESTAMP() WHERE id = ?",
            [Security::hashPassword($password), (int) $acct['id']]
        );
        $limiter->clear($key);
        AuditLogger::log('portal.activated', (int) $acct['patient_id'], 'patient', ['portal' => true]);
        PortalAuth::login($this->repo->accountByPatientId((int) $acct['patient_id']));
    }

    public function changePassword(array $p, string $current, string $new, string $confirm): void
    {
        if (!password_verify($current, (string) $p['password_hash'])) {
            throw new RuntimeException('Your current password is incorrect.');
        }
        if ($new !== $confirm) {
            throw new RuntimeException('The new passwords do not match.');
        }
        if ($err = PasswordPolicy::check($new, [$p['first_name'], $p['last_name'], $p['patient_no']])) {
            throw new RuntimeException($err);
        }
        $this->repo->setPassword((int) $p['id'], Security::hashPassword($new), true);
        AuditLogger::log('portal.password_changed', (int) $p['patient_id'], 'patient', ['portal' => true]);
        PortalAuth::login($this->repo->accountByPatientId((int) $p['patient_id']));
    }

    public function requestAppointment(int $pid, array $d): int
    {
        if ($this->repo->pendingRequestCount($pid) >= 3) {
            throw new RuntimeException('You already have 3 requests waiting. The hospital will contact you; you can withdraw a request if plans change.');
        }
        $today = local_now()->format('Y-m-d');
        if (!valid_date($d['preferred_date']) || $d['preferred_date'] < $today || $d['preferred_date'] > local_now()->modify('+6 months')->format('Y-m-d')) {
            throw new RuntimeException('Choose a preferred date between today and six months ahead.');
        }
        $dept = $d['department_id'] !== '' ? (int) $d['department_id'] : null;
        if ($dept && !$this->repo->db()->value('SELECT 1 FROM departments WHERE id = ? AND is_active = 1', [$dept])) {
            throw new RuntimeException('Choose a valid department.');
        }
        $id = $this->repo->db()->insert('appointment_requests', [
            'patient_id' => $pid, 'department_id' => $dept, 'preferred_date' => $d['preferred_date'],
            'preferred_time' => in_array($d['preferred_time'], ['morning', 'afternoon', 'any'], true) ? $d['preferred_time'] : 'any',
            'reason' => mb_substr(trim((string) $d['reason']), 0, 255) ?: null, 'created_at' => now_utc(),
        ]);
        AuditLogger::log('portal.appointment_requested', $pid, 'patient', ['request_id' => $id, 'portal' => true]);
        return $id;
    }

    public function withdrawRequest(int $pid, int $id): void
    {
        $r = $this->repo->appointmentRequest($pid, $id) ?? throw new RuntimeException('Request not found.');
        if ($r['status'] !== 'pending') {
            throw new RuntimeException('This request has already been handled.');
        }
        $this->repo->db()->run("UPDATE appointment_requests SET status = 'withdrawn', handled_at = UTC_TIMESTAMP() WHERE id = ?", [$id]);
        AuditLogger::log('portal.request_withdrawn', $pid, 'patient', ['request_id' => $id, 'portal' => true]);
    }

    /** Patients may cancel their own scheduled appointments up to 2 hours before. */
    public function cancelAppointment(int $pid, int $id, string $reason): void
    {
        $a = $this->repo->appointment($pid, $id) ?? throw new RuntimeException('Appointment not found.');
        if ($a['status'] !== 'scheduled') {
            throw new RuntimeException('This appointment can no longer be cancelled online. Please call the hospital.');
        }
        if ($a['starts_at'] < gmdate('Y-m-d H:i:s', time() + 2 * 3600)) {
            throw new RuntimeException('Appointments within the next 2 hours cannot be cancelled online. Please call the hospital.');
        }
        $this->repo->db()->run(
            "UPDATE appointments SET status = 'cancelled', cancel_reason = ?, cancelled_at = UTC_TIMESTAMP(), updated_at = UTC_TIMESTAMP() WHERE id = ? AND patient_id = ?",
            ['Cancelled by patient online' . (trim($reason) !== '' ? ': ' . mb_substr(trim($reason), 0, 200) : ''), $id, $pid]
        );
        AuditLogger::log('appointment.cancelled', $id, 'appointment', ['by' => 'patient_portal']);
    }

    public function submitDataRequest(int $pid, string $type, string $details, string $channel = 'portal'): int
    {
        if (!isset(self::REQUEST_TYPES[$type])) {
            throw new RuntimeException('Choose the type of request.');
        }
        if (mb_strlen(trim($details)) < 10) {
            throw new RuntimeException('Describe your request (at least 10 characters).');
        }
        $open = (int) $this->repo->db()->value("SELECT COUNT(*) FROM data_requests WHERE patient_id = ? AND status IN ('open','in_progress')", [$pid]);
        if ($channel === 'portal' && $open >= 5) {
            throw new RuntimeException('You have 5 open requests. Please wait for a response before sending more.');
        }
        $db = $this->repo->db();
        $id = $db->transaction(fn () => $db->insert('data_requests', [
            'ref' => 'DSR-' . str_pad((string) Sequence::next('data_request', $db), 5, '0', STR_PAD_LEFT),
            'patient_id' => $pid, 'type' => $type, 'details' => mb_substr(trim($details), 0, 5000), 'channel' => $channel,
            'due_date' => local_now()->modify('+' . max(1, (int) setting('privacy.request_days', '30')) . ' days')->format('Y-m-d'),
            'created_at' => now_utc(), 'updated_at' => now_utc(),
        ]));
        AuditLogger::log('privacy.request_received', $pid, 'patient', ['request_id' => $id, 'type' => $type, 'channel' => $channel]);
        return $id;
    }

    // ---------- helpers ----------

    /** e.g. "K7MX-2QPD-9H": 10 chars from an unambiguous alphabet (~50 bits). */
    public static function readableCode(): string
    {
        $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $s = '';
        for ($i = 0; $i < 10; $i++) {
            $s .= $alpha[random_int(0, strlen($alpha) - 1)];
        }
        return substr($s, 0, 4) . '-' . substr($s, 4, 4) . '-' . substr($s, 8);
    }

    public static function hashCode(string $code): string
    {
        $norm = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        return hash_hmac('sha256', 'portal-activation|' . $norm, (string) Config::get('app.key', ''));
    }
}
