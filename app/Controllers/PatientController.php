<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\AppointmentRepository;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\DocumentService;
use MediFlow\Services\PatientService;

final class PatientController extends Controller
{
    private const FORM_FIELDS = ['first_name', 'middle_name', 'last_name', 'sex', 'date_of_birth', 'dob_estimated', 'phone', 'email', 'address', 'city', 'state',
        'nok_name', 'nok_relationship', 'nok_phone', 'em_name', 'em_relationship', 'em_phone'];

    public function index(Request $request): void
    {
        $q = mb_substr((string) $request->query('q', ''), 0, 80);
        $status = array_key_exists((string) $request->query('status'), PatientService::STATUS) || $request->query('status') === 'online_unverified' ? (string) $request->query('status') : '';
        $page = max(1, (int) $request->query('page', 1));
        $result = (new PatientRepository())->search($q, $status, $page);
        if ($q !== '') {
            AuditLogger::log('patient.searched', null, 'patient', ['results' => $result['total']]);
        }
        $this->view('patients/index', [
            'pageTitle' => 'Patients',
            'q'         => $q,
            'status'    => $status,
            'rows'      => $result['rows'],
            'total'     => $result['total'],
            'page'      => $page,
            'perPage'   => 25,
        ]);
    }

    public function create(Request $request): void
    {
        $this->form(null);
    }

    public function store(Request $request): void
    {
        $d = $this->clean($request);
        $repo = new PatientRepository();
        if ($request->input('confirm_new') !== '1' && ($dupes = $repo->possibleDuplicates($d))) {
            Session::put('_patient_dupes', $dupes);
            Session::setOld($d);
            Session::flash('warning', 'Possible existing record found. Check the matches before registering a new patient.');
            Response::redirect('/patients/new');
        }
        [$id, $no] = (new PatientService())->register($d);
        Session::flash('success', "Patient registered with number $no.");
        Response::redirect('/patients/' . $id);
    }

    public function show(Request $request, string $id): void
    {
        $repo = new PatientRepository();
        $patient = $repo->find((int) $id) ?? Response::abort(404);
        // Access to an identifiable record is itself an auditable event.
        AuditLogger::log('patient.viewed', (int) $patient['id'], 'patient');
        $this->view('patients/show', [
            'pageTitle'    => $patient['first_name'] . ' ' . $patient['last_name'],
            'p'            => $patient,
            'contacts'     => $repo->contacts((int) $patient['id']),
            'appointments' => can('appointments.view') ? (new AppointmentRepository())->forPatient((int) $patient['id']) : null,
            'documents'    => can('patients.documents') ? $repo->documents((int) $patient['id']) : null,
            'invoices'     => can('billing.view') ? (new \MediFlow\Billing\BillingRepository())->forPatient((int) $patient['id']) : null,
            'portal'       => can('patients.edit') ? (new \MediFlow\Portal\PortalRepository())->accountByPatientId((int) $patient['id']) : false,
            'dataRequests' => can('privacy.manage') ? (new \MediFlow\Portal\PortalRepository())->dataRequests((int) $patient['id']) : null,
            'admission'    => can('inpatient.view') ? (new \MediFlow\Inpatient\InpatientRepository())->openAdmissionFor((int) $patient['id']) : null,
            'admissions'   => can('inpatient.view') ? (new \MediFlow\Inpatient\InpatientRepository())->admissionsFor((int) $patient['id']) : [],
            'coverages'    => can('insurance.manage') || can('billing.view') ? \MediFlow\Billing\InsuranceService::coverages((int) $patient['id']) : null,
            'consents'     => can('patients.edit') ? \MediFlow\Privacy\Consents::current((int) $patient['id']) : null,
            'consentLog'   => can('patients.edit') ? \MediFlow\Privacy\Consents::history((int) $patient['id']) : [],
            'maxUpload'    => (new DocumentService())->maxBytes(),
            'records'      => can('records.view') ? \MediFlow\Records\RecordService::search(['patient' => (int) $patient['id']], 1, 10) : null,
        ]);
    }

    public function edit(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        if ($patient['status'] === 'archived') {
            Session::flash('error', 'Restore this record before editing it.');
            Response::redirect('/patients/' . (int) $patient['id']);
        }
        $this->form($patient);
    }

    public function update(Request $request, string $id): void
    {
        $repo = new PatientRepository();
        $patient = $repo->find((int) $id) ?? Response::abort(404);
        if ($patient['status'] === 'archived') {
            Response::abort(409, 'Archived records cannot be edited.');
        }
        $d = $this->clean($request);
        (new PatientService())->update($patient, $d);
        Session::flash('success', 'Patient details saved.');
        Response::redirect('/patients/' . (int) $patient['id']);
    }

