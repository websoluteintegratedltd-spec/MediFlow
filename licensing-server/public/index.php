<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

if (cfg('force_https') && !is_https() && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

$path = '/' . trim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen(base_path())), '/');
try {
    if (str_starts_with($path, '/api/')) {
        WSL\Api::handle($path);
    }
    WSL\Admin::handle($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
} catch (Throwable $e) {
    error_log('[WSL] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo str_starts_with($path, '/api/') ? json_encode(['error' => 'Service error']) : 'Service error';
}
