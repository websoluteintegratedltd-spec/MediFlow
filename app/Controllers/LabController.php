<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Clinical\ClinicalRepository;
use MediFlow\Clinical\ConsultationRepository;
use MediFlow\Clinical\LabRepository;
use MediFlow\Clinical\LabService;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

final class LabController extends Controller
{
    // ---------- worklist & orders ----------

    public function worklist(Request $request): void
    {
        $f = [
            'status'   => in_array($request->query('status'), ['open', 'awaiting_verification', 'requested', 'collected', 'in_progress', 'completed', 'cancelled'], true) ? (string) $request->query('status') : 'open',
            'priority' => array_key_exists((string) $request->query('priority'), LabService::PRIORITIES) ? (string) $request->query('priority') : '',
            'q'        => mb_substr((string) $request->query('q', ''), 0, 60),
        ];
        $page = max(1, (int) $request->query('page', 1));
        $repo = new LabRepository();
        $res = $repo->worklist($f, $page);
        $this->view('lab/worklist', [
            'pageTitle' => 'Laboratory worklist', 'filters' => $f, 'rows' => $res['rows'], 'total' => $res['total'],
            'page' => $page, 'perPage' => 30, 'counts' => $repo->counts(),
        ]);
    }

    public function create(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $repo = new LabRepository();
        $this->view('lab/request', [
            'pageTitle'    => 'Request laboratory tests',
            'p'            => $patient,
            'consultation' => $this->consultation((string) $request->query('consultation', ''), (int) $patient['id']),
            'tests'        => $repo->testsGrouped(),
        ]);
    }

    public function store(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $consultation = $this->consultation((string) $request->input('consultation_id', ''), (int) $patient['id']);
        $tests = $request->input('tests', []);
        try {
            $oid = (new LabService())->order($patient, $consultation, is_array($tests) ? $tests : [], (string) $request->input('priority', 'routine'), (string) $request->input('clinical_info', ''));
        } catch (\RuntimeException $e) {
            $this->failBack(['tests' => $e->getMessage()], $request->all(), $e->getMessage());
        }
        Session::flash('success', 'Laboratory request sent.');
        Response::redirect($consultation ? '/consultations/' . (int) $consultation['id'] : '/lab/orders/' . $oid);
    }

    public function show(Request $request, string $id): void
    {
        $repo = new LabRepository();
        $order = $repo->order((int) $id) ?? Response::abort(404);
        AuditLogger::log('lab.order_viewed', (int) $order['id'], 'lab_order');
        $clinical = new ClinicalRepository();
        $results = $repo->results((int) $order['id']);
        $amendments = [];
        foreach ($results as $r) {
            if ($r['amended']) {
                $amendments[(int) $r['id']] = $clinical->amendments('lab_result', (int) $r['id']);
            }
        }
        $this->view('lab/order', [
            'pageTitle'  => 'Lab request ' . $order['ref'],
            'o'          => $order,
            'results'    => $results,
            'amendments' => $amendments,
            'allergies'  => can('clinical.view') ? $clinical->allergies((int) $order['patient_id']) : null,
        ]);
    }

    public function report(Request $request, string $id): void
    {
        $repo = new LabRepository();
        $order = $repo->order((int) $id) ?? Response::abort(404);
        AuditLogger::log('lab.report_printed', (int) $order['id'], 'lab_order');
        $this->view('lab/report', ['pageTitle' => 'Lab report ' . $order['ref'], 'o' => $order, 'results' => $repo->results((int) $order['id'])], 'layouts/print');
    }

    public function collect(Request $request, string $id): void
    {
        $this->act($id, fn ($o) => (new LabService())->collect($o), 'Sample collection recorded.');
    }

    public function enter(Request $request, string $id, string $rid): void
    {
        $this->actOnResult($id, $rid, fn ($o, $r) => (new LabService())->enterResult($o, $r, (string) $request->input('value', ''), (string) $request->input('comment', '')), 'Result saved — awaiting verification.');
    }

    public function verify(Request $request, string $id, string $rid): void
    {
        $this->actOnResult($id, $rid, fn ($o, $r) => (new LabService())->verify($o, $r), 'Result verified and released.');
    }

    public function amend(Request $request, string $id, string $rid): void
    {
        $this->actOnResult($id, $rid, fn ($o, $r) => (new LabService())->amend($o, $r, (string) $request->input('value', ''), (string) $request->input('comment', ''), (string) $request->input('reason', '')), 'Amended result recorded. The previous value is kept in the history.');
    }

    public function cancel(Request $request, string $id): void
    {
        $this->act($id, fn ($o) => (new LabService())->cancel($o, (string) $request->input('reason', '')), 'Request cancelled.');
    }

    // ---------- catalogue ----------

