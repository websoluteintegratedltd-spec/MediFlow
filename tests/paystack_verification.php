<?php
declare(strict_types=1);

/**
 * Paystack server-side verification, without real keys or network access:
 *  - PaystackService runs against a fake client that returns Paystack-shaped verify responses;
 *  - the public webhook endpoint is called over HTTP with real HMAC-SHA512 signatures made with a throwaway test secret.
 * Proves: payments are only recorded after server-side verification, exactly once, for the right amount/currency;
 * forged webhooks are rejected; duplicates are ignored. A live test-mode check with real test keys is still needed.
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

use MediFlow\Billing\BillingRepository;
use MediFlow\Billing\BillingService;
use MediFlow\Billing\PaystackClient;
use MediFlow\Billing\PaystackService;
use MediFlow\Core\Database;
use MediFlow\Services\Crypto;
use MediFlow\Services\SettingsService;

final class FakePaystack extends PaystackClient
{
    public array $responses = [];
    public int $verifyCalls = 0;

    public function __construct()
    {
        parent::__construct('sk_test_fake');
    }

    public function initialize(string $email, int $amountMinor, string $currency, string $reference, string $callbackUrl, array $metadata): array
    {
        return ['authorization_url' => 'https://checkout.paystack.com/test-' . $reference, 'access_code' => 'x', 'reference' => $reference];
    }

    public function verify(string $reference): array
    {
        $this->verifyCalls++;
        return ($this->responses[$reference])();
    }
}

$db = Database::instance();
$repo = new BillingRepository($db);
$billing = new BillingService($repo);
$client = new FakePaystack();
$svc = new PaystackService($client, $repo);
// A dedicated patient, so open draft invoices from other tests cannot absorb these charges.
$pid = (int) $db->value("SELECT id FROM patients WHERE patient_no = 'PAYSTACK-TEST'");
if (!$pid) {
    $pid = $db->insert('patients', ['uuid' => '00000000-0000-4000-8000-0000000ca5e1', 'patient_no' => 'PAYSTACK-TEST', 'first_name' => 'Paystack', 'last_name' => 'Test',
        'sex' => 'unknown', 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
}
$lastRef = static fn () => (string) $db->value('SELECT reference FROM paystack_transactions ORDER BY id DESC LIMIT 1');
$newInvoice = static function (int $amount, string $tag) use ($billing, $repo, $pid, $db): array {
    $origin = 'test:' . $tag . ':' . bin2hex(random_bytes(4)); // origins are idempotent, so make each unique
    $billing->charge($pid, $origin, 'other', 'Paystack test ' . $tag, 1, $amount);
    $invId = (int) $db->value('SELECT invoice_id FROM invoice_items WHERE origin = ?', [$origin]);
    $billing->issue($repo->invoice($invId));
    return $repo->invoice($invId);
};

// Enable Paystack for this test with a throwaway secret; restored at the end.
$secret = 'sk_test_' . bin2hex(random_bytes(16));
$prevSecret = setting('paystack.secret_enc');
$prevEnabled = setting('paystack.enabled');
SettingsService::setMany(['paystack.secret_enc' => Crypto::encrypt($secret), 'paystack.enabled' => '1']);
register_shutdown_function(static function () use ($db, $prevSecret, $prevEnabled): void {
    $db->run("DELETE FROM settings WHERE `key` IN ('paystack.secret_enc', 'paystack.enabled')");
    SettingsService::setMany(['paystack.secret_enc' => $prevSecret !== null ? (string) $prevSecret : null, 'paystack.enabled' => (string) ($prevEnabled ?? '0')]);
});

T::section('Verification before recording');
$inv = $newInvoice(250000, 'a');
$svc->initialize($inv, 'payer@example.test', 250000);
$ref = $lastRef();
T::ok((bool) $db->value("SELECT 1 FROM paystack_transactions WHERE reference = ? AND status = 'initialized' AND payment_id IS NULL", [$ref]), 'initialize creates a pending transaction, no payment yet');
$client->responses[$ref] = fn () => ['status' => 'success', 'reference' => $ref, 'amount' => 250000, 'currency' => 'NGN', 'id' => 1, 'channel' => 'card', 'gateway_response' => 'Approved'];
$r = $svc->verifyAndRecord($ref, null);
T::ok($r['outcome'] === 'recorded' && $r['payment_id'], 'verified success is recorded as a payment');
T::ok($repo->invoice((int) $inv['id'])['status'] === 'paid', 'invoice marked paid');
$r2 = $svc->verifyAndRecord($ref, null);
T::ok($r2['outcome'] === 'already_recorded' && (int) $db->value('SELECT COUNT(*) FROM payments WHERE invoice_id = ?', [$inv['id']]) === 1, 'second verify (callback + webhook race) does not double-record');

T::section('Rejections');
$inv = $newInvoice(500000, 'b');
$svc->initialize($inv, 'payer@example.test', 500000);
$ref = $lastRef();
$client->responses[$ref] = fn () => ['status' => 'success', 'reference' => $ref, 'amount' => 100, 'currency' => 'NGN'];
T::ok($svc->verifyAndRecord($ref, null)['outcome'] === 'mismatch', 'amount reported by Paystack differs → not recorded');
$svc->initialize($inv, 'payer@example.test', 500000);
$ref = $lastRef();
$client->responses[$ref] = fn () => ['status' => 'success', 'reference' => $ref, 'amount' => 500000, 'currency' => 'USD'];
T::ok($svc->verifyAndRecord($ref, null)['outcome'] === 'mismatch', 'wrong currency → not recorded');
$svc->initialize($inv, 'payer@example.test', 500000);
$ref = $lastRef();
$client->responses[$ref] = fn () => ['status' => 'failed', 'reference' => $ref, 'amount' => 500000, 'currency' => 'NGN', 'gateway_response' => 'Declined'];
T::ok($svc->verifyAndRecord($ref, null)['outcome'] === 'not_successful', 'declined charge → not recorded');
T::ok((int) $db->value('SELECT COALESCE(SUM(amount_minor),0) FROM payments WHERE invoice_id = ?', [$inv['id']]) === 0, 'no money recorded for any rejected attempt');
T::ok($svc->verifyAndRecord('MF-NOT-A-REAL-REF', null)['outcome'] === 'unknown_reference', 'unknown reference → nothing recorded');
try {
    $svc->initialize($repo->invoice((int) $db->value("SELECT id FROM invoices WHERE status = 'paid' LIMIT 1")), 'payer@example.test', 100);
    T::ok(false, 'cannot start a payment on a paid invoice');
} catch (RuntimeException) {
    T::ok(true, 'cannot start a payment on a paid invoice');
}

T::section('Webhook endpoint (HTTP, HMAC-SHA512)');
$post = static function (string $body, string $sig) use ($o): int {
    $ch = curl_init($o['base'] . '/webhooks/paystack');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Paystack-Signature: ' . $sig]]);
    curl_exec($ch);
    return (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
};
$body = json_encode(['event' => 'charge.success', 'data' => ['reference' => 'MF-UNKNOWN-' . bin2hex(random_bytes(4)), 'amount' => 100]]);
T::ok($post($body, hash_hmac('sha512', $body, 'wrong-secret')) === 401, 'webhook signed with the wrong secret → 401');
T::ok($post($body, '') === 401, 'webhook without signature → 401');
T::ok($post($body, hash_hmac('sha512', $body, $secret)) === 200, 'correctly signed webhook accepted (then verified with Paystack before any recording)');
T::ok($post($body, hash_hmac('sha512', $body, $secret)) === 200 && (int) $db->value('SELECT COUNT(*) FROM paystack_events WHERE body_hash = ?', [hash('sha256', $body)]) === 1, 'duplicate delivery acknowledged once, processed once');
T::ok((bool) $db->value("SELECT 1 FROM paystack_events WHERE signature_valid = 0 LIMIT 1"), 'rejected deliveries are logged for review');

T::finish();
