<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Auth\Auth;
use MediFlow\Core\Database;
use MediFlow\Core\Security;
use MediFlow\Repositories\StaffRepository;
use MediFlow\Repositories\UserRepository;
use RuntimeException;

/**
 * Staff account rules (privilege-escalation guards live here, not in the views):
 *  - only a Super Administrator can create, edit or grant the Super Administrator role;
 *  - nobody can change their own role or status (use My account for own details);
 *  - the last active Super Administrator can never be deactivated or demoted.
 */
final class StaffService
{
    public const EMPLOYMENT = ['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract', 'locum' => 'Locum', 'volunteer' => 'Volunteer'];

    public function __construct(private ?StaffRepository $repo = null)
    {
        $this->repo ??= new StaffRepository();
    }

    /** @return array{0:int,1:string} new user id and the one-time temporary password */
    public function create(array $d): array
    {
        $role = $this->resolveRole((int) $d['role_id']);
        $this->assertCanAssign($role);
        $this->assertUnique($d, null);
        \MediFlow\Licensing\LicenceService::assertCanAddStaff();

        $temp = self::temporaryPassword();
        $db = Database::instance();
        $id = $db->transaction(function () use ($d, $role, $temp, $db) {
            $id = $this->repo->insertUser([
                'uuid'                 => Security::uuid4(),
                'role_id'              => (int) $role['id'],
                'department_id'        => $d['department_id'] ?: null,
                'first_name'           => $d['first_name'],
                'last_name'            => $d['last_name'],
                'email'                => mb_strtolower($d['email']),
                'phone'                => $d['phone'] ?: null,
                'password_hash'        => Security::hashPassword($temp),
                'status'               => 'active',
                'must_change_password' => 1,
                'created_by'           => Auth::id(),
            ]);
            $d['staff_no'] = $d['staff_no'] ?: 'STF-' . str_pad((string) Sequence::next('staff', $db), 5, '0', STR_PAD_LEFT);
            $this->repo->upsertStaff($id, $d);
            return $id;
        });
        AuditLogger::log('staff.created', $id, 'user', ['role' => $role['slug']]);
        return [$id, $temp];
    }

    public function update(array $staff, array $d): void
    {
        $this->assertCanManage($staff);
        $role = $this->resolveRole((int) $d['role_id']);
        $self = (int) $staff['id'] === Auth::id();
        if ($self && (int) $role['id'] !== (int) $staff['role_id']) {
            throw new RuntimeException('You cannot change your own role.');
        }
        if ((int) $role['id'] !== (int) $staff['role_id']) {
            $this->assertCanAssign($role);
            if ($staff['role_slug'] === 'super_admin' && $staff['status'] === 'active' && $this->repo->countActiveWithRole('super_admin') <= 1) {
                throw new RuntimeException('This is the only active Super Administrator. Appoint another before changing this role.');
            }
        }
        $this->assertUnique($d, (int) $staff['id']);
        $d['staff_no'] = $d['staff_no'] ?: (string) $staff['staff_no'];

        $changes = [];
        foreach (['first_name', 'last_name', 'email', 'phone', 'department_id', 'role_id'] as $k) {
            if ((string) ($staff[$k] ?? '') !== (string) ($d[$k] ?? '')) {
                $changes[] = $k;
            }
        }
        Database::instance()->transaction(function () use ($staff, $d, $role, $changes) {
            $this->repo->updateUser((int) $staff['id'], [
                'first_name' => $d['first_name'], 'last_name' => $d['last_name'], 'email' => mb_strtolower($d['email']),
                'phone' => $d['phone'] ?: null, 'department_id' => $d['department_id'] ?: null, 'role_id' => (int) $role['id'],
            ]);
            // A role change takes effect immediately and ends the user's existing sessions.
            if (in_array('role_id', $changes, true)) {
                (new UserRepository())->bumpSessionVersion((int) $staff['id']);
            }
            $this->repo->upsertStaff((int) $staff['id'], $d);
        });
        AuditLogger::log('staff.updated', (int) $staff['id'], 'user', [
            'fields' => $changes,
            'role'   => in_array('role_id', $changes, true) ? ['from' => $staff['role_slug'], 'to' => $role['slug']] : null,
        ]);
    }

