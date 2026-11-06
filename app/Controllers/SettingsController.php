<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;
use MediFlow\Services\AuditLogger;
use MediFlow\Services\BrandingService;
use MediFlow\Services\SettingsService;

final class SettingsController extends Controller
{
    public function edit(Request $request): void
    {
        $values = [];
        foreach (SettingsService::profileFields() as $field => [$key]) {
            $values[$field] = old($field, (string) setting($key, ''));
        }
        $this->view('settings/edit', [
            'pageTitle' => 'Hospital settings',
            'values'    => $values,
            'hasLogo'   => (bool) BrandingService::logoPath((string) setting('hospital.logo')),
        ]);
    }

    // ---------- email ----------

    public function email(Request $request): void
    {
        $this->view('settings/email', [
            'pageTitle' => 'Email settings',
            'hasPassword' => (bool) setting('mail.smtp_password_enc'),
            'log' => \MediFlow\Core\Database::instance()->all('SELECT * FROM mail_log ORDER BY id DESC LIMIT 25'),
        ]);
    }

    public function saveEmail(Request $request): void
    {
        $d = $this->validate($request->only(['transport', 'from_address', 'from_name', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username']), [
            'transport' => 'required|in:off,mail,smtp,log', 'from_address' => 'email|max:190', 'from_name' => 'max:120',
            'smtp_host' => 'max:190', 'smtp_port' => 'integer', 'smtp_encryption' => 'required|in:tls,ssl,none', 'smtp_username' => 'max:190',
        ], ['from_address' => 'Sender address', 'smtp_host' => 'SMTP host', 'smtp_port' => 'SMTP port']);
        if ($d['transport'] !== 'off' && $d['from_address'] === '' && !filter_var((string) setting('hospital.email'), FILTER_VALIDATE_EMAIL)) {
            $this->failBack(['from_address' => 'Enter the address emails are sent from.'], $d);
        }
        if ($d['transport'] === 'smtp' && ($d['smtp_host'] === '' || (int) $d['smtp_port'] < 1)) {
            $this->failBack(['smtp_host' => 'SMTP needs a host and port.'], $d);
        }
        if (preg_match('/[\r\n]/', $d['from_name'] . $d['from_address'])) {
            $this->failBack(['from_name' => 'Line breaks are not allowed.'], $d);
        }
        $values = [
            'mail.transport' => $d['transport'], 'mail.from_address' => $d['from_address'] ?: null, 'mail.from_name' => $d['from_name'] ?: null,
            'mail.smtp_host' => $d['smtp_host'] ?: null, 'mail.smtp_port' => $d['smtp_port'] ?: '587', 'mail.smtp_encryption' => $d['smtp_encryption'],
            'mail.smtp_username' => $d['smtp_username'] ?: null, 'mail.appointment_emails' => $request->input('appointment_emails') === '1' ? '1' : '0',
        ];
        $pw = $request->raw('smtp_password');
        if ($pw !== '') {
            $values['mail.smtp_password_enc'] = \MediFlow\Services\Crypto::encrypt($pw);
        } elseif ($request->input('clear_password') === '1') {
            $values['mail.smtp_password_enc'] = null;
        }
        $changed = SettingsService::setMany($values, Auth::id());
        AuditLogger::log('settings.updated', null, 'settings', ['keys' => $changed]);
        Session::flash('success', 'Email settings saved. Send a test message to check them.');
        Response::redirect('/settings/email');
    }

    public function testEmail(Request $request): void
    {
        $to = (string) ($request->input('to', '') ?: Auth::user()['email']);
        $ok = \MediFlow\Services\Mailer::send($to, 'test', 'MediFlow test email', "This is a test message from MediFlow at " . hospital_name() . ".\n\nIf you received it, email is working.");
        $last = \MediFlow\Core\Database::instance()->one('SELECT status, error FROM mail_log ORDER BY id DESC LIMIT 1');
        Session::flash($ok ? 'success' : 'error', $ok ? "Test email handed to the mail server for $to. Check the inbox (and spam folder)." : 'Not sent: ' . ($last['error'] ?? 'unknown error'));
        Response::redirect('/settings/email');
    }

    /** Module switches that previously existed only as database settings. */
    public function saveOperations(Request $request): void
    {
        $days = filter_var($request->input('expiry_days', ''), FILTER_VALIDATE_INT);
        if ($days === false || $days < 7 || $days > 365) {
            $this->failBack(['expiry_days' => 'Enter a number of days between 7 and 365.']);
        }
        $changed = SettingsService::setMany([
            'portal.enabled' => $request->input('portal_enabled') === '1' ? '1' : '0',
            'portal.self_signup' => $request->input('portal_signup') === '1' ? '1' : '0',
            'portal.show_prescriptions' => $request->input('portal_prescriptions') === '1' ? '1' : '0',
            'lab.independent_verification' => $request->input('lab_independent') === '1' ? '1' : '0',
            'pharmacy.expiry_warning_days' => (string) $days,
        ], Auth::id());
        if ($changed) {
            AuditLogger::log('settings.updated', null, 'settings', ['keys' => $changed]);
        }
        Session::flash('success', $changed ? 'Operational settings saved.' : 'No changes to save.');
        Response::redirect('/settings#operations');
    }

    public function update(Request $request): void
    {
        $fields = SettingsService::profileFields();
        $rules = $labels = [];
        foreach ($fields as $f => [, $rule, $label]) {
            $rules[$f] = $rule;
            $labels[$f] = $label;
        }
        $input = $this->validate($request->only(array_keys($fields)), $rules, $labels);

        $values = [];
        foreach ($fields as $f => [$key]) {
            $values[$key] = $input[$f] === '' ? null : $input[$f];
        }

        if ($file = $request->file('logo')) {
            try {
                $old = setting('hospital.logo');
                $values['hospital.logo'] = BrandingService::storeLogo($file);
                BrandingService::deleteLogo($old);
            } catch (\RuntimeException $e) {
                $this->failBack(['logo' => $e->getMessage()], $input);
            }
        }

        $changed = SettingsService::setMany($values, Auth::id());
        if ($changed) {
            AuditLogger::log('settings.updated', null, 'settings', ['keys' => $changed]);
        }
        Session::flash('success', $changed ? 'Hospital settings saved.' : 'No changes to save.');
        Response::redirect('/settings');
    }

    /** Payment gateway keys. Super Administrator only: these keys can move money. */
    public function payments(Request $request): void
    {
        $this->requireSuperAdmin();
        $secret = \MediFlow\Billing\PaystackService::secretKey();
        $this->view('settings/payments', [
            'pageTitle'   => 'Payment settings',
            'enabled'     => setting('paystack.enabled') === '1',
            'publicKey'   => (string) setting('paystack.public_key', ''),
            'hasSecret'   => $secret !== null,
            'secretHint'  => $secret ? substr($secret, 0, 8) . '…' . substr($secret, -4) : null,
            'mode'        => \MediFlow\Billing\PaystackService::mode(),
            'webhookUrl'  => \MediFlow\Billing\PaystackService::absoluteUrl('/webhooks/paystack'),
            'callbackUrl' => \MediFlow\Billing\PaystackService::absoluteUrl('/payments/paystack/callback'),
            'currencyOk'  => in_array(currency_code(), \MediFlow\Billing\PaystackService::SUPPORTED, true),
        ]);
    }

    public function savePayments(Request $request): void
    {
        $this->requireSuperAdmin();
        $public = trim((string) $request->input('public_key', ''));
        $secret = trim($request->raw('secret_key'));
        $enable = $request->input('enabled') === '1';
        if ($public !== '' && !preg_match('/^pk_(test|live)_[A-Za-z0-9]{10,}$/', $public)) {
            $this->failBack(['public_key' => 'A Paystack public key starts with pk_test_ or pk_live_.'], ['public_key' => $public]);
        }
        if ($secret !== '' && !preg_match('/^sk_(test|live)_[A-Za-z0-9]{10,}$/', $secret)) {
            $this->failBack(['secret_key' => 'A Paystack secret key starts with sk_test_ or sk_live_.'], ['public_key' => $public]);
        }
        $existing = \MediFlow\Billing\PaystackService::secretKey();
        $effectiveSecret = $secret !== '' ? $secret : $existing;
        if ($public !== '' && $effectiveSecret && (str_starts_with($public, 'pk_live_') !== str_starts_with($effectiveSecret, 'sk_live_'))) {
            $this->failBack(['public_key' => 'The public and secret keys must both be test keys or both be live keys.'], ['public_key' => $public]);
        }
        if ($enable && (!$effectiveSecret || $public === '')) {
            $this->failBack(['secret_key' => 'Enter both keys before enabling online payments.'], ['public_key' => $public]);
        }
        $values = ['paystack.public_key' => $public ?: null, 'paystack.enabled' => $enable ? '1' : '0'];
        if ($secret !== '') {
            $values['paystack.secret_enc'] = \MediFlow\Services\Crypto::encrypt($secret); // never stored or logged in plain text
        }
        if ($request->input('clear_secret') === '1') {
            $values['paystack.secret_enc'] = null;
            $values['paystack.enabled'] = '0';
        }
        $changed = SettingsService::setMany($values, Auth::id());
        AuditLogger::log('settings.payments_updated', null, 'settings', ['keys' => $changed, 'secret_changed' => $secret !== '' || $request->input('clear_secret') === '1']);
        Session::flash('success', 'Payment settings saved.');
        Response::redirect('/settings/payments');
    }

    private function requireSuperAdmin(): void
    {
        if ((Auth::user()['role_slug'] ?? '') !== 'super_admin') {
            Response::abort(403, 'Only a Super Administrator can manage payment gateway keys.');
        }
    }

    public function removeLogo(Request $request): void
    {
        BrandingService::deleteLogo(setting('hospital.logo'));
        SettingsService::setMany(['hospital.logo' => null], Auth::id());
        AuditLogger::log('settings.updated', null, 'settings', ['keys' => ['hospital.logo']]);
        Session::flash('success', 'Logo removed.');
        Response::redirect('/settings');
    }
}
