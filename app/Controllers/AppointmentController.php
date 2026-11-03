<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use DateTimeImmutable;
use MediFlow\Auth\Auth;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\AppointmentRepository;
use MediFlow\Repositories\DepartmentRepository;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Repositories\StaffRepository;
use MediFlow\Services\AppointmentService;
use MediFlow\Services\AuditLogger;

final class AppointmentController extends Controller
{
    public function index(Request $request): void
    {
        $view = $request->query('view') === 'week' ? 'week' : 'day';
        $date = valid_date($request->query('date')) ? (string) $request->query('date') : local_now()->format('Y-m-d');
        $day = new DateTimeImmutable($date, hospital_tz());

        // Doctors land on their own list; "doctor=all" shows everyone.
        $doctorParam = (string) $request->query('doctor', Auth::user()['role_slug'] === 'doctor' ? (string) Auth::id() : 'all');
        $f = [
            'doctor'     => ctype_digit($doctorParam) ? (int) $doctorParam : null,
            'department' => ctype_digit((string) $request->query('department', '')) ? (int) $request->query('department') : null,
            'status'     => array_key_exists((string) $request->query('status'), self::statusOptions()) ? (string) $request->query('status') : null,
        ];

        if ($view === 'week') {
            $from = $day->modify('monday this week');
            $to = $from->modify('+7 days');
        } else {
            $from = $day;
            $to = $day->modify('+1 day');
        }
        $rows = (new AppointmentRepository())->between(local_to_utc($from->format('Y-m-d 00:00')), local_to_utc($to->format('Y-m-d 00:00')), $f);

        $this->view('appointments/index', [
            'pageTitle'   => 'Appointments',
            'view'        => $view,
            'date'        => $date,
            'from'        => $from,
            'to'          => $to,
            'rows'        => $rows,
            'doctorParam' => $doctorParam,
            'filters'     => $f,
            'doctors'     => (new StaffRepository())->doctorOptions(),
            'departments' => (new DepartmentRepository())->options(),
        ]);
    }

    public function create(Request $request): void
    {
        $patient = null;
        $results = null;
        $q = mb_substr((string) $request->query('q', ''), 0, 80);
        if (ctype_digit((string) $request->query('patient', ''))) {
            $patient = (new PatientRepository())->find((int) $request->query('patient'));
            if ($patient && $patient['status'] !== 'active') {
                Session::flashNow('error', 'This patient record is not active, so appointments cannot be booked.');
                $patient = null;
            }
        } elseif ($q !== '') {
            $results = (new PatientRepository())->search($q, 'active', 1, 10)['rows'];
        }
        $this->bookingForm($request, $patient, null, $q, $results);
    }

    public function store(Request $request): void
    {
        $d = $this->bookingInput($request);
        $d['patient_id'] = (int) $request->input('patient_id');
        try {
            [$id, $ref] = (new AppointmentService())->book($d);
        } catch (\RuntimeException $e) {
            $this->failBack(['time' => $e->getMessage()], $request->all(), $e->getMessage());
        }
        // Booking from a patient-portal request closes that request (same patient, still pending only).
        if (ctype_digit((string) $request->input('request_id', ''))) {
            \MediFlow\Core\Database::instance()->run(
                "UPDATE appointment_requests SET status = 'booked', appointment_id = ?, handled_by = ?, handled_at = UTC_TIMESTAMP()
                 WHERE id = ? AND patient_id = ? AND status = 'pending'",
                [$id, Auth::id(), (int) $request->input('request_id'), $d['patient_id']]
            );
        }
        Session::flash('success', "Appointment $ref booked for " . utc_to_local(local_to_utc($d['date'] . ' ' . $d['time']))->format('D j M, H:i') . '.');
        Response::redirect('/appointments/' . $id);
    }

    public function show(Request $request, string $id): void
    {
        $a = (new AppointmentRepository())->find((int) $id) ?? Response::abort(404);
        $consultation = can('clinical.view') ? (new \MediFlow\Clinical\ConsultationRepository())->findByAppointment((int) $a['id']) : null;
        $this->view('appointments/show', ['pageTitle' => 'Appointment ' . $a['ref'], 'a' => $a, 'consultationId' => $consultation['id'] ?? null]);
    }

    public function rescheduleForm(Request $request, string $id): void
    {
        $a = (new AppointmentRepository())->find((int) $id) ?? Response::abort(404);
        if ($a['status'] !== 'scheduled') {
            Session::flash('error', 'Only scheduled appointments can be rescheduled.');
            Response::redirect('/appointments/' . (int) $a['id']);
        }
        $patient = (new PatientRepository())->find((int) $a['patient_id']);
        $this->bookingForm($request, $patient, $a, '', null);
    }

    public function reschedule(Request $request, string $id): void
    {
        $a = (new AppointmentRepository())->find((int) $id) ?? Response::abort(404);
        try {
            (new AppointmentService())->reschedule($a, $this->bookingInput($request));
        } catch (\RuntimeException $e) {
            $this->failBack(['time' => $e->getMessage()], $request->all(), $e->getMessage());
        }
        Session::flash('success', 'Appointment rescheduled.');
        Response::redirect('/appointments/' . (int) $a['id']);
    }

