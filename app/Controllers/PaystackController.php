<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Billing\PaystackService;
use MediFlow\Core\Request;
use MediFlow\Core\Response;

/**
 * Public Paystack endpoints. The payer may be on their own phone and not signed in, so these pages
 * show only the invoice number and outcome — never the patient's name or clinical details.
 */
final class PaystackController extends Controller
{
    /** Browser return from Paystack checkout. The query string is NOT trusted: we verify server-side. */
    public function callback(Request $request): void
    {
        $reference = (string) $request->query('reference', $request->query('trxref', ''));
        if (!preg_match('/^[A-Za-z0-9\-]{6,100}$/', $reference)) {
            Response::abort(400, 'Missing or invalid payment reference.');
        }
        try {
            $r = (new PaystackService())->verifyAndRecord($reference, null);
        } catch (\RuntimeException $e) {
            error_log('[MediFlow paystack callback] ' . $e->getMessage());
            $r = ['outcome' => 'error', 'message' => 'We could not confirm the payment right now. If you were charged, the hospital will confirm it automatically once Paystack notifies us. Keep your Paystack receipt.'];
        }
        $this->view('billing/paystack_result', ['pageTitle' => 'Payment status', 'r' => $r, 'reference' => $reference], 'layouts/minimal');
    }

    /** Server-to-server webhook. Signature-checked; CSRF and session do not apply. */
    public function webhook(Request $request): void
    {
        $raw = (string) file_get_contents('php://input', false, null, 0, 1048576);
        $code = (new PaystackService())->handleWebhook($raw, (string) ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? ''));
        http_response_code($code);
        header('Content-Type: text/plain');
        echo $code === 200 ? 'OK' : 'Rejected';
        exit;
    }
}
