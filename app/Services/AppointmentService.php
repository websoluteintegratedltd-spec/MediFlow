<?php
declare(strict_types=1);

namespace MediFlow\Services;

use DateInterval;
use DateTimeImmutable;
use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Repositories\AppointmentRepository;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Repositories\ScheduleRepository;
use MediFlow\Repositories\StaffRepository;
use RuntimeException;

/**
 * Booking rules. Schedules are hospital-local wall-clock times; appointments are stored in UTC.
 * All conversions go through hospital_tz(), so daylight-saving zones (if a hospital uses one) stay correct.
 */
final class AppointmentService
{
    public const TYPES = ['consultation' => 'Consultation', 'follow_up' => 'Follow-up', 'review' => 'Review', 'procedure' => 'Procedure', 'walk_in' => 'Walk-in'];

    /** Allowed status transitions: from => [to => label] */
    public const TRANSITIONS = [
        'scheduled'   => ['checked_in' => 'Check in', 'no_show' => 'Mark did not attend'],
        'checked_in'  => ['in_progress' => 'Start consultation', 'completed' => 'Mark completed', 'no_show' => 'Mark did not attend'],
        'in_progress' => ['completed' => 'Mark completed'],
    ];
    public const CANCELLABLE = ['scheduled', 'checked_in'];

    public function __construct(private ?AppointmentRepository $repo = null)
    {
        $this->repo ??= new AppointmentRepository();
    }

    /**
     * Bookable slots for a doctor on a hospital-local date.
     * @return array<int, array{time:string, minutes:int, department_id:?int, free:bool}>
     */
    public function slots(int $doctorId, string $localDate, ?int $exceptId = null): array
    {
        $day = new DateTimeImmutable($localDate . ' 00:00', hospital_tz());
        $blocks = (new ScheduleRepository())->forUserDay($doctorId, (int) $day->format('N'));
        if (!$blocks) {
            return [];
        }
        $busy = $this->repo->busy($doctorId, local_to_utc($localDate . ' 00:00'), local_to_utc($day->modify('+1 day')->format('Y-m-d') . ' 00:00'), $exceptId);
        $now = local_now();
        $slots = [];
        foreach ($blocks as $b) {
            $step = max(5, (int) $b['slot_minutes']);
            $t = new DateTimeImmutable($localDate . ' ' . $b['start_time'], hospital_tz());
            $end = new DateTimeImmutable($localDate . ' ' . $b['end_time'], hospital_tz());
            while ($t->add(new DateInterval("PT{$step}M")) <= $end) {
                $sUtc = $t->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $eUtc = $t->add(new DateInterval("PT{$step}M"))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $free = $t > $now;
                foreach ($busy as $x) {
                    if ($x['starts_at'] < $eUtc && $x['ends_at'] > $sUtc) {
                        $free = false;
                        break;
                    }
                }
                $slots[] = ['time' => $t->format('H:i'), 'minutes' => $step, 'department_id' => $b['department_id'] ? (int) $b['department_id'] : null, 'free' => $free];
                $t = $t->add(new DateInterval("PT{$step}M"));
            }
        }
        return $slots;
    }

    public function hasSchedule(int $doctorId): bool
    {
        return (bool) (new ScheduleRepository())->forUser($doctorId);
    }

    /**
     * @param array{patient_id:int, doctor_id:int, department_id:?int, date:string, time:string, minutes:int, type:string, reason:string, outside_hours:bool} $d
     */
    public function book(array $d): array
    {
        $patient = (new PatientRepository())->find((int) $d['patient_id']);
        if (!$patient || $patient['status'] !== 'active') {
            throw new RuntimeException('Appointments can only be booked for active patient records.');
        }
        [$startUtc, $endUtc] = $this->validateTime($d, null);

        $db = Database::instance();
        [$id, $ref] = $db->transaction(function () use ($d, $startUtc, $endUtc, $db) {
            $this->assertNoClash($d, $startUtc, $endUtc, null);
            $ref = 'APT-' . str_pad((string) Sequence::next('appointment', $db), 6, '0', STR_PAD_LEFT);
            $id = $this->repo->insert([
                'ref' => $ref, 'patient_id' => (int) $d['patient_id'], 'doctor_id' => (int) $d['doctor_id'],
                'department_id' => $d['department_id'] ?: null, 'starts_at' => $startUtc, 'ends_at' => $endUtc,
                'type' => $d['type'], 'reason' => $d['reason'] ?: null, 'status' => $d['type'] === 'walk_in' ? 'checked_in' : 'scheduled',
                'checked_in_at' => $d['type'] === 'walk_in' ? now_utc() : null,
                'created_by' => Auth::id(), 'updated_by' => Auth::id(),
            ]);
            return [$id, $ref];
        });
        AuditLogger::log('appointment.booked', $id, 'appointment', ['ref' => $ref, 'patient_id' => (int) $d['patient_id'], 'doctor_id' => (int) $d['doctor_id']]);
        if ($d['type'] !== 'walk_in') {
            \MediFlow\Portal\Notifier::patient((int) $d['patient_id'], 'appointment', 'Appointment booked for ' . utc_to_local($startUtc)->format('D j M, H:i'), null, '/portal/appointments');
        }
        return [$id, $ref];
    }

