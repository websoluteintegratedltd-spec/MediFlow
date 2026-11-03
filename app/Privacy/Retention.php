<?php
declare(strict_types=1);

namespace MediFlow\Privacy;

use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;

/**
 * Retention housekeeping. Deliberately conservative:
 *  - AUTOMATIC deletion applies only to short-lived operational data (rate-limit counters, expired sessions,
 *    old read notifications, old payment-webhook and licence-check logs).
 *  - Clinical records, patients, billing and the audit log are NEVER deleted automatically. A review report
 *    lists records past the hospital's review period so a person can decide lawfully what to do.
 */
final class Retention
{
    /** @return array<string,int> what was removed */
    public static function housekeeping(): array
    {
        $db = Database::instance();
        $opDays = max(7, (int) setting('retention.operational_days', '90'));
        $notifDays = max(30, (int) setting('retention.notifications_days', '180'));
        $done = [
            'rate_limit_counters' => $db->run("DELETE FROM rate_limits WHERE window_start < UTC_TIMESTAMP() - INTERVAL 1 DAY AND (locked_until IS NULL OR locked_until < UTC_TIMESTAMP())")->rowCount(),
            'read_portal_notifications' => $db->run('DELETE FROM portal_notifications WHERE read_at IS NOT NULL AND created_at < UTC_TIMESTAMP() - INTERVAL ? DAY', [$notifDays])->rowCount(),
            'payment_webhook_log' => $db->run('DELETE FROM paystack_events WHERE received_at < UTC_TIMESTAMP() - INTERVAL ? DAY', [$opDays])->rowCount(),
            'licence_check_log' => $db->run('DELETE FROM licence_checks WHERE created_at < UTC_TIMESTAMP() - INTERVAL ? DAY', [$opDays])->rowCount(),
            'expired_password_resets' => $db->run('DELETE FROM password_resets WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY')->rowCount(),
            'expired_sessions' => self::purgeSessions(),
            'old_update_packages' => self::purgeOldPackages($opDays),
        ];
        AuditLogger::log('privacy.housekeeping', null, 'retention', $done);
        return $done;
    }

    /** Patients with no activity for longer than the review period (decision support only — nothing is deleted). */
    public static function reviewReport(): array
    {
        $years = max(1, (int) setting('retention.patient_review_years', '10'));
        return Database::instance()->all(
            "SELECT p.id, p.patient_no, p.first_name, p.last_name, p.status, p.created_at,
                    GREATEST(p.updated_at, COALESCE((SELECT MAX(a.starts_at) FROM appointments a WHERE a.patient_id = p.id), p.created_at),
                             COALESCE((SELECT MAX(c.started_at) FROM consultations c WHERE c.patient_id = p.id), p.created_at)) AS last_activity
             FROM patients p
             HAVING last_activity < UTC_TIMESTAMP() - INTERVAL ? YEAR
             ORDER BY last_activity LIMIT 500",
            [$years]
        );
    }

    private static function purgeSessions(): int
    {
        $n = 0;
        $max = (int) Config::get('session.absolute_timeout', 43200);
        foreach (glob(Config::storagePath('sessions') . '/sess_*') ?: [] as $f) {
            if (filemtime($f) < time() - $max && @unlink($f)) {
                $n++;
            }
        }
        return $n;
    }

    private static function purgeOldPackages(int $days): int
    {
        $n = 0;
        foreach (glob(Config::storagePath('updates') . '/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - $days * 86400 && @unlink($f)) {
                $n++;
            }
        }
        return $n;
    }
}
