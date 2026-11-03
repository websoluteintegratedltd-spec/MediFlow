<?php
declare(strict_types=1);

namespace MediFlow\Privacy;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;

/**
 * Optional, consent-based processing only. Care itself is NOT consent-based here (it rests on other lawful
 * bases the hospital documents in its record of processing), so withdrawing these never affects treatment.
 * Every change is a new ledger row (who, when, how), giving a provable consent history.
 */
final class Consents
{
    public const PURPOSES = [
        'reminders' => ['Appointment and result reminders by SMS or email', 'Practical messages about your own appointments and results.'],
        'marketing' => ['Health promotions and hospital news', 'Occasional information about services, screening days and campaigns. Never shared with third parties.'],
    ];

    /** @return array<string, array{granted:bool, method:?string, at:?string}> */
    public static function current(int $patientId): array
    {
        $out = [];
        foreach (array_keys(self::PURPOSES) as $p) {
            $row = Database::instance()->one('SELECT granted, method, created_at FROM patient_consents WHERE patient_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1', [$patientId, $p]);
            $out[$p] = ['granted' => (bool) ($row['granted'] ?? false), 'method' => $row['method'] ?? null, 'at' => $row['created_at'] ?? null];
        }
        return $out;
    }

    public static function history(int $patientId): array
    {
        return Database::instance()->all(
            "SELECT c.*, CONCAT(u.first_name, ' ', u.last_name) AS recorded_by_name FROM patient_consents c LEFT JOIN users u ON u.id = c.recorded_by
             WHERE c.patient_id = ? ORDER BY c.id DESC LIMIT 50",
            [$patientId]
        );
    }

    /** Record only real changes (no duplicate rows when nothing changed). */
    public static function set(int $patientId, string $purpose, bool $granted, string $method, ?string $notes = null): bool
    {
        if (!isset(self::PURPOSES[$purpose])) {
            return false;
        }
        if (self::current($patientId)[$purpose]['granted'] === $granted && self::current($patientId)[$purpose]['at'] !== null) {
            return false;
        }
        Database::instance()->insert('patient_consents', [
            'patient_id' => $patientId, 'purpose' => $purpose, 'granted' => $granted ? 1 : 0, 'method' => $method,
            'recorded_by' => in_array($method, ['portal', 'email_link'], true) ? null : Auth::id(),
            'notes' => $notes ? mb_substr($notes, 0, 255) : null, 'created_at' => now_utc(),
        ]);
        AuditLogger::log($granted ? 'privacy.consent_given' : 'privacy.consent_withdrawn', $patientId, 'patient', ['purpose' => $purpose, 'method' => $method]);
        return true;
    }

    /** Stateless unsubscribe link for future emails/SMS: /unsubscribe/{patientId}/{signature}. */
    public static function unsubscribeSignature(int $patientId): string
    {
        return substr(hash_hmac('sha256', 'unsubscribe|' . $patientId, (string) Config::get('app.key', '')), 0, 32);
    }

    public static function unsubscribeUrl(int $patientId): string
    {
        return \MediFlow\Billing\PaystackService::absoluteUrl('/unsubscribe/' . $patientId . '/' . self::unsubscribeSignature($patientId));
    }
}
