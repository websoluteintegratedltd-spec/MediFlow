<?php
declare(strict_types=1);

namespace MediFlow\Updates;

use MediFlow\Core\Config;
use MediFlow\Licensing\LicenceService;
use MediFlow\Licensing\Signature;
use RuntimeException;

/**
 * A release = signed manifest (token) + .tar.gz package.
 * Trust chain: the manifest is signed by Web Solute's private key; the manifest carries the package's
 * SHA-256 and size; the package's own config/app.php must declare the manifest's version.
 * Every archive entry is validated BEFORE anything is extracted. Entries are held in memory (packages are
 * small), read with our own Tar reader rather than phar:// streams (see Tar).
 */
final class Package
{
    public function __construct(public readonly array $manifest, public readonly string $path, public readonly array $entries)
    {
    }

    public static function verifyManifest(string $token): array
    {
        $key = LicenceService::publicKey() ?? throw new RuntimeException('The Web Solute verification key is not installed, so updates cannot be verified.');
        $m = Signature::verify($token, $key);
        if ($m === null || ($m['type'] ?? '') !== 'mediflow.release') {
            throw new RuntimeException('The release manifest is not signed by Web Solute Integrated Ltd (signature check failed).');
        }
        foreach (['version', 'sha256', 'size', 'min_from_version'] as $k) {
            if (!isset($m[$k])) {
                throw new RuntimeException("The release manifest is missing \"$k\".");
            }
        }
        if (!preg_match('/^\d+\.\d+\.\d+(-(alpha|beta|rc)\.\d+)?$/', (string) $m['version']) || !preg_match('/^[a-f0-9]{64}$/', (string) $m['sha256'])) {
            throw new RuntimeException('The release manifest is malformed.');
        }
        return $m;
    }

    /** Verify package bytes against the manifest and validate every entry. */
    public static function open(array $manifest, string $path): self
    {
        if (!is_file($path)) {
            throw new RuntimeException('Package file not found.');
        }
        if (filesize($path) !== (int) $manifest['size'] || !hash_equals((string) $manifest['sha256'], hash_file('sha256', $path))) {
            throw new RuntimeException('The package does not match the signed manifest (size or SHA-256 differs). It may be corrupted or tampered with.');
        }
        $entries = [];
        try {
            foreach (Tar::read($path) as $rel => $data) {
                self::assertSafePath($rel);
                $entries[$rel] = $data;
            }
        } catch (RuntimeException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new RuntimeException('The package is not a valid .tar.gz archive.');
        }
        if (!isset($entries['config/app.php'], $entries['public/index.php'], $entries['app/bootstrap.php'])) {
            throw new RuntimeException('The package is incomplete (core files missing).');
        }
        if (!preg_match("/'version'\s*=>\s*'([0-9.]+)'/", $entries['config/app.php'], $m) || $m[1] !== $manifest['version']) {
            throw new RuntimeException('The package version does not match the manifest.');
        }
        return new self($manifest, $path, $entries);
    }

    /** Only release-managed paths; no traversal, absolute paths, hidden tricks or installation data. */
    public static function assertSafePath(string $rel): void
    {
        $ok = $rel !== '' && !str_contains($rel, '..') && !str_contains($rel, '\\') && !str_starts_with($rel, '/')
            && !preg_match('#^[A-Za-z]:#', $rel) && !str_contains($rel, "\0") && preg_match('#^[A-Za-z0-9._/\-]+$#', $rel);
        $managed = false;
        foreach (BackupService::MANAGED as $m) {
            if ($rel === $m || (str_ends_with($m, '/') && str_starts_with($rel, $m))) {
                $managed = true;
                break;
            }
        }
        if (!$ok || !$managed || $rel === 'config/env.php' || str_starts_with($rel, 'storage/')) {
            throw new RuntimeException('The package contains a forbidden path: ' . mb_substr($rel, 0, 120));
        }
    }

    /**
     * Copy every entry into $root (atomic per file: write temp, then rename).
     * $created receives files that did not exist before, so a rollback can remove them — otherwise e.g. a
     * new migration file left behind would make the restored installation think an update is pending.
     */
    public function installInto(string $root, array &$created): int
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $n = 0;
        foreach ($this->entries as $rel => $data) {
            $isNew = !is_file($root . '/' . $rel);
            self::writeFile($root, $rel, $data);
            if ($isNew) {
                $created[] = $rel;
            }
            $n++;
        }
        return $n;
    }

    /** Restore every file from a code backup archive into $root, verifying each one. */
    public static function restoreArchive(string $archive, string $root): int
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $n = 0;
        foreach (Tar::read($archive) as $rel => $data) {
            self::assertSafePath($rel);
            self::writeFile($root, $rel, $data);
            $n++;
        }
        if ($n === 0) {
            throw new RuntimeException('The code backup is empty.');
        }
        return $n;
    }

    /** @return string[] relative paths stored in an archive */
    public static function archiveList(string $archive): array
    {
        $out = [];
        foreach (Tar::read($archive) as $rel => $_) {
            $out[] = $rel;
        }
        return $out;
    }

    /**
     * Write one file and prove it landed intact (size + SHA-256 re-read from disk).
     * Atomic rename first; if the OS refuses because the file is open (Windows locks files a web server is
     * serving, e.g. public/index.php), fall back to overwriting in place.
     */
    private static function writeFile(string $root, string $rel, string $data): void
    {
        $dest = $root . '/' . $rel;
        if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0755, true)) {
            throw new RuntimeException("Cannot create folder for $rel");
        }
        $tmp = $dest . '.mfnew';
        $ok = file_put_contents($tmp, $data) === strlen($data);
        if ($ok && !@rename($tmp, $dest)) {
            $ok = @file_put_contents($dest, $data, LOCK_EX) === strlen($data);
        }
        @unlink($tmp);
        clearstatcache(true, $dest);
        if (!$ok || !is_file($dest) || filesize($dest) !== strlen($data) || !hash_equals(hash('sha256', $data), (string) hash_file('sha256', $dest))) {
            throw new RuntimeException("Cannot write $rel correctly (check file permissions).");
        }
    }

    public static function currentVersion(): string
    {
        return (string) Config::get('app.version');
    }
}
