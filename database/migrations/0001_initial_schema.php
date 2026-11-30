<?php
declare(strict_types=1);

use App\Updates\Migrator;

/*
 * The tables of v1.0.0 (database/schema.sql) and its starting data
 * (database/seed.sql), for a new, empty database.
 *
 * Sites installed before v1.1.0 imported both files by hand, so their
 * tables already exist and this does nothing. schema.sql drops tables
 * before creating them, so it never runs on a database that has any.
 */

return static function (Migrator $db): void {
    $tables = ['clients', 'users', 'password_resets', 'assets', 'samples', 'jobs', 'reports', 'limits', 'settings', 'audit_log', 'rate_limits'];
    $present = array_values(array_filter($tables, fn (string $table) => $db->hasTable($table)));

    if (count($present) === count($tables)) {
        return;
    }
    if ($present) {
        throw new RuntimeException('The database is only partly set up: it has '.implode(', ', $present)
            .' but not '.implode(', ', array_diff($tables, $present)).'. Restore a backup, or use an empty database.');
    }

    $db->runSqlFile($db->path('schema.sql'));
    $db->runSqlFile($db->path('seed.sql'));
};
