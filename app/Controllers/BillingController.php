<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Billing\BillingRepository;
use MediFlow\Billing\BillingService;
use MediFlow\Billing\PaystackService;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

final class BillingController extends Controller
{
    public function index(Request $request): void
    {
        $f = [
            'status' => in_array($request->query('status'), ['outstanding', 'draft', 'issued', 'partially_paid', 'paid', 'cancelled'], true) ? (string) $request->query('status') : '',
            'q'      => mb_substr((string) $request->query('q', ''), 0, 60),
        ];
        $page = max(1, (int) $request->query('page', 1));
        $repo = new BillingRepository();
        $res = $repo->search($f, $page);
        $today = local_now()->format('Y-m-d');
        $this->view('billing/index', [
            'pageTitle' => 'Billing', 'filters' => $f, 'rows' => $res['rows'], 'total' => $res['total'], 'page' => $page, 'perPage' => 30,
            'counts' => $repo->counts(),
            'todayByMethod' => $repo->collectedByMethod(local_to_utc("$today 00:00"), local_to_utc(local_now()->modify('+1 day')->format('Y-m-d') . ' 00:00')),
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        $this->view('billing/invoice', [
            'pageTitle' => 'Invoice ' . $inv['invoice_no'],
            'inv' => $inv,
            'items' => $repo->items((int) $inv['id']),
            'discounts' => $repo->discounts((int) $inv['id']),
            'payments' => $repo->payments((int) $inv['id']),
            'services' => $repo->services(true),
            'online' => (new PaystackService(null, $repo))->pendingForInvoice((int) $inv['id']),
            'paystackOn' => PaystackService::enabled(),
            'claims' => \MediFlow\Billing\InsuranceService::claimsForInvoice((int) $inv['id']),
            'coverage' => \MediFlow\Billing\InsuranceService::activeCoverage((int) $inv['patient_id']),
            'pendingClaims' => $repo->pendingClaims((int) $inv['id']),
        ], $request->query('print') === '1' ? 'layouts/print' : 'layouts/app');
    }

    public function open(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        if ($patient['status'] === 'archived') {
            Session::flash('error', 'This patient record is archived.');
            Response::redirect('/patients/' . (int) $patient['id']);
        }
        Response::redirect('/billing/invoices/' . (new BillingService())->createManual((int) $patient['id']));
    }

    public function addLine(Request $request, string $id): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        $qty = (int) $request->input('quantity', '1');
        if (ctype_digit((string) $request->input('service_id', ''))) {
            $svc = $repo->service((int) $request->input('service_id'));
            if (!$svc || !$svc['is_active']) {
                $this->back($inv, 'Select an active service.', true);
            }
            [$cat, $desc, $price] = [$svc['category'] === 'registration' || $svc['category'] === 'nursing' ? 'other' : $svc['category'], $svc['name'], (int) $svc['price_minor']];
        } else {
            $desc = trim((string) $request->input('description', ''));
            $price = to_minor((string) $request->input('unit_price', ''));
            $cat = (string) $request->input('category', 'other');
            if ($desc === '' || $price === null) {
                $this->back($inv, 'Choose a service, or enter a description and a valid price.', true);
            }
        }
        if ($qty < 1 || $qty > 1000) {
            $this->back($inv, 'Quantity must be between 1 and 1000.', true);
        }
        $this->tryOr($inv, fn () => (new BillingService($repo))->addLine($inv, $cat, $desc, $qty, $price), 'Line added.');
    }

    public function removeLine(Request $request, string $id, string $item): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        $this->tryOr($inv, fn () => (new BillingService($repo))->removeLine($inv, (int) $item), 'Line removed.');
    }

