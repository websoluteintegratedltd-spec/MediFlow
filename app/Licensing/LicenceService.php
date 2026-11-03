<?php
declare(strict_types=1);

namespace MediFlow\Licensing;

use DateTimeImmutable;
use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\SettingsService;
use RuntimeException;

/**
 * Licence state for THIS installation.
 *
 * Safety rules (contractual, and enforced in code):
 *  - No licence state ever deletes, encrypts, hides or blocks patient records, clinical work, billing or
 *    data export. MediFlow keeps working when the licence server is offline or the licence has lapsed.
 *  - A lapsed or suspended licence pauses software updates only (shown openly with the reason and dates).
 *    It never stops staff accounts being created: a hospital must always be able to add a replacement
 *    nurse or doctor.
 *  - The plan's staff-account limit (from the most recent valid licence) is checked when creating or
 *    re-activating accounts only; existing accounts are never disabled.
 */
final class LicenceService
{
    public const EXPIRY_WARNING_DAYS = 30;
    public const DEFAULT_GRACE_DAYS = 30;

    public static function publicKeyPath(): string
    {
        return MF_ROOT . '/config/licence_public.pem';
    }

    public static function publicKey(): ?string
    {
        $p = self::publicKeyPath();
        return is_file($p) ? (string) file_get_contents($p) : null;
    }

    /**
     * @return array{state:string, label:string, message:string, licence:?array, days_left:?int,
     *               updates_allowed:bool, user_limit:?int}
     */
    public static function status(): array
    {
        $base = ['licence' => null, 'days_left' => null, 'updates_allowed' => false, 'user_limit' => null];
        $key = self::publicKey();
        if ($key === null) {
            return $base + ['state' => 'no_key', 'label' => 'Not configured', 'message' => 'The Web Solute licence verification key is not installed in this copy of MediFlow. Licensing and signed updates are unavailable; everything else works normally.'];
        }
        $token = (string) setting('licence.token', '');
        if ($token === '') {
            return $base + ['state' => 'unlicensed', 'label' => 'No licence installed', 'message' => 'Enter the licence provided by Web Solute Integrated Ltd. All clinical and administrative features keep working; software updates need a licence.'];
        }
        $lic = Signature::verify($token, $key);
        if ($lic === null || ($lic['type'] ?? '') !== 'mediflow.licence') {
            return $base + ['state' => 'invalid', 'label' => 'Invalid licence', 'message' => 'The stored licence could not be verified. Contact Web Solute for a replacement. MediFlow keeps working; updates are paused.'];
        }
        if (($lic['installation_id'] ?? '') !== (string) Config::get('app.installation_id')) {
            return $base + ['state' => 'invalid', 'label' => 'Licence for another installation', 'licence' => $lic, 'message' => 'This licence was issued for a different installation ID. Contact Web Solute.'];
        }
        $today = local_now()->format('Y-m-d');
        $daysLeft = (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable((string) $lic['expires_on']))->format('%r%a');
        $grace = (int) ($lic['grace_days'] ?? self::DEFAULT_GRACE_DAYS);
        $supportOk = empty($lic['support_until']) || $lic['support_until'] >= $today;
        $limit = isset($lic['user_limit']) && (int) $lic['user_limit'] > 0 ? (int) $lic['user_limit'] : null;
        $common = ['licence' => $lic, 'days_left' => $daysLeft, 'user_limit' => $limit];

        if (($lic['status'] ?? 'active') === 'suspended') {
            return $common + ['state' => 'suspended', 'label' => 'Suspended', 'updates_allowed' => false,
                'message' => 'This licence has been suspended by Web Solute. Patient care, records, staff accounts and exports are NOT affected. Software updates are paused until it is resolved.'];
        }
        if ($lic['starts_on'] > $today) {
            return $common + ['state' => 'not_started', 'label' => 'Starts ' . $lic['starts_on'], 'updates_allowed' => false, 'message' => 'The licence period has not started yet.'];
        }
        if ($daysLeft >= 0) {
            $warn = $daysLeft <= self::EXPIRY_WARNING_DAYS;
            return $common + ['state' => $warn ? 'expiring' : 'active', 'label' => $warn ? "Expires in $daysLeft day(s)" : 'Active',
                'updates_allowed' => $supportOk,
                'message' => $warn ? 'The licence expires on ' . $lic['expires_on'] . '. Renew with Web Solute to keep receiving updates.' : 'Licensed until ' . $lic['expires_on'] . '.'];
        }
        if (-$daysLeft <= $grace) {
            return $common + ['state' => 'grace', 'label' => 'Expired — grace period', 'updates_allowed' => $supportOk,
                'message' => 'The licence expired on ' . $lic['expires_on'] . '. Grace period: ' . ($grace + $daysLeft) . ' day(s) left. Nothing is restricted yet.'];
        }
        return $common + ['state' => 'expired', 'label' => 'Expired', 'updates_allowed' => false,
            'message' => 'The licence expired on ' . $lic['expires_on'] . '. Patient care, records, staff accounts and exports continue normally. Software updates are paused until renewal.'];
    }

