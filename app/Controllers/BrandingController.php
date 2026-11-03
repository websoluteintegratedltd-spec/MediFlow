<?php
declare(strict_types=1);

namespace MediFlow\Controllers;

use MediFlow\Core\Request;
use MediFlow\Core\Response;
use MediFlow\Services\BrandingService;

/** Serves the hospital logo from private storage (it appears on the public sign-in page, so no auth). */
final class BrandingController extends Controller
{
    public function logo(Request $request): void
    {
        $path = BrandingService::logoPath((string) setting('hospital.logo'));
        if (!$path) {
            Response::abort(404);
        }
        header_remove('Pragma');
        header('Content-Type: image/png');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: public, max-age=86400');
        readfile($path);
        exit;
    }
}
