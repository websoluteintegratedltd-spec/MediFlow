<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Billing\PaystackService;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Portal\PortalAuth;
use MediFlow\Portal\PortalRepository;
use MediFlow\Portal\PortalService;
use MediFlow\Repositories\DepartmentRepository;
use MediFlow\Services\AuditLogger;

/**
 * Patient-facing pages. The patient id ALWAYS comes from PortalAuth (the session), never from the URL;
 * URL ids are only looked up together with that patient id.
 */
final class PortalController extends Controller
{
    private const LAYOUT = 'layouts/portal';

    private function pid(): int
    {
        return (int) PortalAuth::patientId();
    }

    private function page(string $view, array $data): void
    {
        $data['me'] = PortalAuth::patient();
        $data['unread'] = $data['me'] ? (new PortalRepository())->unreadCount($this->pid()) : 0;
        $this->view($view, $data, self::LAYOUT);
    }

    public function entry(Request $request): void
    {
        Response::redirect(PortalAuth::patient() ? '/portal/home' : '/portal/login');
    }

    // ---------- sign-in ----------

    public function showLogin(Request $request): void
    {
        $this->page('portal/login', ['pageTitle' => 'Patient portal sign in']);
    }

    public function login(Request $request): void
    {
        $no = (string) $request->input('patient_no', '');
        $r = PortalAuth::attempt($no, $request->raw('password'));
        if (!$r['ok']) {
            Session::setOld(['patient_no' => $no]);
            Session::flash('error', $r['error']);
            Response::redirect('/portal/login');
        }
        $to = (string) Session::get('_portal_intended', '/portal/home');
        Session::forget('_portal_intended');
        Response::redirect(preg_match('#^/portal/[a-z0-9/\-]*$#', $to) ? $to : '/portal/home');
    }

    public function logout(Request $request): void
    {
        PortalAuth::logout();
        Session::flash('success', 'You have signed out.');
        Response::redirect('/portal/login');
    }

    public function showActivate(Request $request): void
    {
        $this->page('portal/activate', ['pageTitle' => 'Activate your portal account']);
    }

    public function activate(Request $request): void
    {
        $d = $request->only(['patient_no', 'code', 'date_of_birth']);
        try {
            (new PortalService())->activate((string) $d['patient_no'], (string) $d['code'], (string) $d['date_of_birth'], $request->raw('password'), $request->raw('password_confirmation'));
        } catch (\RuntimeException $e) {
            Session::setOld(['patient_no' => $d['patient_no'], 'date_of_birth' => $d['date_of_birth']]);
            Session::flash('error', $e->getMessage());
            Response::redirect('/portal/activate');
        }
        Session::flash('success', 'Your portal account is ready. Welcome!');
        Response::redirect('/portal/home');
    }

    // ---------- pages ----------

    public function home(Request $request): void
    {
        $repo = new PortalRepository();
        $pid = $this->pid();
        $this->page('portal/home', [
            'pageTitle' => 'Home',
            'upcoming' => array_slice($repo->upcomingAppointments($pid), 0, 3),
            'balance' => $repo->balance($pid),
            'results' => array_slice(array_filter($repo->labOrders($pid), static fn ($o) => (int) $o['verified'] > 0), 0, 3),
            'notifications' => array_slice($repo->notifications($pid, 5), 0, 5),
        ]);
    }

    public function appointments(Request $request): void
    {
        $repo = new PortalRepository();
        $pid = $this->pid();
        $this->page('portal/appointments', [
            'pageTitle' => 'Appointments',
            'upcoming' => $repo->upcomingAppointments($pid),
            'past' => $repo->pastAppointments($pid),
            'requests' => $repo->appointmentRequests($pid),
            'departments' => (new DepartmentRepository())->options(),
        ]);
    }

    public function requestAppointment(Request $request): void
    {
        try {
            (new PortalService())->requestAppointment($this->pid(), $request->only(['department_id', 'preferred_date', 'preferred_time', 'reason']));
        } catch (\RuntimeException $e) {
            Session::setOld($request->only(['department_id', 'preferred_date', 'preferred_time', 'reason']));
            Session::flash('error', $e->getMessage());
            Response::redirect('/portal/appointments');
        }
        Session::flash('success', 'Request sent. The hospital will confirm a time with you.');
        Response::redirect('/portal/appointments');
    }

