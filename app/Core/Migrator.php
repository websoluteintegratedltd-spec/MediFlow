<?php
declare(strict_types=1);

namespace MediFlow\Core;

use PDO;
use RuntimeException;

/**
 * Applies versioned SQL files from database/migrations in order and records each one in
 * schema_migrations. Used by the installer now and by the updater (Phase 7) later.
 *
 * Note: MySQL/MariaDB DDL auto-commits, so a migration file cannot be rolled back atomically.
 * That is why updates always take a verified DB backup first. Keep each file small and additive.
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir = MF_ROOT . '/database/migrations')
    {
    }

    /** @return array<string,string> version => absolute path */
    public function available(): array
    {
        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        $out = [];
        foreach ($files as $f) {
            if (preg_match('/^(\d{4})_[a-z0-9_]+\.sql$/', basename($f), $m)) {
                $out[$m[1]] = $f;
            }
        }
        return $out;
    }

    public function applied(): array
    {
        try {
            $rows = $this->pdo->query('SELECT version, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (\PDOException) {
            $this->ensureTable();
            return [];
        }
        return $rows ?: [];
    }

    private function ensureTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version CHAR(4) NOT NULL PRIMARY KEY,
            name VARCHAR(190) NOT NULL,
            checksum CHAR(64) NOT NULL,
            applied_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    public function pending(): array
    {
        return array_diff_key($this->available(), $this->applied());
    }

    /** @return string[] versions applied in this run */
    public function migrate(): array
    {
        $done = [];
        foreach ($this->pending() as $version => $file) {
            $sql = (string) file_get_contents($file);
            foreach (self::split($sql) as $statement) {
                try {
                    $this->pdo->exec($statement);
                } catch (\PDOException $e) {
                    throw new RuntimeException('Migration ' . basename($file) . ' failed: ' . $e->getMessage(), 0, $e);
                }
            }
            $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (version, name, checksum, applied_at) VALUES (?, ?, ?, UTC_TIMESTAMP())');
            $stmt->execute([$version, basename($file), hash('sha256', $sql)]);
            $done[] = $version;
        }
        return $done;
    }

    /** Split on semicolons that end a line; strips "-- " comments. Migrations must not use stored routines. */
    public static function split(string $sql): array
    {
        $sql   = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        $parts = preg_split('/;\s*$/m', $sql) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
    }
}
