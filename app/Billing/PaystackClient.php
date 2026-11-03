<?php
declare(strict_types=1);

namespace MediFlow\Billing;

use RuntimeException;

/** Minimal Paystack REST client (https://paystack.com/docs/api/transaction/). Never sends or stores card data. */
class PaystackClient
{
    private const BASE = 'https://api.paystack.co';

    public function __construct(private string $secretKey)
    {
    }

    /** @return array{authorization_url:string, access_code:string, reference:string} */
    public function initialize(string $email, int $amountMinor, string $currency, string $reference, string $callbackUrl, array $metadata): array
    {
        $res = $this->request('POST', '/transaction/initialize', [
            'email' => $email, 'amount' => $amountMinor, 'currency' => $currency, 'reference' => $reference,
            'callback_url' => $callbackUrl, 'metadata' => $metadata,
        ]);
        if (empty($res['status']) || empty($res['data']['authorization_url'])) {
            throw new RuntimeException('Paystack could not start the payment: ' . ($res['message'] ?? 'unknown error'));
        }
        return $res['data'];
    }

    /** @return array Paystack "data" object for the transaction */
    public function verify(string $reference): array
    {
        $res = $this->request('GET', '/transaction/verify/' . rawurlencode($reference));
        if (empty($res['status']) || !isset($res['data'])) {
            throw new RuntimeException('Paystack verification failed: ' . ($res['message'] ?? 'unknown error'));
        }
        return $res['data'];
    }

    protected function request(string $method, string $path, ?array $body = null): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required for Paystack.');
        }
        $ch = curl_init(self::BASE . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $this->secretKey, 'Content-Type: application/json', 'Cache-Control: no-cache'],
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
        }
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('Could not reach Paystack (' . $err . '). Check the server\'s internet connection.');
        }
        $json = json_decode((string) $raw, true);
        if (!is_array($json)) {
            throw new RuntimeException("Unexpected response from Paystack (HTTP $code).");
        }
        return $json;
    }
}
