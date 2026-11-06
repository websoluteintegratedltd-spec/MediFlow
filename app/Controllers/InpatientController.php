<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Inpatient\InpatientRepository;
use MediFlow\Inpatient\InpatientService;
use MediFlow\Repositories\DepartmentRepository;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

/** Wards, beds, admissions, transfers and discharges. */
final class InpatientController extends Controller
{
    public function board(Request $request): void
    {
        $repo = new InpatientRepository();
        $wards = $repo->wards(true);
        $beds = [];
        foreach ($wards as $w) {
            $beds[(int) $w['id']] = $repo->beds((int) $w['id']);
        }
        AuditLogger::log('inpatient.board_viewed', null, 'ward');
        $this->view('inpatient/board', ['pageTitle' => 'Inpatients', 'wards' => $wards, 'beds' => $beds, 'counts' => $repo->counts()]);
    }

    public function discharged(Request $request): void
    {
        $from = valid_date((string) $request->query('from')) ? (string) $request->query('from') : local_now()->modify('-30 days')->format('Y-m-d');
        $to = valid_date((string) $request->query('to')) ? (string) $request->query('to') : local_now()->format('Y-m-d');
        $rows = (new InpatientRepository())->discharged(local_to_utc("$from 00:00"), local_to_utc((new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00'));
        $this->view('inpatient/discharged', ['pageTitle' => 'Discharges', 'rows' => $rows, 'from' => $from, 'to' => $to]);
    }

    // ---------- wards ----------

    public function wards(Request $request): void
    {
        $this->view('inpatient/wards', ['pageTitle' => 'Wards and beds', 'wards' => (new InpatientRepository())->wards(), 'departments' => (new DepartmentRepository())->options()]);
    }

    public function saveWard(Request $request, ?string $id = null): void
    {
        $ward = $id ? ((new InpatientRepository())->ward((int) $id) ?? Response::abort(404)) : null;
        $d = $this->validate($request->only(['name', 'code', 'type', 'gender', 'department_id', 'rate']), [
            'name' => 'required|max:100', 'code' => 'max:20', 'type' => 'required|in:' . implode(',', array_keys(InpatientService::WARD_TYPES)),
            'gender' => 'required|in:mixed,female,male', 'department_id' => 'integer', 'rate' => 'max:20',
        ], ['rate' => 'Nightly rate']);
        $rate = $d['rate'] === '' ? 0 : to_minor($d['rate']);
        if ($rate === null) {
            $this->failBack(['rate' => 'Enter an amount, e.g. 15000 or 15000.00.'], $d);
        }
        try {
            $wid = (new InpatientService())->saveWard($ward, $d + ['rate_minor' => $rate, 'is_active' => $ward ? $request->input('is_active') === '1' : true]);
        } catch (\RuntimeException $e) {
            $this->failBack(['name' => $e->getMessage()], $d, $e->getMessage());
        }
        if (!$ward && ($n = (int) $request->input('beds', 0)) > 0) {
            (new InpatientService())->addBeds((new InpatientRepository())->ward($wid), $n, (string) $request->input('prefix', ''));
        }
        Session::flash('success', $ward ? 'Ward updated.' : 'Ward created.');
        Response::redirect('/inpatients/wards#w' . $wid);
    }

    public function addBeds(Request $request, string $id): void
    {
        $ward = (new InpatientRepository())->ward((int) $id) ?? Response::abort(404);
        try {
            $n = (new InpatientService())->addBeds($ward, (int) $request->input('count', 0), (string) $request->input('prefix', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/inpatients/wards#w' . (int) $ward['id']);
        }
        Session::flash('success', "$n bed(s) added to {$ward['name']}.");
        Response::redirect('/inpatients/wards#w' . (int) $ward['id']);
    }

    public function bedStatus(Request $request, string $id): void
    {
        try {
            (new InpatientService())->setBedStatus((int) $id, (string) $request->input('status', ''), (string) $request->input('notes', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::back('/inpatients');
        }
        Session::flash('success', 'Bed status updated.');
        Response::back('/inpatients');
    }

    // ---------- admissions ----------

    public function admitForm(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $repo = new InpatientRepository();
        if ($open = $repo->openAdmissionFor((int) $patient['id'])) {
            Session::flash('info', 'This patient is already admitted.');
            Response::redirect('/inpatients/' . (int) $open['id']);
        }
        $this->view('inpatient/admit', [
            'pageTitle' => 'Admit ' . $patient['first_name'] . ' ' . $patient['last_name'], 'p' => $patient, 'beds' => $repo->availableBeds(),
            'doctors' => Database::instance()->run("SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'doctor' AND u.status = 'active' ORDER BY u.last_name")->fetchAll(\PDO::FETCH_KEY_PAIR),
            'departments' => (new DepartmentRepository())->options(),
            'consultationId' => (int) $request->query('consultation', 0) ?: null,
        ]);
    }

    public function admit(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $d = $this->validate($request->only(['bed_id', 'doctor_id', 'department_id', 'reason', 'provisional_diagnosis', 'expected_discharge', 'gender_override', 'consultation_id']), [
            'bed_id' => 'required|integer', 'doctor_id' => 'required|integer', 'department_id' => 'integer', 'reason' => 'required|max:255',
            'provisional_diagnosis' => 'max:255', 'expected_discharge' => 'date', 'gender_override' => 'max:255', 'consultation_id' => 'integer',
        ], ['bed_id' => 'Bed', 'doctor_id' => 'Admitting doctor', 'reason' => 'Reason for admission']);
        if (!Database::instance()->value("SELECT 1 FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? AND r.slug = 'doctor' AND u.status = 'active'", [(int) $d['doctor_id']])) {
            $this->failBack(['doctor_id' => 'Choose an active doctor.'], $d);
        }
        try {
            $aid = (new InpatientService())->admit($patient, $d);
        } catch (\RuntimeException $e) {
            $this->failBack(['bed_id' => $e->getMessage()], $d, $e->getMessage());
        }
        Session::flash('success', 'Patient admitted.');
        Response::redirect('/inpatients/' . $aid);
    }

    public function show(Request $request, string $id): void
    {
        $repo = new InpatientRepository();
        $a = $repo->admission((int) $id) ?? Response::abort(404);
        $db = Database::instance();
        $since = $a['admitted_at'];
        $until = $a['discharged_at'] ?? gmdate('Y-m-d H:i:s', time() + 60);
        AuditLogger::log('inpatient.viewed', (int) $a['patient_id'], 'patient', ['admission_id' => (int) $a['id']]);
        $this->view('inpatient/admission', [
            'pageTitle' => 'Admission ' . $a['ref'], 'a' => $a, 'moves' => $repo->moves((int) $a['id']),
            'beds' => $a['status'] === 'admitted' && can('inpatient.manage') ? $repo->availableBeds() : [],
            'vitals' => can('clinical.view') ? $db->all('SELECT v.*, CONCAT(u.first_name, \' \', u.last_name) AS by_name FROM vital_signs v LEFT JOIN users u ON u.id = v.recorded_by WHERE v.patient_id = ? AND v.recorded_at BETWEEN ? AND ? ORDER BY v.recorded_at DESC LIMIT 30', [(int) $a['patient_id'], $since, $until]) : [],
            'notes' => can('clinical.view') ? $db->all('SELECT n.*, CONCAT(u.first_name, \' \', u.last_name) AS by_name FROM clinical_notes n LEFT JOIN users u ON u.id = n.author_id WHERE n.patient_id = ? AND n.created_at BETWEEN ? AND ? ORDER BY n.created_at DESC LIMIT 30', [(int) $a['patient_id'], $since, $until]) : [],
            'charges' => can('billing.view') ? (int) $db->value('SELECT COALESCE(SUM(line_total_minor), 0) FROM invoice_items WHERE origin LIKE ?', ['bed:' . (int) $a['id'] . ':%']) : null,
            'nights' => (int) $db->value('SELECT COUNT(*) FROM invoice_items WHERE origin LIKE ?', ['bed:' . (int) $a['id'] . ':%']),
            'summaryDoc' => $db->value("SELECT id FROM clinical_documents WHERE admission_id = ? AND type = 'discharge_summary' AND status = 'issued' ORDER BY id DESC LIMIT 1", [(int) $a['id']]),
        ]);
    }

    public function move(Request $request, string $id): void
    {
        $a = (new InpatientRepository())->admission((int) $id) ?? Response::abort(404);
        try {
            (new InpatientService())->move($a, (int) $request->input('bed_id', 0), (string) $request->input('reason', ''), (string) $request->input('gender_override', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/inpatients/' . (int) $a['id'] . '#move');
        }
        Session::flash('success', 'Patient moved.');
        Response::redirect('/inpatients/' . (int) $a['id']);
    }

    public function discharge(Request $request, string $id): void
    {
        $a = (new InpatientRepository())->admission((int) $id) ?? Response::abort(404);
        $d = $request->only(['type', 'summary', 'instructions', 'follow_up_date']);
        if ($d['follow_up_date'] !== '' && !valid_date($d['follow_up_date'])) {
            $this->failBack(['follow_up_date' => 'Enter a valid date.'], $d);
        }
        try {
            (new InpatientService())->discharge($a, $d);
        } catch (\RuntimeException $e) {
            $this->failBack(['summary' => $e->getMessage()], $d, $e->getMessage());
        }
        Session::flash('success', 'Patient discharged. The bed is marked for cleaning, and the discharge summary is ready to print.');
        Response::redirect('/inpatients/' . (int) $a['id']);
    }

    public function cancel(Request $request, string $id): void
    {
        $a = (new InpatientRepository())->admission((int) $id) ?? Response::abort(404);
        try {
            (new InpatientService())->cancel($a, (string) $request->input('reason', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/inpatients/' . (int) $a['id']);
        }
        Session::flash('success', 'Admission cancelled and the bed released.');
        Response::redirect('/patients/' . (int) $a['patient_id']);
    }
}