    /** Verify and store a licence token (pasted by an administrator or fetched online). */
    public static function install(string $token, bool $online = false): array
    {
        $key = self::publicKey() ?? throw new RuntimeException('The licence verification key is not installed.');
        $lic = Signature::verify(trim($token), $key);
        if ($lic === null || ($lic['type'] ?? '') !== 'mediflow.licence') {
            throw new RuntimeException('This is not a valid MediFlow licence (signature check failed).');
        }
        if (($lic['installation_id'] ?? '') !== (string) Config::get('app.installation_id')) {
            throw new RuntimeException('This licence was issued for installation ' . ($lic['installation_id'] ?? '?') . ', not this one (' . Config::get('app.installation_id') . ').');
        }
        SettingsService::setMany(['licence.token' => trim($token), 'licence.key' => (string) ($lic['licence_key'] ?? setting('licence.key', ''))], Auth::id());
        AuditLogger::log('licence.installed', null, 'licence', ['licence_id' => $lic['licence_id'] ?? null, 'plan' => $lic['plan'] ?? null, 'expires_on' => $lic['expires_on'] ?? null, 'online' => $online]);
        return $lic;
    }

    /** Ask Web Solute for the current signed licence. Never required for MediFlow to run. */
    public static function refreshOnline(?WebSoluteClient $client = null): array
    {
        $client ??= new WebSoluteClient();
        try {
            $res = $client->post('/api/v1/licence/check');
            $lic = self::install((string) ($res['token'] ?? ''), true);
            self::logCheck('licence', 'ok', 'Licence ' . ($lic['plan'] ?? '') . ' until ' . ($lic['expires_on'] ?? ''));
            SettingsService::setMany(['licence.last_online_check' => now_utc()], Auth::id());
            return $lic;
        } catch (\Throwable $e) {
            self::logCheck('licence', 'failed', $e->getMessage());
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage());
        }
    }

    /** Staff-account limit check, used only when creating or re-activating accounts. */
    public static function assertCanAddStaff(): void
    {
        $s = self::status();
        if ($s['user_limit'] !== null) {
            $active = (int) Database::instance()->value(
                "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.is_staff = 1 AND u.status = 'active' AND u.deleted_at IS NULL"
            );
            if ($active >= $s['user_limit']) {
                throw new RuntimeException("Your licence allows {$s['user_limit']} active staff accounts and all are in use. Deactivate an account you no longer need, or ask Web Solute to upgrade the plan.");
            }
        }
    }

    public static function logCheck(string $kind, string $outcome, string $detail): void
    {
        try {
            Database::instance()->insert('licence_checks', [
                'kind' => $kind, 'outcome' => mb_substr($outcome, 0, 40), 'detail' => mb_substr($detail, 0, 255),
                'checked_by' => Auth::id(), 'created_at' => now_utc(),
            ]);
        } catch (\Throwable) {
        }
    }
}
