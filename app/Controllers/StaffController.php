<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\DepartmentRepository;
use MediFlow\Repositories\ScheduleRepository;
use MediFlow\Repositories\StaffRepository;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\StaffService;

final class StaffController extends Controller
{
    private const FIELDS = ['first_name', 'last_name', 'email', 'phone', 'role_id', 'department_id', 'staff_no', 'job_title', 'specialization', 'license_no', 'employment_type', 'date_joined'];

    public function index(Request $request): void
    {
        $f = [
            'q'          => mb_substr((string) $request->query('q', ''), 0, 80),
            'role'       => preg_replace('/[^a-z_]/', '', (string) $request->query('role', '')),
            'department' => ctype_digit((string) $request->query('department', '')) ? (string) $request->query('department') : '',
            'status'     => in_array($request->query('status'), ['active', 'inactive', 'suspended'], true) ? (string) $request->query('status') : '',
        ];
        $page = max(1, (int) $request->query('page', 1));
        $repo = new StaffRepository();
        $result = $repo->search($f, $page);
        $this->view('staff/index', [
            'pageTitle'   => 'Staff',
            'filters'     => $f,
            'rows'        => $result['rows'],
            'total'       => $result['total'],
            'page'        => $page,
            'perPage'     => 25,
            'roles'       => $repo->staffRoles(),
            'departments' => (new DepartmentRepository())->options(),
            'canManage'   => can('staff.manage'),
        ]);
    }

    public function create(Request $request): void
    {
        $this->form(null);
    }

    public function store(Request $request): void
    {
        $data = $this->clean($request);
        try {
            [$id, $temp] = (new StaffService())->create($data);
        } catch (\RuntimeException $e) {
            $this->failBack(['email' => $e->getMessage()], $data, $e->getMessage());
        }
        Session::put('_temp_credential', ['user_id' => $id, 'password' => $temp]);
        Session::flash('success', 'Staff account created.');
        Response::redirect('/staff/' . $id);
    }

    public function show(Request $request, string $id): void
    {
        $staff = (new StaffRepository())->find((int) $id) ?? Response::abort(404);
        // One-time display of a freshly generated temporary password.
        $cred = Session::get('_temp_credential');
        if ($cred && (int) $cred['user_id'] === (int) $staff['id']) {
            Session::forget('_temp_credential');
        } else {
            $cred = null;
        }
        $this->view('staff/show', [
            'pageTitle'   => $staff['first_name'] . ' ' . $staff['last_name'],
            'staff'       => $staff,
            'credential'  => $cred,
            'schedule'    => (new ScheduleRepository())->forUser((int) $staff['id']),
            'departments' => (new DepartmentRepository())->options(),
            'canManage'   => can('staff.manage') && (new StaffService())->canManage($staff),
            'isSelf'      => (int) $staff['id'] === \MediFlow\Auth\Auth::id(),
        ]);
    }

    public function edit(Request $request, string $id): void
    {
        $staff = (new StaffRepository())->find((int) $id) ?? Response::abort(404);
        if (!(new StaffService())->canManage($staff)) {
            Response::abort(403, 'Only a Super Administrator can edit Super Administrator accounts.');
        }
        $this->form($staff);
    }

    public function update(Request $request, string $id): void
    {
        $staff = (new StaffRepository())->find((int) $id) ?? Response::abort(404);
        $data = $this->clean($request);
        try {
            (new StaffService())->update($staff, $data);
        } catch (\RuntimeException $e) {
            $this->failBack([], $data, $e->getMessage());
        }
        Session::flash('success', 'Staff details saved.');
        Response::redirect('/staff/' . (int) $staff['id']);
    }

    public function status(Request $request, string $id): void
    {
        $staff = (new StaffRepository())->find((int) $id) ?? Response::abort(404);
        $status = (string) $request->input('status');
        if (!in_array($status, ['active', 'inactive', 'suspended'], true)) {
            Response::abort(400);
        }
        try {
            (new StaffService())->setStatus($staff, $status);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/staff/' . (int) $staff['id']);
        }
        Session::flash('success', $status === 'active' ? 'Account activated.' : 'Account ' . $status . '. The user has been signed out everywhere.');
        Response::redirect('/staff/' . (int) $staff['id']);
    }

    public function resetPassword(Request $request, string $id): void
    {
        $staff = (new StaffRepository())->find((int) $id) ?? Response::abort(404);
        try {
            $temp = (new StaffService())->resetPassword($staff);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/staff/' . (int) $staff['id']);
        }
        Session::put('_temp_credential', ['user_id' => (int) $staff['id'], 'password' => $temp]);
        Session::flash('success', 'Password reset. Give the temporary password to the staff member in person.');
        Response::redirect('/staff/' . (int) $staff['id']);
    }

