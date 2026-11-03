<?php
declare(strict_types=1);

namespace WSL;

/** Licence records and signed licence tokens. Licence keys are stored only as SHA-256 hashes. */
final class Licences
{
    public static function newKey(): string
    {
        $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $g = [];
        for ($i = 0; $i < 4; $i++) {
            $s = '';
            for ($j = 0; $j < 4; $j++) {
                $s .= $alpha[random_int(0, 31)];
            }
            $g[] = $s;
        }
        return 'MFL-' . implode('-', $g);
    }

    public static function hashKey(string $key): string
    {
        return hash('sha256', strtoupper(trim($key)));
    }

    public static function find(int $id): ?array
    {
        $r = q('SELECT l.*, p.code AS plan_code, p.name AS plan_name, p.user_limit AS plan_user_limit, p.modules AS plan_modules
                FROM licences l JOIN plans p ON p.id = l.plan_id WHERE l.id = ?', [$id])->fetch();
        return $r ?: null;
    }

    public static function byKey(string $installationId, string $key): ?array
    {
        $r = q('SELECT l.*, p.code AS plan_code, p.name AS plan_name, p.user_limit AS plan_user_limit, p.modules AS plan_modules
                FROM licences l JOIN plans p ON p.id = l.plan_id WHERE l.key_hash = ? AND l.installation_id = ?', [self::hashKey($key), $installationId])->fetch();
        return $r ?: null;
    }

    /** The signed licence an installation verifies offline. Contains no secrets except its own key reference. */
    public static function token(array $l, string $plainKey = ''): string
    {
        $modules = array_values(array_filter(array_map('trim', explode(',', (string) ($l['modules'] ?: $l['plan_modules'])))));
        return Signature::sign([
            'type' => 'mediflow.licence',
            'licence_id' => $l['licence_ref'],
            'licence_key' => $plainKey,
            'installation_id' => $l['installation_id'],
            'hospital_name' => $l['hospital_name'],
            'plan' => $l['plan_code'],
            'plan_name' => $l['plan_name'],
            'modules' => $modules,
            'user_limit' => (int) ($l['user_limit'] ?? $l['plan_user_limit']),
            'starts_on' => $l['starts_on'],
            'expires_on' => $l['expires_on'],
            'grace_days' => (int) $l['grace_days'],
            'support_until' => $l['support_until'] ?: $l['expires_on'],
            'status' => $l['status'],
            'issued_at' => gmdate('c'),
        ], signing_key());
    }

    /** Updates are included while the licence is active, within its grace period, and support has not ended. */
    public static function updatesAllowed(array $l): bool
    {
        $today = gmdate('Y-m-d');
        $graceEnd = date('Y-m-d', strtotime($l['expires_on'] . ' +' . (int) $l['grace_days'] . ' days'));
        return $l['status'] === 'active' && $l['starts_on'] <= $today && $graceEnd >= $today
            && (!$l['support_until'] || $l['support_until'] >= $today);
    }
}
