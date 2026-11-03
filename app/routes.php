<?php
/**
 * Application routes. Every authenticated route declares its permission; middleware enforces it server-side.
 * @var MediFlow\Core\Router $router
 */

use MediFlow\Controllers\AccountController;
use MediFlow\Controllers\AppointmentController;
use MediFlow\Controllers\ClinicalController;
use MediFlow\Controllers\ConsultationController;
use MediFlow\Controllers\LabController;
use MediFlow\Controllers\PrescriptionController;
use MediFlow\Controllers\DepartmentController;
use MediFlow\Controllers\PatientController;
use MediFlow\Controllers\StaffController;
use MediFlow\Controllers\SystemController;
use MediFlow\Controllers\AuditController;
use MediFlow\Controllers\AuthController;
use MediFlow\Controllers\BrandingController;
use MediFlow\Controllers\DashboardController;
use MediFlow\Controllers\RolesController;
use MediFlow\Controllers\SettingsController;

$router->get('/', [AuthController::class, 'home']);
$router->get('/branding/logo', [BrandingController::class, 'logo']);

$router->group(['guest'], function ($r) {
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
});

$router->group(['auth'], function ($r) {
    $r->post('/logout', [AuthController::class, 'logout']);

    $r->get('/dashboard', [DashboardController::class, 'index'], ['perm:dashboard.view']);

    $r->get('/account', [AccountController::class, 'show']);
    $r->post('/account', [AccountController::class, 'update']);
    $r->get('/account/password', [AccountController::class, 'showPassword']);
    $r->post('/account/password', [AccountController::class, 'updatePassword']);
    $r->post('/account/logout-everywhere', [AccountController::class, 'logoutEverywhere']);

    $r->get('/system/update', [SystemController::class, 'showUpdate']);
    $r->post('/system/update', [SystemController::class, 'runUpdate']);

    // Patients
    $r->get('/patients', [PatientController::class, 'index'], ['perm:patients.view']);
    $r->get('/patients/new', [PatientController::class, 'create'], ['perm:patients.create']);
    $r->post('/patients', [PatientController::class, 'store'], ['perm:patients.create']);
    $r->get('/patients/{id}', [PatientController::class, 'show'], ['perm:patients.view']);
    $r->get('/patients/{id}/edit', [PatientController::class, 'edit'], ['perm:patients.edit']);
    $r->post('/patients/{id}', [PatientController::class, 'update'], ['perm:patients.edit']);
    $r->post('/patients/{id}/archive', [PatientController::class, 'archive'], ['perm:patients.archive']);
    $r->post('/patients/{id}/restore', [PatientController::class, 'restore'], ['perm:patients.archive']);
    $r->post('/patients/{id}/deceased', [PatientController::class, 'deceased'], ['perm:patients.archive']);
    $r->post('/patients/{id}/documents', [PatientController::class, 'uploadDocument'], ['perm:patients.documents']);
    $r->get('/patients/{id}/documents/{doc}', [PatientController::class, 'downloadDocument'], ['perm:patients.documents']);
    $r->post('/patients/{id}/documents/{doc}/delete', [PatientController::class, 'deleteDocument'], ['perm:patients.documents']);

    // Clinical record (MediFlow\Clinical services; every route is clinical-permission gated)
    $r->get('/patients/{id}/clinical', [ClinicalController::class, 'chart'], ['perm:clinical.view']);
    $r->post('/patients/{id}/allergies', [ClinicalController::class, 'addAllergy'], ['perm:clinical.write,vitals.record']);
    $r->post('/patients/{id}/history', [ClinicalController::class, 'addHistory'], ['perm:clinical.write']);
    $r->post('/patients/{id}/vitals', [ClinicalController::class, 'addVitals'], ['perm:vitals.record']);
    $r->post('/patients/{id}/notes', [ClinicalController::class, 'addNote'], ['perm:clinical.write,vitals.record']);
    $r->post('/patients/{id}/plans', [ClinicalController::class, 'addPlan'], ['perm:clinical.write']);
    $r->post('/patients/{id}/entries/{kind}/{entry}/status', [ClinicalController::class, 'changeStatus'], ['perm:clinical.write,vitals.record']);

    $r->get('/consultations', [ConsultationController::class, 'index'], ['perm:clinical.write']);
    $r->post('/patients/{id}/consultations', [ConsultationController::class, 'start'], ['perm:clinical.write']);
    $r->post('/appointments/{id}/consultation', [ConsultationController::class, 'startFromAppointment'], ['perm:clinical.write']);
    $r->get('/consultations/{id}', [ConsultationController::class, 'show'], ['perm:clinical.view']);
    $r->post('/consultations/{id}', [ConsultationController::class, 'save'], ['perm:clinical.write']);
    $r->get('/consultations/{id}/amend', [ConsultationController::class, 'amendForm'], ['perm:clinical.amend']);
    $r->post('/consultations/{id}/amend', [ConsultationController::class, 'amend'], ['perm:clinical.amend']);
    $r->post('/consultations/{id}/diagnoses', [ConsultationController::class, 'addDiagnosis'], ['perm:clinical.write']);

    $r->get('/patients/{id}/prescriptions/new', [PrescriptionController::class, 'create'], ['perm:clinical.prescribe']);
    $r->post('/patients/{id}/prescriptions', [PrescriptionController::class, 'store'], ['perm:clinical.prescribe']);
    $r->get('/prescriptions/{id}', [PrescriptionController::class, 'show'], ['perm:clinical.view,pharmacy.view']);
    $r->post('/prescriptions/{id}/cancel', [PrescriptionController::class, 'cancel'], ['perm:clinical.prescribe']);

    // Laboratory
    $r->get('/lab', [LabController::class, 'worklist'], ['perm:lab.view']);
    $r->get('/lab/tests', [LabController::class, 'tests'], ['perm:lab.catalogue']);
    $r->get('/lab/tests/new', [LabController::class, 'testForm'], ['perm:lab.catalogue']);
    $r->post('/lab/tests', [LabController::class, 'saveTest'], ['perm:lab.catalogue']);
    $r->post('/lab/tests/import', [LabController::class, 'importStarter'], ['perm:lab.catalogue']);
    $r->get('/lab/tests/{id}/edit', [LabController::class, 'testForm'], ['perm:lab.catalogue']);
    $r->post('/lab/tests/{id}', [LabController::class, 'saveTest'], ['perm:lab.catalogue']);
    $r->get('/patients/{id}/lab/new', [LabController::class, 'create'], ['perm:lab.request']);
    $r->post('/patients/{id}/lab', [LabController::class, 'store'], ['perm:lab.request']);
    $r->get('/lab/orders/{id}', [LabController::class, 'show'], ['perm:lab.view,clinical.view']);
    $r->get('/lab/orders/{id}/report', [LabController::class, 'report'], ['perm:lab.view,clinical.view']);
    $r->post('/lab/orders/{id}/collect', [LabController::class, 'collect'], ['perm:lab.process']);
    $r->post('/lab/orders/{id}/results/{rid}', [LabController::class, 'enter'], ['perm:lab.process']);
    $r->post('/lab/orders/{id}/results/{rid}/verify', [LabController::class, 'verify'], ['perm:lab.verify']);
    $r->post('/lab/orders/{id}/results/{rid}/amend', [LabController::class, 'amend'], ['perm:lab.verify']);
    $r->post('/lab/orders/{id}/cancel', [LabController::class, 'cancel'], ['perm:lab.request,lab.process']);

    // Appointments
    $r->get('/appointments', [AppointmentController::class, 'index'], ['perm:appointments.view']);
    $r->get('/appointments/new', [AppointmentController::class, 'create'], ['perm:appointments.manage']);
    $r->get('/appointments/reminders', [AppointmentController::class, 'reminders'], ['perm:appointments.manage']);
    $r->post('/appointments', [AppointmentController::class, 'store'], ['perm:appointments.manage']);
    $r->get('/appointments/{id}', [AppointmentController::class, 'show'], ['perm:appointments.view']);
    $r->get('/appointments/{id}/reschedule', [AppointmentController::class, 'rescheduleForm'], ['perm:appointments.manage']);
    $r->post('/appointments/{id}/reschedule', [AppointmentController::class, 'reschedule'], ['perm:appointments.manage']);
    $r->post('/appointments/{id}/cancel', [AppointmentController::class, 'cancel'], ['perm:appointments.manage']);
    $r->post('/appointments/{id}/status', [AppointmentController::class, 'status'], ['perm:appointments.manage']);

    // Staff & departments
    $r->get('/staff', [StaffController::class, 'index'], ['perm:staff.view']);
    $r->get('/staff/new', [StaffController::class, 'create'], ['perm:staff.manage']);
    $r->post('/staff', [StaffController::class, 'store'], ['perm:staff.manage']);
    $r->get('/staff/{id}', [StaffController::class, 'show'], ['perm:staff.view']);
    $r->get('/staff/{id}/edit', [StaffController::class, 'edit'], ['perm:staff.manage']);
    $r->post('/staff/{id}', [StaffController::class, 'update'], ['perm:staff.manage']);
    $r->post('/staff/{id}/status', [StaffController::class, 'status'], ['perm:staff.manage']);
    $r->post('/staff/{id}/reset-password', [StaffController::class, 'resetPassword'], ['perm:staff.manage']);
    $r->post('/staff/{id}/schedule', [StaffController::class, 'addSchedule'], ['perm:staff.manage']);
    $r->post('/staff/{id}/schedule/{sid}/delete', [StaffController::class, 'deleteSchedule'], ['perm:staff.manage']);

    $r->get('/departments', [DepartmentController::class, 'index'], ['perm:departments.manage']);
    $r->get('/departments/new', [DepartmentController::class, 'create'], ['perm:departments.manage']);
    $r->post('/departments', [DepartmentController::class, 'store'], ['perm:departments.manage']);
    $r->get('/departments/{id}/edit', [DepartmentController::class, 'edit'], ['perm:departments.manage']);
    $r->post('/departments/{id}', [DepartmentController::class, 'update'], ['perm:departments.manage']);
    $r->post('/departments/{id}/toggle', [DepartmentController::class, 'toggle'], ['perm:departments.manage']);

    $r->get('/settings', [SettingsController::class, 'edit'], ['perm:settings.manage']);
    $r->post('/settings', [SettingsController::class, 'update'], ['perm:settings.manage']);
    $r->post('/settings/logo/remove', [SettingsController::class, 'removeLogo'], ['perm:settings.manage']);

    $r->get('/roles', [RolesController::class, 'index'], ['perm:roles.manage,staff.manage']);
    $r->get('/roles/{id}', [RolesController::class, 'edit'], ['perm:roles.manage']);
    $r->post('/roles/{id}', [RolesController::class, 'update'], ['perm:roles.manage']);

    $r->get('/audit', [AuditController::class, 'index'], ['perm:audit.view']);
    $r->post('/audit/verify', [AuditController::class, 'verify'], ['perm:audit.view']);
});
