<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Clinical\ClinicalRepository;
use MediFlow\Clinical\ClinicalService;
use MediFlow\Clinical\ConsultationRepository;
use MediFlow\Clinical\LabRepository;
use MediFlow\Clinical\PrescriptionRepository;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\AppointmentRepository;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

/** The patient's clinical chart and the small entries recorded directly on it. */
final class ClinicalController extends Controller
{
    public function chart(Request $request, string $id): void
    {
        $patient = $this->patient($id);
        $pid = (int) $patient['id'];
        $repo = new ClinicalRepository();
        AuditLogger::log('clinical.chart_viewed', $pid, 'patient');

        // Today's open visit for this patient, so a doctor can start the consultation from the chart.
        $openVisit = null;
        if (can('clinical.write')) {
            $today = local_now()->format('Y-m-d');
            foreach ((new AppointmentRepository())->forPatient($pid, 10) as $a) {
                if (in_array($a['status'], ['checked_in', 'in_progress'], true) && utc_to_local($a['starts_at'])->format('Y-m-d') === $today) {
                    $openVisit = $a;
                    break;
                }
            }
        }

        $this->view('clinical/chart', [
            'pageTitle'     => 'Clinical record — ' . $patient['first_name'] . ' ' . $patient['last_name'],
            'p'             => $patient,
            'allergies'     => $repo->allergies($pid, true),
            'history'       => $repo->history($pid),
            'problems'      => $repo->activeDiagnoses($pid),
            'vitals'        => $repo->vitals($pid, 10),
            'notes'         => $repo->notes($pid),
            'plans'         => $repo->plans($pid),
            'consultations' => (new ConsultationRepository())->forPatient($pid),
            'prescriptions' => (new PrescriptionRepository())->forPatient($pid),
            'labOrders'     => can('lab.view') || can('clinical.view') ? (new LabRepository())->forPatient($pid) : [],
            'openVisit'     => $openVisit,
        ]);
    }

    public function addAllergy(Request $request, string $id): void
    {
        $patient = $this->patient($id);
        $d = $this->validate($request->only(['allergen', 'category', 'reaction', 'severity']), [
            'allergen' => 'required|max:150', 'category' => 'required|in:' . implode(',', array_keys(ClinicalService::ALLERGY_CATEGORIES)),
            'reaction' => 'max:255', 'severity' => 'required|in:' . implode(',', array_keys(ClinicalService::SEVERITY)),
        ]);
        $this->run(fn () => (new ClinicalService())->addAllergy($patient, $d), $patient, 'Allergy recorded.', '#allergies');
    }

    public function addHistory(Request $request, string $id): void
    {
        $patient = $this->patient($id);
        $d = $this->validate($request->only(['category', 'description', 'onset']), [
            'category' => 'required|in:' . implode(',', array_keys(ClinicalService::HISTORY_CATEGORIES)),
            'description' => 'required|max:500', 'onset' => 'max:60',
        ]);
        $this->run(fn () => (new ClinicalService())->addHistory($patient, $d), $patient, 'History entry added.', '#history');
    }

    public function addVitals(Request $request, string $id): void
    {
        $patient = $this->patient($id);
        $fields = array_merge(array_keys(ClinicalService::VITAL_LIMITS), ['notes', 'recorded_at_date', 'recorded_at_time', 'consultation_id', 'return_to']);
        $d = $request->only($fields);
        $consultationId = $this->ownConsultationId($d['consultation_id'] ?? '', (int) $patient['id']);
        try {
            (new ClinicalService())->recordVitals($patient, $d, $consultationId);
        } catch (\RuntimeException $e) {
            $this->failBack(['vitals' => $e->getMessage()], $d, $e->getMessage());
        }
        Session::flash('success', 'Vital signs recorded.');
        Response::redirect($consultationId ? '/consultations/' . $consultationId . '#vitals' : '/patients/' . (int) $patient['id'] . '/clinical#vitals');
    }

    public function addNote(Request $request, string $id): void
    {
        $patient = $this->patient($id);
        $type = (string) $request->input('note_type', 'progress');
        // Nurses (vitals.record without clinical.write) write nursing notes only.
        if (!can('clinical.write')) {
            $type = 'nursing';
        }
        $consultationId = $this->ownConsultationId((string) $request->input('consultation_id', ''), (int) $patient['id']);
        try {
            (new ClinicalService())->addNote($patient, $type, (string) $request->input('body', ''), $consultationId);
        } catch (\RuntimeException $e) {
            $this->failBack(['body' => $e->getMessage()], ['body' => $request->input('body')], $e->getMessage());
        }
        Session::flash('success', 'Note signed and added to the record.');
        Response::redirect($consultationId ? '/consultations/' . $consultationId . '#notes' : '/patients/' . (int) $patient['id'] . '/clinical#notes');
    }

    public function addPlan(Request $request, string $id): void
    {
        $patient = $this->patient($id);
        $d = $this->validate($request->only(['title', 'goals', 'interventions', 'start_date', 'review_date', 'consultation_id']), [
            'title' => 'required|max:150', 'goals' => 'max:5000', 'interventions' => 'required|max:10000',
            'start_date' => 'required|date', 'review_date' => 'date',
        ], ['interventions' => 'Planned care']);
        if ($d['review_date'] && $d['review_date'] < $d['start_date']) {
            $this->failBack(['review_date' => 'The review date must be on or after the start date.'], $d);
        }
        $cid = $this->ownConsultationId((string) $d['consultation_id'], (int) $patient['id']);
        $this->run(fn () => (new ClinicalService())->addPlan($patient, $d, $cid), $patient, 'Treatment plan added.', '#plans');
    }

    public function changeStatus(Request $request, string $id, string $kind, string $entry): void
    {
        $patient = $this->patient($id);
        if (!in_array($kind, ['allergy', 'history', 'vitals', 'note', 'diagnosis', 'plan'], true)) {
            Response::abort(404);
        }
        // Allergies, vitals and notes are also maintained by nurses; the rest are clinician decisions.
        if (in_array($kind, ['history', 'diagnosis', 'plan'], true) && !can('clinical.write')) {
            Response::abort(403);
        }
        try {
            (new ClinicalService())->changeStatus($patient, $kind, (int) $entry, (string) $request->input('status'), (string) $request->input('reason', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::back('/patients/' . (int) $patient['id'] . '/clinical');
        }
        Session::flash('success', 'Record updated. The original entry is kept for the audit trail.');
        Response::back('/patients/' . (int) $patient['id'] . '/clinical');
    }

    private function patient(string $id): array
    {
        return (new PatientRepository())->find((int) $id) ?? Response::abort(404);
    }

    /** A consultation id from a form is only honoured if it belongs to this patient. */
    private function ownConsultationId(string $raw, int $patientId): ?int
    {
        if (!ctype_digit($raw)) {
            return null;
        }
        $c = (new ConsultationRepository())->find((int) $raw);
        return ($c && (int) $c['patient_id'] === $patientId) ? (int) $c['id'] : null;
    }

    private function run(callable $fn, array $patient, string $ok, string $anchor): void
    {
        try {
            $fn();
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/patients/' . (int) $patient['id'] . '/clinical' . $anchor);
        }
        Session::flash('success', $ok);
        Response::back('/patients/' . (int) $patient['id'] . '/clinical' . $anchor);
    }
}
