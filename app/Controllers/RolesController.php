<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\RoleRepository;
use MediFlow\Services\AuditLogger;

final class RolesController extends Controller
{
    public function index(Request $request): void
    {
        $repo = new RoleRepository();
        $this->view('settings/roles', [
            'pageTitle'   => 'Roles & permissions',
            'roles'       => $repo->allWithCounts(),
            'permissions' => $repo->permissionsGrouped(),
            'matrix'      => $repo->matrix(),
            'canEdit'     => can('roles.manage'),
            'mfaRoles'    => \MediFlow\Auth\Mfa::requiredRoles(),
        ]);
    }

    /** Which staff roles must use two-factor sign-in (they are asked to enrol at their next request). */
    public function saveMfa(Request $request): void
    {
        $valid = array_column(array_filter((new RoleRepository())->allWithCounts(), static fn ($r) => (int) $r['is_staff'] === 1), 'slug');
        $chosen = array_values(array_intersect($valid, (array) ($request->all()['mfa_roles'] ?? [])));
        \MediFlow\Services\SettingsService::setMany(['security.mfa_required_roles' => implode(',', $chosen)], \MediFlow\Auth\Auth::id());
        \MediFlow\Services\AuditLogger::log('security.mfa_policy_changed', null, 'settings', ['roles' => $chosen]);
        \MediFlow\Core\Session::flash('success', $chosen ? 'Two-factor sign-in is now required for: ' . implode(', ', $chosen) . '.' : 'Two-factor sign-in is optional for every role.');
        \MediFlow\Core\Response::redirect('/roles#mfa');
    }

    public function edit(Request $request, string $id): void
    {
        $repo = new RoleRepository();
        $role = $repo->find((int) $id) ?? Response::abort(404);
        $this->view('settings/role_edit', [
            'pageTitle'   => 'Edit role: ' . $role['name'],
            'role'        => $role,
            'locked'      => $role['slug'] === 'super_admin',
            'permissions' => $repo->permissionsGrouped(),
            'granted'     => array_flip($repo->permissionIds((int) $role['id'])),
        ]);
    }

    public function update(Request $request, string $id): void
    {
        $repo = new RoleRepository();
        $role = $repo->find((int) $id) ?? Response::abort(404);

        // The Super Administrator role is immutable so nobody can lock the hospital out of its own installation.
        if ($role['slug'] === 'super_admin') {
            Response::abort(403, 'The Super Administrator role cannot be modified.');
        }
        $ids = $request->input('permissions', []);
        $ids = array_map('intval', is_array($ids) ? $ids : []);

        // Keep the staff app and the patient portal apart: patients only ever hold portal.access,
        // staff roles never do.
        $portalId = null;
        foreach ($repo->permissionsGrouped()['portal'] ?? [] as $p) {
            $portalId = (int) $p['id'];
        }
        $ids = (int) $role['is_staff'] === 1
            ? array_values(array_diff($ids, [$portalId]))
            : array_values(array_intersect($ids, [$portalId]));

        [$added, $removed] = $repo->syncPermissions((int) $role['id'], $ids);
        if ($added || $removed) {
            AuditLogger::log('roles.permissions_changed', (int) $role['id'], 'role', ['role' => $role['slug'], 'added' => $added, 'removed' => $removed]);
        }
        Session::flash('success', "Permissions for {$role['name']} saved.");
        Response::redirect('/roles');
    }
}
