<?php
declare(strict_types=1);

namespace WSL;

// Identical copy of MediFlow app/Licensing/Signature.php (different namespace). Keep the two in sync.

/**
 * Signed tokens: base64url(canonical JSON) "." base64url(ECDSA P-256 / SHA-256 signature).
 *
 * Web Solute signs with a PRIVATE key that never leaves its licensing server; every installation ships
 * only the PUBLIC key (config/licence_public.pem). A hospital can therefore verify a licence or an update
 * manifest completely offline, and nobody — including the hospital — can forge or alter one.
 * OpenSSL is used (not libsodium) because it is available on virtually every cPanel host.
 */
final class Signature
{
    public static function canonical(array $data): string
    {
        $sort = static function (array $a) use (&$sort): array {
            ksort($a);
            foreach ($a as $k => $v) {
                if (is_array($v) && !array_is_list($v)) {
                    $a[$k] = $sort($v);
                }
            }
            return $a;
        };
        return json_encode($sort($data), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @param \OpenSSLAsymmetricKey|string $privateKey a loaded key, or an unencrypted PEM string */
    public static function sign(array $payload, \OpenSSLAsymmetricKey|string $privateKey): string
    {
        $json = self::canonical($payload);
        $key = $privateKey instanceof \OpenSSLAsymmetricKey ? $privateKey : openssl_pkey_get_private($privateKey);
        if (!$key || !openssl_sign($json, $sig, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Signing failed: invalid private key.');
        }
        return self::b64($json) . '.' . self::b64($sig);
    }

    /** @return array|null the payload if (and only if) the signature is valid */
    public static function verify(string $token, string $publicKeyPem): ?array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 2) {
            return null;
        }
        $json = self::unb64($parts[0]);
        $sig = self::unb64($parts[1]);
        if ($json === null || $sig === null) {
            return null;
        }
        $key = openssl_pkey_get_public($publicKeyPem);
        if (!$key || openssl_verify($json, $sig, $key, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }
        $data = json_decode($json, true);
        // Re-canonicalise: the signed bytes must be exactly the canonical form (no smuggled duplicate keys etc.).
        return is_array($data) && self::canonical($data) === $json ? $data : null;
    }

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64(string $s): ?string
    {
        if (!preg_match('/^[A-Za-z0-9\-_]*$/', $s)) {
            return null;
        }
        $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        return $r === false ? null : $r;
    }
}
