<?php
declare(strict_types=1);

namespace App\Core;

/**
 * DB-backed fixed-window rate limiter.
 * Adequate for shared hosting where APCu/Redis are unavailable.
 */
final class RateLimiter
{
    /** @return bool true if the action is allowed */
    public static function allow(string $bucket, int $max, int $windowSecs): bool
    {
        $bucket = substr($bucket, 0, 120);
        $now    = time();

        $row = Database::selectOne(
            'SELECT id, hits, UNIX_TIMESTAMP(window_start) AS started FROM rate_limits WHERE bucket = ?',
            [$bucket]
        );

        if ($row === null) {
            Database::execute(
                'INSERT INTO rate_limits (bucket, hits, window_start) VALUES (?, 1, NOW())
                 ON DUPLICATE KEY UPDATE hits = hits + 1',
                [$bucket]
            );
            return true;
        }

        // Window expired - reset.
        if ($now - (int) $row['started'] > $windowSecs) {
            Database::execute(
                'UPDATE rate_limits SET hits = 1, window_start = NOW() WHERE id = ?',
                [(int) $row['id']]
            );
            return true;
        }

        if ((int) $row['hits'] >= $max) {
            return false;
        }

        Database::execute('UPDATE rate_limits SET hits = hits + 1 WHERE id = ?', [(int) $row['id']]);
        return true;
    }

    /** Housekeeping - called from the cron worker. */
    public static function prune(): void
    {
        Database::execute('DELETE FROM rate_limits WHERE window_start < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }
}
