<?php
declare(strict_types=1);

namespace MediFlow\Privacy;

use MediFlow\Core\Request;

/**
 * Cookie / device-storage consent. MediFlow sets no analytics, advertising or third-party cookies.
 * The only optional storage is "preferences" (theme and sidebar state kept in the browser's localStorage).
 * The choice itself lives in the strictly-necessary `mf_consent` cookie.
 */
final class CookieConsent
{
    public const COOKIE = 'mf_consent';

    /** null = the visitor has not chosen yet. */
    public static function preferences(): ?bool
    {
        $v = (string) ($_COOKIE[self::COOKIE] ?? '');
        if (!preg_match('/^v1\.prefs\.([01])$/', $v, $m)) {
            return null;
        }
        return $m[1] === '1';
    }

    public static function store(bool $preferences): void
    {
        $value = 'v1.prefs.' . ($preferences ? '1' : '0'); // no "=" or ";" so the value is stored un-encoded and JS can read it
        setcookie(self::COOKIE, $value, [
            'expires' => time() + 365 * 86400,
            'path' => Request::basePath() === '' ? '/' : Request::basePath() . '/',
            'secure' => Request::isHttps(),
            'httponly' => false, // read by app.js to decide whether it may write preferences to localStorage
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $value;
    }
}
