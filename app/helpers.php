<?php
declare(strict_types=1);

use MediFlow\Auth\Auth;
use MediFlow\Core\Config;
use MediFlow\Core\Csrf;
use MediFlow\Core\Request;
use MediFlow\Core\Security;
use MediFlow\Core\Session;
use MediFlow\Services\SettingsService;

/** HTML-escape. Use for every dynamic value printed in a view. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/', array $query = []): string
{
    $u = Request::basePath() . '/' . ltrim($path, '/');
    return $query ? $u . '?' . http_build_query($query) : $u;
}

function asset(string $path): string
{
    $file = MF_ROOT . '/public/assets/' . ltrim($path, '/');
    $v    = is_file($file) ? substr((string) filemtime($file), -6) : Config::get('app.version');
    return Request::basePath() . '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
}

function nonce(): string
{
    return Security::nonce();
}

function old(string $key, string $default = ''): string
{
    return Session::old($key, $default);
}

function errors(): array
{
    return Session::errors();
}

function field_error(string $field): string
{
    $err = Session::errors()[$field] ?? null;
    return $err ? '<p class="field-error" id="' . e($field) . '-error" role="alert">' . e($err) . '</p>' : '';
}

/** aria attributes for an input that may have an error. */
function aria_err(string $field): string
{
    return isset(Session::errors()[$field]) ? ' aria-invalid="true" aria-describedby="' . e($field) . '-error"' : '';
}

function can(string $permission): bool
{
    return Auth::can($permission);
}

function setting(string $key, mixed $default = null): mixed
{
    return SettingsService::get($key, $default);
}

function hospital_name(): string
{
    return (string) setting('hospital.name', 'MediFlow');
}

/** Format a stored UTC datetime in the hospital's time zone and preferred format. */
function fmt_datetime(?string $utc, bool $withTime = true): string
{
    if (!$utc) {
        return '—';
    }
    $tz = new DateTimeZone((string) setting('locale.timezone', Config::get('app.timezone')));
    $dt = (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($tz);
    $fmt = (string) setting('locale.date_format', 'd M Y');
    return $dt->format($withTime ? $fmt . ', H:i' : $fmt);
}

function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** The hospital's configured time zone (settings override the install-time default). */
function hospital_tz(): DateTimeZone
{
    static $tz = null;
    return $tz ??= new DateTimeZone((string) setting('locale.timezone', Config::get('app.timezone', 'Africa/Lagos')));
}

/** "Now" on the hospital's wall clock. */
function local_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', hospital_tz());
}

