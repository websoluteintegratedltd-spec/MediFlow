<?php
declare(strict_types=1);

namespace MediFlow\Updates;

use MediFlow\Core\Config;
use MediFlow\Core\Database;
use RuntimeException;

/**
 * Pre-update backups, in pure PHP so they work on hosts that disable exec()/mysqldump.
 *
 * Database dump format: standard MySQL SQL, ONE STATEMENT PER LINE. String values are escaped exactly like
 * mysql_real_escape_string (newlines become \n), so a value containing ";\n" can never split a statement,
 * and the file can also be restored with the mysql command-line client.
 */
final class BackupService
{
    /** Code that belongs to a MediFlow release. Everything else (config/env.php, storage/, root .htaccess) is installation data. */
    public const MANAGED = ['app/', 'views/', 'public/', 'bin/', 'database/migrations/', 'database/legal-templates/', 'docs/', 'config/app.php', 'config/licence_public.pem', 'README.md'];

    public static function dir(): string
    {
        $d = Config::storagePath('backups');
        if (!is_dir($d) && !mkdir($d, 0750, true)) {
            throw new RuntimeException('The backups folder is not writable.');
        }
        return $d;
    }

    /** @return array{path:string, tables:int, rows:int} */
    public static function dumpDatabase(string $label): array
    {
        $pdo = Database::instance()->pdo();
        $path = self::dir() . '/db-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $label) . '-' . gmdate('Ymd-His') . '.sql.gz';
        $gz = gzopen($path, 'wb6');
        if (!$gz) {
            throw new RuntimeException('Could not create the database backup file.');
        }
        gzwrite($gz, "-- MediFlow database backup " . gmdate('c') . " UTC, version " . Config::get('app.version') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_COLUMN);
        $rows = 0;
        foreach ($tables as $t) {
            $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $t) . '`')->fetch(\PDO::FETCH_NUM)[1];
            gzwrite($gz, 'DROP TABLE IF EXISTS `' . $t . "`;\n" . preg_replace('/\s*\R\s*/', ' ', $create) . ";\n");
            $stmt = $pdo->query('SELECT * FROM `' . str_replace('`', '', $t) . '`');
            $batch = [];
            $cols = null;
            while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $cols ??= '(`' . implode('`, `', array_keys($r)) . '`)';
                $batch[] = '(' . implode(', ', array_map([self::class, 'literal'], $r)) . ')';
                $rows++;
                if (count($batch) === 200) {
                    gzwrite($gz, 'INSERT INTO `' . $t . '` ' . $cols . ' VALUES ' . implode(', ', $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                gzwrite($gz, 'INSERT INTO `' . $t . '` ' . $cols . ' VALUES ' . implode(', ', $batch) . ";\n");
            }
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n-- end of backup\n");
        gzclose($gz);
        @chmod($path, 0640);

        // Verify the file before relying on it: it must decompress fully and contain every table.
        $found = 0;
        $complete = false;
        $in = gzopen($path, 'rb');
        while (($line = gzgets($in)) !== false) {
            if (str_starts_with($line, 'CREATE TABLE')) {
                $found++;
            }
            $complete = $complete || str_starts_with($line, '-- end of backup');
        }
        gzclose($in);
        if ($found !== count($tables) || !$complete) {
            throw new RuntimeException('Database backup verification failed.');
        }
        return ['path' => $path, 'tables' => count($tables), 'rows' => $rows];
    }

    /** Replace the whole database with a dump. Tables not in the dump (e.g. created by a failed migration) are dropped. */
    public static function restoreDatabase(string $path): void
    {
        if (!is_file($path)) {
            throw new RuntimeException('Database backup file not found.');
        }
        $pdo = Database::instance()->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(\PDO::FETCH_COLUMN) as $t) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', $t) . '`');
        }
        $in = gzopen($path, 'rb');
        while (($line = gzgets($in)) !== false) {
            $line = rtrim($line, "\r\n");
            if ($line === '' || str_starts_with($line, '--')) {
                continue;
            }
            $pdo->exec($line);
        }
        gzclose($in);
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    /** Snapshot every managed code file into a .tar.gz. */
    public static function archiveCode(string $label): array
    {
        $files = self::managedFiles(MF_ROOT);
        $gz = self::dir() . '/code-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $label) . '-' . gmdate('Ymd-His') . '.tar.gz';
        Tar::create($files, $gz);
        // Verify by reading every file back and comparing hashes with the live copy.
        $count = 0;
        foreach (Tar::read($gz) as $rel => $data) {
            if (!isset($files[$rel]) || !hash_equals(hash_file('sha256', $files[$rel]), hash('sha256', $data))) {
                throw new RuntimeException("Code backup verification failed at $rel.");
            }
            $count++;
        }
        if ($count !== count($files)) {
            throw new RuntimeException("Code backup verification failed ($count of " . count($files) . ' files).');
        }
        @chmod($gz, 0640);
        return ['path' => $gz, 'files' => $count];
    }

    /** relative path => absolute path for every managed file under $root. */
    public static function managedFiles(string $root): array
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $out = [];
        foreach (self::MANAGED as $m) {
            $abs = $root . '/' . rtrim($m, '/');
            if (is_file($abs)) {
                $out[$m] = $abs;
            } elseif (is_dir($abs)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($abs, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if ($f->isFile() && !$f->isLink()) {
                        $p = str_replace('\\', '/', $f->getPathname());
                        $out[substr($p, strlen($root) + 1)] = $p;
                    }
                }
            }
        }
        ksort($out);
        return $out;
    }

    private static function literal(mixed $v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        return "'" . strtr((string) $v, ["\\" => "\\\\", "\0" => "\\0", "\n" => "\\n", "\r" => "\\r", "'" => "\\'", '"' => '\\"', "\x1a" => "\\Z"]) . "'";
    }
}
