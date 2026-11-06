<?php
declare(strict_types=1);

/**
 * Inpatient care (wards, beds, admit, single-sex rule, transfer, nightly billing, discharge, cancel), clinical documents
 * (issue, portal sharing, revoke) and insurance/HMO (insurers, cover, claims, patient share, approval, insurer payment).
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

use MediFlow\Core\Database;

$db = Database::instance();
$pw = 'Ward-Round-2026x';
$u = substr(bin2hex(random_bytes(3)), 0, 6);
$doctorId = ensure_user('doctor', "ip-doc-$u@ip.test", $pw);
ensure_user('nurse', "ip-nurse-$u@ip.test", $pw);
ensure_user('accountant', "ip-acct-$u@ip.test", $pw);
$db->run('DELETE FROM rate_limits');

$adm = new Http($o['base']);
T::section('Wards and beds');
T::ok($adm->login($o['admin'], $o['password']), 'administrator signs in');
$adm->submit('/inpatients/wards', '/inpatients/wards$', ['name' => "Female Medical $u", 'type' => 'general', 'gender' => 'female', 'rate' => '10000', 'beds' => '3', 'prefix' => 'F-']);
$fw = $db->one('SELECT * FROM wards WHERE name = ?', ["Female Medical $u"]);
T::ok($fw && (int) $fw['daily_rate_minor'] === 1000000 && (int) $db->value('SELECT COUNT(*) FROM beds WHERE ward_id = ?', [(int) $fw['id']]) === 3, 'female ward with 3 beds and nightly rate', $adm->flash());
$adm->submit('/inpatients/wards', '/inpatients/wards$', ['name' => "General Ward $u", 'type' => 'general', 'gender' => 'mixed', 'rate' => '8000', 'beds' => '2', 'prefix' => 'G-']);
$gw = $db->one('SELECT * FROM wards WHERE name = ?', ["General Ward $u"]);
T::ok((bool) $gw, 'mixed ward created');
$bedsF = $db->run('SELECT id FROM beds WHERE ward_id = ? ORDER BY id', [(int) $fw['id']])->fetchAll(PDO::FETCH_COLUMN);
$bedsG = $db->run('SELECT id FROM beds WHERE ward_id = ? ORDER BY id', [(int) $gw['id']])->fetchAll(PDO::FETCH_COLUMN);

// patients
$mk = static function (string $first, string $sex) use ($adm, $db, $u): int {
    $adm->submit('/patients/new', '/patients$', ['first_name' => $first, 'last_name' => "Test$u", 'sex' => $sex, 'date_of_birth' => '1980-01-01', 'phone' => '08039990000', 'confirm_new' => '1']);
    return (int) $db->value('SELECT id FROM patients WHERE first_name = ? AND last_name = ? ORDER BY id DESC LIMIT 1', [$first, "Test$u"]);
};
$man = $mk('Musa', 'male');
$woman = $mk('Hauwa', 'female');
$third = $mk('Kunle', 'male');

T::section('Admission rules');
$doc = new Http($o['base']);
T::ok($doc->login("ip-doc-$u@ip.test", $pw), 'doctor signs in');
$doc->submit("/patients/$man/admit", "/patients/$man/admit", ['bed_id' => (string) $bedsF[0], 'doctor_id' => (string) $doctorId, 'reason' => 'Pneumonia']);
T::ok(!$db->value("SELECT 1 FROM admissions WHERE patient_id = ? AND status = 'admitted'", [$man]), 'male patient refused on a female-only ward without an override', $doc->flash());
$doc->submit("/patients/$man/admit", "/patients/$man/admit", ['bed_id' => (string) $bedsG[0], 'doctor_id' => (string) $doctorId, 'reason' => 'Pneumonia', 'provisional_diagnosis' => 'Community-acquired pneumonia']);
$a1 = $db->one("SELECT * FROM admissions WHERE patient_id = ? AND status = 'admitted'", [$man]);
T::ok((bool) $a1 && $db->value('SELECT status FROM beds WHERE id = ?', [$bedsG[0]]) === 'occupied', 'admitted to the mixed ward; bed occupied', $doc->flash());
$doc->submit("/patients/$woman/admit", "/patients/$woman/admit", ['bed_id' => (string) $bedsG[0], 'doctor_id' => (string) $doctorId, 'reason' => 'Malaria']);
T::ok(!$db->value("SELECT 1 FROM admissions WHERE patient_id = ? AND status = 'admitted'", [$woman]), 'an occupied bed cannot be given to a second patient', $doc->flash());
$doc->get("/patients/$man/admit");
T::ok($doc->status === 302 && str_contains((string) $doc->location, '/inpatients/' . (int) $a1['id']), 'a patient cannot be admitted twice (the admit page sends you to the open admission)', (string) $doc->location);
try {
    $db->insert('admissions', ['ref' => 'ADM-DUP' . $u, 'patient_id' => $man, 'ward_id' => (int) $gw['id'], 'bed_id' => (int) $bedsG[1], 'admitting_doctor_id' => $doctorId,
        'status' => 'admitted', 'admitted_at' => gmdate('Y-m-d H:i:s'), 'reason' => 'x', 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
    T::ok(false, 'database refuses a second open admission');
} catch (PDOException) {
    T::ok(true, 'database itself refuses a second open admission (unique index)');
}
$doc->submit("/patients/$woman/admit", "/patients/$woman/admit", ['bed_id' => (string) $bedsF[0], 'doctor_id' => (string) $doctorId, 'reason' => 'Severe malaria']);
$a2 = $db->one("SELECT * FROM admissions WHERE patient_id = ? AND status = 'admitted'", [$woman]);
T::ok((bool) $a2, 'female patient admitted to the female ward');

T::section('Nursing: transfer and bed status');
$nurse = new Http($o['base']);
T::ok($nurse->login("ip-nurse-$u@ip.test", $pw), 'nurse signs in');
$nurse->get('/inpatients');
T::ok($nurse->status === 200 && str_contains($nurse->body, "Female Medical $u"), 'ward board shows the wards');
$nurse->submit('/inpatients/' . (int) $a1['id'], '/inpatients/' . (int) $a1['id'] . '/move', ['bed_id' => (string) $bedsG[1], 'reason' => 'Nearer the nursing station']);
T::ok((int) $db->value('SELECT bed_id FROM admissions WHERE id = ?', [(int) $a1['id']]) === (int) $bedsG[1] && $db->value('SELECT status FROM beds WHERE id = ?', [$bedsG[0]]) === 'cleaning', 'patient moved; old bed goes for cleaning', $nurse->flash());
$nurse->post('/inpatients/beds/' . $bedsG[0] . '/status', ['status' => 'available'], true);
T::ok($db->value('SELECT status FROM beds WHERE id = ?', [$bedsG[0]]) === 'available', 'cleaned bed marked available');
$nurse->post('/inpatients/beds/' . $bedsG[1] . '/status', ['status' => 'out_of_service'], true);
T::ok($db->value('SELECT status FROM beds WHERE id = ?', [$bedsG[1]]) === 'occupied', 'an occupied bed cannot be taken out of service');
$nurse->post('/inpatients/' . (int) $a1['id'] . '/discharge', ['type' => 'home', 'summary' => 'Recovered well after treatment.'], true);
T::ok($nurse->status === 403 && $db->value('SELECT status FROM admissions WHERE id = ?', [(int) $a1['id']]) === 'admitted', 'nurses cannot discharge (doctor decision)');

T::section('Nightly billing');
$db->run('UPDATE admissions SET admitted_at = admitted_at - INTERVAL 3 DAY WHERE id = ?', [(int) $a1['id']]);
$proc = proc_open([PHP_BINARY, $o['root'] . '/bin/cron.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, $o['root']);
stream_get_contents($pp[1]);
proc_close($proc);
$nights = static fn (int $aid) => (int) $db->value('SELECT COUNT(*) FROM invoice_items WHERE origin LIKE ?', ["bed:$aid:%"]);
T::ok($nights((int) $a1['id']) === 3, '3 nights in hospital → 3 bed charges from the scheduler', (string) $nights((int) $a1['id']));
$proc = proc_open([PHP_BINARY, $o['root'] . '/bin/cron.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, $o['root']);
stream_get_contents($pp[1]);
proc_close($proc);
T::ok($nights((int) $a1['id']) === 3, 'running the scheduler again does not double-bill');
T::ok((int) $db->value('SELECT SUM(line_total_minor) FROM invoice_items WHERE origin LIKE ?', ['bed:' . (int) $a1['id'] . ':%']) === 3 * 800000, 'billed at the ward rate (8,000 per night)');

T::section('Discharge');
$doc->submit('/inpatients/' . (int) $a1['id'], '/inpatients/' . (int) $a1['id'] . '/discharge', ['type' => 'home', 'summary' => 'x']);
T::ok($db->value('SELECT status FROM admissions WHERE id = ?', [(int) $a1['id']]) === 'admitted', 'discharge needs a proper summary', $doc->flash());
$doc->submit('/inpatients/' . (int) $a1['id'], '/inpatients/' . (int) $a1['id'] . '/discharge', ['type' => 'home', 'summary' => 'Treated with IV antibiotics; afebrile for 48 hours; stable.',
    'instructions' => 'Complete oral antibiotics for 5 days. Return if breathless.', 'follow_up_date' => local_now()->modify('+7 days')->format('Y-m-d')]);
$d1 = $db->one('SELECT * FROM admissions WHERE id = ?', [(int) $a1['id']]);
T::ok($d1['status'] === 'discharged' && $db->value('SELECT status FROM beds WHERE id = ?', [$bedsG[1]]) === 'cleaning', 'discharged; bed goes for cleaning', $doc->flash());
$sumDoc = $db->one("SELECT * FROM clinical_documents WHERE admission_id = ? AND type = 'discharge_summary'", [(int) $a1['id']]);
T::ok($sumDoc && (int) $sumDoc['shared_with_patient'] === 1 && str_contains($sumDoc['body'], 'IV antibiotics'), 'discharge summary document created and shared with the patient');
$doc->get('/letters/' . (int) $sumDoc['id']);
T::ok($doc->status === 200 && str_contains($doc->body, 'Discharge summary') && str_contains($doc->body, 'Return if breathless'), 'printable discharge summary');
T::ok($nights((int) $a1['id']) === 3, 'no extra night billed for the discharge day');
$doc->submit('/inpatients/' . (int) $a2['id'], '/inpatients/' . (int) $a2['id'] . '/cancel', ['reason' => 'Admitted to the wrong record']);
T::ok($db->value('SELECT status FROM admissions WHERE id = ?', [(int) $a2['id']]) === 'cancelled' && $db->value('SELECT status FROM beds WHERE id = ?', [$bedsF[0]]) === 'available', 'same-day admission in error can be cancelled; bed released', $doc->flash());

T::section('Letters and certificates');
$doc->submit("/patients/$third/letters/new?type=sick_note", "/patients/$third/letters$", ['valid_from' => local_now()->format('Y-m-d'), 'valid_to' => local_now()->modify('+2 days')->format('Y-m-d'), 'share' => '1']);
$sick = $db->one("SELECT * FROM clinical_documents WHERE patient_id = ? AND type = 'sick_note' ORDER BY id DESC LIMIT 1", [$third]);
T::ok((bool) $sick, 'sick note issued', $doc->flash());
$doc->get('/letters/' . (int) $sick['id']);
T::ok(str_contains($doc->body, '3 days') && str_contains($doc->body, $sick['ref']), 'printed sick note shows the period and reference');
$doc->submit("/patients/$third/letters/new?type=referral", "/patients/$third/letters$", ['recipient' => '']);
T::ok(!$db->value("SELECT 1 FROM clinical_documents WHERE patient_id = ? AND type = 'referral'", [$third]), 'a referral needs an addressee', $doc->flash());
// portal visibility
$code = (new MediFlow\Portal\PortalService())->invite($db->one('SELECT * FROM patients WHERE id = ?', [$third]));
$pt = new Http($o['base']);
$pt->submit('/portal/activate', '/portal/activate', ['patient_no' => (string) $db->value('SELECT patient_no FROM patients WHERE id = ?', [$third]), 'code' => $code, 'date_of_birth' => '1980-01-01', 'password' => 'Portal-Ward-2026', 'password_confirmation' => 'Portal-Ward-2026']);
$pt->get('/portal/documents');
T::ok(str_contains($pt->body, 'Sick note'), 'patient sees the shared sick note in the portal');
$pt->get('/portal/documents/' . (int) $sumDoc['id']);
T::ok($pt->status === 404, "a patient cannot open another patient's document");
$doc->submit("/patients/$third/letters/new", '/letters/' . (int) $sick['id'] . '/revoke', ['reason' => 'Wrong dates entered']);
$pt->get('/portal/documents/' . (int) $sick['id']);
T::ok($pt->status === 404 && $db->value('SELECT status FROM clinical_documents WHERE id = ?', [(int) $sick['id']]) === 'revoked', 'revoked document disappears from the portal');

T::section('Insurance / HMO');
$acct = new Http($o['base']);
T::ok($acct->login("ip-acct-$u@ip.test", $pw), 'accountant signs in');
$acct->submit('/insurance', '/insurance/payers', ['name' => "Unity HMO $u", 'type' => 'hmo', 'default_coverage_percent' => '80', 'email' => 'claims@unity.test']);
$payer = $db->one('SELECT * FROM payers WHERE name = ?', ["Unity HMO $u"]);
T::ok((bool) $payer, 'insurer added', $acct->flash());
$acct->submit("/patients/$woman", "/patients/$woman/coverage", ['payer_id' => (string) $payer['id'], 'member_no' => "UH-$u", 'coverage_percent' => '']);
T::ok((int) $db->value('SELECT coverage_percent FROM patient_coverages WHERE patient_id = ? AND status = ?', [$woman, 'active']) === 80, 'cover added with the insurer default (80%)', $acct->flash());
$billing = new MediFlow\Billing\BillingService();
$billing->charge($woman, "test:ins:$u", 'procedure', 'Wound dressing', 1, 1000000);
$invId = (int) $db->value('SELECT invoice_id FROM invoice_items WHERE origin = ?', ["test:ins:$u"]);
$billing->issue((new MediFlow\Billing\BillingRepository())->invoice($invId));
$acct->get("/billing/invoices/$invId");
T::ok(str_contains($acct->body, 'Claim from insurer') && (bool) preg_match('/value="8,?000.00"/', $acct->body), 'invoice suggests claiming 80% (8,000.00)');
$acct->submit("/billing/invoices/$invId", "/billing/invoices/$invId/claim", ['authorization_code' => "AUTH-$u"]);
$claim = $db->one('SELECT * FROM claims WHERE invoice_id = ?', [$invId]);
T::ok($claim && (int) $claim['amount_minor'] === 800000, 'claim created for 8,000', $acct->flash());
$acct->submit("/billing/invoices/$invId", "/billing/invoices/$invId/payments", ['method' => 'cash', 'amount' => '3000']);
T::ok((int) $db->value('SELECT paid_minor FROM invoices WHERE id = ?', [$invId]) === 0, "patient can't pay more than their own share (2,000)", $acct->flash());
$acct->submit("/billing/invoices/$invId", "/billing/invoices/$invId/payments", ['method' => 'cash', 'amount' => '2000']);
T::ok((int) $db->value('SELECT paid_minor FROM invoices WHERE id = ?', [$invId]) === 200000, 'patient pays their 2,000 share');
$acct->submit('/insurance/claims/' . (int) $claim['id'], '/insurance/claims/' . (int) $claim['id'] . '/decide', ['_button' => ['decision', 'approve'], 'approved_amount' => '7000', 'note' => 'Dressing capped at 7,000']);
T::ok((int) $db->value('SELECT amount_minor FROM claims WHERE id = ?', [(int) $claim['id']]) === 700000, 'insurer approves 7,000; the 1,000 difference returns to the patient', $acct->flash());
$acct->submit('/insurance/claims/' . (int) $claim['id'], '/insurance/claims/' . (int) $claim['id'] . '/pay', ['amount' => '7000', 'reference' => "TRF-$u"]);
$inv = $db->one('SELECT * FROM invoices WHERE id = ?', [$invId]);
T::ok($db->value('SELECT status FROM claims WHERE id = ?', [(int) $claim['id']]) === 'paid' && (int) $inv['paid_minor'] === 900000, 'insurer payment recorded on the invoice', $acct->flash());
$acct->submit("/billing/invoices/$invId", "/billing/invoices/$invId/payments", ['method' => 'cash', 'amount' => '1000']);
T::ok($db->value('SELECT status FROM invoices WHERE id = ?', [$invId]) === 'paid', 'patient pays the remaining 1,000 → invoice paid');
$acct->get('/insurance/claims.csv');
T::ok($acct->status === 200 && str_contains($acct->body, $claim['ref']) && str_contains((string) ($acct->headers['content-type'] ?? ''), 'csv'), 'claims export (CSV) for submission to the insurer');
$nurse->get('/insurance');
T::ok($nurse->status === 403, 'nurses cannot see insurance and claims');
$db->run('DELETE FROM rate_limits');
T::finish();
