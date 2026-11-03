<?php
declare(strict_types=1);

namespace MediFlow\Services;

use MediFlow\Core\Database;

/**
 * Concurrency-safe counters. LAST_INSERT_ID(expr) makes the increment and the read a single atomic
 * statement, so two receptionists registering at the same moment never get the same patient number.
 */
final class Sequence
{
    public static function next(string $name, ?Database $db = null): int
    {
        $db ??= Database::instance();
        $db->run('INSERT INTO sequences (name, value) VALUES (?, LAST_INSERT_ID(1))
                  ON DUPLICATE KEY UPDATE value = LAST_INSERT_ID(value + 1)', [$name]);
        return (int) $db->pdo()->lastInsertId();
    }
}
