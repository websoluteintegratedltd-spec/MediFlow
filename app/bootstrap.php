<?php
declare(strict_types=1);

if (!defined('MF_ROOT')) {
    define('MF_ROOT', dirname(__DIR__));
}

// Never leak PHP details to the browser.
header_remove('X-Powered-By');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Minimal PSR-4 autoloader: MediFlow\Foo\Bar => app/Foo/Bar.php (no Composer needed on cPanel).
spl_autoload_register(static function (string $class): void {
    $prefix = 'MediFlow\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = MF_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require MF_ROOT . '/app/helpers.php';

MediFlow\Core\Config::load();

$logDir = MediFlow\Core\Config::storagePath('logs');
ini_set('error_log', $logDir . '/php-error-' . gmdate('Y-m') . '.log');

if (MediFlow\Core\Config::get('app.debug', false)) {
    ini_set('display_errors', '1');
}

date_default_timezone_set((string) MediFlow\Core\Config::get('app.timezone', 'Africa/Lagos'));
