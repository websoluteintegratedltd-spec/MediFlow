<?php
declare(strict_types=1);

namespace MediFlow\Core;

/**
 * Configuration = shipped defaults (config/app.php) overlaid with this installation's private
 * config/env.php (DB credentials, app key, installation ID). env.php is a PHP file on purpose:
 * if .htaccess is ever ignored by the host, requesting it executes and outputs nothing.
 */
final class Config
{
    private static array $items = [];
    private static bool $hasEnv = false;

    public static function load(): void
    {
        $defaults = require MF_ROOT . '/config/app.php';
        $envFile  = self::envFile();
        $env      = [];
        if (is_file($envFile)) {
            $env = require $envFile;
            self::$hasEnv = is_array($env);
        }
        self::$items = array_replace_recursive($defaults, is_array($env) ? $env : []);
    }

    public static function envFile(): string
    {
        return MF_ROOT . '/config/env.php';
    }

    public static function hasEnv(): bool
    {
        return self::$hasEnv;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    public static function set(string $key, mixed $value): void
    {
        $ref = &self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }
            $ref = &$ref[$segment];
        }
        $ref = $value;
    }

    /** Storage may be relocated outside the web root via env.php ['paths']['storage']. */
    public static function storagePath(string $sub = ''): string
    {
        $base = rtrim((string) self::get('paths.storage', MF_ROOT . '/storage'), '/\\');
        return $sub === '' ? $base : $base . '/' . ltrim($sub, '/');
    }

    public static function isInstalled(): bool
    {
        return self::$hasEnv && is_file(self::storagePath('installed.lock'));
    }
}
