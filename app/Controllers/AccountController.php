<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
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
}