/** Convert a hospital-local "Y-m-d H:i[:s]" string to a UTC "Y-m-d H:i:s" string for storage. */
function local_to_utc(string $local): string
{
    return (new DateTimeImmutable($local, hospital_tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/** Convert a stored UTC string to a hospital-local DateTimeImmutable. */
function utc_to_local(string $utc): DateTimeImmutable
{
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(hospital_tz());
}

function fmt_time(?string $utc): string
{
    return $utc ? utc_to_local($utc)->format('H:i') : '—';
}

function valid_date(?string $d): bool
{
    if (!is_string($d) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    [$y, $m, $day] = array_map('intval', explode('-', $d));
    return checkdate($m, $day, $y);
}

function age_from_dob(?string $dob): ?int
{
    if (!$dob) {
        return null;
    }
    return (new DateTimeImmutable($dob))->diff(local_now())->y;
}

/** Build a querystring-preserving page URL. */
function page_url(string $path, array $query, int $page): string
{
    return url($path, array_filter($query, static fn ($v) => $v !== '' && $v !== null) + ['page' => $page]);
}

function currency_code(): string
{
    return (string) setting('locale.currency', 'NGN');
}

/** Format integer minor units (kobo/cents) for display, e.g. 150050 → ₦1,500.50. */
function money(int|string|null $minor): string
{
    $symbol = ['NGN' => '₦', 'USD' => '$', 'GBP' => '£', 'EUR' => '€', 'GHS' => 'GH₵', 'KES' => 'KSh'][currency_code()] ?? '';
    $minor = (int) $minor;
    $sign = $minor < 0 ? '-' : '';
    $abs = abs($minor);
    return $sign . $symbol . number_format(intdiv($abs, 100)) . '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Parse a user-entered amount ("1,500.5", "1500") into integer minor units without floating-point maths.
 * Returns null for anything that is not a non-negative amount with at most 2 decimals.
 */
function to_minor(?string $input): ?int
{
    $s = str_replace([',', ' ', '₦'], '', trim((string) $input));
    if (!preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/', $s, $m)) {
        return null;
    }
    return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
}

/** Minor units to a plain editable string, e.g. 150050 → "1500.50". */
function minor_to_input(int|string|null $minor): string
{
    if ($minor === null || $minor === '') {
        return '';
    }
    $minor = (int) $minor;
    return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
}

function initials(string $first, string $last): string
{
    return mb_strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}

/** Inline SVG icon from a small built-in set (keeps the app free of external icon CDNs). */
function icon(string $name, string $class = 'icon'): string
{
    static $paths = [
        'dashboard'  => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
        'patients'   => '<circle cx="9" cy="8" r="4"/><path d="M2 21v-1a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v1"/><path d="M17 11h4M19 9v4"/>',
        'calendar'   => '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'stethoscope'=> '<path d="M6 3v6a5 5 0 0 0 10 0V3"/><path d="M11 14v2a5 5 0 0 0 10 0v-2"/><circle cx="21" cy="12" r="2"/>',
        'flask'      => '<path d="M9 3h6M10 3v6L4 19a2 2 0 0 0 2 3h12a2 2 0 0 0 2-3l-6-10V3"/><path d="M7 15h10"/>',
        'pill'       => '<rect x="2" y="8" width="20" height="8" rx="4" transform="rotate(-45 12 12)"/><path d="m8.5 8.5 7 7"/>',
        'billing'    => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
        'chart'      => '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>',
        'staff'      => '<circle cx="12" cy="7" r="4"/><path d="M4 21v-1a7 7 0 0 1 16 0v1"/>',
        'settings'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'shield'     => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
        'log'        => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'logout'     => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'menu'       => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'sun'        => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon'       => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        'check'      => '<path d="M20 6 9 17l-5-5"/>',
        'x'          => '<path d="M18 6 6 18M6 6l12 12"/>',
        'alert'      => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'info'       => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
        'mail'       => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'bed'        => '<path d="M3 18V6M3 13h18v5M21 18v-5a3 3 0 0 0-3-3h-8v3"/><circle cx="7" cy="10" r="2"/>',
        'file'       => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h5"/>',
        'umbrella'   => '<path d="M3 12a9 9 0 0 1 18 0zM12 12v7a2 2 0 0 1-4 0"/>',
        'key'        => '<circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3"/>',
        'building'   => '<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M9 22v-4h6v4M8 6h.01M16 6h.01M12 6h.01M8 10h.01M16 10h.01M12 10h.01M8 14h.01M16 14h.01M12 14h.01"/>',
        'database'   => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.7 4 3 9 3s9-1.3 9-3V5"/><path d="M3 12c0 1.7 4 3 9 3s9-1.3 9-3"/>',
        'user'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'chevron'    => '<path d="m15 18-6-6 6-6"/>',
        'search'     => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'plus'       => '<path d="M12 5v14M5 12h14"/>',
        'edit'       => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'file'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
        'download'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/>',
        'clock'      => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'phone'      => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'archive'    => '<rect x="2" y="3" width="20" height="5" rx="1"/><path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8M10 12h4"/>',
        'refresh'    => '<path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/>',
        'arrow-left' => '<path d="m15 18-6-6 6-6"/>',
        'arrow-right'=> '<path d="m9 18 6-6-6-6"/>',
    ];
    $p = $paths[$name] ?? $paths['info'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
}
