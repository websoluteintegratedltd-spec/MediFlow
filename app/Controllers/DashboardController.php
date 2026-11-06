<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Database;
use MediFlow\Core\Migrator;
use MediFlow\Core\Request;
use MediFlow\Repositories\AppointmentRepository;
use MediFlow\Repositories\AuditRepository;
use MediFlow\Repositories\PatientRepository;
use MediFlow\Repositories\ScheduleRepository;

/**
 * Every widget is gated by the permission of the module it summarises, so a user never sees
 * aggregate data they could not open themselves. Lab, pharmacy and revenue widgets arrive with their modules.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): void
    {
        $db = Database::instance();
        $user = Auth::user();
        $today = local_now()->format('Y-m-d');
        $tomorrow = local_now()->modify('+1 day')->format('Y-m-d');
        $data = ['pageTitle' => 'Dashboard', 'canAudit' => can('audit.view')];

        if (can('patients.view')) {
            $patients = new PatientRepository($db);
            $data['patientTotal'] = $patients->count();
            $data['registrations'] = $patients->registrationsByMonth(6);
            $data['recentPatients'] = $patients->recent(6);
        }

        if (can('appointments.view')) {
            $appts = new AppointmentRepository($db);
            // Doctors see their own workload; everyone else sees the hospital.
            $doctorId = $user['role_slug'] === 'doctor' ? (int) $user['id'] : null;
            $data['mine'] = $doctorId !== null;
            $dayStart = local_to_utc("$today 00:00");
            $dayEnd = local_to_utc("$tomorrow 00:00");
            $data['todayCount'] = $appts->countBetween($dayStart, $dayEnd, $doctorId);
            $data['upcomingCount'] = $appts->countBetween($dayEnd, local_to_utc(local_now()->modify('+8 days')->format('Y-m-d 00:00')), $doctorId);
            $data['todayStatus'] = $appts->statusCounts($dayStart, $dayEnd, $doctorId);
            $from = local_now()->modify('-13 days')->format('Y-m-d');
            $daily = [];
            foreach ($appts->dailyCounts($from, 14, $doctorId) as $d => $n) {
                $daily[(new \DateTimeImmutable($d))->format('j M')] = $n;
            }
            $data['daily'] = $daily;
            $data['queue'] = array_slice($appts->between($dayStart, $dayEnd, ['doctor' => $doctorId]), 0, 8);
            $data['doctorsToday'] = (new ScheduleRepository($db))->doctorsWorking((int) local_now()->format('N'));
        }

        if (can('inpatient.view')) {
            $data['inpatient'] = (new \MediFlow\Inpatient\InpatientRepository($db))->counts();
        }
        if (can('patients.edit')) {
            $data['onlineUnverified'] = (int) $db->value("SELECT COUNT(*) FROM patients WHERE self_registered = 1 AND identity_verified_at IS NULL AND status = 'active'");
        }
        if (can('insurance.manage')) {
            $data['insuranceOwed'] = (int) $db->value("SELECT COALESCE(SUM(amount_minor - paid_minor), 0) FROM claims WHERE status IN ('submitted','approved','partially_paid')");
        }
        if (can('lab.view')) {
            $data['lab'] = (new \MediFlow\Clinical\LabRepository($db))->counts();
        }
        if (can('billing.view')) {
            $billing = new \MediFlow\Billing\BillingRepository($db);
            $data['billing'] = $billing->counts() + ['today_minor' => array_sum(array_map('intval', $billing->collectedByMethod(local_to_utc("$today 00:00"), local_to_utc("$tomorrow 00:00"))))];
        }
        if (can('pharmacy.view')) {
            $data['pharmacy'] = (new \MediFlow\Pharmacy\PharmacyRepository($db))->counts($today, local_now()->modify('+' . max(1, (int) setting('pharmacy.expiry_warning_days', '90')) . ' days')->format('Y-m-d'));
        }
        if (can('clinical.write')) {
            $data['draftConsultations'] = (new \MediFlow\Clinical\ConsultationRepository($db))->countDrafts((int) $user['id']);
        }

        if (can('staff.view')) {
            $data['activeStaff'] = (int) $db->value("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status = 'active' AND u.deleted_at IS NULL AND r.is_staff = 1");
        }

        if ($data['canAudit']) {
            $audit = new AuditRepository($db);
            $data['failed24h'] = $audit->countSince('auth.login_failed');
            $data['recent'] = $audit->recent(6);
        }

        if (can('settings.manage')) {
            $m = new Migrator($db->pdo());
            $data['health'] = [
                'version'    => Config::get('app.version'),
                'php'        => PHP_VERSION,
                'db'         => (string) $db->value('SELECT VERSION()'),
                'https'      => Request::isHttps(),
                'migrations' => count($m->applied()),
                'install_id' => Config::get('app.installation_id'),
                'logo'       => (bool) setting('hospital.logo'),
                'departments'=> (int) $db->value('SELECT COUNT(*) FROM departments WHERE is_active = 1'),
                'doctors'    => (int) $db->value("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'doctor' AND u.status = 'active'"),
                'schedules'  => (int) $db->value('SELECT COUNT(DISTINCT user_id) FROM staff_schedules'),
            ];
        }

        $this->view('dashboard/index', $data);
    }
}
