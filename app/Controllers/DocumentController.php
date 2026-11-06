<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Clinical\DocumentService;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Portal\PortalAuth;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

/** Referral letters, medical certificates, sick notes, medical reports and discharge summaries. */
final class DocumentController extends Controller
{
    public function create(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $type = array_key_exists((string) $request->query('type'), DocumentService::TYPES) && $request->query('type') !== 'discharge_summary' ? (string) $request->query('type') : 'referral';
        $this->view('documents/form', ['pageTitle' => 'New document', 'p' => $patient, 'type' => $type, 'documents' => DocumentService::forPatient((int) $patient['id'])]);
    }

    public function store(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $d = $this->validate($request->only(['type', 'title', 'recipient', 'body', 'valid_from', 'valid_to']), [
            'type' => 'required|in:referral,medical_certificate,sick_note,medical_report', 'title' => 'max:190', 'recipient' => 'max:255',
            'body' => 'required|max:20000', 'valid_from' => 'date', 'valid_to' => 'date',
        ], ['body' => 'Content']);
        try {
            $docId = (new DocumentService())->issue($d + ['patient_id' => (int) $patient['id'], 'shared_with_patient' => $request->input('share') === '1']);
        } catch (\RuntimeException $e) {
            $this->failBack(['body' => $e->getMessage()], $d, $e->getMessage());
        }
        Session::flash('success', 'Document issued. Print it below.');
        Response::redirect('/letters/' . $docId);
    }

    public function show(Request $request, string $id): void
    {
        $doc = DocumentService::find((int) $id) ?? Response::abort(404);
        AuditLogger::log('document.viewed', (int) $doc['patient_id'], 'patient', ['document_id' => (int) $doc['id']]);
        $this->view('documents/print', ['pageTitle' => DocumentService::TYPES[$doc['type']] . ' ' . $doc['ref'], 'd' => $doc, 'staff' => true], 'layouts/print');
    }

    public function revoke(Request $request, string $id): void
    {
        $doc = DocumentService::find((int) $id) ?? Response::abort(404);
        try {
            (new DocumentService())->revoke($doc, (string) $request->input('reason', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $doc['patient_id'] . '/letters/new');
        }
        Session::flash('success', 'Document revoked. It no longer appears in the patient portal.');
        Response::redirect('/patients/' . (int) $doc['patient_id'] . '/letters/new');
    }

    // ---------- patient portal ----------

    public function portalIndex(Request $request): void
    {
        $p = PortalAuth::patient();
        $this->view('portal/documents', ['pageTitle' => 'Documents', 'me' => $p, 'unread' => (new \MediFlow\Portal\PortalRepository())->unreadCount((int) $p['patient_id']),
            'docs' => DocumentService::forPatient((int) $p['patient_id'], true)], 'layouts/portal');
    }

    public function portalShow(Request $request, string $id): void
    {
        $p = PortalAuth::patient();
        $doc = DocumentService::find((int) $id);
        if (!$doc || (int) $doc['patient_id'] !== (int) $p['patient_id'] || !(int) $doc['shared_with_patient'] || $doc['status'] !== 'issued') {
            Response::abort(404);
        }
        AuditLogger::log('document.viewed', (int) $doc['patient_id'], 'patient', ['document_id' => (int) $doc['id'], 'portal' => true]);
        $this->view('documents/print', ['pageTitle' => DocumentService::TYPES[$doc['type']], 'd' => $doc, 'staff' => false], 'layouts/print');
    }
}
