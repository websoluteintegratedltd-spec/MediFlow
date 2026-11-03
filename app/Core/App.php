<?php
declare(strict_types=1);

namespace MediFlow\Core;

final class App
{
    /** Paths that receive signed server-to-server callbacks (no session, no CSRF). */
    private const WEBHOOKS = ['/webhooks/paystack'];

    public function run(): void
    {
        Security::sendHeaders();
        $request = Request::capture();

        try {
            if (Config::get('app.force_https') && !Request::isHttps()) {
                header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
                return;
            }

            // Server-to-server webhooks authenticate by signature, not by session cookie + CSRF token.
            $isWebhook = in_array($request->path, self::WEBHOOKS, true);
            if (!$isWebhook) {
                Session::start();
            }

            if ($request->isPost() && !$isWebhook && !Csrf::verify($request)) {
                Response::abort(403, 'Your form expired. Please go back, refresh the page and try again.');
            }

            $router = new Router();
            if (Config::isInstalled()) {
                require MF_ROOT . '/app/routes.php';
                $this->guardMaintenance($request);
                $this->guardPendingMigrations($request);
            } else {
                // Until installation completes, the installer is the only reachable surface.
                require MF_ROOT . '/app/Install/routes.php';
                if (!str_starts_with($request->path, '/install')) {
                    Response::redirect('/install');
                }
            }
            $router->dispatch($request);
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    /**
     * While a software update is being applied (normally a few minutes), only the update screens are
     * reachable, so nobody writes data between the pre-update backup and the end of the update.
     * The updater's own live health check bypasses this with a one-time token.
     */
    private function guardMaintenance(Request $request): void
    {
        $m = \MediFlow\Updates\UpdateService::maintenance();
        if ($m === null) {
            return;
        }
        $hdr = (string) ($_SERVER['HTTP_X_MEDIFLOW_HEALTH'] ?? '');
        if ($hdr !== '' && isset($m['health_token']) && hash_equals((string) $m['health_token'], $hdr)) {
            return;
        }
        if (in_array($request->path, ['/login', '/logout', '/branding/logo'], true)
            || (str_starts_with($request->path, '/system/updates') && \MediFlow\Auth\Auth::can('updates.manage'))) {
            return;
        }
        header('Retry-After: 120');
        Response::abort(503, 'MediFlow is being updated (started ' . (isset($m['since']) && $m['since'] !== '?' ? fmt_time($m['since']) : 'just now') . '). This normally takes a few minutes — please try again shortly.');
    }

    /**
     * New code + old schema would break at random places, so until an administrator applies the
     * pending database updates only sign-in and the update page are reachable.
     */
    private function guardPendingMigrations(Request $request): void
    {
        if (in_array($request->path, ['/login', '/logout', '/system/update', '/branding/logo'], true)) {
            return;
        }
        if (in_array($request->path, self::WEBHOOKS, true)) {
            if ((new Migrator(Database::instance()->pdo()))->pending()) {
                Response::abort(503, 'Updating'); // the payment provider retries later
            }
            return;
        }
        if (!(new Migrator(Database::instance()->pdo()))->pending()) {
            return;
        }
        if (\MediFlow\Auth\Auth::can('updates.manage')) {
            Response::redirect('/system/update');
        }
        if (!\MediFlow\Auth\Auth::check()) {
            Response::redirect('/login');
        }
        Response::abort(503, 'MediFlow is waiting for a database update. Please ask your Super Administrator to complete it.');
    }

    private function fail(\Throwable $e): void
    {
        $ref = strtoupper(bin2hex(random_bytes(4)));
        error_log("[MediFlow $ref] " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString());
        if (!headers_sent()) {
            http_response_code(500);
        }
        $msg = Config::get('app.debug') ? $e->getMessage() : "An unexpected error occurred. Reference: $ref";
        try {
            View::render('errors/error', ['status' => 500, 'title' => 'Something went wrong', 'message' => $msg], 'layouts/minimal');
        } catch (\Throwable) {
            echo 'An unexpected error occurred. Reference: ' . $ref;
        }
    }
}
