<?php
declare(strict_types=1);

namespace MediFlow\Core;

final class Request
{
    private static ?Request $current = null;
    public array $params = [];

    private function __construct(
        public readonly string $method,
        public readonly string $path,
        private array $query,
        private array $post,
        private array $files,
    ) {
    }

    public static function capture(): Request
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri    = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        $base   = self::basePath();
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        // Requests that arrive via the rewrite may still carry /public.
        if (str_starts_with($uri, '/public/') || $uri === '/public') {
            $uri = substr($uri, 7);
        }
        $path = '/' . trim($uri, '/');
        return self::$current = new Request($method, $path, $_GET, $_POST, $_FILES);
    }

    public static function current(): Request
    {
        return self::$current ??= self::capture();
    }

    /** URL prefix where MediFlow is mounted, e.g. "/mediflow" or "" when at the domain root. */
    public static function basePath(): string
    {
        static $base = null;
        if ($base === null) {
            $dir  = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
            $dir  = preg_replace('#/public$#', '', rtrim($dir, '/')) ?? '';
            $base = $dir === '/' ? '' : $dir;
        }
        return $base;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        $v = $this->post[$key] ?? $this->query[$key] ?? $default;
        return is_string($v) ? trim($v) : $v;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        $v = $this->query[$key] ?? $default;
        return is_string($v) ? trim($v) : $v;
    }

    /** Raw value (no trim) — for passwords. */
    public function raw(string $key): string
    {
        $v = $this->post[$key] ?? '';
        return is_string($v) ? $v : '';
    }

    /** Named fields, with a field the browser did not send treated as empty (''), never null. */
    public function only(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $this->input($k, '');
        }
        return $out;
    }

    public function all(): array
    {
        return array_map(static fn ($v) => is_string($v) ? trim($v) : $v, $this->post);
    }

    public function file(string $key): ?array
    {
        $f = $this->files[$key] ?? null;
        return (is_array($f) && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) ? $f : null;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function wantsJson(): bool
    {
        return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    public static function ip(): string
    {
        // REMOTE_ADDR only. Forwarded headers are spoofable unless a trusted proxy is configured.
        $trusted = (array) Config::get('app.trusted_proxies', []);
        $remote  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if ($trusted && in_array($remote, $trusted, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $first = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
        return $remote;
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
            || (in_array($_SERVER['REMOTE_ADDR'] ?? '', (array) Config::get('app.trusted_proxies', []), true)
                && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    public static function userAgent(): string
    {
        return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }
}
