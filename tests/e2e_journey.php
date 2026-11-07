<?php
declare(strict_types=1);

/**
 * End-to-end patient journey across every core module, each step done by the role that does it in a hospital:
 * setup → registration → triage → appointment → consultation → lab → prescription → billing → payment →
 * dispensing → portal → reports. Run against a FRESH TEST installation only (it creates records).
 *
 *   php tests/e2e_journey.php --base=http://localhost/hospital-a/mediflow --root=C:/xampp/htdocs/hospital-a/mediflow \
 *        --admin=admin@hospital-a.test --password=...
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

use MediFlow\Core\Database;

$db = Database::instance();
$pw = 'Journey-Test-2026x';
$today = (new DateTimeImmutable('now', new DateTimeZone((string) (setting('hospital.timezone') ?: 'Africa/Lagos'))))->format('Y-m-d');

$admin = new Http($o['base']);
T::section('Administrator setup');
T::ok($admin->login($o['admin'] ?? '', $o['password'] ?? ''), 'administrator signs in');

$admin->submit('/departments/new', '/departments$', ['name' => 'General Outpatients', 'code' => 'GOPD', 'description' => 'Walk-in and booked clinics']);
$deptId = (int) $db->value("SELECT id FROM departments WHERE name = 'General Outpatients'");
T::ok($deptId > 0, 'department created', $admin->flash());

foreach (['doctor', 'nurse', 'receptionist', 'lab', 'pharmacist', 'accountant'] as $role) {
    ensure_user($role, "$role@journey.test", $pw);
}
$doctorId = (int) $db->value("SELECT id FROM users WHERE email = 'doctor@journey.test'");
$db->run('UPDATE users SET department_id = ? WHERE id = ?', [$deptId, $doctorId]);

// Staff creation through the UI (temporary password, forced change at first sign-in).
$admin->submit('/staff/new', '/staff$', ['first_name' => 'Ngozi', 'last_name' => 'Obi', 'email' => 'ngozi.obi@journey.test', 'role_id' => (string) $db->value("SELECT id FROM roles WHERE slug='nurse'"), 'department_id' => (string) $deptId]);
T::ok((bool) $db->value("SELECT 1 FROM users WHERE email = 'ngozi.obi@journey.test' AND must_change_password = 1"), 'staff account created via UI with forced password change', $admin->flash());

// Billable services and a medicine with stock.
$admin->submit('/billing/services', '/billing/services$', ['name' => 'General consultation', 'code' => 'CONS', 'category' => 'consultation', 'price' => '5000']);
$consSvc = (int) $db->value("SELECT id FROM billable_services WHERE code = 'CONS'");
T::ok($consSvc > 0, 'billable service created', $admin->flash());
$admin->submit('/billing/services', '/billing/services/consultation-fee', ['service_id' => (string) $consSvc]);
T::ok((string) setting('billing.consultation_service_id') === (string) $consSvc || (string) $db->value("SELECT value FROM settings WHERE `key` = 'billing.consultation_service_id'") === (string) $consSvc, 'consultation fee linked to the service', $admin->flash());
$admin->submit('/lab/tests/new', '/lab/tests$', ['name' => 'Haemoglobin', 'code' => 'HB', 'unit' => 'g/dL', 'ref_low' => '12', 'ref_high' => '16', 'price' => '3500']);
$testId = (int) $db->value("SELECT id FROM lab_tests WHERE code = 'HB'");
T::ok($testId > 0, 'lab test added to catalogue', $admin->flash());
$admin->submit('/pharmacy/medicines/new', '/pharmacy/medicines$', ['generic_name' => 'Paracetamol', 'code' => 'PCM500', 'strength' => '500 mg', 'dosage_form' => 'tablet', 'unit' => 'tablet', 'price' => '50', 'reorder_level' => '20']);
$medId = (int) $db->value("SELECT id FROM medicines WHERE generic_name = 'Paracetamol'");
T::ok($medId > 0, 'medicine added', $admin->flash());
$admin->submit('/pharmacy/receive', '/pharmacy/receive', ['received_on' => $today, 'lines[0][medicine_id]' => (string) $medId, 'lines[0][batch_no]' => 'PCM-001', 'lines[0][expiry_date]' => (new DateTimeImmutable('+1 year'))->format('Y-m-d'), 'lines[0][quantity]' => '200', 'lines[0][unit_cost]' => '20']);
T::ok((int) $db->value('SELECT COALESCE(SUM(quantity_on_hand),0) FROM stock_batches WHERE medicine_id = ?', [$medId]) === 200, 'stock received (200)', $admin->flash());

T::section('Reception: registration and booking');
$rec = new Http($o['base']);
T::ok($rec->login('receptionist@journey.test', $pw), 'receptionist signs in');
$rec->submit('/patients/new', '/patients$', ['first_name' => 'Amaka', 'last_name' => 'Nwosu', 'sex' => 'female', 'date_of_birth' => '1988-02-14', 'phone' => '08030001111', 'email' => 'amaka@example.test']);
$pid = (int) $db->value("SELECT id FROM patients WHERE first_name = 'Amaka' AND last_name = 'Nwosu'");
T::ok($pid > 0, 'patient registered', $rec->flash());
// A booking later today needs time left in the day; late at night the journey uses a walk-in (checked in at once).
$lateNight = (int) (new DateTimeImmutable('now', new DateTimeZone((string) (setting('hospital.timezone') ?: 'Africa/Lagos'))))->format('Hi') >= 2300;
if (!$lateNight) {
    $rec->submit("/appointments/new?patient=$pid&doctor=$doctorId&date=$today", '/appointments$', ['slot' => '', 'time' => '23:30', 'minutes' => '15', 'type' => 'consultation', 'reason' => 'Headache and fever', 'outside_hours' => '1', 'department_id' => (string) $deptId]);
} else {
    $rec->submit("/appointments/new?patient=$pid", '/appointments$', ['doctor_id' => (string) $doctorId, 'reason' => 'Headache and fever']);
}
$apptId = (int) $db->value('SELECT id FROM appointments WHERE patient_id = ? ORDER BY id DESC LIMIT 1', [$pid]);
T::ok($apptId > 0, $lateNight ? 'walk-in registered (late-night run)' : 'appointment booked', $rec->flash());

if (!$lateNight) {
    $rec->post('/appointments/' . $apptId . '/status', ['status' => 'checked_in'], true);
}
T::ok($db->value('SELECT status FROM appointments WHERE id = ?', [$apptId]) === 'checked_in', 'patient checked in on arrival', $rec->flash());

T::section('Nurse: triage');
$nurse = new Http($o['base']);
T::ok($nurse->login('nurse@journey.test', $pw), 'nurse signs in');
$nurse->submit('/patients/' . $pid . '/clinical', '/patients/' . $pid . '/vitals', ['temperature_c' => '38.4', 'pulse_bpm' => '96', 'bp_systolic' => '128', 'bp_diastolic' => '84', 'spo2' => '98', 'weight_kg' => '68', 'height_cm' => '165']);
T::ok((bool) $db->value('SELECT 1 FROM vital_signs WHERE patient_id = ?', [$pid]), 'vital signs recorded', $nurse->flash());
$nurse->submit('/patients/' . $pid . '/clinical', '/patients/' . $pid . '/allergies', ['allergen' => 'Penicillin', 'category' => 'drug', 'reaction' => 'Rash', 'severity' => 'moderate']);
T::ok((bool) $db->value('SELECT 1 FROM allergies WHERE patient_id = ?', [$pid]), 'allergy recorded', $nurse->flash());

T::section('Doctor: consultation, diagnosis, lab request, prescription');
$doc = new Http($o['base']);
T::ok($doc->login('doctor@journey.test', $pw), 'doctor signs in');
$doc->submit('/appointments/' . $apptId, '/appointments/' . $apptId . '/consultation');
$cid = (int) $db->value('SELECT id FROM consultations WHERE patient_id = ? ORDER BY id DESC LIMIT 1', [$pid]);
T::ok($cid > 0, 'consultation started from appointment', $doc->flash());
$doc->submit('/consultations/' . $cid, '/consultations/' . $cid . '$', ['_button' => ['action', 'save'], 'presenting_complaint' => 'Headache and fever for 3 days', 'history' => 'No travel.', 'examination' => 'Febrile, alert.', 'assessment' => 'Suspected malaria', 'plan' => 'FBC, antipyretic.']);
$doc->submit('/consultations/' . $cid, '/consultations/' . $cid . '/diagnoses', ['code' => 'B54', 'description' => 'Malaria, unspecified', 'type' => 'primary', 'certainty' => 'provisional']);
T::ok((bool) $db->value('SELECT 1 FROM diagnoses WHERE patient_id = ?', [$pid]), 'diagnosis recorded', $doc->flash());
$doc->submit('/patients/' . $pid . '/lab/new', '/patients/' . $pid . '/lab$', ['tests[]' => (string) $testId, 'priority' => 'routine', 'clinical_info' => 'Fever']);
$orderId = (int) $db->value('SELECT id FROM lab_orders WHERE patient_id = ? ORDER BY id DESC LIMIT 1', [$pid]);
T::ok($orderId > 0, 'lab test requested', $doc->flash());
$doc->submit('/patients/' . $pid . '/prescriptions/new', '/patients/' . $pid . '/prescriptions$', [
    'items[0][drug_name]' => 'Paracetamol', 'items[0][strength]' => '500 mg', 'items[0][dosage_form]' => 'tablet', 'items[0][dose]' => '2 tablets',
    'items[0][route]' => 'oral', 'items[0][frequency]' => 'three times daily', 'items[0][duration]' => '3 days', 'items[0][quantity]' => '18',
]);
$rxId = (int) $db->value('SELECT id FROM prescriptions WHERE patient_id = ? ORDER BY id DESC LIMIT 1', [$pid]);
T::ok($rxId > 0, 'prescription issued', $doc->flash());
$doc->submit('/consultations/' . $cid, '/consultations/' . $cid . '$', ['_button' => ['action', 'complete']]);
T::ok($db->value('SELECT status FROM consultations WHERE id = ?', [$cid]) === 'completed', 'consultation completed', $doc->flash());

T::section('Laboratory: collect, result, verify');
$lab = new Http($o['base']);
T::ok($lab->login('lab@journey.test', $pw), 'lab scientist signs in');
$lab->submit('/lab/orders/' . $orderId, '/lab/orders/' . $orderId . '/collect');
$rid = (int) $db->value('SELECT id FROM lab_results WHERE lab_order_id = ? LIMIT 1', [$orderId]);
$lab->submit('/lab/orders/' . $orderId, '/lab/orders/' . $orderId . '/results/' . $rid . '$', ['value' => '10.9', 'comment' => 'Mild anaemia']);
$lab->post('/lab/orders/' . $orderId . '/results/' . $rid . '/verify', [], true);
T::ok($db->value('SELECT status FROM lab_results WHERE id = ?', [$rid]) === 'entered', 'the scientist who entered a result cannot verify it (two-person check)', $lab->flash());
ensure_user('lab', 'lab2@journey.test', $pw);
$lab2 = new Http($o['base']);
T::ok($lab2->login('lab2@journey.test', $pw), 'second lab scientist signs in');
$lab2->submit('/lab/orders/' . $orderId, '/lab/orders/' . $orderId . '/results/' . $rid . '/verify');
$r = $db->one('SELECT status, flag FROM lab_results WHERE id = ?', [$rid]);
T::ok(($r['status'] ?? '') === 'verified', 'result entered and verified by a second person', $lab2->flash());
T::ok(($r['flag'] ?? '') === 'low', 'abnormal result flagged low automatically', (string) ($r['flag'] ?? ''));

T::section('Billing and payment');
$acct = new Http($o['base']);
T::ok($acct->login('accountant@journey.test', $pw), 'accountant signs in');
$inv = $db->one("SELECT id, status, total_minor FROM invoices WHERE patient_id = ? AND status IN ('draft','issued') ORDER BY id DESC LIMIT 1", [$pid]);
if (!$inv) {
    $acct->submit('/patients/' . $pid, '/patients/' . $pid . '/invoices$');
    $inv = $db->one('SELECT id, status, total_minor FROM invoices WHERE patient_id = ? ORDER BY id DESC LIMIT 1', [$pid]);
}
T::ok((bool) $inv, 'invoice exists for the patient (charges captured automatically or opened)');
$invId = (int) $inv['id'];
$lines = (int) $db->value('SELECT COUNT(*) FROM invoice_items WHERE invoice_id = ?', [$invId]);
T::ok($lines >= 2, "invoice captured consultation + lab charges automatically ($lines lines)");
if ($db->value('SELECT status FROM invoices WHERE id = ?', [$invId]) === 'draft') {
    $acct->submit('/billing/invoices/' . $invId, '/billing/invoices/' . $invId . '/issue');
}
$total = (int) $db->value('SELECT total_minor FROM invoices WHERE id = ?', [$invId]);
T::ok($db->value('SELECT status FROM invoices WHERE id = ?', [$invId]) === 'issued' && $total > 0, 'invoice issued (total ' . number_format($total / 100, 2) . ')', $acct->flash());
$acct->submit('/billing/invoices/' . $invId, '/billing/invoices/' . $invId . '/payments', ['method' => 'cash', 'amount' => number_format($total / 100, 2, '.', ''), 'reference' => '']);
T::ok($db->value('SELECT status FROM invoices WHERE id = ?', [$invId]) === 'paid', 'cash payment recorded, invoice paid', $acct->flash());
$payId = (int) $db->value('SELECT id FROM payments WHERE invoice_id = ? ORDER BY id DESC LIMIT 1', [$invId]);
$acct->get('/billing/payments/' . $payId . '/receipt');
T::ok($acct->status === 200 && str_contains($acct->body, 'Receipt'), 'receipt printable');

T::section('Pharmacy: dispensing (FEFO)');
$ph = new Http($o['base']);
T::ok($ph->login('pharmacist@journey.test', $pw), 'pharmacist signs in');
$fields = [];
foreach ($db->all('SELECT id, quantity FROM prescription_items WHERE prescription_id = ?', [$rxId]) as $it) {
    $fields['lines[' . $it['id'] . '][medicine_id]'] = (string) $medId;
    $fields['lines[' . $it['id'] . '][quantity]'] = (string) $it['quantity'];
}
$ph->submit('/pharmacy/dispense/' . $rxId, '/pharmacy/dispense/' . $rxId, $fields);
T::ok((int) $db->value('SELECT COALESCE(SUM(quantity_on_hand),0) FROM stock_batches WHERE medicine_id = ?', [$medId]) === 182, 'dispensed 18 — stock now 182', $ph->flash());
T::ok($db->value('SELECT status FROM prescriptions WHERE id = ?', [$rxId]) === 'dispensed', 'prescription fully supplied → marked dispensed (leaves the queue)');

T::section('Patient portal');
$admin->submit('/patients/' . $pid, '/patients/' . $pid . '/portal/invite');
preg_match('/letter-spacing:\.08em">([A-Z0-9-]+)</', $admin->body, $m);
$portal = new Http($o['base']);
$portal->submit('/portal/activate', '/portal/activate', ['patient_no' => (string) $db->value('SELECT patient_no FROM patients WHERE id = ?', [$pid]), 'code' => $m[1] ?? '', 'date_of_birth' => '1988-02-14', 'password' => 'Portal-Pass-2026q', 'password_confirmation' => 'Portal-Pass-2026q']);
T::ok(str_contains($portal->body, 'Amaka'), 'patient activates portal account and sees their home page');
$portal->get('/portal/results/' . $orderId);
T::ok(str_contains($portal->body, 'Haemoglobin') && str_contains($portal->body, '10.9'), 'verified result visible in portal');
$portal->get('/portal/results/999999');
T::ok($portal->status === 404, 'portal cannot open a result that is not theirs');
$portal->get('/portal/bills');
T::ok(str_contains(strtolower($portal->body), 'paid'), 'paid bill visible in portal');

T::section('Operational settings');
$admin->submit('/settings', '/settings/operations', ['portal_enabled' => null]);
$probe = new Http($o['base']);
$probe->get('/portal/login');
T::ok($probe->status === 404, 'switching the portal off closes it', "HTTP {$probe->status}");
$admin->submit('/settings', '/settings/operations', ['portal_enabled' => '1']);
$probe->get('/portal/login');
T::ok($probe->status === 200, 'switching it back on reopens it', "HTTP {$probe->status}");

T::section('Reports and audit');
$admin->get('/reports');
T::ok($admin->status === 200 && str_contains($admin->body, 'Revenue') , 'reports page renders with data');
$admin->get('/reports/export?report=revenue&from=' . $today . '&to=' . $today);
T::ok($admin->status === 200 && str_contains((string) ($admin->headers['content-type'] ?? ''), 'csv'), 'CSV export downloads');
$admin->submit('/audit', '/audit/verify');
T::ok(str_contains($admin->body, 'intact') || str_contains(strtolower($admin->flash()), 'intact') || str_contains(strtolower($admin->flash()), 'verified'), 'audit chain verifies', $admin->flash());

T::finish();
