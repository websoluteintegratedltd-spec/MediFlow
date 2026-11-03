<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Auth\Auth;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;

final class AuthController extends Controller
{
    public function home(Request $request): void
    {
        Response::redirect(Auth::check() ? '/dashboard' : '/login');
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
