<?php
/**
 * Shipped defaults. Do NOT put installation secrets here — the installer writes those to config/env.php,
 * which is never overwritten by updates.
 */
return [
    'app' => [
        'name'     => 'MediFlow',
        'version'  => '0.8.0',
        'vendor'   => 'Web Solute Integrated Ltd',
        'vendor_url'   => 'https://websolute.com.ng/',
        'vendor_email' => 'websoluteintegratedltd@gmail.com',
        'vendor_phone' => '09050742441',
        'debug'    => false,
        'timezone' => 'Africa/Lagos',
        'force_https' => false,
    ],
    'session' => [
        'name'             => 'MFSESSID',
        'idle_timeout'     => 1800,   // 30 min of inactivity
        'absolute_timeout' => 43200,  // 12 h maximum session length (one clinical shift)
    ],
    'security' => [
        'login_max_attempts_account' => 5,    // per account + IP within window
        'login_max_attempts_ip'      => 20,   // per IP within window
        'login_window_seconds'       => 900,  // 15 min
        'login_lockout_seconds'      => 900,  // temporary; never permanent
    ],
    'uploads' => [
        'logo_max_bytes' => 2 * 1024 * 1024,
    ],
    'requirements' => [
        'php_min'        => '8.2.0',
        'mysql_min'      => '8.0.0',
        'mariadb_min'    => '10.4.0',
        'extensions'     => ['pdo', 'pdo_mysql', 'openssl', 'mbstring', 'json', 'fileinfo', 'session', 'ctype', 'filter'],
        'optional_ext'   => ['gd' => 'Logo/image re-encoding', 'curl' => 'Licence & update checks, Paystack', 'zip' => 'One-click update packages', 'sodium' => 'Faster signature checks (OpenSSL is used otherwise)'],
    ],
];
