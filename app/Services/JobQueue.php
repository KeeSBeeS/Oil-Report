<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Database-backed job queue.
 *
 * Shared DirectAdmin hosting cannot run daemon workers, so cron calls
 * cron/worker.php every minute and it drains whatever is queued.
 *
 * Claiming is atomic: the UPDATE ... WHERE status='queued' pattern means two
 * overlapping cron runs can never pick up the same job.
 */
final class JobQueue
{
    /** A job locked for longer than this is presumed dead and is reclaimed. */
    public const STALE_LOCK_SECONDS = 600;

    public static function push(int $sampleId, string $type = 'analyse', int $delaySeconds = 0): int
    {
        return Database::insert(
            'INSERT INTO jobs (sample_id, type, status, available_at)
             VALUES (?, ?, "queued", DATE_ADD(NOW(), INTERVAL ? SECOND))',
            [$sampleId, $type, max(0, $delaySeconds)]
        );
    }

    /**
     * Atomically claim the next available job.
     * @return array|null the claimed job row
     */
    public static function claim(string $workerId): ?array
    {
        // Reclaim anything a dead worker left locked.
        Database::execute(
            'UPDATE jobs
                SET status = "queued", locked_at = NULL, locked_by = NULL
              WHERE status = "running"
                AND locked_at < DATE_SUB(NOW(), INTERVAL ? SECOND)',
            [self::STALE_LOCK_SECONDS]
        );

        // Find a candidate.
        $candidate = Database::selectOne(
            'SELECT id FROM jobs
              WHERE status = "queued"
                AND available_at <= NOW()
                AND attempts < max_attempts
           ORDER BY id ASC
              LIMIT 1'
        );

        if ($candidate === null) {
            return null;
        }

        // Claim it. The status check in the WHERE clause is the lock.
        $claimed = Database::execute(
            'UPDATE jobs
                SET status = "running", locked_at = NOW(), locked_by = ?, attempts = attempts + 1
              WHERE id = ? AND status = "queued"',
            [$workerId, (int) $candidate['id']]
        );

        if ($claimed === 0) {
            // Another worker got there first.
            return null;
        }

        return Database::selectOne('SELECT * FROM jobs WHERE id = ?', [(int) $candidate['id']]);
    }

    public static function complete(int $jobId): void
    {
        Database::execute(
            'UPDATE jobs SET status = "done", locked_at = NULL, locked_by = NULL, last_error = NULL
              WHERE id = ?',
            [$jobId]
        );
    }

    /** Fail with exponential backoff, or give up once max_attempts is reached. */
    public static function fail(int $jobId, string $error): void
    {
        $job = Database::selectOne('SELECT attempts, max_attempts FROM jobs WHERE id = ?', [$jobId]);
        if ($job === null) {
            return;
        }

        $attempts = (int) $job['attempts'];
        $max      = (int) $job['max_attempts'];
        $error    = substr($error, 0, 2000);

        if ($attempts >= $max) {
            Database::execute(
                'UPDATE jobs SET status = "failed", locked_at = NULL, locked_by = NULL, last_error = ?
                  WHERE id = ?',
                [$error, $jobId]
            );
            return;
        }

        $backoff = (int) (60 * (2 ** $attempts)); // 60s, 120s, 240s
        Database::execute(
            'UPDATE jobs
                SET status = "queued", locked_at = NULL, locked_by = NULL, last_error = ?,
                    available_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
              WHERE id = ?',
            [$error, $backoff, $jobId]
        );
    }

    public static function retry(int $jobId): void
    {
        Database::execute(
            'UPDATE jobs
                SET status = "queued", attempts = 0, locked_at = NULL, locked_by = NULL,
                    last_error = NULL, available_at = NOW()
              WHERE id = ?',
            [$jobId]
        );
    }

    public static function forSample(int $sampleId): ?array
    {
        return Database::selectOne(
            'SELECT * FROM jobs WHERE sample_id = ? ORDER BY id DESC LIMIT 1',
            [$sampleId]
        );
    }

    public static function stats(): array
    {
        $rows = Database::select('SELECT status, COUNT(*) AS n FROM jobs GROUP BY status');
        $out  = ['queued' => 0, 'running' => 0, 'done' => 0, 'failed' => 0];
        foreach ($rows as $r) {
            $out[$r['status']] = (int) $r['n'];
        }
        return $out;
    }

    /** Housekeeping: drop old completed jobs. */
    public static function prune(): void
    {
        Database::execute(
            'DELETE FROM jobs WHERE status = "done" AND updated_at < DATE_SUB(NOW(), INTERVAL 30 DAY)'
        );
    }
}
