<?php
declare(strict_types=1);

/**
 * Build the FRESH-INSTALL package a hospital uploads to cPanel (different from the update package made by
 * build-release.php, which contains release code only).
 *
 *   php tools/build-dist.php [--out=dist]
 *
 * Produces dist/mediflow-<version>-install.tar.gz (cPanel File Manager extracts it), a .zip as well when the
 * zip extension is available, and a .sha256 file. Contents, under a top-level "mediflow/" folder:
 *   - every release-managed file (app/, views/, public/, bin/, database/, docs/, config/app.php, public key, README.md)
 *   - the root .htaccess and config/.htaccess
 *   - an empty storage/ skeleton with its .htaccess (no sessions, logs, uploads, backups or keys)
 * Never included: config/env.php, storage contents, install-key, .git, tools/, dist/, licensing-server/.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$root = dirname(__DIR__);
define('MF_ROOT', $root);
require $root . '/app/Updates/BackupService.php';
require $root . '/app/Updates/Tar.php';

use MediFlow\Updates\BackupService;
use MediFlow\Updates\Tar;

$opt = getopt('', ['out::']);
$cfg = require $root . '/config/app.php';
$version = $cfg['app']['version'];
if (!is_file($root . '/config/licence_public.pem')) {
    fwrite(STDERR, "Warning: config/licence_public.pem is missing — licences cannot be verified by this package.\n"
        . "Generate the production key pair with tools/keygen.php before building a package for customers.\n");
}

$files = [];
foreach (BackupService::managedFiles($root) as $rel => $abs) {
    if (!str_ends_with($rel, '.mfnew') && !str_ends_with($rel, '.mfrestore')) {
        $files[$rel] = $abs;
    }
}
foreach (['.htaccess', 'config/.htaccess', 'storage/.htaccess'] as $rel) {
    if (!is_file("$root/$rel")) {
        fwrite(STDERR, "Missing $rel\n");
        exit(1);
    }
    $files[$rel] = "$root/$rel";
}
// Empty storage skeleton (placeholder files make tar/zip create the folders).
$placeholder = tempnam(sys_get_temp_dir(), 'mf');
file_put_contents($placeholder, '');
foreach (['backups', 'cache', 'logs', 'sessions', 'uploads', 'updates'] as $d) {
    $files["storage/$d/.gitkeep"] = $placeholder;
}
foreach (array_keys($files) as $rel) {
    if (preg_match('#(^|/)(env\.php|install-key\.php|installed\.lock)$|\.private\.pem$#', $rel)) {
        fwrite(STDERR, "Refusing to package a secret/installation file: $rel\n");
        exit(1);
    }
}
ksort($files);

$out = rtrim($opt['out'] ?? $root . '/dist', '/\\');
@mkdir($out, 0755, true);
$base = "$out/mediflow-$version-install";
$prefixed = [];
foreach ($files as $rel => $abs) {
    $prefixed['mediflow/' . $rel] = $abs;
}
@unlink("$base.tar.gz");
Tar::create($prefixed, "$base.tar.gz");

// Verify: every file reads back identical.
$n = 0;
foreach (Tar::read("$base.tar.gz") as $rel => $data) {
    if (!isset($prefixed[$rel]) || !hash_equals(hash_file('sha256', $prefixed[$rel]), hash('sha256', $data))) {
        fwrite(STDERR, "Verification failed at $rel\n");
        exit(1);
    }
    $n++;
}
if ($n !== count($prefixed)) {
    fwrite(STDERR, "Verification failed ($n of " . count($prefixed) . " files)\n");
    exit(1);
}
$sums = hash_file('sha256', "$base.tar.gz") . '  ' . basename("$base.tar.gz") . "\n";
echo "Install package: $base.tar.gz ($n files, " . filesize("$base.tar.gz") . " bytes, verified)\n";

if (class_exists('ZipArchive')) {
    @unlink("$base.zip");
    $zip = new ZipArchive();
    $zip->open("$base.zip", ZipArchive::CREATE);
    foreach ($prefixed as $rel => $abs) {
        $zip->addFile($abs, $rel);
    }
    $zip->close();
    $sums .= hash_file('sha256', "$base.zip") . '  ' . basename("$base.zip") . "\n";
    echo "Install package: $base.zip\n";
} else {
    echo "(zip extension not available — only .tar.gz built; cPanel File Manager extracts both.)\n";
}
unlink($placeholder);
file_put_contents("$base.sha256", $sums);
echo "Checksums:       $base.sha256\n";
