<?php
declare(strict_types=1);

namespace MediFlow\Middleware;

use MediFlow\Auth\Auth;
use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Core\Session;

/**
 * Route guards. Every protected route names its permission ("perm:patients.view");
 * this is the server-side enforcement — hiding a menu item is cosmetic only.
 */
final class Middleware
{
    public static function handle(string $name, Request $request): void
    {
        [$key, $arg] = array_pad(explode(':', $name, 2), 2, null);

        match ($key) {
            'auth'  => self::auth($request),
            'guest' => Auth::check() ? Response::redirect('/dashboard') : null,
            'perm'  => self::permission((string) $arg),
            default => throw new \InvalidArgumentException("Unknown middleware: $name"),
        };
    }

    private static function auth(Request $request): void
    {
        if (!Auth::check()) {
            if ($request->wantsJson()) {
                Response::json(['error' => 'Unauthenticated'], 401);
            }
            Session::put('_intended', $request->path);
            Response::redirect('/login');
        }
        // Force a password change before anything else (e.g. accounts created by an administrator).
        if (Auth::user()['must_change_password'] && !in_array($request->path, ['/account/password', '/logout'], true)) {
            Session::flashNow('warning', 'Please set a new password to continue.');
            Response::redirect('/account/password');
        }
    }

    private static function permission(string $perm): void
    {
        // Several permissions separated by "," means "any of".
        foreach (explode(',', $perm) as $p) {
            if (Auth::can(trim($p))) {
                return;
            }
        }
        \MediFlow\Services\AuditLogger::log('access.denied', null, null, ['permission' => $perm, 'path' => Request::current()->path]);
        Response::abort(403, 'You do not have permission to access this page.');
    }
}
