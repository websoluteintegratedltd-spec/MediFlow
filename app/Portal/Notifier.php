<?php
declare(strict_types=1);

namespace MediFlow\Portal;

use MediFlow\Core\Database;

/**
 * In-portal notifications for patients who have a portal account. Text is deliberately generic
 * ("Your results are ready") — never result values or diagnoses — because notifications may later be
 * relayed by SMS/email, which are not secure channels. Failures never affect the calling workflow.
 */
final class Notifier
{
    public static function patient(int $patientId, string $type, string $title, ?string $body = null, ?string $link = null): void
    {
        try {
            $db = Database::instance();
            if (!$db->value("SELECT 1 FROM patient_accounts WHERE patient_id = ? AND status <> 'disabled'", [$patientId])) {
                return;
            }
            $db->insert('portal_notifications', [
                'patient_id' => $patientId, 'type' => mb_substr($type, 0, 40), 'title' => mb_substr($title, 0, 150),
                'body' => $body !== null ? mb_substr($body, 0, 255) : null, 'link' => $link, 'created_at' => now_utc(),
            ]);
        } catch (\Throwable $e) {
            error_log('[MediFlow portal notify] ' . $e->getMessage());
        }
    }
}
