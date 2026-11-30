<?php
declare(strict_types=1);

namespace App\Updates;

use App\Core\Config;
use App\Core\Database;
use App\Core\View;
use RuntimeException;
use Throwable;

/**
 * Checks a freshly installed release works before the update is kept.
 */
final class HealthCheck
{
    private const CORE_TABLES = ['clients', 'users', 'assets', 'samples', 'jobs', 'reports', 'limits', 'settings', 'audit_log', 'rate_limits'];

    public function __construct(private readonly Migrator $migrator)
    {
    }

    /**
     * @return list<string> problems found; empty means healthy
     */
    public function problems(): array
    {
        $checks = [
            'The database cannot be reached' => fn () => Database::selectOne('SELECT 1'),
            'Some database changes were not applied' => function () {
                if ($pending = $this->migrator->pending()) {
                    throw new RuntimeException(implode(', ', $pending));
                }
            },
            'The core tables are missing' => function () {
                $missing = array_filter(self::CORE_TABLES, fn (string $table) => ! $this->migrator->hasTable($table));
                if ($missing) {
                    throw new RuntimeException(implode(', ', $missing));
                }
            },
            'No administrator account was found' => function () {
                $row = Database::selectOne("SELECT COUNT(*) AS n FROM users WHERE role = 'admin' AND is_active = 1");
                if ((int) ($row['n'] ?? 0) === 0) {
                    throw new RuntimeException('No active user has the admin role.');
                }
            },
            'The pages cannot be displayed' => function () {
                if (! str_contains(View::renderBare('auth/login'), 'name="password"')) {
                    throw new RuntimeException('The sign-in page came out empty.');
                }
            },
            'Storage is not writable' => function () {
                foreach (['uploads', 'reports', 'logs', 'sessions'] as $folder) {
                    $path = (string) Config::get("paths.$folder");
                    if (! is_dir($path) || ! is_writable($path)) {
                        throw new RuntimeException($path);
                    }
                }
            },
        ];

        $problems = [];
        foreach ($checks as $problem => $check) {
            try {
                $check();
            } catch (Throwable $e) {
                $problems[] = $problem.': '.$e->getMessage();
            }
        }

        return $problems;
    }
}
