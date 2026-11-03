<?php
declare(strict_types=1);

/**
 * Generate Web Solute's release/licence signing key pair (ECDSA P-256). Run ONCE, on a trusted machine.
 *
 *   php tools/keygen.php --private=/secure/path/mediflow-signing.pem --public=config/licence_public.pem [--openssl-conf=C:/xampp/php/extras/ssl/openssl.cnf]
 *
 * - The PRIVATE key signs licences and releases. Keep it off web servers' public folders, back it up
 *   offline, and never commit it. Anyone holding it can issue licences and push updates to every hospital.
 * - The PUBLIC key goes into config/licence_public.pem and ships with MediFlow so installations can verify.
 * You will be asked for a passphrase to encrypt the private key (recommended).
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$opt = getopt('', ['private:', 'public:', 'openssl-conf::', 'no-passphrase']);
if (empty($opt['private']) || empty($opt['public'])) {
    fwrite(STDERR, "Usage: php tools/keygen.php --private=PATH --public=PATH [--openssl-conf=PATH] [--no-passphrase]\n");
    exit(1);
}
if (file_exists($opt['private'])) {
    fwrite(STDERR, "Refusing to overwrite existing private key {$opt['private']}\n");
    exit(1);
}
$cfg = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
if (!empty($opt['openssl-conf'])) {
    $cfg['config'] = $opt['openssl-conf'];
}
$key = openssl_pkey_new($cfg);
if (!$key) {
    fwrite(STDERR, "Key generation failed: " . openssl_error_string() . "\nOn Windows/XAMPP pass --openssl-conf=C:/xampp/php/extras/ssl/openssl.cnf\n");
    exit(1);
}
$pass = null;
if (!isset($opt['no-passphrase'])) {
    fwrite(STDOUT, 'Passphrase for the private key: ');
    $pass = trim((string) fgets(STDIN));
    if (strlen($pass) < 12) {
        fwrite(STDERR, "Use a passphrase of at least 12 characters (or --no-passphrase for automated test keys only).\n");
        exit(1);
    }
}
openssl_pkey_export($key, $pem, $pass, $cfg + ($pass ? ['encrypt_key' => true, 'encrypt_key_cipher' => OPENSSL_CIPHER_AES_256_CBC] : []));
file_put_contents($opt['private'], $pem);
@chmod($opt['private'], 0600);
file_put_contents($opt['public'], openssl_pkey_get_details($key)['key']);
echo "Private key: {$opt['private']}  (KEEP SECRET, back up offline)\nPublic key:  {$opt['public']}\n";
