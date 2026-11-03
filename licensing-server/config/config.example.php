<?php
/**
 * Copy to config/config.php (outside the public web root) and fill in.
 * NEVER commit config.php or the private key.
 */
return [
    'db' => ['host' => 'localhost', 'port' => 3306, 'name' => 'websolute_licensing', 'user' => '', 'pass' => ''],
    // ECDSA P-256 private key created with MediFlow's tools/keygen.php. Keep outside public_html, permissions 600.
    'signing_key_path' => '/home/websolute/private/mediflow-signing.pem',
    'signing_key_passphrase' => '',
    // Where uploaded release packages are stored (outside public_html).
    'release_dir' => '/home/websolute/private/mediflow-releases',
    'session_name' => 'WSLSESSID',
    'force_https' => true,
    // API rate limit per IP per minute (protects licence keys from guessing).
    'api_rate_per_minute' => 30,
];