    public function reschedule(array $appt, array $d): void
    {
        if ($appt['status'] !== 'scheduled') {
            throw new RuntimeException('Only scheduled appointments can be rescheduled.');
        }
        $d['patient_id'] = (int) $appt['patient_id'];
        [$startUtc, $endUtc] = $this->validateTime($d, (int) $appt['id']);
        Database::instance()->transaction(function () use ($appt, $d, $startUtc, $endUtc) {
            $this->assertNoClash($d, $startUtc, $endUtc, (int) $appt['id']);
            $this->repo->update((int) $appt['id'], [
                'doctor_id' => (int) $d['doctor_id'], 'department_id' => $d['department_id'] ?: null,
                'starts_at' => $startUtc, 'ends_at' => $endUtc, 'rescheduled_count' => (int) $appt['rescheduled_count'] + 1,
                'updated_by' => Auth::id(),
            ]);
        });
        \MediFlow\Portal\Notifier::patient((int) $appt['patient_id'], 'appointment', 'Appointment moved to ' . utc_to_local($startUtc)->format('D j M, H:i'), null, '/portal/appointments');
        AuditLogger::log('appointment.rescheduled', (int) $appt['id'], 'appointment', [
            'from' => $appt['starts_at'], 'to' => $startUtc, 'doctor_changed' => (int) $appt['doctor_id'] !== (int) $d['doctor_id'],
        ]);
    }

    public function cancel(array $appt, string $reason): void
    {
        if (!in_array($appt['status'], self::CANCELLABLE, true)) {
            throw new RuntimeException('This appointment can no longer be cancelled.');
        }
        $this->repo->update((int) $appt['id'], ['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_at' => now_utc(), 'updated_by' => Auth::id()]);
        AuditLogger::log('appointment.cancelled', (int) $appt['id'], 'appointment');
        \MediFlow\Portal\Notifier::patient((int) $appt['patient_id'], 'appointment', 'Appointment on ' . utc_to_local($appt['starts_at'])->format('D j M, H:i') . ' was cancelled', 'Please contact the hospital if you need a new appointment.', '/portal/appointments');
    }

    public function transition(array $appt, string $to): void
    {
        if (!isset(self::TRANSITIONS[$appt['status']][$to])) {
            throw new RuntimeException('That status change is not allowed.');
        }
        if (in_array($to, ['checked_in', 'in_progress', 'completed'], true) && utc_to_local($appt['starts_at'])->format('Y-m-d') > local_now()->format('Y-m-d')) {
            throw new RuntimeException('A future appointment cannot be checked in or completed yet.');
        }
        $row = ['status' => $to, 'updated_by' => Auth::id()];
        if ($to === 'checked_in') {
            $row['checked_in_at'] = now_utc();
        }
        if ($to === 'completed') {
            $row['completed_at'] = now_utc();
        }
        $this->repo->update((int) $appt['id'], $row);
        AuditLogger::log('appointment.status_changed', (int) $appt['id'], 'appointment', ['from' => $appt['status'], 'to' => $to]);
    }

    /** @return array{0:string,1:string} UTC start and end */
    private function validateTime(array $d, ?int $exceptId): array
    {
        if (!(new StaffRepository())->isActiveDoctor((int) $d['doctor_id'])) {
            throw new RuntimeException('Select an active doctor.');
        }
        $minutes = (int) $d['minutes'];
        if ($minutes < 5 || $minutes > 240) {
            throw new RuntimeException('Appointment length must be between 5 and 240 minutes.');
        }
        $start = new DateTimeImmutable($d['date'] . ' ' . $d['time'], hospital_tz());
        $end = $start->add(new DateInterval("PT{$minutes}M"));
        $grace = local_now()->modify($d['type'] === 'walk_in' ? '-30 minutes' : '-1 minute');
        if ($start < $grace) {
            throw new RuntimeException('The appointment time is in the past.');
        }
        if ($start > local_now()->modify('+1 year')) {
            throw new RuntimeException('Appointments can be booked up to one year ahead.');
        }

        // Inside the doctor's working hours, unless the booker explicitly overrides (e.g. an emergency add-on).
        if ($this->hasSchedule((int) $d['doctor_id']) && empty($d['outside_hours']) && $d['type'] !== 'walk_in') {
            $inside = false;
            foreach ((new ScheduleRepository())->forUserDay((int) $d['doctor_id'], (int) $start->format('N')) as $b) {
                if ($start->format('H:i:s') >= $b['start_time'] && $end->format('H:i:s') <= $b['end_time'] && $end->format('Y-m-d') === $start->format('Y-m-d')) {
                    $inside = true;
                    break;
                }
            }
            if (!$inside) {
                throw new RuntimeException("This time is outside the doctor's working hours. Choose an available slot, or tick “Book outside working hours”.");
            }
        }
        $utc = new \DateTimeZone('UTC');
        return [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    private function assertNoClash(array $d, string $startUtc, string $endUtc, ?int $exceptId): void
    {
        if ($c = $this->repo->overlapping('doctor_id', (int) $d['doctor_id'], $startUtc, $endUtc, $exceptId, true)) {
            throw new RuntimeException('The doctor already has an appointment at this time (' . $c['ref'] . ', ' . fmt_time($c['starts_at']) . '). Choose another slot.');
        }
        if ($c = $this->repo->overlapping('patient_id', (int) $d['patient_id'], $startUtc, $endUtc, $exceptId, true)) {
            throw new RuntimeException('This patient already has an appointment at this time (' . $c['ref'] . ').');
        }
    }
}
