<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Portal\Notifier;
use MediFlow\Portal\PortalRepository;
use MediFlow\Portal\PortalService;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

/** Staff-side management of patient portal access, appointment requests and information requests. */
final class PortalAdminController extends Controller
{
    // ---------- online (self) registrations ----------

    public function confirmIdentity(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        try {
            (new \MediFlow\Portal\PatientLink())->confirmIdentity($patient, (string) $request->input('evidence', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $patient['id'] . '#identity');
        }
        Session::flash('success', 'Identity confirmed. This is now a normal patient record.');
        Response::redirect('/patients/' . (int) $patient['id']);
    }

    public function linkExisting(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        try {
            $target = (new \MediFlow\Portal\PatientLink())->linkToExisting($patient, (string) $request->input('existing_no', ''), (string) $request->input('evidence', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $patient['id'] . '#identity');
        }
        Session::flash('success', 'Portal account linked to ' . $target['patient_no'] . '. The duplicate online record was archived.');
        Response::redirect('/patients/' . (int) $target['id']);
    }

    // ---------- portal access ----------

    public function invite(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        try {
            $code = (new PortalService())->invite($patient);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $patient['id'] . '#portal');
        }
        Session::put('_portal_slip', ['patient_id' => (int) $patient['id'], 'code' => $code]);
        Response::redirect('/patients/' . (int) $patient['id'] . '/portal/slip');
    }

    /** Printable activation slip. The code is held in the session once and is gone after this page. */
    public function slip(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $slip = Session::get('_portal_slip');
        Session::forget('_portal_slip');
        if (!$slip || (int) $slip['patient_id'] !== (int) $patient['id']) {
            Session::flash('warning', 'For security the activation code is shown only once. Issue a new code if it was not given to the patient.');
            Response::redirect('/patients/' . (int) $patient['id'] . '#portal');
        }
        $this->view('portal_admin/slip', ['pageTitle' => 'Portal activation slip', 'p' => $patient, 'code' => $slip['code']], 'layouts/print');
    }

    public function disable(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        try {
            (new PortalService())->disable($patient, (string) $request->input('reason', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $patient['id'] . '#portal');
        }
        Session::flash('success', 'Portal access disabled. The patient has been signed out.');
        Response::redirect('/patients/' . (int) $patient['id'] . '#portal');
    }

    // ---------- appointment requests ----------

    public function appointmentRequests(Request $request): void
    {
        $rows = Database::instance()->all(
            "SELECT r.*, p.patient_no, p.first_name, p.last_name, p.phone, d.name AS department_name FROM appointment_requests r
             JOIN patients p ON p.id = r.patient_id LEFT JOIN departments d ON d.id = r.department_id
             WHERE r.status = 'pending' ORDER BY r.preferred_date, r.id"
        );
        $this->view('portal_admin/appointment_requests', ['pageTitle' => 'Appointment requests', 'rows' => $rows]);
    }

    public function declineRequest(Request $request, string $id): void
    {
        $db = Database::instance();
        $r = $db->one("SELECT * FROM appointment_requests WHERE id = ? AND status = 'pending'", [(int) $id]) ?? Response::abort(404);
        $msg = trim((string) $request->input('response', ''));
        if (mb_strlen($msg) < 5) {
            Session::flash('error', 'Tell the patient why (at least 5 characters). They will see this message.');
            Response::redirect('/appointments/requests');
        }
        $db->run("UPDATE appointment_requests SET status = 'declined', response = ?, handled_by = ?, handled_at = UTC_TIMESTAMP() WHERE id = ?", [mb_substr($msg, 0, 255), Auth::id(), (int) $r['id']]);
        AuditLogger::log('portal.request_declined', (int) $r['patient_id'], 'patient', ['request_id' => (int) $r['id']]);
        Notifier::patient((int) $r['patient_id'], 'appointment_request', 'Your appointment request could not be booked', mb_substr($msg, 0, 255), '/portal/appointments');
        Session::flash('success', 'Request declined and the patient notified.');
        Response::redirect('/appointments/requests');
    }

    // ---------- information (data-subject) requests ----------

    public function dataRequests(Request $request): void
    {
        $status = in_array($request->query('status'), ['open', 'in_progress', 'completed', 'rejected', 'withdrawn'], true) ? (string) $request->query('status') : '';
        $rows = Database::instance()->all(
            "SELECT r.*, p.patient_no, p.first_name, p.last_name FROM data_requests r JOIN patients p ON p.id = r.patient_id "
            . ($status !== '' ? 'WHERE r.status = ? ' : "WHERE r.status IN ('open','in_progress') ") . 'ORDER BY r.due_date, r.id LIMIT 200',
            $status !== '' ? [$status] : []
        );
        $this->view('portal_admin/data_requests', ['pageTitle' => 'Information requests', 'rows' => $rows, 'status' => $status]);
    }

    public function dataRequest(Request $request, string $id): void
    {
        $r = Database::instance()->one(
            "SELECT r.*, p.patient_no, p.first_name, p.last_name, p.id AS pid, CONCAT(u.first_name, ' ', u.last_name) AS handled_by_name
             FROM data_requests r JOIN patients p ON p.id = r.patient_id LEFT JOIN users u ON u.id = r.handled_by WHERE r.id = ?",
            [(int) $id]
        ) ?? Response::abort(404);
        $this->view('portal_admin/data_request', ['pageTitle' => 'Request ' . $r['ref'], 'r' => $r]);
    }

    public function updateDataRequest(Request $request, string $id): void
    {
        $db = Database::instance();
        $r = $db->one('SELECT * FROM data_requests WHERE id = ?', [(int) $id]) ?? Response::abort(404);
        $status = (string) $request->input('status', '');
        $response = trim((string) $request->input('response', ''));
        if (!in_array($status, ['in_progress', 'completed', 'rejected'], true) || in_array($r['status'], ['completed', 'rejected', 'withdrawn'], true)) {
            Session::flash('error', 'That change is not allowed.');
            Response::redirect('/privacy/requests/' . (int) $r['id']);
        }
        if (in_array($status, ['completed', 'rejected'], true) && mb_strlen($response) < 10) {
            Session::flash('error', 'Write the response to the patient (at least 10 characters). For a refusal, give the reason, e.g. a legal retention requirement.');
            Response::redirect('/privacy/requests/' . (int) $r['id']);
        }
        $db->run(
            'UPDATE data_requests SET status = ?, response = ?, handled_by = ?, closed_at = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [$status, $response !== '' ? mb_substr($response, 0, 5000) : $r['response'], Auth::id(), in_array($status, ['completed', 'rejected'], true) ? now_utc() : null, (int) $r['id']]
        );
        AuditLogger::log('privacy.request_' . $status, (int) $r['patient_id'], 'patient', ['request_id' => (int) $r['id']]);
        if (in_array($status, ['completed', 'rejected'], true)) {
            Notifier::patient((int) $r['patient_id'], 'data_request', 'Response to your information request ' . $r['ref'], null, '/portal/requests');
        }
        Session::flash('success', 'Request updated.');
        Response::redirect('/privacy/requests/' . (int) $r['id']);
    }

    /** Record a request made in person, by phone, email or letter. */
    public function logDataRequest(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $channel = in_array($request->input('channel'), ['in_person', 'email', 'phone', 'letter'], true) ? (string) $request->input('channel') : 'in_person';
        try {
            $rid = (new PortalService())->submitDataRequest((int) $patient['id'], (string) $request->input('type', ''), (string) $request->input('details', ''), $channel);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $patient['id'] . '#privacy');
        }
        Session::flash('success', 'Request logged.');
        Response::redirect('/privacy/requests/' . $rid);
    }
}