    public function archive(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $reason = mb_substr((string) $request->input('reason', ''), 0, 255);
        if ($reason === '') {
            Session::flash('error', 'Give a reason for archiving (e.g. duplicate record, transferred out).');
            Response::redirect('/patients/' . (int) $patient['id']);
        }
        (new PatientService())->archive($patient, $reason);
        Session::flash('success', 'Record archived. It is retained and can be restored; it no longer appears in normal searches.');
        Response::redirect('/patients/' . (int) $patient['id']);
    }

    public function restore(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        (new PatientService())->restore($patient);
        Session::flash('success', 'Record restored.');
        Response::redirect('/patients/' . (int) $patient['id']);
    }

    public function deceased(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        if ($request->input('confirm') !== '1') {
            Response::abort(400);
        }
        (new PatientService())->markDeceased($patient);
        Session::flash('success', 'Record marked as deceased. Future appointments can no longer be booked.');
        Response::redirect('/patients/' . (int) $patient['id']);
    }

    // ---- Documents ----

    public function uploadDocument(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $file = $request->file('document');
        if (!$file) {
            // An over-limit POST arrives with empty $_FILES — explain rather than fail silently.
            Session::flash('error', 'Choose a file to upload (PDF, JPEG, PNG or WebP).');
            Response::redirect('/patients/' . (int) $patient['id'] . '#documents');
        }
        try {
            (new DocumentService())->store($patient, $file, (string) $request->input('category', 'other'), mb_substr((string) $request->input('title', ''), 0, 150));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $patient['id'] . '#documents');
        }
        Session::flash('success', 'Document uploaded.');
        Response::redirect('/patients/' . (int) $patient['id'] . '#documents');
    }

    public function downloadDocument(Request $request, string $id, string $docId): void
    {
        $doc = (new PatientRepository())->document((int) $id, (int) $docId) ?? Response::abort(404);
        $path = DocumentService::absolutePath($doc['stored_path']) ?? Response::abort(404, 'The file is missing from storage.');
        AuditLogger::log('patient.document_downloaded', (int) $id, 'patient', ['document_id' => (int) $doc['id']]);

        $inline = $request->query('view') === '1';
        $name = preg_replace('/[^\w.\- ()]+/u', '_', $doc['original_name']);
        header_remove('Pragma');
        header('Content-Type: ' . $doc['mime']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        header_remove('Content-Security-Policy');
        if ($doc['mime'] !== 'application/pdf') {
            // Images: lock the document down completely. (Browsers' built-in PDF viewers break under a sandbox CSP.)
            header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        }
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }

    public function deleteDocument(Request $request, string $id, string $docId): void
    {
        $doc = (new PatientRepository())->document((int) $id, (int) $docId) ?? Response::abort(404);
        (new PatientRepository())->softDeleteDocument((int) $doc['id'], (int) \MediFlow\Auth\Auth::id());
        AuditLogger::log('patient.document_removed', (int) $id, 'patient', ['document_id' => (int) $doc['id']]);
        Session::flash('success', 'Document removed from the record. The file is retained in secure storage for audit purposes.');
        Response::redirect('/patients/' . (int) $id . '#documents');
    }

    private function form(?array $patient): void
    {
        $contacts = $patient ? (new PatientRepository())->contacts((int) $patient['id']) : [];
        $defaults = $patient ?? [];
        foreach (['nok' => 'next_of_kin', 'em' => 'emergency'] as $p => $type) {
            $defaults[$p . '_name'] = $contacts[$type]['name'] ?? '';
            $defaults[$p . '_relationship'] = $contacts[$type]['relationship'] ?? '';
            $defaults[$p . '_phone'] = $contacts[$type]['phone'] ?? '';
        }
        $values = [];
        foreach (self::FORM_FIELDS as $f) {
            $values[$f] = old($f, (string) ($defaults[$f] ?? ''));
        }
        $dupes = Session::get('_patient_dupes');
        Session::forget('_patient_dupes');
        $this->view('patients/form', [
            'pageTitle' => $patient ? 'Edit patient' : 'Register patient',
            'patient'   => $patient,
            'values'    => $values,
            'dupes'     => $dupes,
        ]);
    }

    private function clean(Request $request): array
    {
        $d = $request->only(self::FORM_FIELDS);
        $d = $this->validate($d, PatientService::RULES, [
            'date_of_birth' => 'Date of birth', 'nok_name' => 'Next of kin name', 'nok_phone' => 'Next of kin phone',
            'nok_relationship' => 'Relationship', 'em_name' => 'Emergency contact name', 'em_phone' => 'Emergency contact phone', 'em_relationship' => 'Relationship',
        ]);
        $errors = [];
        foreach (['nok' => 'Next of kin', 'em' => 'Emergency contact'] as $p => $label) {
            if (($d[$p . '_name'] !== '') !== ($d[$p . '_phone'] !== '')) {
                $errors[$d[$p . '_name'] === '' ? $p . '_name' : $p . '_phone'] = "$label needs both a name and a phone number.";
            }
        }
        if ($errors) {
            $this->failBack($errors, $d);
        }
        return $d;
    }
}
