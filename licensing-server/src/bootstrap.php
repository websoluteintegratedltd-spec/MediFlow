<?php
declare(strict_types=1);

/**
 * Web Solute licensing & update service — bootstrap.
 * Deployed SEPARATELY from hospital installations (Web Solute's own hosting). Never ship this folder to hospitals.
 */

define('WSL_ROOT', dirname(__DIR__));
header_remove('X-Powered-By');
ini_set('display_errors', '0');
error_reporting(E_ALL);

spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'WSL\\')) {
        $f = WSL_ROOT . '/src/' . substr($c, 4) . '.php';
        if (is_file($f)) {
            require $f;
        }
    }
});

$cfgFile = getenv('WSL_CONFIG') ?: WSL_ROOT . '/config/config.php';
if (!is_file($cfgFile)) {
    http_response_code(503);
    exit('Licensing service not configured (config/config.php missing).');
}
$GLOBALS['wsl_config'] = require $cfgFile;

function cfg(string $key, mixed $default = null): mixed
{
    return $GLOBALS['wsl_config'][$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg('db');
        $pdo = new PDO("mysql:host={$c['host']};port=" . (int) ($c['port'] ?? 3306) . ";dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($p);
    return $s;
}

function e(mixed $v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_path(): string
{
    $d = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return rtrim($d === '/' ? '' : $d, '/');
}

function u(string $path = '/'): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function admin_log(string $action, ?string $detail = null): void
{
    q('INSERT INTO admin_log (admin_id, action, detail, ip, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())', [$_SESSION['admin_id'] ?? null, $action, $detail ? mb_substr($detail, 0, 255) : null, client_ip()]);
}

/** Fixed-window limiter in the DB. Returns false when the bucket is over its limit. */
function rate_ok(string $bucket, int $max, int $windowSeconds): bool
{
    q('INSERT INTO rate_limits (bucket, hits, window_start) VALUES (?, 1, UTC_TIMESTAMP())
       ON DUPLICATE KEY UPDATE hits = IF(window_start < UTC_TIMESTAMP() - INTERVAL ? SECOND, 1, hits + 1),
       window_start = IF(window_start < UTC_TIMESTAMP() - INTERVAL ? SECOND, UTC_TIMESTAMP(), window_start)', [$bucket, $windowSeconds, $windowSeconds]);
    return (int) q('SELECT hits FROM rate_limits WHERE bucket = ?', [$bucket])->fetchColumn() <= $max;
}

/** The loaded private key (no re-export: that needs openssl.cnf, which many hosts lack). */
function signing_key(): OpenSSLAsymmetricKey
{
    $path = (string) cfg('signing_key_path');
    $pem = is_file($path) ? (string) file_get_contents($path) : '';
    $key = $pem !== '' ? openssl_pkey_get_private($pem, (string) cfg('signing_key_passphrase', '') ?: null) : false;
    if (!$key) {
        throw new RuntimeException('Signing key not available. Check signing_key_path / passphrase in config.');
    }
    return $key;
}