    public function tests(Request $request): void
    {
        $this->view('lab/tests', ['pageTitle' => 'Laboratory tests', 'tests' => (new LabRepository())->tests()]);
    }

    public function testForm(Request $request, ?string $id = null): void
    {
        $test = $id ? ((new LabRepository())->test((int) $id) ?? Response::abort(404)) : null;
        $this->view('lab/test_form', ['pageTitle' => $test ? 'Edit test' : 'New test', 't' => $test]);
    }

    public function saveTest(Request $request, ?string $id = null): void
    {
        $repo = new LabRepository();
        $test = $id ? ($repo->test((int) $id) ?? Response::abort(404)) : null;
        $fields = ['code', 'name', 'category', 'specimen', 'result_type', 'choices', 'unit', 'ref_low', 'ref_high', 'critical_low', 'critical_high', 'reference_text', 'turnaround_hours', 'is_active'];
        $d = $request->only($fields);
        $d['code'] = strtoupper((string) $d['code']);
        $this->validate($d, [
            'code' => 'required|max:20|alpha_dash', 'name' => 'required|max:150', 'category' => 'required|max:60', 'specimen' => 'max:60',
            'result_type' => 'required|in:numeric,text,choice', 'choices' => 'max:255', 'unit' => 'max:30', 'reference_text' => 'max:255',
            'turnaround_hours' => 'integer',
        ]);
        $errors = [];
        foreach (['ref_low', 'ref_high', 'critical_low', 'critical_high'] as $k) {
            if ($d[$k] !== '' && !is_numeric($d[$k])) {
                $errors[$k] = 'Enter a number or leave blank.';
            }
        }
        if (!$errors && $d['ref_low'] !== '' && $d['ref_high'] !== '' && (float) $d['ref_low'] >= (float) $d['ref_high']) {
            $errors['ref_high'] = 'The upper limit must be greater than the lower limit.';
        }
        if ($d['result_type'] === 'choice' && count(array_filter(array_map('trim', explode(',', (string) $d['choices'])))) < 2) {
            $errors['choices'] = 'List at least two choices separated by commas.';
        }
        if ($repo->codeExists($d['code'], $test ? (int) $test['id'] : null)) {
            $errors['code'] = 'Another test already uses this code.';
        }
        $priceRaw = trim((string) $request->input('price', ''));
        $price = $priceRaw === '' ? null : to_minor($priceRaw);
        if ($priceRaw !== '' && $price === null) {
            $errors['price'] = 'Enter a valid price, or leave blank if this test is not billed.';
        }
        if ($errors) {
            $this->failBack($errors, $d);
        }
        $row = [];
        foreach ($fields as $k) {
            $row[$k] = $d[$k] === '' ? null : $d[$k];
        }
        $row['is_active'] = $d['is_active'] === '1' ? 1 : 0;
        $row['price_minor'] = $price;
        $row['category'] = $d['category'];
        $newId = $repo->saveTest($test ? (int) $test['id'] : null, $row);
        AuditLogger::log($test ? 'lab.test_updated' : 'lab.test_created', $newId, 'lab_test', ['code' => $d['code']]);
        Session::flash('success', 'Test saved. Changes apply to new requests only; existing reports keep their original ranges.');
        Response::redirect('/lab/tests');
    }

    public function importStarter(Request $request): void
    {
        $n = (new LabService())->importStarter();
        Session::flash('success', $n ? "$n common tests added. Enter your laboratory's units and reference ranges before using numeric tests." : 'All starter tests are already in the catalogue.');
        Response::redirect('/lab/tests');
    }

    // ---------- helpers ----------

    private function act(string $id, callable $fn, string $ok): void
    {
        $order = (new LabRepository())->order((int) $id) ?? Response::abort(404);
        try {
            $fn($order);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/lab/orders/' . (int) $order['id']);
        }
        Session::flash('success', $ok);
        Response::redirect('/lab/orders/' . (int) $order['id']);
    }

    private function actOnResult(string $id, string $rid, callable $fn, string $ok): void
    {
        $repo = new LabRepository();
        $order = $repo->order((int) $id) ?? Response::abort(404);
        $result = $repo->result((int) $order['id'], (int) $rid) ?? Response::abort(404);
        try {
            $fn($order, $result);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/lab/orders/' . (int) $order['id'] . '#r' . (int) $result['id']);
        }
        Session::flash('success', $ok);
        Response::redirect('/lab/orders/' . (int) $order['id'] . '#r' . (int) $result['id']);
    }

    private function consultation(string $raw, int $patientId): ?array
    {
        if (!ctype_digit($raw)) {
            return null;
        }
        $c = (new ConsultationRepository())->find((int) $raw);
        return ($c && (int) $c['patient_id'] === $patientId) ? $c : null;
    }
}
