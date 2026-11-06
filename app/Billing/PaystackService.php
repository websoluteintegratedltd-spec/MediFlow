<?php
declare(strict_types=1);

namespace MediFlow\Billing;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Request;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\Crypto;
use RuntimeException;

/**
 * Paystack integration rules:
 *  1. The browser redirect and the webhook payload are never trusted. A payment is recorded only after
 *     this server calls Paystack's verify endpoint and the reference, status, amount and currency all match.
 *  2. Webhooks are accepted only with a valid HMAC-SHA512 signature (x-paystack-signature).
 *  3. Idempotency: each reference records at most one payment (row lock + unique payment_id), so the
 *     callback, the webhook and Paystack's retries can all arrive without double-counting.
 */
final class PaystackService
{
    public const SUPPORTED = ['NGN', 'GHS', 'ZAR', 'KES', 'USD'];

    private ?PaystackClient $client;

    public function __construct(?PaystackClient $client = null, private ?BillingRepository $repo = null)
    {
        $this->repo ??= new BillingRepository();
        $secret = self::secretKey();
        $this->client = $client ?? ($secret ? new PaystackClient($secret) : null);
    }

    public static function secretKey(): ?string
    {
        return Crypto::decrypt((string) setting('paystack.secret_enc', ''));
    }

    public static function enabled(): bool
    {
        return setting('paystack.enabled') === '1' && self::secretKey() !== null && in_array(currency_code(), self::SUPPORTED, true);
    }

    public static function mode(): ?string
    {
        $k = self::secretKey();
        return $k === null ? null : (str_starts_with($k, 'sk_live_') ? 'live' : 'test');
    }

    public static function absoluteUrl(string $path): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');
        if ($base === '') {
            $base = (Request::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . Request::basePath();
        }
        return $base . '/' . ltrim($path, '/');
    }

