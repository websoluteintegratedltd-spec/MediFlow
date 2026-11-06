<?php
declare(strict_types=1);

/**
 * Sign-in hub, patient self sign-up (with and without email confirmation), email sign-in, patient and staff password
 * reset by email link, identity confirmation and linking a duplicate online registration to an existing record,
 * the emergency CLI reset, and SMTP delivery through a local test SMTP server.
 * Uses the "log" mail transport so the emailed links can be read from storage/logs/mail-*.log.
 */

require __DIR__ . '/lib.php';
$o = opts();
boot($o['root']);

use MediFlow\Core\Database;
use MediFlow\Services\SettingsService;

$db = Database::instance();
$mailLog = static fn () => (string) @file_get_contents($o['root'] . '/storage/logs/mail-' . gmdate('Y-m') . '.log');
$lastLink = static function (string $pattern) use ($mailLog): ?string {
    preg_match_all('#https?://\S+' . $pattern . '/([a-f0-9]{64})#', $mailLog(), $m);
    return $m[1] ? end($m[1]) : null;
};
$pw = 'Sunny-Garden-2026';
$uniq = substr(bin2hex(random_bytes(3)), 0, 6);

T::section('Sign-in hub');
$v = new Http($o['base']);
$v->get('/');
T::ok($v->status === 200 && str_contains($v->body, 'Patient sign in') && str_contains($v->body, 'Create an account') && str_contains($v->body, 'Staff sign in'), 'hub offers patient sign in, patient sign up and staff sign in');
$v->get('/login');
T::ok(str_contains($v->body, 'Forgotten your password?') && str_contains($v->body, 'Patient sign in'), 'staff page links to password reset and patient sign in');

T::section('Self sign-up with email OFF (no confirmation possible)');
SettingsService::setMany(['mail.transport' => 'off', 'portal.self_signup' => '1']);
$p1 = new Http($o['base']);
$email1 = "amara.$uniq@example.test";
$p1->submit('/portal/signup', '/portal/signup', ['first_name' => 'Amara', 'last_name' => 'Okeke', 'sex' => 'female', 'date_of_birth' => '1992-03-04',
    'phone' => '08031112222', 'email' => $email1, 'password' => $pw, 'password_confirmation' => $pw, 'agree' => '1']);
$self = $db->one('SELECT p.*, a.status AS acct_status FROM patient_accounts a JOIN patients p ON p.id = a.patient_id WHERE a.email = ?', [$email1]);
T::ok($self && (int) $self['self_registered'] === 1 && $self['acct_status'] === 'active', 'account created and active, record marked self-registered', $p1->flash());
T::ok(str_contains($p1->body, 'Welcome') || str_contains($p1->body, 'Amara'), 'patient lands in the portal');
$p1->get('/portal/profile');
T::ok(str_contains($p1->body, 'Identity check'), 'portal explains the identity check at first visit');
$dup = new Http($o['base']);
$dup->submit('/portal/signup', '/portal/signup', ['first_name' => 'X', 'last_name' => 'Y', 'sex' => 'male', 'date_of_birth' => '1990-01-01', 'phone' => '08030000000',
    'email' => $email1, 'password' => $pw, 'password_confirmation' => $pw, 'agree' => '1']);
T::ok((int) $db->value('SELECT COUNT(*) FROM patient_accounts WHERE email = ?', [$email1]) === 1, 'a second account with the same email is refused', $dup->flash());
$bot = new Http($o['base']);
$before = (int) $db->value('SELECT COUNT(*) FROM patients');
$bot->submit('/portal/signup', '/portal/signup', ['first_name' => 'Bot', 'last_name' => 'Bot', 'sex' => 'male', 'date_of_birth' => '1990-01-01', 'phone' => '08030000001',
    'email' => "bot.$uniq@example.test", 'password' => $pw, 'password_confirmation' => $pw, 'agree' => '1', 'website' => 'http://spam.example']);
T::ok((int) $db->value('SELECT COUNT(*) FROM patients') === $before, 'honeypot-filled sign-up is discarded');
$weak = new Http($o['base']);
$weak->submit('/portal/signup', '/portal/signup', ['first_name' => 'Weak', 'last_name' => 'Pw', 'sex' => 'male', 'date_of_birth' => '1990-01-01', 'phone' => '08030000002',
    'email' => "weak.$uniq@example.test", 'password' => 'password', 'password_confirmation' => 'password', 'agree' => '1']);
T::ok(!$db->value('SELECT 1 FROM patient_accounts WHERE email = ?', ["weak.$uniq@example.test"]), 'weak password refused', $weak->flash());

