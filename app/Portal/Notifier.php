<?php
declare(strict_types=1);

namespace MediFlow\Portal;

use MediFlow\Core\Database;
use MediFlow\Privacy\Consents;
use MediFlow\Services\Mailer;

/**
 * Patient notifications: an in-portal notice (for patients with a portal account) and, when the hospital has set up
 * email AND the patient agreed to reminders, a short email. Text is deliberately generic ("Your results are ready") —
 * never result values or diagnoses — because email is not a secure channel. Failures never affect the calling workflow.
 */
final class Notifier
{
    /** Types that may also be emailed. */
    private const EMAIL_TYPES = ['appointment', 'appointment_request', 'lab_results', 'bill', 'data_request', 'document'];

    public static function patient(int $patientId, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        try {
            $db = Database::instance();
            $acct = $db->one("SELECT email, email_verified_at, status FROM patient_accounts WHERE patient_id = ? AND status <> 'disabled'", [$patientId]);
            if ($acct) {
                $db->insert('portal_notifications', [
                    'patient_id' => $patientId, 'type' => mb_substr($type, 0, 40), 'title' => mb_substr($title, 0, 150),
                    'body' => $body !== null ? mb_substr($body, 0, 255) : null, 'link' => $link, 'created_at' => now_utc(),
                ]);
            }
            self::email($patientId, $type, $title, $body, $acct ? $link : null, $acct);
        } catch (\Throwable $e) {
            error_log('[MediFlow portal notify] ' . $e->getMessage());
        }
    }

    private static function email(int $patientId, string $type, string $title, ?string $body, ?string $link, ?array $acct): void
    {
        if (!in_array($type, self::EMAIL_TYPES, true) || !Mailer::enabled()) {
            return;
        }
        if ($type === 'appointment' && setting('mail.appointment_emails', '1') !== '1') {
            return;
        }
        if (!(Consents::current($patientId)['reminders']['granted'] ?? false)) {
            return; // only patients who agreed to reminders by email/SMS
        }
        $p = Database::instance()->one('SELECT first_name, email, status FROM patients WHERE id = ?', [$patientId]);
        if (!$p || $p['status'] !== 'active') {
            return;
        }
        // Prefer the confirmed sign-in email; otherwise the email on the patient record.
        $to = ($acct && $acct['email'] && $acct['email_verified_at']) ? $acct['email'] : (string) $p['email'];
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $text = "Hello {$p['first_name']},\n\n$title." . ($body ? "\n$body" : '');
        if ($link) {
            $text .= "\n\nSign in to your patient portal for details:\n" . PatientAccounts::link($link);
        }
        $text .= "\n\nYou receive these messages because you agreed to appointment and result reminders. You can change this in the patient portal or at the front desk.";
        Mailer::send($to, 'notify_' . $type, $title, $text);
    }
}
