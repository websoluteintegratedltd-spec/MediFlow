<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Auth\Mfa;
use MediFlow\Auth\Totp;
use MediFlow\Auth\PasswordPolicy;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Security;
use MediFlow\Core\Session;
use MediFlow\Repositories\UserRepository;
use MediFlow\Services\AuditLogger;

final class AccountController extends Controller
{
    public function show(Request $request): void
    {
        $this->view('account/show', ['pageTitle' => 'My account', 'user' => Auth::user()]);
    }

    public function update(Request $request): void
    {
        $data = $this->validate($request->only(['first_name', 'last_name', 'phone']), [
            'first_name' => 'required|max:80',
            'last_name'  => 'required|max:80',
            'phone'      => 'phone|max:30',
        ]);
        (new UserRepository())->updateProfile((int) Auth::id(), $data);
        AuditLogger::log('account.profile_updated', Auth::id(), 'user', ['fields' => ['first_name', 'last_name', 'phone']]);
        Session::flash('success', 'Your profile has been updated.');
        Response::redirect('/account');
    }

    public function showPassword(Request $request): void
    {
        $this->view('account/password', ['pageTitle' => 'Change password', 'forced' => (bool) Auth::user()['must_change_password']]);
    }

    public function updatePassword(Request $request): void
    {
        $user    = Auth::user();
        $current = $request->raw('current_password');
        $new     = $request->raw('password');

        if (!password_verify($current, $user['password_hash'])) {
            AuditLogger::log('account.password_change_failed', (int) $user['id'], 'user', ['reason' => 'bad_current']);
            $this->failBack(['current_password' => 'Your current password is incorrect.']);
        }
        if ($new !== $request->raw('password_confirmation')) {
            $this->failBack(['password' => 'The new passwords do not match.']);
        }
        if (password_verify($new, $user['password_hash'])) {
            $this->failBack(['password' => 'Choose a password different from your current one.']);
        }
        if ($err = PasswordPolicy::check($new, [$user['first_name'], $user['last_name'], strstr($user['email'], '@', true), hospital_name()])) {
            $this->failBack(['password' => $err]);
        }

        // Changing the password signs out every other device.
        $repo = new UserRepository();
        $repo->updatePassword((int) $user['id'], Security::hashPassword($new), true);
        $fresh = $repo->find((int) $user['id']);
        Auth::login($fresh);
        AuditLogger::log('account.password_changed', (int) $user['id'], 'user');
        Session::flash('success', 'Password updated. Other devices have been signed out.');
        Response::redirect('/dashboard');
    }

    public function logoutEverywhere(Request $request): void
    {
        Auth::logoutEverywhere();
        Session::flash('success', 'All other sessions have been signed out.');
        Response::redirect('/account');
    }

    // ---------- two-factor sign-in ----------

    public function mfa(Request $request): void
    {
        $user = Auth::user();
        $secret = Session::get('_mfa_setup');
        $this->view('account/mfa', [
            'pageTitle' => 'Two-factor sign-in', 'user' => $user, 'enabled' => Mfa::enabled($user), 'required' => Mfa::requiredFor($user),
            'secret' => $secret, 'uri' => $secret ? Totp::uri($secret, $user['email'], hospital_name()) : null,
            'remaining' => Mfa::remainingRecovery($user), 'codes' => Session::get('_mfa_codes'),
        ]);
        Session::forget('_mfa_codes'); // recovery codes are shown exactly once
    }

    public function mfaStart(Request $request): void
    {
        if (Mfa::enabled(Auth::user())) {
            Response::redirect('/account/mfa');
        }
        Session::put('_mfa_setup', Totp::newSecret()); // kept server-side in the session until confirmed
        Response::redirect('/account/mfa#setup');
    }

    public function mfaConfirm(Request $request): void
    {
        $secret = Session::get('_mfa_setup');
        if (!$secret || Mfa::enabled(Auth::user())) {
            Response::redirect('/account/mfa');
        }
        $codes = Mfa::enable((int) Auth::id(), (string) $secret, (string) $request->input('code', ''));
        if ($codes === null) {
            $this->failBack(['code' => 'That code is not correct. Check that the time on your phone is set automatically and enter the newest code.']);
        }
        Session::forget('_mfa_setup');
        Session::put('_mfa_codes', $codes);
        Session::flash('success', 'Two-factor sign-in is on. Save your recovery codes now.');
        Response::redirect('/account/mfa');
    }

    public function mfaRecovery(Request $request): void
    {
        $user = Auth::user();
        if (!Mfa::enabled($user) || Mfa::verify($user, (string) $request->input('code', '')) !== 'totp') {
            $this->failBack(['code' => 'Enter a current code from your authenticator app.']);
        }
        Session::put('_mfa_codes', Mfa::regenerateRecovery((int) $user['id']));
        Session::flash('success', 'New recovery codes created. The old ones no longer work.');
        Response::redirect('/account/mfa');
    }

    public function mfaDisable(Request $request): void
    {
        $user = Auth::user();
        if (Mfa::requiredFor($user)) {
            Session::flash('error', 'Two-factor sign-in is required for your role and cannot be turned off.');
            Response::redirect('/account/mfa');
        }
        if (!password_verify($request->raw('password'), $user['password_hash'])) {
            $this->failBack(['password' => 'Your password is incorrect.']);
        }
        if (Mfa::verify($user, (string) $request->input('off_code', '')) === null) {
            $this->failBack(['off_code' => 'Enter a current authenticator code or a recovery code.']);
        }
        Mfa::disable((int) $user['id']);
        Session::flash('success', 'Two-factor sign-in has been turned off.');
        Response::redirect('/account/mfa');
    }
}