T::section('Sign in by email and by patient number');
$s = new Http($o['base']);
$s->post('/portal/login', ['identifier' => strtoupper($email1), 'password' => $pw], true);
T::ok(str_contains($s->body, 'portal-nav'), 'sign in with email (case-insensitive)');
$s2 = new Http($o['base']);
$s2->get('/portal/login');
$s2->post('/portal/login', ['identifier' => $self['patient_no'], 'password' => $pw], true);
T::ok(str_contains($s2->body, 'portal-nav'), 'sign in with patient number');
$s3 = new Http($o['base']);
$s3->get('/portal/login');
$s3->post('/portal/login', ['identifier' => $email1, 'password' => 'Wrong-Pass-123'], true);
T::ok(!str_contains($s3->body, 'portal-nav'), 'wrong password refused');

T::section('Self sign-up with email ON (confirmation required)');
SettingsService::setMany(['mail.transport' => 'log', 'mail.from_address' => 'no-reply@test-hospital.test']);
$p2 = new Http($o['base']);
$email2 = "tunde.$uniq@example.test";
$p2->submit('/portal/signup', '/portal/signup', ['first_name' => 'Tunde', 'last_name' => 'Bakare', 'sex' => 'male', 'date_of_birth' => '1985-07-21',
    'phone' => '08032223333', 'email' => $email2, 'password' => $pw, 'password_confirmation' => $pw, 'agree' => '1']);
T::ok($db->value('SELECT status FROM patient_accounts WHERE email = ?', [$email2]) === 'unverified', 'account waits for email confirmation', $p2->flash());
$p2b = new Http($o['base']);
$p2b->get('/portal/login');
$p2b->post('/portal/login', ['identifier' => $email2, 'password' => $pw], true);
T::ok(str_contains($p2b->body, 'confirm your email'), 'cannot sign in before confirming');
$tok = $lastLink('/portal/verify');
T::ok((bool) $tok, 'confirmation email contains a link');
$p2b->get('/portal/verify/' . $tok, true);
T::ok($db->value('SELECT status FROM patient_accounts WHERE email = ?', [$email2]) === 'active', 'link confirms the account', $p2b->flash());
$p2b->get('/portal/verify/' . $tok, true);
T::ok(str_contains($p2b->flash(), 'expired or was already used'), 'confirmation link works only once');
$p2b->get('/portal/login');
$p2b->post('/portal/login', ['identifier' => $email2, 'password' => $pw], true);
T::ok(str_contains($p2b->body, 'portal-nav'), 'signs in after confirming');

T::section('Patient forgotten password');
$f = new Http($o['base']);
$f->submit('/portal/forgot', '/portal/forgot', ['email' => $email2]);
T::ok(str_contains($f->flash(), 'If that email belongs'), 'same message whether or not the address exists');
$rt = $lastLink('/portal/reset');
T::ok((bool) $rt, 'reset email contains a link');
$new = 'Bright-River-2027';
$f->submit('/portal/reset/' . $rt, '/portal/reset/', ['password' => $new, 'password_confirmation' => $new]);
T::ok(str_contains($f->flash(), 'Password changed'), 'password reset with the link', $f->flash());
$f->get('/portal/reset/' . $rt);
T::ok(str_contains($f->body, 'expired or was already used'), 'reset link is single-use');
$f->get('/portal/login');
$f->post('/portal/login', ['identifier' => $email2, 'password' => $new], true);
T::ok(str_contains($f->body, 'portal-nav'), 'signs in with the new password');
$n = substr_count($mailLog(), 'To: nobody.' . $uniq);
$f2 = new Http($o['base']);
$f2->submit('/portal/forgot', '/portal/forgot', ['email' => "nobody.$uniq@example.test"]);
T::ok(substr_count($mailLog(), 'To: nobody.' . $uniq) === $n, 'no email sent for unknown addresses');

T::section('Staff forgotten password');
$staff = new Http($o['base']);
$staff->submit('/password/forgot', '/password/forgot', ['email' => $o['admin']]);
$st = $lastLink('/password/reset');
T::ok((bool) $st, 'staff reset email contains a link');
$tmpPw = 'Temporary-Staff-2026x';
$staff->submit('/password/reset/' . $st, '/password/reset/', ['password' => $tmpPw, 'password_confirmation' => $tmpPw]);
T::ok($staff->login($o['admin'], $tmpPw), 'administrator signs in with the reset password');
// put the original password back for later suites
(new MediFlow\Repositories\UserRepository())->updatePassword((int) $db->value('SELECT id FROM users WHERE email = ?', [$o['admin']]), MediFlow\Core\Security::hashPassword($o['password']), false);

