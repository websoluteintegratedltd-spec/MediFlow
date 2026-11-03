<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Core\Config;
use MediFlow\Core\Database;

/** Hospital-configurable settings (branding, locale, contact). Loaded once per request. */
final class SettingsService
{
    private static ?array $cache = null;

    public const CURRENCIES   = ['NGN' => 'Nigerian Naira (₦)', 'USD' => 'US Dollar ($)', 'GBP' => 'Pound Sterling (£)', 'EUR' => 'Euro (€)', 'GHS' => 'Ghanaian Cedi (GH₵)', 'KES' => 'Kenyan Shilling (KSh)'];
    public const DATE_FORMATS = ['d M Y' => '03 Nov 2026', 'd/m/Y' => '03/11/2026', 'm/d/Y' => '11/03/2026', 'Y-m-d' => '2026-11-03', 'j F Y' => '3 November 2026'];

    /** Hospital profile fields: form name => [setting key, validation rules, label]. Shared by installer and settings page. */
    public static function profileFields(): array
    {
        return [
            'hospital_name'    => ['hospital.name', 'required|max:150', 'Hospital name'],
            'hospital_address' => ['hospital.address', 'required|max:255', 'Address'],
            'hospital_phone'   => ['hospital.phone', 'required|phone|max:30', 'Telephone'],
            'hospital_email'   => ['hospital.email', 'required|email|max:190', 'Email address'],
            'hospital_website' => ['hospital.website', 'url|max:190', 'Website'],
            'hospital_reg_no'  => ['hospital.registration_no', 'max:100', 'Registration details'],
            'currency'         => ['locale.currency', 'required|in:' . implode(',', array_keys(self::CURRENCIES)), 'Currency'],
            'timezone'         => ['locale.timezone', 'required|timezone', 'Time zone'],
            'date_format'      => ['locale.date_format', 'required|in:' . implode(',', array_keys(self::DATE_FORMATS)), 'Date format'],
        ];
    }

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            if (Config::isInstalled()) {
                try {
                    foreach (Database::instance()->all('SELECT `key`, `value` FROM settings') as $r) {
                        self::$cache[$r['key']] = $r['value'];
                    }
                } catch (\Throwable $e) {
                    error_log('[MediFlow settings] ' . $e->getMessage());
                }
            }
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $v = self::all()[$key] ?? null;
        return ($v === null || $v === '') ? $default : $v;
    }

    /** @param array<string, string|null> $values */
    public static function setMany(array $values, ?int $userId = null, ?Database $db = null): array
    {
        $db ??= Database::instance();
        $current = self::all();
        $changed = [];
        foreach ($values as $key => $value) {
            $value = $value === null ? null : (string) $value;
            if (($current[$key] ?? null) === $value) {
                continue;
            }
            $db->run(
                'INSERT INTO settings (`key`, `value`, updated_by, updated_at) VALUES (?, ?, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
                [$key, $value, $userId]
            );
            $changed[] = $key;
            self::$cache[$key] = $value;
        }
        return $changed;
    }
}
