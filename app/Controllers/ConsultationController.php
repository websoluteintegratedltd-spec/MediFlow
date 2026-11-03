<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Clinical\ClinicalRepository;
use MediFlow\Clinical\ConsultationRepository;
use MediFlow\Clinical\ConsultationService;
use MediFlow\Clinical\LabRepository;
use MediFlow\Clinical\PrescriptionRepository;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\AppointmentRepository;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

final class ConsultationController extends Controller
{
    private const FIELDS = ['presenting_complaint', 'history', 'examination', 'assessment', 'plan', 'follow_up_instructions', 'follow_up_date'];

    /** The signed-in clinician's consultations, drafts first. */
    public function index(Request $request): void
    {
        $status = in_array($request->query('status'), ['draft', 'completed'], true) ? (string) $request->query('status') : null;
        $this->view('consultations/index', [
            'pageTitle' => 'My consultations',
            'rows'      => (new ConsultationRepository())->forDoctor((int) Auth::id(), $status),
            'status'    => $status,
        ]);
    }

    public function start(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $appointment = null;
        if (ctype_digit((string) $request->input('appointment_id', ''))) {
            $appointment = (new AppointmentRepository())->find((int) $request->input('appointment_id')) ?? Response::abort(404);
        }
        try {
            $cid = (new ConsultationService())->start($patient, $appointment);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::back('/patients/' . (int) $patient['id'] . '/clinical');
        }
        Response::redirect('/consultations/' . $cid);
    }

    /** Start from an appointment page ("Start consultation" button). */
    public function startFromAppointment(Request $request, string $id): void
    {
        $appt = (new AppointmentRepository())->find((int) $id) ?? Response::abort(404);
        $patient = (new PatientRepository())->find((int) $appt['patient_id']);
        try {
            $cid = (new ConsultationService())->start($patient, $appt);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/appointments/' . (int) $appt['id']);
        }
        Response::redirect('/consultations/' . $cid);
    }

    public function show(Request $request, string $id): void
    {
        $c = (new ConsultationRepository())->find((int) $id) ?? Response::abort(404);
        $pid = (int) $c['patient_id'];
        $clinical = new ClinicalRepository();
        AuditLogger::log('clinical.consultation_viewed', (int) $c['id'], 'consultation');
        $service = new ConsultationService();
        $values = [];
        foreach (self::FIELDS as $f) {
            $values[$f] = old($f, (string) ($c[$f] ?? ''));
        }
        $this->view('consultations/show', [
            'pageTitle'     => 'Consultation ' . $c['ref'],
            'c'             => $c,
            'values'        => $values,
            'editable'      => $c['status'] === 'draft' && $service->isAuthor($c) && can('clinical.write'),
            'allergies'     => $clinical->allergies($pid),
            'diagnoses'     => $clinical->diagnosesForConsultation((int) $c['id']),
            'vitals'        => $clinical->vitals($pid, 5),
            'notes'         => $clinical->notes($pid, (int) $c['id']),
            'prescriptions' => (new PrescriptionRepository())->forPatient($pid, (int) $c['id']),
            'labOrders'     => (new LabRepository())->forPatient($pid, (int) $c['id']),
            'amendments'    => $clinical->amendments('consultation', (int) $c['id']),
        ]);
    }

    public function save(Request $request, string $id): void
    {
        $c = (new ConsultationRepository())->find((int) $id) ?? Response::abort(404);
        $d = $request->only(self::FIELDS);
        $complete = $request->input('action') === 'complete';
        try {
            $complete ? (new ConsultationService())->complete($c, $d) : (new ConsultationService())->saveDraft($c, $d);
        } catch (\RuntimeException $e) {
            // Keep what the clinician typed even when completion is refused.
            if ($complete && $c['status'] === 'draft' && (int) $c['doctor_id'] === Auth::id()) {
                try {
                    (new ConsultationService())->saveDraft($c, $d);
                } catch (\RuntimeException) {
                }
            }
            $this->failBack(['consultation' => $e->getMessage()], $d, $e->getMessage());
        }
        Session::flash('success', $complete ? 'Consultation completed and signed.' : 'Draft saved.');
        Response::redirect('/consultations/' . (int) $c['id']);
    }

    public function amendForm(Request $request, string $id): void
    {
        $c = (new ConsultationRepository())->find((int) $id) ?? Response::abort(404);
        if ($c['status'] !== 'completed') {
            Response::redirect('/consultations/' . (int) $c['id']);
        }
        $values = [];
        foreach (self::FIELDS as $f) {
            $values[$f] = old($f, (string) ($c[$f] ?? ''));
        }
        $this->view('consultations/amend', ['pageTitle' => 'Amend ' . $c['ref'], 'c' => $c, 'values' => $values]);
    }

    public function amend(Request $request, string $id): void
    {
        $c = (new ConsultationRepository())->find((int) $id) ?? Response::abort(404);
        $d = $request->only(self::FIELDS);
        try {
            $n = (new ConsultationService())->amend($c, $d, (string) $request->input('reason', ''));
        } catch (\RuntimeException $e) {
            $this->failBack(['reason' => $e->getMessage()], $d + ['reason' => $request->input('reason')], $e->getMessage());
        }
        Session::flash('success', "Amendment recorded ($n section" . ($n === 1 ? '' : 's') . ' changed). The original text is kept in the amendment history.');
        Response::redirect('/consultations/' . (int) $c['id'] . '#amendments');
    }

    public function addDiagnosis(Request $request, string $id): void
    {
        $c = (new ConsultationRepository())->find((int) $id) ?? Response::abort(404);
        $d = $this->validate($request->only(['code', 'description', 'type', 'certainty', 'reason']), [
            'code' => 'max:20', 'description' => 'required|max:255',
            'type' => 'required|in:' . implode(',', array_keys(ConsultationService::DX_TYPES)),
            'certainty' => 'required|in:' . implode(',', array_keys(ConsultationService::DX_CERTAINTY)),
        ], ['code' => 'ICD-10 code', 'description' => 'Diagnosis']);
        if ($d['code'] !== '' && !preg_match('/^[A-Za-z][0-9][0-9A-Za-z](\.[0-9A-Za-z]{1,4})?$/', $d['code'])) {
            $this->failBack(['code' => 'Enter a valid ICD-10 code (e.g. B54, I10, E11.9) or leave it blank.'], $d);
        }
        try {
            (new ConsultationService())->addDiagnosis($c, $d, (string) $d['reason']);
        } catch (\RuntimeException $e) {
            $this->failBack(['description' => $e->getMessage()], $d, $e->getMessage());
        }
        Session::flash('success', 'Diagnosis added.');
        Response::redirect('/consultations/' . (int) $c['id'] . '#diagnoses');
    }
}
