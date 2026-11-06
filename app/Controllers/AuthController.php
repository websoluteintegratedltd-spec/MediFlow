<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Auth\Mfa;
use MediFlow\Auth\RateLimiter;
use MediFlow\Core\Config;
use MediFlow\Repositories\UserRepository;
use MediFlow\Services\AuditLogger;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;

final class AuthController extends Controller
{
    /** Entry hub: patients sign in or create an account; staff (including administrators) sign in. */
    public function home(Request $request): void
    {
        if (Auth::check()) {
            Response::redirect('/dashboard');
        }
        if (\MediFlow\Portal\PortalAuth::enabled() && \MediFlow\Portal\PortalAuth::patient()) {
            Response::redirect('/portal/home');
        }
        $this->view('auth/welcome', [
            'pageTitle' => 'Welcome',
            'portal' => \MediFlow\Portal\PortalAuth::enabled(),
            'signup' => \MediFlow\Portal\PatientAccounts::signupEnabled(),
        ], 'layouts/auth');
    }

    // ---------- forgotten password (staff) ----------

    public function showForgot(Request $request): void
    {
        $this->view('auth/forgot', ['pageTitle' => 'Forgotten password', 'available' => \MediFlow\Auth\PasswordReset::available()], 'layouts/auth');
    }

    public function forgot(Request $request): void
    {
        (new \MediFlow\Auth\PasswordReset())->request((string) $request->input('email', ''));
        Session::flash('success', 'If that email belongs to an active staff account, a reset link is on its way. It works for 60 minutes.');
        Response::redirect('/login');
    }

    public function showReset(Request $request, string $token): void
    {
        $user = (new \MediFlow\Auth\PasswordReset())->userForToken($token);
        $this->view('auth/reset', ['pageTitle' => 'Choose a new password', 'valid' => (bool) $user, 'token' => $token], 'layouts/auth');
    }

    public function reset(Request $request, string $token): void
    {
        try {
            (new \MediFlow\Auth\PasswordReset())->reset($token, $request->raw('password'), $request->raw('password_confirmation'));
        } catch (\RuntimeException $e) {
            $this->failBack(['password' => $e->getMessage()], [], $e->getMessage());
        }
        Session::flash('success', 'Password changed. Sign in with your new password.');
        Response::redirect('/login');
    }

    public function showLogin(Request $request): void
    {
        $this->view('auth/login', ['pageTitle' => 'Sign in'], 'layouts/auth');
    }

    public function login(Request $request): void
    {
        $email = (string) $request->input('email', '');
        $password = $request->raw('password');

        if ($email === '' || $password === '') {
            $this->failBack(['email' => 'Enter your email and password.'], ['email' => $email], 'Enter your email and password.');
        }

        $result = Auth::attempt($email, $password);
        if (!$result['ok']) {
            Session::setOld(['email' => $email]);
            Session::flash('error', $result['error']);
            if (isset($result['retry_after'])) {
                http_response_code(429);
            }
            Response::redirect('/login');
        }

        if (!empty($result['mfa'])) {
            Response::redirect('/login/mfa');
        }
        $this->redirectIntended();
    }

    public function showMfa(Request $request): void
    {
        if (!Auth::pendingMfaUser()) {
            Session::flash('warning', 'Please sign in again.');
            Response::redirect('/login');
        }
        $this->view('auth/mfa', ['pageTitle' => 'Two-factor sign-in'], 'layouts/auth');
    }

    public function verifyMfa(Request $request): void
    {
        $user = Auth::pendingMfaUser();
        if (!$user) {
            Session::flash('warning', 'Your sign-in expired. Please enter your password again.');
            Response::redirect('/login');
        }
        $cfg = (array) Config::get('security');
        $limiter = new RateLimiter();
        $bucket = 'mfa:' . (int) $user['id'];
        if ($limiter->lockedFor($bucket) > 0) {
            Session::forget('_mfa');
            AuditLogger::log('auth.mfa_throttled', (int) $user['id'], 'user');
            Session::flash('error', 'Too many incorrect codes. Please wait a few minutes and sign in again.');
            Response::redirect('/login');
        }
        $method = Mfa::verify($user, (string) $request->input('code', ''));
        if ($method === null) {
            $limiter->hit($bucket, 5, (int) $cfg['login_window_seconds'], (int) $cfg['login_lockout_seconds']);
            AuditLogger::log('auth.mfa_failed', (int) $user['id'], 'user', [], (int) $user['id']);
            Session::flash('error', 'That code is not correct or has already been used. Check the time on your phone and try the newest code.');
            Response::redirect('/login/mfa');
        }
        $limiter->clear($bucket);
        Auth::completeMfaLogin($user, $method);
        if ($method === 'recovery') {
            $left = Mfa::remainingRecovery((new UserRepository())->find((int) $user['id']) ?? []);
            Session::flash('warning', "You signed in with a recovery code. $left recovery code(s) left. You can create new codes in My account.");
        }
        $this->redirectIntended();
    }

    private function redirectIntended(): never
    {
        $intended = (string) Session::get('_intended', '/dashboard');
        Session::forget('_intended');
        // Only internal paths, never a full URL (open-redirect protection).
        if (!preg_match('#^/[A-Za-z0-9/_\-]*$#', $intended) || str_starts_with($intended, '//')) {
            $intended = '/dashboard';
        }
        Response::redirect($intended);
    }

    public function logout(Request $request): void
    {
        Auth::logout();
        Session::start();
        Session::flash('success', 'You have signed out.');
        Response::redirect('/login');
    }
}
