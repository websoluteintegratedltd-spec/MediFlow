<?php
declare(strict_types=1);

/**
 * Build a MediFlow release package from this working copy.
 *
 *   php tools/build-release.php --min-from=0.6.0 [--notes="Text"] [--out=dist] [--key=/secure/mediflow-signing.pem]
 *
 * Produces dist/mediflow-<version>.tar.gz and dist/mediflow-<version>.manifest.json. With --key it also
 * writes dist/mediflow-<version>.manifest.token (the signed manifest hospitals paste for manual updates).
 * Only release-managed paths are packaged — never config/env.php, storage/, .git, tools/ or the licensing server.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$root = dirname(__DIR__);
define('MF_ROOT', $root);
require $root . '/app/Licensing/Signature.php';
require $root . '/app/Updates/BackupService.php';
require $root . '/app/Updates/Tar.php';

use MediFlow\Licensing\Signature;
use MediFlow\Updates\BackupService;
use MediFlow\Updates\Tar;

$opt = getopt('', ['min-from:', 'notes::', 'out::', 'key::', 'php-min::']);
if (empty($opt['min-from'])) {
    fwrite(STDERR, "Usage: php tools/build-release.php --min-from=X.Y.Z [--notes=TEXT] [--out=DIR] [--key=PRIVATE.pem] [--php-min=8.2.0]\n");
    exit(1);
}
$cfg = require $root . '/config/app.php';
$version = $cfg['app']['version'];
if (!is_file($root . '/config/licence_public.pem')) {
    fwrite(STDERR, "config/licence_public.pem is missing. Generate keys first (tools/keygen.php).\n");
    exit(1);
}
$out = rtrim($opt['out'] ?? $root . '/dist', '/\\');
@mkdir($out, 0755, true);
$base = "$out/mediflow-$version";
@unlink("$base.tar");
@unlink("$base.tar.gz");

$files = BackupService::managedFiles($root);
foreach (array_keys($files) as $rel) {
    if (str_ends_with($rel, '.mfnew') || str_ends_with($rel, '.mfrestore')) {
        unset($files[$rel]);
    }
}
Tar::create($files, "$base.tar.gz");

$manifest = [
    'type' => 'mediflow.release',
    'version' => $version,
    'min_from_version' => $opt['min-from'],
    'php_min' => $opt['php-min'] ?? '8.2.0',
    'released_on' => gmdate('Y-m-d'),
    'notes' => (string) ($opt['notes'] ?? ''),
    'filename' => basename("$base.tar.gz"),
    'size' => filesize("$base.tar.gz"),
    'sha256' => hash_file('sha256', "$base.tar.gz"),
    'files' => count($files),
];
file_put_contents("$base.manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "Package:  $base.tar.gz (" . count($files) . " files, {$manifest['size']} bytes)\nManifest: $base.manifest.json\n";

if (!empty($opt['key'])) {
    $pem = (string) file_get_contents($opt['key']);
    $pass = null;
    if (str_contains($pem, 'ENCRYPTED')) {
        fwrite(STDOUT, 'Private key passphrase: ');
        $pass = trim((string) fgets(STDIN));
    }
    $priv = openssl_pkey_get_private($pem, $pass);
    if (!$priv) {
        fwrite(STDERR, "Could not open the private key.\n");
        exit(1);
    }
    $token = Signature::sign($manifest, $priv);
    if (Signature::verify($token, (string) file_get_contents($root . '/config/licence_public.pem')) === null) {
        fwrite(STDERR, "Signed manifest does not verify with config/licence_public.pem — wrong key pair?\n");
        exit(1);
    }
    file_put_contents("$base.manifest.token", $token);
    echo "Signed:   $base.manifest.token\n";
}
