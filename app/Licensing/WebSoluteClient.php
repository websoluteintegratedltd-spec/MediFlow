<?php
declare(strict_types=1);

namespace MediFlow\Licensing;

use MediFlow\Core\Config;
use RuntimeException;

/**
 * The ONLY outbound connection to Web Solute. Payloads are built explicitly from installation metadata:
 * installation ID, licence key, MediFlow version and PHP/database versions. Never patient, clinical,
 * billing or staff data. Failures are reported to the caller and never affect clinical operation.
 */
class WebSoluteClient
{
    public function __construct(private ?string $baseUrl = null)
    {
        $this->baseUrl = rtrim((string) ($baseUrl ?? setting('licence.server_url', '')), '/');
    }

    public function configured(): bool
    {
        return $this->baseUrl !== '';
    }

    /** Installation metadata sent with every request — nothing else. */
    public static function metadata(): array
    {
        return [
            'installation_id' => (string) Config::get('app.installation_id'),
            'licence_key'     => (string) setting('licence.key', ''),
            'version'         => (string) Config::get('app.version'),
            'php'             => PHP_VERSION,
        ];
    }

    public function post(string $path, array $body = []): array
    {
        return $this->request('POST', $path, $body + self::metadata());
    }

    /** Download a file to $dest. Returns bytes written. */
    public function download(string $path, string $dest, int $maxBytes = 200 * 1024 * 1024): int
    {
        $ch = $this->handle('POST', $path, self::metadata());
        $fh = fopen($dest, 'wb');
        $written = 0;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_WRITEFUNCTION => static function ($ch, $chunk) use ($fh, &$written, $maxBytes) {
                $written += strlen($chunk);
                return $written > $maxBytes ? 0 : fwrite($fh, $chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fh);
        if (!$ok || $code !== 200) {
            @unlink($dest);
            throw new RuntimeException($written > $maxBytes ? 'Update package is larger than allowed.' : "Download failed (HTTP $code) $err");
        }
        return $written;
    }

    private function request(string $method, string $path, array $body): array
    {
        $ch = $this->handle($method, $path, $body);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Could not reach the Web Solute service (' . $err . '). MediFlow keeps working normally offline.');
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            throw new RuntimeException("Unexpected response from the Web Solute service (HTTP $code).");
        }
        if ($code >= 400) {
            throw new RuntimeException((string) ($json['error'] ?? "The Web Solute service returned HTTP $code."));
        }
        return $json;
    }

    private function handle(string $method, string $path, array $body)
    {
        if (!$this->configured()) {
            throw new RuntimeException('The licensing/update server address is not set.');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required for online checks.');
        }
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (!str_starts_with($url, 'https://') && !in_array($host, ['localhost', '127.0.0.1'], true)) {
            throw new RuntimeException('The licensing server must use HTTPS.');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'User-Agent: MediFlow/' . Config::get('app.version')],
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        return $ch;
    }
}
