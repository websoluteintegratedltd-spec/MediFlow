<?php
declare(strict_types=1);

namespace MediFlow\Updates;

use RuntimeException;

/**
 * Minimal ustar .tar.gz writer/reader (regular files only), streamed through zlib.
 *
 * Why not PharData: reading entries of two compressed archives in one request (the update package and the
 * code backup) returned corrupted bytes on PHP 8.2/Windows during testing, and some hosts disable the Phar
 * extension entirely. Release packages and backups are small, plain files, so a few dozen lines of tar
 * handling are simpler and fully predictable. Symlinks, hard links and devices are rejected on read.
 */
final class Tar
{
    /** @param array<string,string> $files relative path => absolute source path */
    public static function create(array $files, string $destGz): int
    {
        $gz = gzopen($destGz, 'wb6');
        if (!$gz) {
            throw new RuntimeException("Cannot create $destGz");
        }
        foreach ($files as $rel => $abs) {
            $data = file_get_contents($abs);
            if ($data === false) {
                gzclose($gz);
                throw new RuntimeException("Cannot read $rel");
            }
            gzwrite($gz, self::header($rel, strlen($data), (int) @filemtime($abs)));
            gzwrite($gz, $data);
            $pad = (512 - strlen($data) % 512) % 512;
            if ($pad) {
                gzwrite($gz, str_repeat("\0", $pad));
            }
        }
        gzwrite($gz, str_repeat("\0", 1024));
        gzclose($gz);
        return count($files);
    }

    /** @return \Generator<string,string> relative path => file contents */
    public static function read(string $gzPath): \Generator
    {
        $gz = @gzopen($gzPath, 'rb');
        if (!$gz) {
            throw new RuntimeException('Cannot open archive ' . basename($gzPath));
        }
        try {
            while (true) {
                $h = self::readExact($gz, 512);
                if ($h === null || trim($h, "\0") === '') {
                    return; // end of archive
                }
                $sum = 0;
                for ($i = 0; $i < 512; $i++) {
                    $sum += ($i >= 148 && $i < 156) ? 32 : ord($h[$i]);
                }
                if ($sum !== octdec(trim(substr($h, 148, 8), " \0"))) {
                    throw new RuntimeException('Archive is corrupted (header checksum mismatch).');
                }
                $name = rtrim(substr($h, 0, 100), "\0");
                $prefix = rtrim(substr($h, 345, 155), "\0");
                if (substr($h, 257, 5) === 'ustar' && $prefix !== '') {
                    $name = $prefix . '/' . $name;
                }
                $size = (int) octdec(trim(substr($h, 124, 12), " \0"));
                $type = $h[156];
                $data = $size > 0 ? self::readExact($gz, $size) : '';
                if ($data === null) {
                    throw new RuntimeException('Archive is truncated.');
                }
                $pad = (512 - $size % 512) % 512;
                if ($pad && self::readExact($gz, $pad) === null) {
                    throw new RuntimeException('Archive is truncated.');
                }
                if ($type === '5') {
                    continue; // directory entry
                }
                if ($type !== '0' && $type !== "\0") {
                    throw new RuntimeException('Archive contains a link or special file (not allowed): ' . mb_substr($name, 0, 100));
                }
                yield $name => $data;
            }
        } finally {
            gzclose($gz);
        }
    }

    private static function header(string $rel, int $size, int $mtime): string
    {
        $name = $rel;
        $prefix = '';
        if (strlen($rel) > 100) {
            $cut = strrpos(substr($rel, 0, 155), '/');
            if ($cut === false || strlen($rel) - $cut - 1 > 100) {
                throw new RuntimeException("Path too long for the archive: $rel");
            }
            $prefix = substr($rel, 0, $cut);
            $name = substr($rel, $cut + 1);
        }
        $h = str_pad($name, 100, "\0")
            . str_pad('0000644', 7, '0', STR_PAD_LEFT) . "\0"
            . "0000000\0" . "0000000\0"
            . str_pad(decoct($size), 11, '0', STR_PAD_LEFT) . "\0"
            . str_pad(decoct(max(0, $mtime)), 11, '0', STR_PAD_LEFT) . "\0"
            . '        ' . '0' . str_repeat("\0", 100)
            . "ustar\0" . '00'
            . str_repeat("\0", 32) . str_repeat("\0", 32) . str_repeat("\0", 8) . str_repeat("\0", 8)
            . str_pad($prefix, 155, "\0") . str_repeat("\0", 12);
        $sum = 0;
        for ($i = 0; $i < 512; $i++) {
            $sum += ord($h[$i]);
        }
        return substr_replace($h, str_pad(decoct($sum), 6, '0', STR_PAD_LEFT) . "\0 ", 148, 8);
    }

    private static function readExact($gz, int $n): ?string
    {
        $buf = '';
        while (strlen($buf) < $n) {
            $chunk = gzread($gz, min(65536, $n - strlen($buf)));
            if ($chunk === false || $chunk === '') {
                return null;
            }
            $buf .= $chunk;
        }
        return $buf;
    }
}
