<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Core\Config;
use RuntimeException;

/**
 * AES-256-GCM encryption for secrets that must live in the database (e.g. the Paystack secret key),
 * keyed from this installation's app key in config/env.php. A database dump alone cannot reveal them.
 */
final class Crypto
{
    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed.');
        }
        return 'v1:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(?string $stored): ?string
    {
        if (!$stored || !str_starts_with($stored, 'v1:')) {
            return null;
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    private static function key(): string
    {
        $k = base64_decode((string) Config::get('app.key', ''), true);
        if (!$k || strlen($k) < 32) {
            throw new RuntimeException('Application key missing or invalid in config/env.php.');
        }
        return hash('sha256', 'mediflow-settings|' . $k, true);
    }
}