    public function setStatus(array $staff, string $status): void
    {
        $this->assertCanManage($staff);
        if ((int) $staff['id'] === Auth::id()) {
            throw new RuntimeException('You cannot change the status of your own account.');
        }
        if ($status !== 'active' && $staff['role_slug'] === 'super_admin' && $this->repo->countActiveWithRole('super_admin') <= 1) {
            throw new RuntimeException('This is the only active Super Administrator and cannot be deactivated.');
        }
        if ($status === 'active' && $staff['status'] !== 'active') {
            \MediFlow\Licensing\LicenceService::assertCanAddStaff(); // re-activation counts toward the licence limit
        }
        $this->repo->updateUser((int) $staff['id'], ['status' => $status]);
        (new UserRepository())->bumpSessionVersion((int) $staff['id']);
        AuditLogger::log('staff.status_changed', (int) $staff['id'], 'user', ['from' => $staff['status'], 'to' => $status]);
    }

    /** @return string the new temporary password (shown once) */
    public function resetPassword(array $staff): string
    {
        $this->assertCanManage($staff);
        if ((int) $staff['id'] === Auth::id()) {
            throw new RuntimeException('Use My account to change your own password.');
        }
        $temp = self::temporaryPassword();
        $this->repo->updateUser((int) $staff['id'], ['password_hash' => Security::hashPassword($temp), 'must_change_password' => 1]);
        (new UserRepository())->bumpSessionVersion((int) $staff['id']);
        AuditLogger::log('staff.password_reset', (int) $staff['id'], 'user');
        return $temp;
    }

    public function canManage(array $staff): bool
    {
        return $staff['role_slug'] !== 'super_admin' || Auth::user()['role_slug'] === 'super_admin';
    }

    /** e.g. "Kxm7-Pq2r-Tz9w": meets the password policy and is easy to read out over the phone. */
    public static function temporaryPassword(): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnpqrstuvwxyz';
        $digit = '23456789';
        $all = $upper . $lower . $digit;
        $groups = [];
        for ($g = 0; $g < 3; $g++) {
            $s = $upper[random_int(0, strlen($upper) - 1)] . $lower[random_int(0, strlen($lower) - 1)] . $digit[random_int(0, strlen($digit) - 1)];
            $s .= $all[random_int(0, strlen($all) - 1)];
            $groups[] = str_shuffle($s);
        }
        return implode('-', $groups);
    }

    private function resolveRole(int $roleId): array
    {
        foreach ($this->repo->staffRoles() as $r) {
            if ((int) $r['id'] === $roleId) {
                return $r;
            }
        }
        throw new RuntimeException('Select a valid staff role.');
    }

    private function assertCanAssign(array $role): void
    {
        if ($role['slug'] === 'super_admin' && Auth::user()['role_slug'] !== 'super_admin') {
            AuditLogger::log('access.denied', null, null, ['action' => 'assign_super_admin']);
            throw new RuntimeException('Only a Super Administrator can grant the Super Administrator role.');
        }
    }

    private function assertCanManage(array $staff): void
    {
        if (!$this->canManage($staff)) {
            AuditLogger::log('access.denied', (int) $staff['id'], 'user', ['action' => 'manage_super_admin']);
            throw new RuntimeException('Only a Super Administrator can manage Super Administrator accounts.');
        }
    }

    private function assertUnique(array $d, ?int $id): void
    {
        if ($this->repo->emailExists($d['email'], $id)) {
            throw new RuntimeException('Another account already uses this email address.');
        }
        if (!empty($d['staff_no']) && $this->repo->staffNoExists($d['staff_no'], $id)) {
            throw new RuntimeException('Another staff member already has this staff number.');
        }
    }
}
