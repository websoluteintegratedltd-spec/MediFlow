<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Clinical\AllergyConflict;
use MediFlow\Clinical\ClinicalRepository;
use MediFlow\Clinical\ConsultationRepository;
use MediFlow\Clinical\PrescriptionRepository;
use MediFlow\Clinical\PrescriptionService;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Services\AuditLogger;

final class PrescriptionController extends Controller
{
    public function create(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $consultation = $this->consultation((string) $request->query('consultation', ''), (int) $patient['id']);
        $old = Session::get('_rx_old', []);
        $conflict = Session::get('_rx_conflict');
        Session::forget('_rx_old');
        Session::forget('_rx_conflict');
        $this->view('prescriptions/form', [
            'pageTitle'    => 'New prescription',
            'p'            => $patient,
            'consultation' => $consultation,
            'allergies'    => (new ClinicalRepository())->allergies((int) $patient['id']),
            'items'        => $old['items'] ?? [[]],
            'notes'        => $old['notes'] ?? '',
            'conflict'     => $conflict,
        ]);
    }

    public function store(Request $request, string $id): void
    {
        $patient = (new PatientRepository())->find((int) $id) ?? Response::abort(404);
        $consultation = $this->consultation((string) $request->input('consultation_id', ''), (int) $patient['id']);
        $items = $request->input('items', []);
        $items = is_array($items) ? array_values($items) : [];
        $notes = (string) $request->input('notes', '');
        $back = '/patients/' . (int) $patient['id'] . '/prescriptions/new' . ($consultation ? '?consultation=' . (int) $consultation['id'] : '');
        try {
            $rxId = (new PrescriptionService())->create($patient, $consultation, $items, $notes, (string) $request->input('override_reason', ''));
        } catch (AllergyConflict $e) {
            AuditLogger::log('clinical.allergy_alert_shown', (int) $patient['id'], 'patient', ['matches' => count($e->matches)]);
            Session::put('_rx_old', ['items' => $items, 'notes' => $notes]);
            Session::put('_rx_conflict', $e->matches);
            Response::redirect($back);
        } catch (\RuntimeException $e) {
            Session::put('_rx_old', ['items' => $items, 'notes' => $notes]);
            Session::flash('error', $e->getMessage());
            Response::redirect($back);
        }
        Session::flash('success', 'Prescription issued.');
        Response::redirect('/prescriptions/' . $rxId);
    }

    public function show(Request $request, string $id): void
    {
        $rx = (new PrescriptionRepository())->find((int) $id) ?? Response::abort(404);
        AuditLogger::log('clinical.prescription_viewed', (int) $rx['id'], 'prescription');
        $this->view('prescriptions/show', [
            'pageTitle' => 'Prescription ' . $rx['ref'],
            'rx'        => $rx,
            'allergies' => (new ClinicalRepository())->allergies((int) $rx['patient_id']),
        ], $request->query('print') === '1' ? 'layouts/print' : 'layouts/app');
    }

    public function cancel(Request $request, string $id): void
    {
        $rx = (new PrescriptionRepository())->find((int) $id) ?? Response::abort(404);
        try {
            (new PrescriptionService())->cancel($rx, (string) $request->input('reason', ''));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/prescriptions/' . (int) $rx['id']);
        }
        Session::flash('success', 'Prescription cancelled.');
        Response::redirect('/prescriptions/' . (int) $rx['id']);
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
