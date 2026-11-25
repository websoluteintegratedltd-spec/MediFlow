<?php
/**
 * Application routes. Every authenticated route declares its permission; middleware enforces it server-side.
 * @var MediFlow\Core\Router $router
 */

use MediFlow\Controllers\AccountController;
use MediFlow\Controllers\AppointmentController;
use MediFlow\Controllers\BackupController;
use MediFlow\Controllers\BillingController;
use MediFlow\Controllers\PaystackController;
use MediFlow\Controllers\PharmacyController;
use MediFlow\Controllers\PortalAdminController;
use MediFlow\Controllers\PortalController;
use MediFlow\Controllers\PrivacyController;
use MediFlow\Controllers\RecordController;
use MediFlow\Controllers\ReportController;
use MediFlow\Controllers\ClinicalController;
use MediFlow\Controllers\ConsultationController;
use MediFlow\Controllers\LabController;
use MediFlow\Controllers\LicenceController;
use MediFlow\Controllers\UpdateController;
use MediFlow\Controllers\PrescriptionController;
use MediFlow\Controllers\DepartmentController;
use MediFlow\Controllers\DocumentController;
use MediFlow\Controllers\InpatientController;
use MediFlow\Controllers\InsuranceController;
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

// Public payment endpoints: no sign-in (the payer may be on their own phone). Server-side verification only.
$router->get('/payments/paystack/callback', [PaystackController::class, 'callback']);
$router->post('/webhooks/paystack', [PaystackController::class, 'webhook']);

// Public privacy pages: legal pages, cookie choice, unsubscribe link (signed, no sign-in needed).
$router->get('/legal/{slug}', [PrivacyController::class, 'legalShow']);
$router->get('/cookie-settings', [PrivacyController::class, 'cookieSettings']);
$router->post('/consent', [PrivacyController::class, 'consent']);
$router->get('/unsubscribe/{id}/{sig}', [PrivacyController::class, 'unsubscribe']);
$router->post('/unsubscribe/{id}/{sig}', [PrivacyController::class, 'unsubscribe']);

// ---------- Patient portal (separate auth guard; patient id always from the portal session) ----------
$router->get('/portal', [PortalController::class, 'entry']);
$router->get('/portal/verify/{token}', [PortalController::class, 'verify']);
$router->group(['portal_guest'], function ($r) {
    $r->get('/portal/login', [PortalController::class, 'showLogin']);
    $r->post('/portal/login', [PortalController::class, 'login']);
    $r->get('/portal/activate', [PortalController::class, 'showActivate']);
    $r->post('/portal/activate', [PortalController::class, 'activate']);
    $r->get('/portal/signup', [PortalController::class, 'showSignup']);
    $r->post('/portal/signup', [PortalController::class, 'signup']);
    $r->post('/portal/verify/resend', [PortalController::class, 'resendVerification']);
    $r->get('/portal/forgot', [PortalController::class, 'showForgot']);
    $r->post('/portal/forgot', [PortalController::class, 'forgot']);
    $r->get('/portal/reset/{token}', [PortalController::class, 'showReset']);
    $r->post('/portal/reset/{token}', [PortalController::class, 'reset']);
});
$router->group(['portal'], function ($r) {
    $r->post('/portal/logout', [PortalController::class, 'logout']);
    $r->get('/portal/home', [PortalController::class, 'home']);
    $r->get('/portal/appointments', [PortalController::class, 'appointments']);
    $r->post('/portal/appointments/request', [PortalController::class, 'requestAppointment']);
    $r->post('/portal/appointments/requests/{id}/withdraw', [PortalController::class, 'withdrawRequest']);
    $r->post('/portal/appointments/{id}/cancel', [PortalController::class, 'cancelAppointment']);
    $r->get('/portal/results', [PortalController::class, 'results']);
    $r->get('/portal/results/{id}', [PortalController::class, 'result']);
    $r->get('/portal/prescriptions', [PortalController::class, 'prescriptions']);
    $r->get('/portal/bills', [PortalController::class, 'bills']);
    $r->get('/portal/bills/{id}', [PortalController::class, 'bill']);
    $r->post('/portal/bills/{id}/pay', [PortalController::class, 'pay']);
    $r->get('/portal/notifications', [PortalController::class, 'notifications']);
    $r->get('/portal/profile', [PortalController::class, 'profile']);
    $r->post('/portal/password', [PortalController::class, 'changePassword']);
    $r->post('/portal/email', [PortalController::class, 'changeEmail']);
    $r->get('/portal/documents', [DocumentController::class, 'portalIndex']);
    $r->get('/portal/documents/{id}', [DocumentController::class, 'portalShow']);
    $r->get('/portal/requests', [PortalController::class, 'requests']);
    $r->post('/portal/consents', [PrivacyController::class, 'portalConsents']);
    $r->post('/portal/export', [PrivacyController::class, 'portalExport']);
    $r->post('/portal/requests', [PortalController::class, 'submitRequest']);
});