    /** For a lost or replaced phone. The staff member signs in with their password and sets it up again. */
    public function resetMfa(Request $request, string $id): void
    {
        $staff = (new StaffRepository())->find((int) $id) ?? Response::abort(404);
        if ((int) $staff['id'] === (int) \MediFlow\Auth\Auth::id()) {
            Session::flash('error', 'You cannot reset your own two-factor sign-in here. Use My account.');
            Response::redirect('/staff/' . (int) $staff['id']);
        }
        \MediFlow\Auth\Mfa::disable((int) $staff['id'], 'auth.mfa_reset_by_admin');
        (new \MediFlow\Repositories\UserRepository())->bumpSessionVersion((int) $staff['id']);
        Session::flash('success', 'Two-factor sign-in reset and the person was signed out everywhere. Confirm their identity before telling them.');
        Response::redirect('/staff/' . (int) $staff['id']);
    }

    public function addSchedule(Request $request, string $id): void
    {
        $staff = (new StaffRepository())->find((int) $id) ?? Response::abort(404);
        $d = $this->validate($request->only(['weekday', 'start_time', 'end_time', 'slot_minutes', 'department_id']), [
            'weekday'      => 'required|in:1,2,3,4,5,6,7',
            'start_time'   => 'required|time',
            'end_time'     => 'required|time',
            'slot_minutes' => 'required|in:10,15,20,30,45,60',
            'department_id'=> 'integer',
        ], ['start_time' => 'Start time', 'end_time' => 'End time', 'slot_minutes' => 'Slot length']);
        if ($d['department_id'] !== '' && !isset((new DepartmentRepository())->options()[(int) $d['department_id']])) {
            $this->failBack(['department_id' => 'Select an active department.'], $d);
        }
        if ($d['end_time'] <= $d['start_time']) {
            $this->failBack(['end_time' => 'End time must be after the start time.'], $d);
        }
        $repo = new ScheduleRepository();
        if ($repo->overlaps((int) $staff['id'], (int) $d['weekday'], $d['start_time'], $d['end_time'])) {
            $this->failBack(['start_time' => 'This overlaps an existing session on the same day.'], $d);
        }
        $sid = $repo->add((int) $staff['id'], $d);
        AuditLogger::log('staff.schedule_added', (int) $staff['id'], 'user', ['schedule_id' => $sid, 'weekday' => (int) $d['weekday']]);
        Session::flash('success', 'Availability added for ' . ScheduleRepository::DAYS[(int) $d['weekday']] . '.');
        Response::redirect('/staff/' . (int) $staff['id'] . '#schedule');
    }

    public function deleteSchedule(Request $request, string $id, string $sid): void
    {
        $staff = (new StaffRepository())->find((int) $id) ?? Response::abort(404);
        if ((new ScheduleRepository())->delete((int) $staff['id'], (int) $sid)) {
            AuditLogger::log('staff.schedule_removed', (int) $staff['id'], 'user', ['schedule_id' => (int) $sid]);
            Session::flash('success', 'Availability removed. Existing appointments are not affected.');
        }
        Response::redirect('/staff/' . (int) $staff['id'] . '#schedule');
    }

    private function form(?array $staff): void
    {
        $repo = new StaffRepository();
        $values = [];
        foreach (self::FIELDS as $f) {
            $values[$f] = old($f, (string) ($staff[$f] ?? ($f === 'employment_type' ? 'full_time' : '')));
        }
        $this->view('staff/form', [
            'pageTitle'   => $staff ? 'Edit staff: ' . $staff['first_name'] . ' ' . $staff['last_name'] : 'Add staff member',
            'staff'       => $staff,
            'values'      => $values,
            'roles'       => $repo->staffRoles(),
            'departments' => (new DepartmentRepository())->options(),
            'isSuper'     => \MediFlow\Auth\Auth::user()['role_slug'] === 'super_admin',
            'isSelf'      => $staff && (int) $staff['id'] === \MediFlow\Auth\Auth::id(),
        ]);
    }

    private function clean(Request $request): array
    {
        $data = $request->only(self::FIELDS);
        if (($data['department_id'] ?? '') !== '' && !isset((new DepartmentRepository())->options()[(int) $data['department_id']])) {
            $this->failBack(['department_id' => 'Select an active department.'], $data);
        }
        return $this->validate($data, [
            'first_name'      => 'required|max:80',
            'last_name'       => 'required|max:80',
            'email'           => 'required|email|max:190',
            'phone'           => 'phone|max:30',
            'role_id'         => 'required|integer',
            'department_id'   => 'integer',
            'staff_no'        => 'max:30|alpha_dash',
            'job_title'       => 'max:100',
            'specialization'  => 'max:120',
            'license_no'      => 'max:60',
            'employment_type' => 'required|in:' . implode(',', array_keys(StaffService::EMPLOYMENT)),
            'date_joined'     => 'date|not_future',
        ], ['role_id' => 'Role', 'department_id' => 'Department', 'staff_no' => 'Staff number', 'license_no' => 'Licence number']);
    }
}
