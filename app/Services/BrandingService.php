<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Core\Config;
use RuntimeException;

/**
 * Hospital logo handling. The file's real type is sniffed with finfo (extensions are ignored),
 * SVG is refused (it can carry script), and raster images are re-encoded with GD to strip any
 * embedded payload. Files live in private storage and are served by BrandingController.
 */
final class BrandingService
{
    private const ALLOWED = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    /** @return string stored file name */
    public static function storeLogo(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('The logo could not be uploaded. Please try again.');
        }
        $max = (int) Config::get('uploads.logo_max_bytes', 2097152);
        if ($file['size'] > $max) {
            throw new RuntimeException('The logo must be smaller than ' . round($max / 1048576, 1) . ' MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::ALLOWED[$mime])) {
            throw new RuntimeException('The logo must be a PNG, JPEG or WebP image.');
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || $info[0] < 16 || $info[1] < 16 || $info[0] > 4000 || $info[1] > 4000) {
            throw new RuntimeException('The logo image is invalid or its dimensions are out of range.');
        }

        $dir = Config::storagePath('uploads/branding');
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            throw new RuntimeException('Branding storage is not writable.');
        }
        $name = 'logo-' . bin2hex(random_bytes(8)) . '.png';
        $dest = $dir . '/' . $name;

        if (extension_loaded('gd')) {
            $src = match ($mime) {
                'image/png'  => @imagecreatefrompng($file['tmp_name']),
                'image/jpeg' => @imagecreatefromjpeg($file['tmp_name']),
                'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file['tmp_name']) : false,
            };
            if (!$src) {
                throw new RuntimeException('The logo image could not be processed.');
            }
            // Downscale large logos to keep pages fast.
            $w = imagesx($src);
            $h = imagesy($src);
            $scale = min(1, 600 / max($w, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $out = imagecreatetruecolor($nw, $nh);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagepng($out, $dest, 6);
            imagedestroy($src);
            imagedestroy($out);
        } else {
            if ($mime !== 'image/png') {
                throw new RuntimeException('Without the GD extension only PNG logos are accepted.');
            }
            move_uploaded_file($file['tmp_name'], $dest);
        }
        @chmod($dest, 0640);
        return $name;
    }

    public static function logoPath(?string $name): ?string
    {
        if (!$name || !preg_match('/^logo-[a-f0-9]{16}\.png$/', $name)) {
            return null; // also blocks path traversal
        }
        $path = Config::storagePath('uploads/branding/' . $name);
        return is_file($path) ? $path : null;
    }

    public static function deleteLogo(?string $name): void
    {
        if ($path = self::logoPath($name)) {
            @unlink($path);
        }
    }
}