    public function issue(Request $request, string $id): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        $this->tryOr($inv, fn () => (new BillingService($repo))->issue($inv), 'Invoice issued.');
    }

    public function cancel(Request $request, string $id): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        $this->tryOr($inv, fn () => (new BillingService($repo))->cancel($inv, (string) $request->input('reason', '')), 'Invoice cancelled.');
    }

    public function requestDiscount(Request $request, string $id): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        try {
            $state = (new BillingService($repo))->requestDiscount($inv, (string) $request->input('kind', 'amount'), (string) $request->input('value', ''), (string) $request->input('reason', ''));
        } catch (\RuntimeException $e) {
            $this->back($inv, $e->getMessage(), true);
        }
        $this->back($inv, $state === 'approved' ? 'Discount applied.' : 'Discount requested. It takes effect once an authorised person approves it.');
    }

    public function decideDiscount(Request $request, string $id, string $d): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        $approve = $request->input('decision') === 'approve';
        $this->tryOr($inv, fn () => (new BillingService($repo))->decideDiscount($inv, (int) $d, $approve, (string) $request->input('note', '')), $approve ? 'Discount approved.' : 'Discount rejected.');
    }

    public function pay(Request $request, string $id): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        $amount = to_minor((string) $request->input('amount', ''));
        if ($amount === null) {
            $this->back($inv, 'Enter a valid amount (e.g. 1500 or 1500.50).', true);
        }
        try {
            $pid = (new BillingService($repo))->recordPayment($inv, $amount, (string) $request->input('method', ''), (string) $request->input('reference', ''), (string) $request->input('notes', ''));
        } catch (\RuntimeException $e) {
            $this->back($inv, $e->getMessage(), true);
        }
        Session::flash('success', 'Payment of ' . money($amount) . ' recorded.');
        Response::redirect('/billing/invoices/' . (int) $inv['id'] . '?receipt=' . $pid);
    }

    public function reverse(Request $request, string $id): void
    {
        $repo = new BillingRepository();
        $p = $repo->payment((int) $id) ?? Response::abort(404);
        $inv = $repo->invoice((int) $p['invoice_id']);
        $this->tryOr($inv, fn () => (new BillingService($repo))->reversePayment($p, (string) $request->input('reason', '')), 'Payment reversed. The invoice balance has been restored.');
    }

    public function receipt(Request $request, string $id): void
    {
        $p = (new BillingRepository())->payment((int) $id) ?? Response::abort(404);
        AuditLogger::log('billing.receipt_printed', (int) $p['invoice_id'], 'invoice', ['payment_id' => (int) $p['id']]);
        $this->view('billing/receipt', ['pageTitle' => 'Receipt ' . $p['receipt_no'], 'p' => $p], 'layouts/print');
    }

    // ---- Paystack (staff side) ----

    public function paystackStart(Request $request, string $id): void
    {
        $repo = new BillingRepository();
        $inv = $repo->invoice((int) $id) ?? Response::abort(404);
        $amount = to_minor((string) $request->input('amount', '')) ?? ((int) $inv['total_minor'] - (int) $inv['paid_minor'] - $repo->pendingClaims((int) $inv['id']));
        try {
            $url = (new PaystackService(null, $repo))->initialize($inv, (string) $request->input('email', ''), $amount);
        } catch (\RuntimeException $e) {
            $this->back($inv, $e->getMessage(), true);
        }
        Session::put('_paystack_link', $url);
        $this->back($inv, 'Payment link created. Open it on this device or send it to the payer.');
    }

    public function paystackVerify(Request $request, string $reference): void
    {
        try {
            $r = (new PaystackService())->verifyAndRecord($reference, \MediFlow\Auth\Auth::id());
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::back('/billing');
        }
        Session::flash(in_array($r['outcome'], ['recorded', 'already_recorded'], true) ? 'success' : 'warning', $r['message']);
        Response::redirect($r['invoice_id'] ? '/billing/invoices/' . $r['invoice_id'] : '/billing');
    }

    // ---- Price list ----

    public function services(Request $request): void
    {
        $this->view('billing/services', ['pageTitle' => 'Service price list', 'services' => (new BillingRepository())->services()]);
    }

    public function saveService(Request $request, ?string $id = null): void
    {
        $repo = new BillingRepository();
        $d = $request->only(['code', 'name', 'category', 'price', 'is_active']);
        $d['code'] = strtoupper((string) $d['code']);
        $this->validate($d, ['code' => 'required|max:30|alpha_dash', 'name' => 'required|max:150', 'category' => 'required|in:consultation,procedure,admission,nursing,registration,other']);
        $price = to_minor((string) $d['price']);
        if ($price === null) {
            $this->failBack(['price' => 'Enter a valid price.'], $d);
        }
        if ($repo->db()->value('SELECT 1 FROM billable_services WHERE code = ? AND id <> ?', [$d['code'], (int) $id])) {
            $this->failBack(['code' => 'Another service already uses this code.'], $d);
        }
        $row = ['code' => $d['code'], 'name' => $d['name'], 'category' => $d['category'], 'price_minor' => $price, 'is_active' => $d['is_active'] === '1' || $id === null ? 1 : 0];
        if ($id) {
            $repo->service((int) $id) ?? Response::abort(404);
            $repo->db()->run('UPDATE billable_services SET code = ?, name = ?, category = ?, price_minor = ?, is_active = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [...array_values($row), (int) $id]);
        } else {
            $id = (string) $repo->db()->insert('billable_services', $row + ['created_at' => now_utc(), 'updated_at' => now_utc()]);
        }
        AuditLogger::log('billing.service_saved', (int) $id, 'billable_service', ['code' => $d['code'], 'price_minor' => $price]);
        Session::flash('success', 'Price list updated. New prices apply to new charges only.');
        Response::redirect('/billing/services');
    }

    public function setConsultationFee(Request $request): void
    {
        $sid = (string) $request->input('service_id', '');
        if ($sid !== '' && !(new BillingRepository())->service((int) $sid)) {
            Response::abort(400);
        }
        \MediFlow\Services\SettingsService::setMany(['billing.consultation_service_id' => $sid ?: null], \MediFlow\Auth\Auth::id());
        AuditLogger::log('settings.updated', null, 'settings', ['keys' => ['billing.consultation_service_id']]);
        Session::flash('success', $sid ? 'Consultations will now be billed automatically when they start.' : 'Automatic consultation billing turned off.');
        Response::redirect('/billing/services');
    }

    // ---- helpers ----

    private function tryOr(array $inv, callable $fn, string $ok): void
    {
        try {
            $fn();
        } catch (\RuntimeException $e) {
            $this->back($inv, $e->getMessage(), true);
        }
        $this->back($inv, $ok);
    }

    private function back(array $inv, string $message, bool $error = false): never
    {
        Session::flash($error ? 'error' : 'success', $message);
        Response::redirect('/billing/invoices/' . (int) $inv['id']);
    }
}
