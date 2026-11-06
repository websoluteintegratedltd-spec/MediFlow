<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Core\Config;
use MediFlow\Core\Database;

/**
 * Outgoing email, without libraries. Transports (Hospital settings → Email):
 *  - off  : nothing is sent (default until the hospital configures email); attempts are logged as "skipped";
 *  - mail : PHP mail(), i.e. the cPanel server's own mail system;
 *  - smtp : any SMTP server (cPanel mailbox, Google Workspace, Zoho, Mailgun …), STARTTLS/SSL + AUTH LOGIN;
 *  - log  : writes the full message to storage/logs/mail-YYYY-MM.log instead of sending (testing only).
 * Plain text only. Messages never contain clinical details — they tell patients to sign in instead.
 * A failure never breaks the action that triggered it; it is recorded in mail_log for the administrator.
 */
final class Mailer
{
    public const TRANSPORTS = ['off' => 'Off (no emails)', 'mail' => 'Server mail (PHP mail)', 'smtp' => 'SMTP server', 'log' => 'Write to log file (testing only)'];

    public static function enabled(): bool
    {
        return in_array((string) setting('mail.transport', 'off'), ['mail', 'smtp', 'log'], true) && self::fromAddress() !== '';
    }

    public static function fromAddress(): string
    {
        $a = (string) (setting('mail.from_address') ?: setting('hospital.email') ?: '');
        return filter_var($a, FILTER_VALIDATE_EMAIL) ? $a : '';
    }

    /** @return bool true when the message was handed to the transport */
    public static function send(string $to, string $template, string $subject, string $body): bool
    {
        $subject = self::clean($subject);
        $transport = (string) setting('mail.transport', 'off');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            self::log($to, $template, $subject, 'failed', 'Invalid recipient address');
            return false;
        }
        if (!self::enabled()) {
            self::log($to, $template, $subject, 'skipped', 'Email is not configured');
            return false;
        }
        $fromName = self::clean((string) (setting('mail.from_name') ?: hospital_name()));
        $from = self::fromAddress();
        $body = str_replace(["\r\n", "\r"], "\n", $body) . "\n\n--\n" . hospital_name()
            . (setting('hospital.phone') ? ' · ' . setting('hospital.phone') : '') . "\nThis is an automated message. Do not reply with personal medical information.\n";
        $headers = [
            'From' => self::encodeName($fromName) . " <$from>",
            'Reply-To' => $from,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
            'X-Mailer' => 'MediFlow',
        ];
        try {
            match ($transport) {
                'mail' => self::viaMail($to, $subject, $body, $headers),
                'smtp' => (new SmtpClient(
                    (string) setting('mail.smtp_host'), (int) setting('mail.smtp_port', '587'), (string) setting('mail.smtp_encryption', 'tls'),
                    (string) setting('mail.smtp_username', ''), (string) (Crypto::decrypt((string) setting('mail.smtp_password_enc', '')) ?? '')
                ))->send($from, $to, self::encodeHeader($subject), $body, $headers),
                'log' => self::viaLog($to, $subject, $body, $headers),
            };
        } catch (\Throwable $e) {
            self::log($to, $template, $subject, 'failed', $e->getMessage());
            error_log('[MediFlow mail] ' . $e->getMessage());
            return false;
        }
        self::log($to, $template, $subject, 'sent', null);
        return true;
    }

    private static function viaMail(string $to, string $subject, string $body, array $headers): void
    {
        $h = '';
        foreach ($headers as $k => $v) {
            $h .= "$k: $v\r\n";
        }
        if (!@mail($to, self::encodeHeader($subject), $body, rtrim($h), '-f' . self::fromAddress())) {
            throw new \RuntimeException('The server did not accept the message (PHP mail() returned false). Try SMTP instead.');
        }
    }

    private static function viaLog(string $to, string $subject, string $body, array $headers): void
    {
        $line = "==== " . gmdate('c') . " UTC\nTo: $to\nSubject: $subject\n";
        foreach ($headers as $k => $v) {
            $line .= "$k: $v\n";
        }
        file_put_contents(Config::storagePath('logs') . '/mail-' . gmdate('Y-m') . '.log', $line . "\n" . $body . "\n", FILE_APPEND | LOCK_EX);
    }

    private static function log(string $to, string $template, string $subject, string $status, ?string $error): void
    {
        try {
            Database::instance()->insert('mail_log', [
                'recipient' => mb_substr($to, 0, 190), 'template' => $template, 'subject' => mb_substr($subject, 0, 190),
                'status' => $status, 'error' => $error ? mb_substr($error, 0, 255) : null, 'created_at' => now_utc(),
            ]);
        } catch (\Throwable) {
            // logging must never break the caller
        }
    }

    /** Header-injection protection: no line breaks in anything that becomes a header. */
    private static function clean(string $s): string
    {
        return trim(preg_replace('/[\r\n\t]+/', ' ', $s));
    }

    private static function encodeHeader(string $s): string
    {
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private static function encodeName(string $s): string
    {
        return preg_match('/[^\x20-\x7E]/', $s) ? self::encodeHeader($s) : '"' . str_replace(['"', '\\'], '', $s) . '"';
    }
}