$router->group(['guest'], function ($r) {
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
    $r->get('/password/forgot', [AuthController::class, 'showForgot']);
    $r->post('/password/forgot', [AuthController::class, 'forgot']);
    $r->get('/password/reset/{token}', [AuthController::class, 'showReset']);
    $r->post('/password/reset/{token}', [AuthController::class, 'reset']);
    $r->get('/login/mfa', [AuthController::class, 'showMfa']);
    $r->post('/login/mfa', [AuthController::class, 'verifyMfa']);
});

$router->group(['auth'], function ($r) {
    $r->post('/logout', [AuthController::class, 'logout']);

    $r->get('/dashboard', [DashboardController::class, 'index'], ['perm:dashboard.view']);

    $r->get('/account', [AccountController::class, 'show']);
    $r->post('/account', [AccountController::class, 'update']);
    $r->get('/account/password', [AccountController::class, 'showPassword']);
    $r->post('/account/password', [AccountController::class, 'updatePassword']);
    $r->post('/account/logout-everywhere', [AccountController::class, 'logoutEverywhere']);
    $r->get('/account/mfa', [AccountController::class, 'mfa']);
    $r->post('/account/mfa/start', [AccountController::class, 'mfaStart']);
    $r->post('/account/mfa/confirm', [AccountController::class, 'mfaConfirm']);
    $r->post('/account/mfa/recovery', [AccountController::class, 'mfaRecovery']);
    $r->post('/account/mfa/disable', [AccountController::class, 'mfaDisable']);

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

    // Licence & software updates (Super Administrator)
    $r->get('/system/licence', [LicenceController::class, 'show'], ['perm:updates.manage']);
    $r->post('/system/licence/connection', [LicenceController::class, 'saveConnection'], ['perm:updates.manage']);
    $r->post('/system/licence/check', [LicenceController::class, 'checkOnline'], ['perm:updates.manage']);
    $r->post('/system/licence/install', [LicenceController::class, 'install'], ['perm:updates.manage']);
    $r->get('/system/backups', [BackupController::class, 'index'], ['perm:backups.manage']);
    $r->post('/system/backups/run', [BackupController::class, 'run'], ['perm:backups.manage']);
    $r->post('/system/backups/passphrase', [BackupController::class, 'setPassphrase'], ['perm:backups.manage']);
    $r->post('/system/backups/schedule', [BackupController::class, 'saveSchedule'], ['perm:backups.manage']);
    $r->post('/system/backups/{id}/verify', [BackupController::class, 'verify'], ['perm:backups.manage']);
    $r->post('/system/backups/{id}/download', [BackupController::class, 'download'], ['perm:backups.manage']);
    $r->get('/system/updates', [UpdateController::class, 'index'], ['perm:updates.manage']);
    $r->post('/system/updates/check', [UpdateController::class, 'check'], ['perm:updates.manage']);
    $r->post('/system/updates/upload', [UpdateController::class, 'upload'], ['perm:updates.manage']);
    $r->post('/system/updates/apply', [UpdateController::class, 'apply'], ['perm:updates.manage']);
    $r->post('/system/updates/{id}/rollback', [UpdateController::class, 'rollback'], ['perm:updates.manage']);

    // Portal administration (staff side)
    $r->post('/patients/{id}/portal/invite', [PortalAdminController::class, 'invite'], ['perm:patients.edit']);
    $r->post('/patients/{id}/identity/confirm', [PortalAdminController::class, 'confirmIdentity'], ['perm:patients.edit']);
    $r->post('/patients/{id}/identity/link', [PortalAdminController::class, 'linkExisting'], ['perm:patients.edit']);
    $r->get('/patients/{id}/portal/slip', [PortalAdminController::class, 'slip'], ['perm:patients.edit']);
    $r->post('/patients/{id}/portal/disable', [PortalAdminController::class, 'disable'], ['perm:patients.edit']);
    $r->get('/appointments/requests', [PortalAdminController::class, 'appointmentRequests'], ['perm:appointments.manage']);
    $r->post('/appointments/requests/{id}/decline', [PortalAdminController::class, 'declineRequest'], ['perm:appointments.manage']);
    $r->get('/privacy/requests', [PortalAdminController::class, 'dataRequests'], ['perm:privacy.manage']);
    $r->get('/privacy/requests/{id}', [PortalAdminController::class, 'dataRequest'], ['perm:privacy.manage']);
    $r->post('/privacy/requests/{id}', [PortalAdminController::class, 'updateDataRequest'], ['perm:privacy.manage']);
    $r->post('/patients/{id}/data-requests', [PortalAdminController::class, 'logDataRequest'], ['perm:privacy.manage']);

    // Data protection (Phase 8)
    $r->get('/privacy', [PrivacyController::class, 'hub'], ['perm:privacy.manage']);
    $r->post('/privacy/settings', [PrivacyController::class, 'saveSettings'], ['perm:privacy.manage']);
    $r->get('/privacy/legal', [PrivacyController::class, 'legalIndex'], ['perm:privacy.manage']);
    $r->get('/privacy/legal/{slug}', [PrivacyController::class, 'legalEdit'], ['perm:privacy.manage']);
    $r->post('/privacy/legal/{slug}', [PrivacyController::class, 'legalSave'], ['perm:privacy.manage']);
    $r->get('/privacy/processing', [PrivacyController::class, 'processing'], ['perm:privacy.manage']);
    $r->post('/privacy/processing', [PrivacyController::class, 'saveProcessing'], ['perm:privacy.manage']);
    $r->post('/privacy/processing/{id}', [PrivacyController::class, 'saveProcessing'], ['perm:privacy.manage']);
    $r->get('/privacy/breaches', [PrivacyController::class, 'breaches'], ['perm:privacy.manage']);
    $r->get('/privacy/breaches/{id}', [PrivacyController::class, 'breach'], ['perm:privacy.manage']);
    $r->post('/privacy/breaches/{id}', [PrivacyController::class, 'updateBreach'], ['perm:privacy.manage']);
    $r->post('/privacy/incidents', [PrivacyController::class, 'reportIncident']); // any staff member may report
    $r->get('/privacy/retention', [PrivacyController::class, 'retention'], ['perm:privacy.manage']);
    $r->post('/privacy/retention/run', [PrivacyController::class, 'runHousekeeping'], ['perm:privacy.manage']);
    $r->post('/patients/{id}/consents', [PrivacyController::class, 'recordConsent'], ['perm:patients.edit']);
    $r->post('/patients/{id}/export', [PrivacyController::class, 'export'], ['perm:privacy.manage']);

    // Inpatient care
    $r->get('/inpatients', [InpatientController::class, 'board'], ['perm:inpatient.view']);
    // Records department (offline drafts upload through /records/sync)
    $r->get('/records', [RecordController::class, 'index'], ['perm:records.view']);
    $r->get('/records/new', [RecordController::class, 'create'], ['perm:records.manage']);
    $r->post('/records', [RecordController::class, 'store'], ['perm:records.manage']);
    $r->get('/records/export', [RecordController::class, 'export'], ['perm:records.view']);
    $r->get('/records/types', [RecordController::class, 'types'], ['perm:records.manage']);
    $r->post('/records/types', [RecordController::class, 'saveType'], ['perm:records.manage']);
    $r->post('/records/types/{id}', [RecordController::class, 'saveType'], ['perm:records.manage']);
    $r->get('/records/sync/token', [RecordController::class, 'token'], ['perm:records.manage']);
    $r->post('/records/sync', [RecordController::class, 'sync'], ['perm:records.manage']);
    $r->get('/records/{id}', [RecordController::class, 'show'], ['perm:records.view']);
    $r->get('/records/{id}/edit', [RecordController::class, 'edit'], ['perm:records.manage']);
    $r->post('/records/{id}', [RecordController::class, 'update'], ['perm:records.manage']);
    $r->post('/records/{id}/delete', [RecordController::class, 'delete'], ['perm:records.manage']);
    $r->post('/records/{id}/restore', [RecordController::class, 'restore'], ['perm:records.manage']);
    $r->post('/records/{id}/purge', [RecordController::class, 'purge'], ['perm:records.purge']);
    $r->get('/records/{id}/files/{file}', [RecordController::class, 'download'], ['perm:records.view']);
    $r->post('/records/{id}/files/{file}/delete', [RecordController::class, 'removeFile'], ['perm:records.manage']);

    $r->get('/inpatients/discharged', [InpatientController::class, 'discharged'], ['perm:inpatient.view']);
    $r->get('/inpatients/wards', [InpatientController::class, 'wards'], ['perm:wards.manage']);
    $r->post('/inpatients/wards', [InpatientController::class, 'saveWard'], ['perm:wards.manage']);
    $r->post('/inpatients/wards/{id}', [InpatientController::class, 'saveWard'], ['perm:wards.manage']);
    $r->post('/inpatients/wards/{id}/beds', [InpatientController::class, 'addBeds'], ['perm:wards.manage']);
    $r->post('/inpatients/beds/{id}/status', [InpatientController::class, 'bedStatus'], ['perm:inpatient.manage']);
    $r->get('/inpatients/{id}', [InpatientController::class, 'show'], ['perm:inpatient.view']);
    $r->post('/inpatients/{id}/move', [InpatientController::class, 'move'], ['perm:inpatient.manage']);
    $r->post('/inpatients/{id}/discharge', [InpatientController::class, 'discharge'], ['perm:inpatient.admit']);
    $r->post('/inpatients/{id}/cancel', [InpatientController::class, 'cancel'], ['perm:inpatient.admit']);
    $r->get('/patients/{id}/admit', [InpatientController::class, 'admitForm'], ['perm:inpatient.admit']);
    $r->post('/patients/{id}/admit', [InpatientController::class, 'admit'], ['perm:inpatient.admit']);

    // Letters, certificates, reports
    $r->get('/patients/{id}/letters/new', [DocumentController::class, 'create'], ['perm:documents.issue']);
    $r->post('/patients/{id}/letters', [DocumentController::class, 'store'], ['perm:documents.issue']);
    $r->get('/letters/{id}', [DocumentController::class, 'show'], ['perm:clinical.view,documents.issue,inpatient.view']);
    $r->post('/letters/{id}/revoke', [DocumentController::class, 'revoke'], ['perm:documents.issue']);

    // Insurance / HMO
    $r->get('/insurance', [InsuranceController::class, 'index'], ['perm:insurance.manage']);
    $r->get('/insurance/claims.csv', [InsuranceController::class, 'export'], ['perm:insurance.manage']);
    $r->post('/insurance/payers', [InsuranceController::class, 'savePayer'], ['perm:insurance.manage']);
    $r->post('/insurance/payers/{id}', [InsuranceController::class, 'savePayer'], ['perm:insurance.manage']);
    $r->get('/insurance/claims/{id}', [InsuranceController::class, 'claim'], ['perm:insurance.manage']);
    $r->post('/insurance/claims/{id}/decide', [InsuranceController::class, 'decide'], ['perm:insurance.manage']);
    $r->post('/insurance/claims/{id}/pay', [InsuranceController::class, 'pay'], ['perm:insurance.manage']);
    $r->post('/insurance/claims/{id}/cancel', [InsuranceController::class, 'cancel'], ['perm:insurance.manage']);
    $r->post('/billing/invoices/{id}/claim', [InsuranceController::class, 'createClaim'], ['perm:insurance.manage']);
    $r->post('/patients/{id}/coverage', [InsuranceController::class, 'addCoverage'], ['perm:insurance.manage']);
    $r->post('/coverage/{id}/end', [InsuranceController::class, 'endCoverage'], ['perm:insurance.manage']);

    // Billing & payments
    $r->get('/billing', [BillingController::class, 'index'], ['perm:billing.view']);
    $r->get('/billing/services', [BillingController::class, 'services'], ['perm:billing.manage']);
    $r->post('/billing/services', [BillingController::class, 'saveService'], ['perm:billing.manage']);
    $r->post('/billing/services/consultation-fee', [BillingController::class, 'setConsultationFee'], ['perm:billing.manage']);
    $r->post('/billing/services/{id}', [BillingController::class, 'saveService'], ['perm:billing.manage']);
    $r->post('/patients/{id}/invoices', [BillingController::class, 'open'], ['perm:billing.manage']);
    $r->get('/billing/invoices/{id}', [BillingController::class, 'show'], ['perm:billing.view']);
    $r->post('/billing/invoices/{id}/lines', [BillingController::class, 'addLine'], ['perm:billing.manage']);
    $r->post('/billing/invoices/{id}/lines/{item}/delete', [BillingController::class, 'removeLine'], ['perm:billing.manage']);
    $r->post('/billing/invoices/{id}/issue', [BillingController::class, 'issue'], ['perm:billing.manage']);
    $r->post('/billing/invoices/{id}/cancel', [BillingController::class, 'cancel'], ['perm:billing.manage']);
    $r->post('/billing/invoices/{id}/discounts', [BillingController::class, 'requestDiscount'], ['perm:billing.manage,billing.discount']);
    $r->post('/billing/invoices/{id}/discounts/{d}/decide', [BillingController::class, 'decideDiscount'], ['perm:billing.discount']);
    $r->post('/billing/invoices/{id}/payments', [BillingController::class, 'pay'], ['perm:payments.record']);
    $r->post('/billing/invoices/{id}/paystack', [BillingController::class, 'paystackStart'], ['perm:payments.record']);
    $r->post('/billing/paystack/{ref}/verify', [BillingController::class, 'paystackVerify'], ['perm:payments.record']);
    $r->post('/billing/payments/{id}/reverse', [BillingController::class, 'reverse'], ['perm:billing.discount']);
    $r->get('/billing/payments/{id}/receipt', [BillingController::class, 'receipt'], ['perm:billing.view']);
    $r->get('/settings/payments', [SettingsController::class, 'payments'], ['perm:settings.manage']);
    $r->post('/settings/payments', [SettingsController::class, 'savePayments'], ['perm:settings.manage']);

    // Pharmacy & inventory
    $r->get('/pharmacy', [PharmacyController::class, 'index'], ['perm:pharmacy.view']);
    $r->get('/pharmacy/dispense/{id}', [PharmacyController::class, 'dispenseForm'], ['perm:pharmacy.dispense']);
    $r->post('/pharmacy/dispense/{id}', [PharmacyController::class, 'dispense'], ['perm:pharmacy.dispense']);
    $r->get('/pharmacy/stock', [PharmacyController::class, 'stock'], ['perm:pharmacy.view,inventory.manage']);
    $r->get('/pharmacy/medicines/new', [PharmacyController::class, 'medicineForm'], ['perm:inventory.manage']);
    $r->post('/pharmacy/medicines', [PharmacyController::class, 'saveMedicine'], ['perm:inventory.manage']);
    $r->get('/pharmacy/medicines/{id}', [PharmacyController::class, 'medicine'], ['perm:pharmacy.view,inventory.manage']);
    $r->post('/pharmacy/medicines/{id}', [PharmacyController::class, 'saveMedicine'], ['perm:inventory.manage']);
    $r->post('/pharmacy/batches/{id}/{action}', [PharmacyController::class, 'batchAction'], ['perm:inventory.manage']);
    $r->get('/pharmacy/receive', [PharmacyController::class, 'receiveForm'], ['perm:inventory.manage']);
    $r->post('/pharmacy/receive', [PharmacyController::class, 'receive'], ['perm:inventory.manage']);
    $r->get('/pharmacy/suppliers', [PharmacyController::class, 'suppliers'], ['perm:inventory.manage']);
    $r->post('/pharmacy/suppliers', [PharmacyController::class, 'saveSupplier'], ['perm:inventory.manage']);
    $r->post('/pharmacy/suppliers/{id}', [PharmacyController::class, 'saveSupplier'], ['perm:inventory.manage']);

    // Reports
    $r->get('/reports', [ReportController::class, 'index'], ['perm:reports.view']);
    $r->get('/reports/export', [ReportController::class, 'export'], ['perm:reports.export']);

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
    $r->post('/staff/{id}/mfa/reset', [StaffController::class, 'resetMfa'], ['perm:staff.manage']);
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
    $r->post('/settings/operations', [SettingsController::class, 'saveOperations'], ['perm:settings.manage']);
    $r->get('/settings/email', [SettingsController::class, 'email'], ['perm:settings.manage']);
    $r->post('/settings/email', [SettingsController::class, 'saveEmail'], ['perm:settings.manage']);
    $r->post('/settings/email/test', [SettingsController::class, 'testEmail'], ['perm:settings.manage']);

    $r->get('/roles', [RolesController::class, 'index'], ['perm:roles.manage,staff.manage']);
    $r->post('/roles/mfa', [RolesController::class, 'saveMfa'], ['perm:roles.manage']);
    $r->get('/roles/{id}', [RolesController::class, 'edit'], ['perm:roles.manage']);
    $r->post('/roles/{id}', [RolesController::class, 'update'], ['perm:roles.manage']);

    $r->get('/audit', [AuditController::class, 'index'], ['perm:audit.view']);
    $r->post('/audit/verify', [AuditController::class, 'verify'], ['perm:audit.view']);
});