    public function withdrawRequest(Request $request, string $id): void
    {
        $this->act(fn () => (new PortalService())->withdrawRequest($this->pid(), (int) $id), 'Request withdrawn.', '/portal/appointments');
    }

    public function cancelAppointment(Request $request, string $id): void
    {
        $this->act(fn () => (new PortalService())->cancelAppointment($this->pid(), (int) $id, (string) $request->input('reason', '')), 'Appointment cancelled.', '/portal/appointments');
    }

    public function results(Request $request): void
    {
        AuditLogger::log('portal.results_viewed', $this->pid(), 'patient', ['portal' => true]);
        $this->page('portal/results', ['pageTitle' => 'Test results', 'orders' => (new PortalRepository())->labOrders($this->pid())]);
    }

    public function result(Request $request, string $id): void
    {
        $o = (new PortalRepository())->labOrder($this->pid(), (int) $id) ?? Response::abort(404);
        AuditLogger::log('portal.result_viewed', $this->pid(), 'patient', ['lab_order_id' => (int) $o['id'], 'portal' => true]);
        $this->page('portal/result', ['pageTitle' => 'Result ' . $o['ref'], 'o' => $o]);
    }

    public function prescriptions(Request $request): void
    {
        if (setting('portal.show_prescriptions', '1') !== '1') {
            Response::abort(404);
        }
        $this->page('portal/prescriptions', ['pageTitle' => 'Prescriptions', 'rows' => (new PortalRepository())->prescriptions($this->pid())]);
    }

    public function bills(Request $request): void
    {
        $repo = new PortalRepository();
        $this->page('portal/bills', ['pageTitle' => 'Bills & payments', 'rows' => $repo->invoices($this->pid()), 'balance' => $repo->balance($this->pid())]);
    }

    public function bill(Request $request, string $id): void
    {
        $inv = (new PortalRepository())->invoice($this->pid(), (int) $id) ?? Response::abort(404);
        $this->page('portal/bill', ['pageTitle' => 'Bill ' . $inv['invoice_no'], 'inv' => $inv, 'paystackOn' => PaystackService::enabled()]);
    }

    public function pay(Request $request, string $id): void
    {
        $repo = new PortalRepository();
        $inv = $repo->invoice($this->pid(), (int) $id) ?? Response::abort(404);
        $full = (new \MediFlow\Billing\BillingRepository())->invoice((int) $inv['id']);
        try {
            $url = (new PaystackService())->initialize($full, (string) $request->input('email', ''), (int) $inv['balance_minor']);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/portal/bills/' . (int) $inv['id']);
        }
        Response::redirect($url); // Paystack's hosted checkout; we never see card details
    }

    public function notifications(Request $request): void
    {
        $repo = new PortalRepository();
        $rows = $repo->notifications($this->pid());
        $repo->markAllRead($this->pid());
        $this->page('portal/notifications', ['pageTitle' => 'Notifications', 'rows' => $rows]);
    }

    public function profile(Request $request): void
    {
        $this->page('portal/profile', ['pageTitle' => 'My details', 'consents' => \MediFlow\Privacy\Consents::current($this->pid())]);
    }

    public function changePassword(Request $request): void
    {
        $this->act(fn () => (new PortalService())->changePassword(PortalAuth::patient(), $request->raw('current_password'), $request->raw('password'), $request->raw('password_confirmation')),
            'Password changed. Other devices have been signed out.', '/portal/profile');
    }

    public function requests(Request $request): void
    {
        $this->page('portal/requests', ['pageTitle' => 'Information requests', 'rows' => (new PortalRepository())->dataRequests($this->pid())]);
    }

    public function submitRequest(Request $request): void
    {
        try {
            (new PortalService())->submitDataRequest($this->pid(), (string) $request->input('type', ''), (string) $request->input('details', ''));
        } catch (\RuntimeException $e) {
            Session::setOld($request->only(['type', 'details']));
            Session::flash('error', $e->getMessage());
            Response::redirect('/portal/requests');
        }
        Session::flash('success', 'Your request has been sent to the hospital.');
        Response::redirect('/portal/requests');
    }

    private function act(callable $fn, string $ok, string $back): void
    {
        try {
            $fn();
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($back);
        }
        Session::flash('success', $ok);
        Response::redirect($back);
    }
}