T::section('Front desk: identity confirmation and linking');
$adm = new Http($o['base']);
T::ok($adm->login($o['admin'], $o['password']), 'administrator signs in');
$adm->get('/patients/' . (int) $self['id']);
T::ok(str_contains($adm->body, 'identity not yet confirmed'), 'patient page flags the unconfirmed online registration');
$adm->submit('/patients/' . (int) $self['id'], '/identity/confirm', ['evidence' => '']);
T::ok(!$db->value('SELECT identity_verified_at FROM patients WHERE id = ?', [(int) $self['id']]), 'confirmation requires recording the ID checked');
$adm->submit('/patients/' . (int) $self['id'], '/identity/confirm', ['evidence' => 'National ID card']);
T::ok((bool) $db->value('SELECT identity_verified_at FROM patients WHERE id = ?', [(int) $self['id']]), 'identity confirmed', $adm->flash());
// An existing patient who then signs up online:
$last = 'Chukwu' . ucfirst(preg_replace('/\d/', '', $uniq) ?: 'x');
$adm->submit('/patients/new', '/patients$', ['first_name' => 'Ifeoma', 'last_name' => $last, 'sex' => 'female', 'date_of_birth' => '1979-11-30', 'phone' => '08035554444', 'confirm_new' => '1']);
$existing = $db->one("SELECT * FROM patients WHERE first_name = 'Ifeoma' AND last_name = ? AND status = 'active' ORDER BY id DESC LIMIT 1", [$last]);
T::ok((bool) $existing, 'existing patient registered by the front desk', $adm->flash());
$email3 = "ifeoma.$uniq@example.test";
$p3 = new Http($o['base']);
$p3->submit('/portal/signup', '/portal/signup', ['first_name' => 'Ifeoma', 'last_name' => $last, 'sex' => 'female', 'date_of_birth' => '1979-11-30',
    'phone' => '08035554444', 'email' => $email3, 'password' => $pw, 'password_confirmation' => $pw, 'agree' => '1']);
$dupe = $db->one('SELECT p.* FROM patient_accounts a JOIN patients p ON p.id = a.patient_id WHERE a.email = ?', [$email3]);
T::ok($dupe && (int) $dupe['id'] !== (int) $existing['id'], 'online sign-up with matching details still gets a NEW record (never auto-attached)');
$db->run('UPDATE patient_accounts SET status = ? WHERE patient_id = ?', ['active', (int) $dupe['id']]);
$adm->submit('/patients/' . (int) $dupe['id'], '/identity/link', ['existing_no' => $existing['patient_no'], 'evidence' => "Driver's licence"]);
T::ok((int) $db->value('SELECT patient_id FROM patient_accounts WHERE email = ?', [$email3]) === (int) $existing['id'], 'account linked to the existing record', $adm->flash());
T::ok($db->value('SELECT status FROM patients WHERE id = ?', [(int) $dupe['id']]) === 'archived', 'duplicate online record archived');

T::section('Emergency CLI reset (no outside help needed)');
$proc = proc_open([PHP_BINARY, $o['root'] . '/bin/reset-password.php', $o['admin']], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $o['root']);
$out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
proc_close($proc);
T::ok((bool) preg_match('/Temporary password for \S+ \([^)]+\): (\S+)/', $out, $m), 'bin/reset-password.php issues a temporary password');
$cli = new Http($o['base']);
$cli->get('/login');
$cli->post('/login', ['email' => $o['admin'], 'password' => $m[1] ?? '']);
T::ok(str_contains((string) $cli->location, '/account/password') || str_contains((string) $cli->location, '/dashboard'), 'temporary password signs in (password change forced)');
(new MediFlow\Repositories\UserRepository())->updatePassword((int) $db->value('SELECT id FROM users WHERE email = ?', [$o['admin']]), MediFlow\Core\Security::hashPassword($o['password']), false);

T::section('SMTP delivery (local test server)');
$adm = new Http($o['base']); // the CLI reset signed every session out
T::ok($adm->login($o['admin'], $o['password']), 'administrator signs in again');
$port = 2525 + random_int(0, 200);
$sink = sys_get_temp_dir() . '/mf-smtp-' . $uniq . '.eml';
$srv = proc_open([PHP_BINARY, __DIR__ . '/fake_smtp.php', (string) $port, $sink], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sp);
usleep(500000);
SettingsService::setMany(['mail.transport' => 'smtp', 'mail.smtp_host' => '127.0.0.1', 'mail.smtp_port' => (string) $port, 'mail.smtp_encryption' => 'none',
    'mail.smtp_username' => 'tester', 'mail.smtp_password_enc' => MediFlow\Services\Crypto::encrypt('secret')]);
$adm->submit('/settings/email', '/settings/email/test', ['to' => 'smtp-check@example.test']);
usleep(300000);
$msg = (string) @file_get_contents($sink);
T::ok(str_contains($adm->flash(), 'handed to the mail server') && str_contains($msg, 'MediFlow test email') && str_contains($msg, 'AUTH dGVzdGVy') === false, 'test email delivered over SMTP with AUTH LOGIN', $adm->flash());
T::ok(str_contains($msg, 'RCPT TO:<smtp-check@example.test>') && str_contains($msg, "\r\n.\r\n"), 'SMTP envelope and message termination correct');
proc_terminate($srv);
@unlink($sink);
SettingsService::setMany(['mail.transport' => 'off', 'mail.smtp_host' => null, 'mail.smtp_password_enc' => null]);
$db->run('DELETE FROM rate_limits');
T::finish();