    /** Start an online payment for (part of) the outstanding balance. Returns Paystack's checkout URL. */
    public function initialize(array $invoice, string $email, int $amountMinor): string
    {
        if (!self::enabled() || !$this->client) {
            throw new RuntimeException('Online payments are not configured. A Super Administrator can enable Paystack in Payment settings.');
        }
        if (!in_array($invoice['status'], ['issued', 'partially_paid'], true)) {
            throw new RuntimeException(match ($invoice['status']) {
                'paid' => 'This invoice is already fully paid.',
                'cancelled' => 'This invoice is cancelled.',
                default => 'Issue the invoice before requesting an online payment.',
            });
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Paystack needs a valid email address for the payer.');
        }
        $balance = (int) $invoice['total_minor'] - (int) $invoice['paid_minor'] - $this->repo->pendingClaims((int) $invoice['id']);
        if ($amountMinor <= 0 || $amountMinor > $balance) {
            throw new RuntimeException('The amount must be between ' . money(1) . ' and the balance of ' . money($balance) . '.');
        }
        $reference = 'MF' . preg_replace('/\D/', '', $invoice['invoice_no']) . '-' . strtoupper(bin2hex(random_bytes(6)));
        $txId = $this->repo->db()->insert('paystack_transactions', [
            'reference' => $reference, 'invoice_id' => (int) $invoice['id'], 'amount_minor' => $amountMinor, 'currency' => currency_code(),
            'payer_email' => mb_strtolower($email), 'created_by' => Auth::id(), 'created_at' => now_utc(), 'updated_at' => now_utc(),
        ]);
        // Metadata carries references only — no clinical information leaves the hospital.
        $data = $this->client->initialize($email, $amountMinor, currency_code(), $reference, self::absoluteUrl('/payments/paystack/callback'), [
            'invoice_no' => $invoice['invoice_no'], 'installation' => substr((string) Config::get('app.installation_id'), 0, 8),
        ]);
        $this->repo->db()->run('UPDATE paystack_transactions SET authorization_url = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$data['authorization_url'], $txId]);
        AuditLogger::log('paystack.initialized', (int) $invoice['id'], 'invoice', ['reference' => $reference, 'amount_minor' => $amountMinor]);
        return $data['authorization_url'];
    }

    /**
     * Verify a reference with Paystack and record the payment exactly once.
     * @return array{outcome:string, invoice_id:?int, payment_id:?int, message:string}
     */
    public function verifyAndRecord(string $reference, ?int $actorId): array
    {
        $tx = $this->repo->db()->one('SELECT * FROM paystack_transactions WHERE reference = ?', [$reference]);
        if (!$tx) {
            return ['outcome' => 'unknown_reference', 'invoice_id' => null, 'payment_id' => null, 'message' => 'Unknown payment reference.'];
        }
        if ($tx['payment_id']) {
            return ['outcome' => 'already_recorded', 'invoice_id' => (int) $tx['invoice_id'], 'payment_id' => (int) $tx['payment_id'], 'message' => 'Payment already recorded.'];
        }
        if (!$this->client) {
            throw new RuntimeException('Paystack is not configured.');
        }
        // Network call happens OUTSIDE the DB transaction so no row lock is held while waiting on Paystack.
        $data = $this->client->verify($reference);

        return $this->repo->db()->transaction(function () use ($reference, $data, $actorId) {
            $tx = $this->repo->db()->one('SELECT * FROM paystack_transactions WHERE reference = ? FOR UPDATE', [$reference]);
            if ($tx['payment_id']) {
                return ['outcome' => 'already_recorded', 'invoice_id' => (int) $tx['invoice_id'], 'payment_id' => (int) $tx['payment_id'], 'message' => 'Payment already recorded.'];
            }
            $status = (string) ($data['status'] ?? '');
            $update = [
                'paystack_id' => isset($data['id']) ? (int) $data['id'] : null,
                'channel' => isset($data['channel']) ? mb_substr((string) $data['channel'], 0, 30) : null,
                'gateway_response' => isset($data['gateway_response']) ? mb_substr((string) $data['gateway_response'], 0, 255) : null,
                'verified_at' => now_utc(),
            ];
            $matches = ($data['reference'] ?? null) === $reference
                && (int) ($data['amount'] ?? -1) === (int) $tx['amount_minor']
                && strtoupper((string) ($data['currency'] ?? '')) === $tx['currency'];

            if ($status !== 'success') {
                $this->updateTx((int) $tx['id'], $update + ['status' => in_array($status, ['failed', 'abandoned'], true) ? $status : 'initialized']);
                return ['outcome' => 'not_successful', 'invoice_id' => (int) $tx['invoice_id'], 'payment_id' => null, 'message' => 'Paystack reports this payment as ' . ($status ?: 'pending') . '.'];
            }
            if (!$matches) {
                $this->updateTx((int) $tx['id'], $update + ['status' => 'mismatch']);
                AuditLogger::log('paystack.mismatch', (int) $tx['invoice_id'], 'invoice', ['reference' => $reference, 'expected_minor' => (int) $tx['amount_minor'], 'reported_minor' => (int) ($data['amount'] ?? 0)], $actorId);
                return ['outcome' => 'mismatch', 'invoice_id' => (int) $tx['invoice_id'], 'payment_id' => null, 'message' => 'The amount or currency confirmed by Paystack does not match this invoice. The payment was NOT recorded; the accounts team must review it.'];
            }
            try {
                $paymentId = (new BillingService($this->repo))->recordVerifiedPaystack((int) $tx['invoice_id'], (int) $tx['amount_minor'], $reference, $actorId);
            } catch (RuntimeException $e) {
                // e.g. the invoice was settled in cash while the patient was paying online.
                // array_merge (not +) so this note overrides the gateway_response already in $update.
                $this->updateTx((int) $tx['id'], array_merge($update, ['status' => 'mismatch', 'gateway_response' => mb_substr('Paid but not applied: ' . $e->getMessage(), 0, 255)]));
                AuditLogger::log('paystack.unapplied', (int) $tx['invoice_id'], 'invoice', ['reference' => $reference], $actorId);
                return ['outcome' => 'unapplied', 'invoice_id' => (int) $tx['invoice_id'], 'payment_id' => null, 'message' => 'Paystack confirmed the payment but it could not be applied (' . $e->getMessage() . '). A refund or manual adjustment is required.'];
            }
            $this->updateTx((int) $tx['id'], $update + ['status' => 'success', 'payment_id' => $paymentId]);
            AuditLogger::log('paystack.verified', (int) $tx['invoice_id'], 'invoice', ['reference' => $reference, 'payment_id' => $paymentId], $actorId);
            return ['outcome' => 'recorded', 'invoice_id' => (int) $tx['invoice_id'], 'payment_id' => $paymentId, 'message' => 'Payment verified with Paystack and recorded.'];
        });
    }

    /**
     * Process a webhook delivery. Returns the HTTP status to send back.
     * Paystack retries non-2xx responses, so only signature failures get a 401.
     */
    public function handleWebhook(string $rawBody, string $signature): int
    {
        $secret = self::secretKey();
        $valid = $secret !== null && $signature !== '' && hash_equals(hash_hmac('sha512', $rawBody, $secret), strtolower($signature));
        $payload = json_decode($rawBody, true);
        $event = is_array($payload) ? mb_substr((string) ($payload['event'] ?? ''), 0, 60) : null;
        $reference = is_array($payload) ? mb_substr((string) ($payload['data']['reference'] ?? ''), 0, 100) : null;

        // De-duplicate ONLY signed deliveries. If unsigned requests shared the hash space, anyone could
        // post a guessed body first and make the genuine signed webhook look like a duplicate.
        $hash = $valid ? hash('sha256', $rawBody) : 'x' . bin2hex(random_bytes(31));
        try {
            $logId = $this->repo->db()->insert('paystack_events', [
                'body_hash' => $hash, 'event' => $event, 'reference' => $reference ?: null,
                'signature_valid' => $valid ? 1 : 0, 'received_at' => now_utc(),
            ]);
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                return 200; // exact duplicate delivery: already handled
            }
            throw $e;
        }
        if (!$valid) {
            $this->outcome($logId, 'invalid_signature');
            AuditLogger::log('paystack.webhook_rejected', null, 'paystack', ['reason' => 'invalid_signature']);
            return 401;
        }
        if ($event !== 'charge.success' || !$reference) {
            $this->outcome($logId, 'ignored');
            return 200;
        }
        try {
            $result = $this->verifyAndRecord($reference, null);
            $this->outcome($logId, $result['outcome']);
        } catch (\Throwable $e) {
            error_log('[MediFlow paystack webhook] ' . $e->getMessage());
            $this->outcome($logId, 'error');
            return 500; // let Paystack retry later
        }
        return 200;
    }

    public function pendingForInvoice(int $invoiceId): array
    {
        return $this->repo->db()->all("SELECT * FROM paystack_transactions WHERE invoice_id = ? ORDER BY id DESC LIMIT 20", [$invoiceId]);
    }

    private function updateTx(int $id, array $row): void
    {
        $sets = implode(', ', array_map(static fn ($k) => "`$k` = ?", array_keys($row)));
        $this->repo->db()->run("UPDATE paystack_transactions SET $sets, updated_at = UTC_TIMESTAMP() WHERE id = ?", [...array_values($row), $id]);
    }

    private function outcome(int $logId, string $outcome): void
    {
        $this->repo->db()->run('UPDATE paystack_events SET outcome = ? WHERE id = ?', [$outcome, $logId]);
    }
}
