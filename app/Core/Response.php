<?php
declare(strict_types=1);

namespace MediFlow\Core;

final class Response
{
    public static function redirect(string $to, int $status = 302): never
    {
        $target = preg_match('#^https?://#i', $to) ? $to : url($to);
        header('Location: ' . $target, true, $status);
        exit;
    }

    public static function back(string $fallback = '/'): never
    {
        // Only follow same-origin referers to avoid open redirects.
        $ref  = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
            header('Location: ' . $ref, true, 302);
            exit;
        }
        self::redirect($fallback);
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function abort(int $status, string $message = ''): never
    {
        http_response_code($status);
        if (Request::current()->wantsJson()) {
            self::json(['error' => $message ?: self::reason($status)], $status);
        }
        View::render('errors/error', [
            'status'  => $status,
            'title'   => self::reason($status),
            'message' => $message,
        ], 'layouts/minimal');
        exit;
    }

    public static function reason(int $status): string
    {
        return [
            400 => 'Bad request', 403 => 'Access denied', 404 => 'Page not found', 405 => 'Method not allowed', 409 => 'Action not allowed in the current state',
            419 => 'Session expired', 429 => 'Too many requests', 500 => 'Something went wrong', 503 => 'Service unavailable',
        ][$status] ?? 'Error';
    }
}
