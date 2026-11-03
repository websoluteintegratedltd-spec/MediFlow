<?php
declare(strict_types=1);

namespace MediFlow\Backup;

use RuntimeException;

/**
 * Encrypted backup file format (.mfbak), streamed so large backups never need to fit in memory.
 *
 *   header (45 bytes) = "MFBK" | version(1) | PBKDF2 iterations (uint32 BE) | KDF salt (16) | file id (16) | chunk size (uint32 BE)
 *   then chunks       = ciphertext length (uint32 BE) | nonce (12) | GCM tag (16) | ciphertext
 *
 * - Master key = PBKDF2-SHA256(passphrase, KDF salt, iterations). Only the hospital knows the passphrase.
 * - Each file gets its own key: HKDF-SHA256(master key, info "mediflow-backup-v1", salt = file id),
 *   so random 96-bit nonces are never at risk of reuse across backups.
 * - Every chunk is AES-256-GCM with AAD = header | chunk index (uint64) | final flag. Re-ordering, swapping
 *   chunks between files, editing the header or truncating the file (no "final" chunk) all fail decryption.
 */
final class BackupCipher
{
    public const MAGIC = 'MFBK';
    public const VERSION = 1;
    public const HEADER_LEN = 45;
    public const CHUNK = 1048576; // 1 MiB of plaintext per chunk
    public const DEFAULT_ITERATIONS = 310000; // OWASP 2023 guidance for PBKDF2-HMAC-SHA256

    public static function deriveMasterKey(string $passphrase, string $salt, int $iterations): string
    {
        return hash_pbkdf2('sha256', $passphrase, $salt, $iterations, 32, true);
    }

    /** Encrypt $src into $dest with a master key derived from ($salt, $iterations). Returns bytes written. */
    public static function encryptFile(string $src, string $dest, string $masterKey, string $salt, int $iterations): int
    {
        $in = fopen($src, 'rb');
        $out = fopen($dest, 'xb');
        if (!$in || !$out) {
            throw new RuntimeException('Cannot open backup files for encryption.');
        }
        try {
            $fileId = random_bytes(16);
            $header = self::MAGIC . chr(self::VERSION) . pack('N', $iterations) . $salt . $fileId . pack('N', self::CHUNK);
            $key = self::fileKey($masterKey, $fileId);
            fwrite($out, $header);
            $index = 0;
            $chunk = self::readChunk($in);
            do {
                $next = self::readChunk($in); // look ahead so the last chunk can be flagged
                $final = $next === '';
                $nonce = random_bytes(12);
                $tag = '';
                $ct = openssl_encrypt($chunk, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, self::aad($header, $index, $final), 16);
                if ($ct === false) {
                    throw new RuntimeException('Encryption failed.');
                }
                fwrite($out, pack('N', strlen($ct)) . $nonce . $tag . $ct);
                $index++;
                $chunk = $next;
            } while (!$final);
        } finally {
            fclose($in);
            fclose($out);
        }
        return (int) filesize($dest);
    }

    /** @return array{iterations:int, salt:string} */
    public static function readHeader(string $path): array
    {
        $h = (string) file_get_contents($path, false, null, 0, self::HEADER_LEN);
        if (strlen($h) !== self::HEADER_LEN || !str_starts_with($h, self::MAGIC) || ord($h[4]) !== self::VERSION) {
            throw new RuntimeException('This is not a MediFlow encrypted backup (or the version is not supported).');
        }
        return ['iterations' => unpack('N', substr($h, 5, 4))[1], 'salt' => substr($h, 9, 16)];
    }

    /** Decrypt and authenticate every chunk. If $dest is null the plaintext is discarded (integrity check only). */
    public static function decryptFile(string $src, ?string $dest, string $masterKey): int
    {
        $in = fopen($src, 'rb');
        $out = $dest !== null ? fopen($dest, 'xb') : null;
        if (!$in || ($dest !== null && !$out)) {
            throw new RuntimeException('Cannot open backup files for decryption.');
        }
        try {
            $header = (string) fread($in, self::HEADER_LEN);
            if (strlen($header) !== self::HEADER_LEN || !str_starts_with($header, self::MAGIC)) {
                throw new RuntimeException('Not a MediFlow encrypted backup.');
            }
            $key = self::fileKey($masterKey, substr($header, 25, 16));
            $maxCt = unpack('N', substr($header, 41, 4))[1];
            $index = 0;
            $bytes = 0;
            $sawFinal = false;
            while (($lenRaw = fread($in, 4)) !== false && $lenRaw !== '') {
                if ($sawFinal) {
                    throw new RuntimeException('Backup has data after its final block (tampered).');
                }
                $len = strlen($lenRaw) === 4 ? unpack('N', $lenRaw)[1] : -1;
                if ($len < 0 || $len > $maxCt) {
                    throw new RuntimeException('Backup is corrupt (bad block length).');
                }
                $nonce = self::readExact($in, 12);
                $tag = self::readExact($in, 16);
                $ct = $len ? self::readExact($in, $len) : '';
                // Try as a middle chunk, then as the final one; the AAD makes exactly one of them authentic.
                $pt = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, self::aad($header, $index, false));
                if ($pt === false) {
                    $pt = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, self::aad($header, $index, true));
                    if ($pt === false) {
                        throw new RuntimeException($index === 0 ? 'Wrong passphrase, or the backup is damaged.' : "Backup is damaged or was modified (block $index).");
                    }
                    $sawFinal = true;
                }
                if ($out) {
                    fwrite($out, $pt);
                }
                $bytes += strlen($pt);
                $index++;
            }
            if (!$sawFinal) {
                throw new RuntimeException('Backup is incomplete (truncated).');
            }
            return $bytes;
        } catch (\Throwable $e) {
            if ($out) {
                fclose($out);
                $out = null;
                @unlink((string) $dest);
            }
            throw $e;
        } finally {
            fclose($in);
            if ($out) {
                fclose($out);
            }
        }
    }

    private static function fileKey(string $masterKey, string $fileId): string
    {
        return hash_hkdf('sha256', $masterKey, 32, 'mediflow-backup-v1', $fileId);
    }

    private static function aad(string $header, int $index, bool $final): string
    {
        return $header . pack('J', $index) . ($final ? "\x01" : "\x00");
    }

    private static function readChunk($fh): string
    {
        $buf = '';
        while (strlen($buf) < self::CHUNK && !feof($fh)) {
            $part = fread($fh, self::CHUNK - strlen($buf));
            if ($part === false || $part === '') {
                break;
            }
            $buf .= $part;
        }
        return $buf;
    }

    private static function readExact($fh, int $n): string
    {
        $buf = '';
        while (strlen($buf) < $n && !feof($fh)) {
            $part = fread($fh, $n - strlen($buf));
            if ($part === false || $part === '') {
                break;
            }
            $buf .= $part;
        }
        if (strlen($buf) !== $n) {
            throw new RuntimeException('Backup is incomplete (truncated).');
        }
        return $buf;
    }
}