    public function cancel(Request $request, string $id): void
    {
        $a = (new AppointmentRepository())->find((int) $id) ?? Response::abort(404);
        $reason = mb_substr((string) $request->input('cancel_reason', ''), 0, 255);
        if ($reason === '') {
            $this->failBack(['cancel_reason' => 'Give a reason for the cancellation.']);
        }
        try {
            (new AppointmentService())->cancel($a, $reason);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/appointments/' . (int) $a['id']);
        }
        Session::flash('success', 'Appointment cancelled.');
        Response::redirect('/appointments/' . (int) $a['id']);
    }

    public function status(Request $request, string $id): void
    {
        $a = (new AppointmentRepository())->find((int) $id) ?? Response::abort(404);
        try {
            (new AppointmentService())->transition($a, (string) $request->input('status'));
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::back('/appointments/' . (int) $a['id']);
        }
        Session::flash('success', 'Status updated.');
        Response::back('/appointments/' . (int) $a['id']);
    }

    /** Printable call list for the next day's reminders (no SMS/email provider is configured yet). */
    public function reminders(Request $request): void
    {
        $date = valid_date($request->query('date')) ? (string) $request->query('date') : local_now()->modify('+1 day')->format('Y-m-d');
        $next = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
        $rows = (new AppointmentRepository())->between(local_to_utc("$date 00:00"), local_to_utc("$next 00:00"), ['status' => 'scheduled']);
        AuditLogger::log('appointment.reminder_list_viewed', null, 'appointment', ['date' => $date, 'count' => count($rows)]);
        $this->view('appointments/reminders', ['pageTitle' => 'Reminder call list', 'date' => $date, 'rows' => $rows]);
    }

    public static function statusOptions(): array
    {
        return ['scheduled' => 'Scheduled', 'checked_in' => 'Checked in', 'in_progress' => 'With doctor', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'Did not attend'];
    }

    private function bookingForm(Request $request, ?array $patient, ?array $appt, string $q, ?array $results): void
    {
        $service = new AppointmentService();
        $doctorId = ctype_digit((string) $request->query('doctor', '')) ? (int) $request->query('doctor') : (int) ($appt['doctor_id'] ?? old('doctor_id', '0'));
        $date = valid_date($request->query('date')) ? (string) $request->query('date')
            : ($appt ? utc_to_local($appt['starts_at'])->format('Y-m-d') : (valid_date(old('date')) ? old('date') : local_now()->format('Y-m-d')));
        $doctors = (new StaffRepository())->doctorOptions();
        if (!isset($doctors[$doctorId])) {
            $doctorId = 0;
        }
        $slots = $doctorId ? $service->slots($doctorId, $date, $appt ? (int) $appt['id'] : null) : [];
        $this->view('appointments/form', [
            'pageTitle'   => $appt ? 'Reschedule ' . $appt['ref'] : 'Book appointment',
            'patient'     => $patient,
            'appt'        => $appt,
            'q'           => $q,
            'results'     => $results,
            'doctors'     => $doctors,
            'doctorId'    => $doctorId,
            'date'        => $date,
            'slots'       => $slots,
            'hasSchedule' => $doctorId ? $service->hasSchedule($doctorId) : false,
            'departments' => (new DepartmentRepository())->options(),
            'requestId'   => ctype_digit((string) $request->query('request', '')) ? (int) $request->query('request') : null,
        ]);
    }

    private function bookingInput(Request $request): array
    {
        $raw = $request->only(['doctor_id', 'department_id', 'date', 'slot', 'time', 'minutes', 'type', 'reason', 'outside_hours']);
        // A chosen slot is "HH:MM|minutes|department"; a manual time uses the time + minutes fields.
        if (!empty($raw['slot']) && preg_match('/^(\d{2}:\d{2})\|(\d{1,3})\|(\d*)$/', (string) $raw['slot'], $m)) {
            $raw['time'] = $m[1];
            $raw['minutes'] = $m[2];
            $raw['department_id'] = $raw['department_id'] ?: $m[3];
        }
        $raw['type'] = $raw['type'] ?: 'consultation';
        if ($raw['type'] === 'walk_in' && empty($raw['time'])) {
            $raw['date'] = local_now()->format('Y-m-d');
            $raw['time'] = local_now()->format('H:i');
        }
        $raw['minutes'] = $raw['minutes'] ?: (string) setting('appointment.default_minutes', '15');
        $d = $this->validate($raw, [
            'doctor_id'     => 'required|integer',
            'department_id' => 'integer',
            'date'          => 'required|date',
            'time'          => 'required|time',
            'minutes'       => 'required|integer',
            'type'          => 'required|in:' . implode(',', array_keys(AppointmentService::TYPES)),
            'reason'        => 'max:255',
        ], ['doctor_id' => 'Doctor', 'department_id' => 'Department', 'time' => 'Appointment time', 'minutes' => 'Length']);
        if ($d['department_id'] !== '' && $d['department_id'] !== null && !isset((new DepartmentRepository())->options()[(int) $d['department_id']])) {
            $this->failBack(['department_id' => 'Select an active department.'], $raw);
        }
        $d['outside_hours'] = $raw['outside_hours'] === '1';
        return $d;
    }
}
