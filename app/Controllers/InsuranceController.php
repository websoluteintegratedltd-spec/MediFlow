<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Billing\BillingRepository;
use MediFlow\Billing\InsuranceService;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

/** Insurers / HMOs, patient cover and claims (permission insurance.manage). */
final class InsuranceController extends Controller
{
    public function index(Request $request): void
    {
        $status = array_key_exists((string) $request->query('status'), InsuranceService::CLAIM_STATUS) ? (string) $request->query('status') : '';
        $payer = (int) $request->query('payer', 0);
        $this->view('insurance/index', [
            'pageTitle' => 'Insurance and HMOs', 'payers' => InsuranceService::payers(), 'claims' => InsuranceService::claims(['status' => $status, 'payer' => $payer]),
            'status' => $status, 'payer' => $payer,
        ]);
    }

    public function savePayer(Request $request, ?string $id = null): void
    {
        $payer = $id ? (InsuranceService::payer((int) $id) ?? Response::abort(404)) : null;
        $d = $this->validate($request->only(['name', 'code', 'type', 'contact_name', 'phone', 'email', 'address', 'default_coverage_percent']), [
            'name' => 'required|max:150', 'code' => 'max:30', 'type' => 'required|in:hmo,nhis,company,other', 'contact_name' => 'max:120', 'phone' => 'phone|max:30',
            'email' => 'email|max:190', 'address' => 'max:255', 'default_coverage_percent' => 'required|integer',
        ], ['default_coverage_percent' => 'Default coverage']);
        try {
            $pid = (new InsuranceService())->savePayer($payer, $d + ['is_active' => $payer ? $request->input('is_active') === '1' : true]);
        } catch (\RuntimeException $e) {
            $this->failBack(['name' => $e->getMessage()], $d, $e->getMessage());
        }
        Session::flash('success', $payer ? 'Insurer updated.' : 'Insurer added.');
        Response::redirect('/insurance#payer' . $pid);
    }

    public function export(Request $request): void
    {
        $rows = InsuranceService::claims(['status' => (string) $request->query('status', ''), 'payer' => (int) $request->query('payer', 0)]);
        AuditLogger::log('insurance.claims_exported', null, 'claim', ['rows' => count($rows)]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="claims-' . gmdate('Ymd') . '.csv"');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Claim', 'Insurer', 'Patient no', 'Patient', 'Invoice', 'Submitted', 'Authorisation', 'Claimed', 'Paid', 'Status']);
        foreach ($rows as $r) {
            fputcsv($out, array_map(static fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, [
                $r['ref'], $r['payer_name'], $r['patient_no'], $r['last_name'] . ', ' . $r['first_name'], $r['invoice_no'], utc_to_local($r['submitted_at'])->format('Y-m-d'),
                $r['authorization_code'], minor_to_input($r['amount_minor']), minor_to_input($r['paid_minor']), InsuranceService::CLAIM_STATUS[$r['status']],
            ]));
        }
        exit;
    }

    public function claim(Request $request, string $id): void
    {
        $c = InsuranceService::claim((int) $id) ?? Response::abort(404);
        $this->view('insurance/claim', ['pageTitle' => 'Claim ' . $c['ref'], 'c' => $c,
            'payments' => Database::instance()->all("SELECT * FROM payments WHERE invoice_id = ? AND method = 'insurance' AND reference LIKE ? ORDER BY id", [(int) $c['invoice_id'], $c['ref'] . '%'])]);
    }

    public function createClaim(Request $request, string $id): void
    {
        $inv = (new BillingRepository())->invoice((int) $id) ?? Response::abort(404);
        $amount = to_minor((string) $request->input('amount', ''));
        try {
            $cid = (new InsuranceService())->createClaim($inv, (int) $amount, (string) $request->input('authorization_code', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/billing/invoices/' . (int) $inv['id'] . '#insurance');
        }
        Session::flash('success', 'Claim created. The patient now owes only their share.');
        Response::redirect('/insurance/claims/' . $cid);
    }

    public function decide(Request $request, string $id): void
    {
        $c = InsuranceService::claim((int) $id) ?? Response::abort(404);
        $approve = $request->input('decision') === 'approve';
        $amt = trim((string) $request->input('approved_amount', ''));
        $this->act($c, fn () => (new InsuranceService())->decide($c, $approve, $amt === '' ? null : to_minor($amt) ?? -1, (string) $request->input('note', '')),
            $approve ? 'Claim marked approved.' : 'Claim marked rejected. The amount is back on the patient\'s balance.');
    }

    public function pay(Request $request, string $id): void
    {
        $c = InsuranceService::claim((int) $id) ?? Response::abort(404);
        $amt = to_minor((string) $request->input('amount', ''));
        $this->act($c, fn () => (new InsuranceService())->recordPayment($c, (int) $amt, (string) $request->input('reference', '')), 'Insurer payment recorded on the invoice.');
    }

    public function cancel(Request $request, string $id): void
    {
        $c = InsuranceService::claim((int) $id) ?? Response::abort(404);
        $this->act($c, fn () => (new InsuranceService())->cancel($c, (string) $request->input('reason', '')), 'Claim cancelled.');
    }

    // ---------- patient cover ----------

    public function addCoverage(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $d = $request->only(['payer_id', 'member_no', 'plan_name', 'coverage_percent', 'valid_from', 'valid_to']);
        foreach (['valid_from', 'valid_to'] as $k) {
            if ($d[$k] !== '' && !valid_date($d[$k])) {
                $this->failBack([$k => 'Enter a valid date.'], $d);
            }
        }
        try {
            (new InsuranceService())->addCoverage((int) $patient['id'], $d);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $patient['id'] . '#insurance');
        }
        Session::flash('success', 'Insurance cover added.');
        Response::redirect('/patients/' . (int) $patient['id'] . '#insurance');
    }

    public function endCoverage(Request $request, string $id): void
    {
        $c = Database::instance()->one('SELECT * FROM patient_coverages WHERE id = ?', [(int) $id]) ?? Response::abort(404);
        (new InsuranceService())->endCoverage((int) $c['id']);
        Session::flash('success', 'Cover ended.');
        Response::redirect('/patients/' . (int) $c['patient_id'] . '#insurance');
    }

    private function act(array $c, callable $fn, string $ok): never
    {
        try {
            $fn();
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/insurance/claims/' . (int) $c['id']);
        }
        Session::flash('success', $ok);
        Response::redirect('/insurance/claims/' . (int) $c['id']);
    }
}
