<?php
declare(strict_types=1);

namespace MediFlow\Install;

use MediFlow\Core\Config;
use MediFlow\Core\Request;

/**
 * Hosting compatibility checker. Each check: [label, status pass|warn|fail, detail].
 * "fail" blocks installation; "warn" is shown but allowed (e.g. no HTTPS on a local test machine).
 */
final class Requirements
{
    public static function run(): array
    {
        $req = (array) Config::get('requirements');
        $checks = [];

        $checks['php'] = [
            'PHP version',
            version_compare(PHP_VERSION, $req['php_min'], '>=') ? 'pass' : 'fail',
            'Installed ' . PHP_VERSION . ', required ' . $req['php_min'] . '+',
        ];

        foreach ($req['extensions'] as $ext) {
            $checks['ext_' . $ext] = ["PHP extension: $ext", extension_loaded($ext) ? 'pass' : 'fail', extension_loaded($ext) ? 'Loaded' : 'Missing — ask your host to enable it'];
        }
        foreach ($req['optional_ext'] as $ext => $why) {
            $checks['opt_' . $ext] = ["Optional extension: $ext", extension_loaded($ext) ? 'pass' : 'warn', (extension_loaded($ext) ? 'Loaded' : 'Not loaded') . " — $why"];
        }
        $checks['argon'] = ['Argon2id password hashing', defined('PASSWORD_ARGON2ID') ? 'pass' : 'warn', defined('PASSWORD_ARGON2ID') ? 'Available' : 'Unavailable — bcrypt will be used'];

        foreach (['config', 'storage', 'storage/sessions', 'storage/logs', 'storage/uploads', 'storage/backups', 'storage/cache', 'storage/updates'] as $dir) {
            $path = MF_ROOT . '/' . $dir;
            if (!is_dir($path)) {
                @mkdir($path, 0750, true);
            }
            $ok = is_dir($path) && is_writable($path);
            $checks['dir_' . $dir] = ["Writable: /$dir", $ok ? 'pass' : 'fail', $ok ? 'Writable' : 'Not writable — set permissions to 750/755'];
        }

        $upload = self::bytes((string) ini_get('upload_max_filesize'));
        $post   = self::bytes((string) ini_get('post_max_size'));
        $eff    = min($upload, $post);
        $checks['upload'] = ['Maximum upload size', $eff >= 8 * 1048576 ? 'pass' : 'warn', self::human($eff) . ' (8 MB+ recommended for medical documents)'];

        $mem = self::bytes((string) ini_get('memory_limit'));
        $checks['memory'] = ['PHP memory limit', ($mem < 0 || $mem >= 128 * 1048576) ? 'pass' : 'warn', $mem < 0 ? 'Unlimited' : self::human($mem) . ' (128 MB+ recommended)'];

        $free = function_exists('disk_free_space') ? @disk_free_space(MF_ROOT) : false;
        $checks['disk'] = ['Free disk space', $free === false ? 'warn' : ($free >= 1073741824 ? 'pass' : 'warn'), $free === false ? 'Could not be determined' : self::human((int) $free) . ' available (1 GB+ recommended)'];

        $https = Request::isHttps();
        $checks['https'] = ['HTTPS', $https ? 'pass' : 'warn', $https ? 'Secure connection detected' : 'Not using HTTPS — install an SSL certificate before going live (required for patient data)'];

        $checks['rewrite'] = ['URL rewriting', 'pass', 'Working (this page was routed by the front controller)'];

        $checks['storage_exposed'] = self::probeStorageExposure();

        $checks['cron'] = ['Cron jobs', 'warn', 'Cannot be detected here — after installing, add the cron job shown on the Backups page (needed for scheduled backups and daily housekeeping; the page shows when it last ran)'];

        return $checks;
    }

    public static function passes(array $checks): bool
    {
        foreach ($checks as $c) {
            if ($c[1] === 'fail') {
                return false;
            }
        }
        return true;
    }

    /** Verify that private storage cannot be downloaded over HTTP (i.e. .htaccess rules are honoured). */
    private static function probeStorageExposure(): array
    {
        $label = 'Private folders protected';
        if (!function_exists('curl_init')) {
            return [$label, 'warn', 'Could not test (cURL missing). Make sure /storage and /config are not web-accessible.'];
        }
        $probe = MF_ROOT . '/storage/cache/probe.txt';
        @file_put_contents($probe, 'mediflow-probe');
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $url  = (Request::isHttps() ? 'https://' : 'http://') . $host . Request::basePath() . '/storage/cache/probe.txt';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_FOLLOWLOCATION => false]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        @unlink($probe);
        if ($code === 0) {
            return [$label, 'warn', 'Self-test could not connect. Verify manually that /storage is not downloadable.'];
        }
        if ($code === 200 && $body === 'mediflow-probe') {
            return [$label, 'fail', 'Files in /storage are publicly downloadable. Your server is ignoring .htaccess — enable AllowOverride or move storage outside the web root.'];
        }
        return [$label, 'pass', "Blocked (HTTP $code)"];
    }

    public static function bytes(string $v): int
    {
        $v = trim($v);
        if ($v === '' || $v === '-1') {
            return -1;
        }
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1073741824,
            'm' => $n * 1048576,
            'k' => $n * 1024,
            default => $n,
        };
    }

    public static function human(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 1) . ' GB';
        }
        return round($bytes / 1048576) . ' MB';
    }

    /** Database server version check. Returns [ok, label]. */
    public static function databaseVersion(string $version): array
    {
        $isMaria = stripos($version, 'mariadb') !== false;
        preg_match('/^(\d+\.\d+\.\d+)/', $version, $m);
        $num = $m[1] ?? '0.0.0';
        $min = $isMaria ? Config::get('requirements.mariadb_min') : Config::get('requirements.mysql_min');
        return [version_compare($num, (string) $min, '>='), ($isMaria ? 'MariaDB ' : 'MySQL ') . $num . " (minimum $min)"];
    }
}
