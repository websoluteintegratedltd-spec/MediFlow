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

    /**
     * MySQL error codes meaning "this change is already in place": table exists (1050), duplicate column (1060),
     * duplicate index (1061), duplicate foreign key (1826), and "can't drop, doesn't exist" (1091).
     * DDL auto-commits, so when a migration fails part-way the statements before the failure stay applied; each
     * single ALTER/CREATE is all-or-nothing. Re-running the file must therefore skip exactly these, and nothing else.
     */
    private const ALREADY_APPLIED = [1050, 1060, 1061, 1091, 1826];

    /** @var string[] statements skipped in the last run because they were already applied */
    public array $skipped = [];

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
                    if (in_array((int) ($e->errorInfo[1] ?? 0), self::ALREADY_APPLIED, true)) {
                        // Left over from an earlier, interrupted run of this same migration: already in place.
                        $this->skipped[] = basename($file) . ': ' . mb_substr(preg_replace('/\s+/', ' ', $statement), 0, 80);
                        error_log('[MediFlow migrate] ' . basename($file) . ' — skipped, already applied: ' . $e->getMessage());
                        continue;
                    }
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
