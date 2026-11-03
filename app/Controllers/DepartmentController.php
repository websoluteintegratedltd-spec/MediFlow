<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Repositories\DepartmentRepository;
use MediFlow\Services\AuditLogger;

/** Departments are deactivated, never deleted, so historic staff and appointment records keep their meaning. */
final class DepartmentController extends Controller
{
    private const RULES = ['name' => 'required|max:120', 'code' => 'max:20|alpha_dash', 'description' => 'max:255'];

    public function index(Request $request): void
    {
        $this->view('departments/index', [
            'pageTitle'   => 'Departments',
            'departments' => (new DepartmentRepository())->allWithCounts(),
        ]);
    }

    public function create(Request $request): void
    {
        $this->view('departments/form', ['pageTitle' => 'New department', 'dept' => null]);
    }

    public function store(Request $request): void
    {
        $data = $this->clean($request);
        $repo = new DepartmentRepository();
        $this->checkUnique($repo, $data, null);
        $id = $repo->create($data);
        AuditLogger::log('department.created', $id, 'department', ['name' => $data['name']]);
        Session::flash('success', "Department \"{$data['name']}\" created.");
        Response::redirect('/departments');
    }

    public function edit(Request $request, string $id): void
    {
        $dept = (new DepartmentRepository())->find((int) $id) ?? Response::abort(404);
        $this->view('departments/form', ['pageTitle' => 'Edit department', 'dept' => $dept]);
    }

    public function update(Request $request, string $id): void
    {
        $repo = new DepartmentRepository();
        $dept = $repo->find((int) $id) ?? Response::abort(404);
        $data = $this->clean($request);
        $this->checkUnique($repo, $data, (int) $dept['id']);
        $repo->update((int) $dept['id'], $data);
        AuditLogger::log('department.updated', (int) $dept['id'], 'department', ['name' => $data['name']]);
        Session::flash('success', 'Department updated.');
        Response::redirect('/departments');
    }

    public function toggle(Request $request, string $id): void
    {
        $repo = new DepartmentRepository();
        $dept = $repo->find((int) $id) ?? Response::abort(404);
        $active = !(bool) $dept['is_active'];
        $repo->setActive((int) $dept['id'], $active);
        AuditLogger::log($active ? 'department.activated' : 'department.deactivated', (int) $dept['id'], 'department');
        Session::flash('success', "{$dept['name']} " . ($active ? 'reactivated.' : 'deactivated. Existing records keep their department.'));
        Response::redirect('/departments');
    }

    private function clean(Request $request): array
    {
        $data = $request->only(['name', 'code', 'description']);
        $data['code'] = strtoupper((string) $data['code']);
        return $this->validate($data, self::RULES);
    }

    private function checkUnique(DepartmentRepository $repo, array $data, ?int $id): void
    {
        $errors = [];
        if ($repo->nameExists($data['name'], $id)) {
            $errors['name'] = 'A department with this name already exists.';
        }
        if ($data['code'] !== '' && $repo->codeExists($data['code'], $id)) {
            $errors['code'] = 'This code is already used by another department.';
        }
        if ($errors) {
            $this->failBack($errors, $data);
        }
    }
}
