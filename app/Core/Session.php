<?php
declare(strict_types=1);

namespace MediFlow\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $path = Config::storagePath('sessions');
        if (is_dir($path) && is_writable($path)) {
            session_save_path($path); // private dir: shared-host /tmp is readable by neighbours
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        ini_set('session.gc_maxlifetime', (string) Config::get('session.absolute_timeout', 43200));

        session_name((string) Config::get('session.name', 'MFSESSID'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => Request::basePath() === '' ? '/' : Request::basePath() . '/',
            'secure'   => Request::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        $_SESSION['_created'] ??= $now;
        $last = $_SESSION['_last'] ?? $now;
        $idle = (int) Config::get('session.idle_timeout', 1800);
        $abs  = (int) Config::get('session.absolute_timeout', 43200);
        if (($now - $last) > $idle || ($now - $_SESSION['_created']) > $abs) {
            $wasAuthed = isset($_SESSION['uid']);
            self::destroy();
            session_start();
            $_SESSION['_created'] = $now;
            if ($wasAuthed) {
                self::flash('warning', 'Your session expired. Please sign in again.');
            }
        }
        $_SESSION['_last'] = $now;

        // Promote last request's flash data, clear it after this request.
        $_SESSION['_flash_now'] = $_SESSION['_flash'] ?? [];
        $_SESSION['_flash'] = [];
        $_SESSION['_old_now'] = $_SESSION['_old'] ?? [];
        $_SESSION['_old'] = [];
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
                'httponly' => true, 'samesite' => $p['samesite'] ?: 'Lax',
            ]);
            session_destroy();
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** Messages for the current request (set during the previous one, or immediately via flashNow). */
    public static function flashes(): array
    {
        return $_SESSION['_flash_now'] ?? [];
    }

    public static function flashNow(string $type, string $message): void
    {
        $_SESSION['_flash_now'][] = ['type' => $type, 'message' => $message];
    }

    public static function setOld(array $input): void
    {
        unset($input['password'], $input['password_confirmation'], $input['current_password'], $input['_token'], $input['db_pass']);
        $_SESSION['_old'] = $input;
    }

    public static function old(string $key, string $default = ''): string
    {
        $v = $_SESSION['_old_now'][$key] ?? $default;
        return is_scalar($v) ? (string) $v : $default;
    }

    public static function setErrors(array $errors): void
    {
        $_SESSION['_flash_errors'] = $errors;
    }

    public static function errors(): array
    {
        static $errors = null;
        if ($errors === null) {
            $errors = $_SESSION['_flash_errors'] ?? [];
            unset($_SESSION['_flash_errors']);
        }
        return $errors;
    }
}
