<?php
declare(strict_types=1);

namespace MediFlow\Auth;

use MediFlow\Core\Database;

/**
 * Fixed-window rate limiter persisted in MySQL, so limits hold across PHP workers and restarts
 * (PHP process memory would reset per request on shared hosting). Lockouts are always temporary.
 */
final class RateLimiter
{
    public function __construct(private ?Database $db = null)
    {
        $this->db ??= Database::instance();
    }

    /** Seconds until the bucket unlocks, or 0 if not locked. */
    public function lockedFor(string $bucket): int
    {
        $until = $this->db->value('SELECT locked_until FROM rate_limits WHERE bucket = ?', [$bucket]);
        if (!$until) {
            return 0;
        }
        $diff = strtotime($until . ' UTC') - time();
        return max(0, $diff);
    }

    /** Record a hit; locks the bucket once $max hits occur inside $window seconds. Returns the hit count. */
    public function hit(string $bucket, int $max, int $window, int $lockSeconds): int
    {
        // Atomic upsert: resets the window when it has elapsed.
        $this->db->run(
            'INSERT INTO rate_limits (bucket, hits, window_start) VALUES (:b, 1, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
               hits = IF(window_start < UTC_TIMESTAMP() - INTERVAL :w SECOND, 1, hits + 1),
               window_start = IF(window_start < UTC_TIMESTAMP() - INTERVAL :w2 SECOND, UTC_TIMESTAMP(), window_start)',
            ['b' => $bucket, 'w' => $window, 'w2' => $window]
        );
        $hits = (int) $this->db->value('SELECT hits FROM rate_limits WHERE bucket = ?', [$bucket]);
        if ($hits >= $max) {
            $this->db->run(
                'UPDATE rate_limits SET locked_until = UTC_TIMESTAMP() + INTERVAL ? SECOND, hits = 0, window_start = UTC_TIMESTAMP() WHERE bucket = ?',
                [$lockSeconds, $bucket]
            );
        }
        return $hits;
    }

    public function clear(string $bucket): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
    }

    /** Housekeeping: drop stale rows. Cheap; called opportunistically. */
    public function prune(): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE window_start < UTC_TIMESTAMP() - INTERVAL 1 DAY AND (locked_until IS NULL OR locked_until < UTC_TIMESTAMP())');
    }
}
