<?php
declare(strict_types=1);

namespace WSL;

/**
 * JSON API used by hospital installations. Accepts installation metadata only
 * (installation_id, licence_key, version, php) and never anything about patients.
 */
final class Api
{
    public static function handle(string $path): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            self::out(['error' => 'POST required'], 405);
        }
        if (!rate_ok('api:' . client_ip(), (int) cfg('api_rate_per_minute', 30), 60)) {
            self::out(['error' => 'Too many requests'], 429);
        }
        $in = json_decode((string) file_get_contents('php://input', false, null, 0, 65536), true);
        $in = is_array($in) ? $in : [];
        $install = (string) ($in['installation_id'] ?? '');
        $key = (string) ($in['licence_key'] ?? '');
        $version = mb_substr((string) ($in['version'] ?? ''), 0, 20);
        $php = mb_substr((string) ($in['php'] ?? ''), 0, 20);
        if (!preg_match('/^[0-9a-f\-]{36}$/', $install) || !preg_match('/^MFL(-[A-Z0-9]{4}){4}$/', strtoupper($key))) {
            self::log(null, $install ?: null, $path, $version, $php, 'bad_request');
            self::out(['error' => 'Licence not recognised. Check the installation ID and licence key.'], 403);
        }
        $lic = Licences::byKey($install, $key);
        if (!$lic) {
            self::log(null, $install, $path, $version, $php, 'unknown');
            self::out(['error' => 'Licence not recognised. Check the installation ID and licence key.'], 403);
        }
        q('UPDATE licences SET last_checkin_at = UTC_TIMESTAMP(), last_version = ? WHERE id = ?', [$version ?: null, $lic['id']]);

        switch ($path) {
            case '/api/v1/licence/check':
                self::log((int) $lic['id'], $install, $path, $version, $php, $lic['status']);
                self::out(['token' => Licences::token($lic, strtoupper($key))]);

            case '/api/v1/updates/check':
                if (!Licences::updatesAllowed($lic)) {
                    self::log((int) $lic['id'], $install, $path, $version, $php, 'not_entitled');
                    self::out(['available' => false, 'reason' => 'Your licence does not currently include updates. Contact Web Solute Integrated Ltd.']);
                }
                $best = null;
                foreach (q('SELECT * FROM releases WHERE is_published = 1')->fetchAll() as $r) {
                    if (version_compare($r['version'], $version, '>') && version_compare($version, $r['min_from_version'], '>=')
                        && ($best === null || version_compare($r['version'], $best['version'], '>'))) {
                        $best = $r;
                    }
                }
                self::log((int) $lic['id'], $install, $path, $version, $php, $best ? 'available:' . $best['version'] : 'up_to_date');
                self::out($best ? ['available' => true, 'manifest' => $best['manifest_token']] : ['available' => false]);

            case '/api/v1/updates/download':
                if (!Licences::updatesAllowed($lic)) {
                    self::out(['error' => 'Not entitled to updates'], 403);
                }
                $r = q('SELECT * FROM releases WHERE version = ? AND is_published = 1', [(string) ($_GET['version'] ?? '')])->fetch();
                $file = $r ? rtrim((string) cfg('release_dir'), '/') . '/' . basename($r['filename']) : '';
                if (!$r || !is_file($file)) {
                    self::out(['error' => 'Release not found'], 404);
                }
                self::log((int) $lic['id'], $install, $path, $version, $php, 'download:' . $r['version']);
                header('Content-Type: application/gzip');
                header('Content-Length: ' . filesize($file));
                header('Content-Disposition: attachment; filename="' . basename($file) . '"');
                readfile($file);
                exit;
        }
        self::out(['error' => 'Not found'], 404);
    }

    private static function log(?int $licenceId, ?string $install, string $endpoint, string $version, string $php, string $outcome): void
    {
        q('INSERT INTO checkins (licence_id, installation_id, endpoint, version, php, outcome, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [$licenceId, $install, mb_substr($endpoint, 0, 40), $version ?: null, $php ?: null, mb_substr($outcome, 0, 40), client_ip()]);
    }

    private static function out(array $data, int $code = 200): never
    {
        http_response_code($code);
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
        exit;
    }
}
