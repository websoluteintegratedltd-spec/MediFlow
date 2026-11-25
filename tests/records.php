<?php
declare(strict_types=1);

/**
 * Records department: create / edit / file drafts, uploads (content-checked) and downloads, version history,
 * conflicts, restricted records, trash / restore / permanent delete, record types, CSV export, permissions,
 * and the offline-sync endpoint (idempotent client UUIDs, 409 on stale versions, 422 JSON validation).
 * The browser side of offline drafts (IndexedDB + service worker) is checked by hand — see tests/README.md.
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

use MediFlow\Core\Database;

$db = Database::instance();
$pw = 'Records-Room-2026x';
$u = substr(bin2hex(random_bytes(3)), 0, 6);
ensure_user('records_officer', "rec-off-$u@rec.test", $pw);
ensure_user('nurse', "rec-nurse-$u@rec.test", $pw);
ensure_user('receptionist', "rec-recp-$u@rec.test", $pw);
$db->run('DELETE FROM rate_limits');
$tmp = sys_get_temp_dir() . "/mf-rec-$u";
@mkdir($tmp);
$file = static function (string $name, string $bytes) use ($tmp): CURLFile {
    file_put_contents("$tmp/$name", $bytes);
    return new CURLFile("$tmp/$name", 'application/octet-stream', $name);
};
$pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n" . str_repeat('x', 2000);
$type = static fn (string $code) => (int) $db->value('SELECT id FROM record_types WHERE code = ?', [$code]);
$json = static fn (Http $h) => json_decode($h->body, true) ?: [];
$uuid = static fn () => sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff), random_int(0, 0xfff), random_int(0, 0xffffffffffff));

$adm = new Http($o['base']);
T::ok($adm->login($o['admin'], $o['password']), 'administrator signs in');
$adm->submit('/patients/new', '/patients$', ['first_name' => 'Ngozi', 'last_name' => "Rec$u", 'sex' => 'female', 'date_of_birth' => '1990-05-01', 'phone' => '08035550000', 'confirm_new' => '1']);
$pat = $db->one('SELECT id, patient_no FROM patients WHERE last_name = ?', ["Rec$u"]);
T::ok((bool) $pat, 'test patient registered', $adm->flash());

T::section('Create, upload, download');
$off = new Http($o['base']);
T::ok($off->login("rec-off-$u@rec.test", $pw), 'records officer signs in');
$off->get('/records/new');
T::ok($off->status === 200 && str_contains($off->body, 'records-offline.js') && str_contains($off->body, 'data-offline-form'), 'record form loads with the offline-drafts script');
$off->post('/records', ['_token' => $off->token(), 'intent' => 'final', 'record_type_id' => (string) $type('CONSENT'), 'patient_no' => $pat['patient_no'],
    'title' => "Consent for appendicectomy $u", 'record_date' => date('Y-m-d'), 'reference_no' => 'CF-1', 'details' => 'Signed by patient and witness.',
    'confidentiality' => 'normal', 'files[0]' => $file('consent.pdf', $pdf)]);
$r1 = $db->one('SELECT * FROM records WHERE title = ?', ["Consent for appendicectomy $u"]);
T::ok($r1 && $r1['status'] === 'active' && (int) $r1['patient_id'] === (int) $pat['id'] && str_contains((string) $off->location, '/records/' . $r1['id']), 'record filed against the patient', $off->flash());
$f1 = $r1 ? $db->one('SELECT * FROM record_files WHERE record_id = ?', [(int) $r1['id']]) : null;
T::ok($f1 && $f1['mime'] === 'application/pdf' && $f1['sha256'] === hash('sha256', $pdf), 'PDF stored with its checksum');
T::ok($f1 && !str_contains($f1['stored_path'], 'consent') && is_file($o['root'] . '/storage/uploads/' . $f1['stored_path']), 'stored under a random name outside the web root');
$off->get('/records/' . $r1['id'] . '/files/' . $f1['id']);
T::ok($off->status === 200 && $off->body === $pdf && str_contains($off->headers['content-disposition'] ?? '', 'attachment') && ($off->headers['x-content-type-options'] ?? '') === 'nosniff', 'download returns the exact file as an attachment');
T::ok((bool) $db->value("SELECT 1 FROM audit_logs WHERE action = 'records.file_downloaded' AND entity_id = ?", [(int) $r1['id']]), 'download is audited');

$before = (int) $db->value('SELECT COUNT(*) FROM records');
// a refused form post comes back to the form it was sent from, with the errors shown there
$bad = static function (string $path, array $fields, string $from = '/records/new') use ($off): void {
    $off->get($from);
    $off->request('POST', $path, ['_token' => $off->token()] + $fields, true, $from);
};
$bad('/records', ['intent' => 'final', 'record_type_id' => (string) $type('CORR'), 'title' => "Disguised $u",
    'files[0]' => $file('letter.pdf', '<html><script>alert(1)</script></html>')]);
T::ok((int) $db->value('SELECT COUNT(*) FROM records') === $before && str_contains($off->body, 'not an accepted file type'), 'HTML renamed to .pdf is refused (content is checked, not the name)', $off->flash());
$bad('/records', ['intent' => 'final', 'record_type_id' => (string) $type('CORR'), 'title' => "Macro $u",
    'files[0]' => $file('sheet.xlsx', "PK\x03\x04[Content_Types].xml xl/vbaProject.bin")]);
T::ok((int) $db->value('SELECT COUNT(*) FROM records') === $before, 'a macro-enabled workbook is refused');
$bad('/records', ['intent' => 'final', 'record_type_id' => (string) $type('BIRTH'), 'title' => "No patient $u"]);
T::ok((int) $db->value('SELECT COUNT(*) FROM records') === $before && str_contains($off->body, 'belongs to a patient'), 'patient-only types require a patient number');
$bad('/records', ['intent' => 'final', 'record_type_id' => (string) $type('CORR'), 'title' => "Future $u", 'record_date' => date('Y-m-d', strtotime('+3 days'))]);
T::ok((int) $db->value('SELECT COUNT(*) FROM records') === $before, 'a record date in the future is refused');

T::section('Drafts, edits, history, conflicts');
$off->post('/records', ['_token' => $off->token(), 'intent' => 'draft', 'record_type_id' => (string) $type('ADMIN'), 'title' => "Board minutes $u", 'details' => 'First half']);
$d1 = $db->one('SELECT * FROM records WHERE title = ?', ["Board minutes $u"]);
T::ok($d1 && $d1['status'] === 'draft', 'draft saved on the server');
$nurse = new Http($o['base']);
T::ok($nurse->login("rec-nurse-$u@rec.test", $pw), 'nurse signs in');
$nurse->get('/records/' . $d1['id']);
T::ok($nurse->status === 403, "another user cannot open someone else's draft", (string) $nurse->status);
$nurse->get('/records');
T::ok(!str_contains($nurse->body, "Board minutes $u") && str_contains($nurse->body, "Consent for appendicectomy $u"), 'drafts are not listed for others; filed records are');
$off->submit('/records/' . $d1['id'] . '/edit', '/records/' . $d1['id'], ['details' => 'First half. Second half.', '_button' => ['intent', 'final']]);
$d1b = $db->one('SELECT * FROM records WHERE id = ?', [(int) $d1['id']]);
T::ok($d1b['status'] === 'active' && (int) $d1b['version'] === 2 && $d1b['details'] === 'First half. Second half.', 'draft completed and filed (version 2)', $off->flash());
$snap = $db->one('SELECT * FROM record_versions WHERE record_id = ? AND version = 1', [(int) $d1['id']]);
T::ok($snap && (json_decode($snap['snapshot'], true)['details'] ?? '') === 'First half', 'the previous version is kept in the history');
$off->post('/records/' . $d1['id'], ['_token' => $off->token(), 'intent' => 'draft', 'base_version' => '2', 'record_type_id' => (string) $type('ADMIN'), 'title' => "Board minutes $u", 'details' => 'x']);
T::ok($db->value('SELECT status FROM records WHERE id = ?', [(int) $d1['id']]) === 'active', 'a filed record never goes back to draft');
$bad('/records/' . $d1['id'], ['intent' => 'final', 'base_version' => '1', 'record_type_id' => (string) $type('ADMIN'), 'title' => "Overwritten $u"], '/records/' . $d1['id'] . '/edit');
T::ok($db->value('SELECT title FROM records WHERE id = ?', [(int) $d1['id']]) === "Board minutes $u" && str_contains($off->body, 'Someone else changed this record'), 'an edit based on an old version is refused (no lost updates)');

T::section('Offline sync endpoint');
$off->get('/records/sync/token');
$tok = $json($off)['token'] ?? '';
T::ok($tok !== '' && ($json($off)['user'] ?? 0) > 0, 'sync token endpoint returns a CSRF token and the user id');
$cu = $uuid();
$payload = ['_token' => $tok, 'client_uuid' => $cu, 'intent' => 'final', 'record_type_id' => (string) $type('MEDLEG'), 'title' => "Police request $u",
    'reference_no' => 'POL/22/19', 'details' => 'Written offline', 'confidentiality' => 'restricted', 'files[0]' => $file('scan.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='))];
$off->post('/records/sync', $payload);
$s1 = $json($off);
T::ok($off->status === 200 && !empty($s1['ok']) && $s1['status'] === 'active' && empty($s1['duplicate']), 'offline record uploaded', $off->body);
$off->post('/records/sync', $payload);
$s2 = $json($off);
T::ok($off->status === 200 && !empty($s2['duplicate']) && $s2['id'] === $s1['id'] && (int) $db->value('SELECT COUNT(*) FROM records WHERE title = ?', ["Police request $u"]) === 1
    && (int) $db->value('SELECT COUNT(*) FROM record_files WHERE record_id = ?', [$s1['id']]) === 1, 'a repeated upload (connection dropped) creates nothing new');
$off->post('/records/sync', ['_token' => $tok, 'client_uuid' => $uuid(), 'intent' => 'final', 'record_type_id' => (string) $type('CORR'), 'title' => '']);
T::ok($off->status === 422 && isset($json($off)['errors']['title']), 'validation errors come back as JSON (422)');
$cu2 = $uuid();
$edit = ['_token' => $tok, 'client_uuid' => $cu2, 'record_id' => (string) $s1['id'], 'base_version' => '1', 'intent' => 'final', 'record_type_id' => (string) $type('MEDLEG'),
    'title' => "Police request $u", 'details' => 'Edited offline', 'confidentiality' => 'restricted'];
$off->post('/records/sync', $edit);
T::ok($off->status === 200 && (int) $db->value('SELECT version FROM records WHERE id = ?', [$s1['id']]) === 2, 'offline edit applied');
$off->post('/records/sync', $edit);
T::ok($off->status === 200 && !empty($json($off)['duplicate']) && (int) $db->value('SELECT version FROM records WHERE id = ?', [$s1['id']]) === 2, 'the same offline edit sent twice is applied once');
$off->post('/records/sync', ['client_uuid' => $uuid(), 'base_version' => '1', 'details' => 'Stale'] + $edit);
T::ok($off->status === 409 && !empty($json($off)['conflict']) && (int) $json($off)['version'] === 2, 'a stale offline edit is refused with 409 and the current version');
$off->post('/records/sync', ['_token' => 'wrong'] + $payload);
T::ok($off->status !== 200 || empty($json($off)['ok']), 'sync refuses a bad CSRF token');

T::section('Restricted records and permissions');
$nurse->get('/records/' . $s1['id']);
T::ok($nurse->status === 403, 'a restricted record is closed to staff outside the records department');
$nurse->get('/records/' . $r1['id'] . '/files/' . $f1['id']);
T::ok($nurse->status === 200 && $nurse->body === $pdf, 'staff with records.view can download normal records');
$nurse->get('/records/new');
T::ok($nurse->status === 403, 'staff without records.manage cannot create records');
$nurse->get('/records/sync/token');
T::ok($nurse->status === 403, 'nor use the sync endpoint');
$nurse->get('/records/new');
$nurse->get('/records');
T::ok(!str_contains($nurse->body, 'records-offline.js'), 'the offline script is only sent to people who can create records');
$recp = new Http($o['base']);
T::ok($recp->login("rec-recp-$u@rec.test", $pw), 'receptionist signs in');
$recp->get('/records');
T::ok($recp->status === 403, 'roles without records.view cannot open the records department');

T::section('Trash, restore, permanent delete');
$off->post('/records/' . $r1['id'] . '/delete', ['_token' => $off->token(), 'reason' => 'no']);
T::ok($db->value('SELECT status FROM records WHERE id = ?', [(int) $r1['id']]) === 'active', 'deleting needs a real reason');
$off->post('/records/' . $r1['id'] . '/delete', ['_token' => $off->token(), 'reason' => 'Filed against the wrong episode']);
T::ok($db->value('SELECT status FROM records WHERE id = ?', [(int) $r1['id']]) === 'deleted', 'record moved to the trash');
$nurse->get('/records');
T::ok(!str_contains($nurse->body, "Consent for appendicectomy $u"), 'trashed records leave the main list');
$off->post('/records/' . $r1['id'] . '/restore', ['_token' => $off->token()]);
T::ok($db->value('SELECT status FROM records WHERE id = ?', [(int) $r1['id']]) === 'active', 'restored from the trash');
$off->post('/records/' . $r1['id'] . '/delete', ['_token' => $off->token(), 'reason' => 'Duplicate of a paper scan']);
$off->post('/records/' . $r1['id'] . '/purge', ['_token' => $off->token(), 'confirm_ref' => $r1['ref']]);
T::ok($off->status === 403 && (bool) $db->value('SELECT 1 FROM records WHERE id = ?', [(int) $r1['id']]), 'records officers cannot delete permanently (records.purge)');
$adm->post('/records/' . $r1['id'] . '/purge', ['_token' => $adm->token(), 'confirm_ref' => 'REC-WRONG']);
T::ok((bool) $db->value('SELECT 1 FROM records WHERE id = ?', [(int) $r1['id']]), 'permanent delete needs the reference typed exactly');
$path = $o['root'] . '/storage/uploads/' . $f1['stored_path'];
$adm->post('/records/' . $r1['id'] . '/purge', ['_token' => $adm->token(), 'confirm_ref' => $r1['ref']]);
clearstatcache(); // the file was checked earlier in this process; PHP caches the result
T::ok(!$db->value('SELECT 1 FROM records WHERE id = ?', [(int) $r1['id']]) && !$db->value('SELECT 1 FROM record_files WHERE record_id = ?', [(int) $r1['id']]) && !is_file($path), 'purged: rows and stored file removed');
T::ok((bool) $db->value("SELECT 1 FROM audit_logs WHERE action = 'records.purged' AND entity_id = ?", [(int) $r1['id']]), 'the audit log keeps a note of the permanent delete');

T::section('Record types, export, patient page');
$off->submit('/records/types', '/records/types$', ['name' => "Theatre register $u", 'code' => 'THR', 'retention_years' => '25', 'requires_patient' => '1']);
T::ok((bool) $db->value('SELECT 1 FROM record_types WHERE name = ? AND requires_patient = 1 AND retention_years = 25', ["Theatre register $u"]), 'new record type added', $off->flash());
$off->get('/records/export?q=' . rawurlencode("Board minutes $u"));
T::ok(str_contains($off->headers['content-type'] ?? '', 'text/csv') && str_contains($off->body, "Board minutes $u"), 'search results export to CSV');
$off->post('/records', ['_token' => $off->token(), 'intent' => 'final', 'record_type_id' => (string) $type('CORR'), 'patient_no' => $pat['patient_no'], 'title' => "=HYPERLINK(\"x\") $u"]);
$off->get('/records/export?q=' . rawurlencode('HYPERLINK'));
T::ok(str_contains($off->body, "'=HYPERLINK"), 'spreadsheet formulas are neutralised in the export');
$adm->get('/patients/' . $pat['id']);
T::ok(str_contains($adm->body, 'Records department') && str_contains($adm->body, "HYPERLINK(&quot;x&quot;) $u"), "the patient's page lists their records");

T::section('Offline support files');
$sw = new Http($o['base']);
$sw->get('/sw.js');
T::ok($sw->status === 200 && str_contains($sw->headers['content-type'] ?? '', 'javascript') && str_contains($sw->body, "req.method !== 'GET'"), 'service worker is served and never touches POST requests');
$sw->get('/assets/js/records-offline.js');
T::ok($sw->status === 200 && str_contains($sw->body, 'AES-GCM'), 'offline drafts script is served');

array_map('unlink', glob("$tmp/*") ?: []);
@rmdir($tmp);
T::finish();
