<?php
declare(strict_types=1);

namespace App\Updates;

use PDO;
use RuntimeException;

/**
 * Database changes, one file per change in database/migrations/.
 *
 * A migration is a PHP file returning function (Migrator $db): void. It must
 * work forwards from the previous release and be idempotent: guard changes
 * with hasTable() / hasColumn(), because sites installed before v1.1.0
 * imported schema.sql by hand. A rollback restores a database backup, so
 * there are no "down" steps.
 *
 * Plain PDO only: the setup file uses this class before the application runs.
 */
final class Migrator
{
    private const TABLE = 'schema_migrations';

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $databaseDir,
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function path(string $file): string
    {
        return $this->databaseDir.'/'.$file;
    }

    /**
     * @return array<string, string> migration name => file, oldest first
     */
    public function files(): array
    {
        $files = [];
        foreach (glob($this->databaseDir.'/migrations/*.php') ?: [] as $file) {
            $files[basename($file, '.php')] = $file;
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * @return list<string>
     */
    public function ran(): array
    {
        if (! $this->hasTable(self::TABLE)) {
            return [];
        }

        return $this->pdo->query('SELECT migration FROM `'.self::TABLE.'`')->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    /**
     * @return list<string>
     */
    public function pending(): array
    {
        return array_values(array_diff(array_keys($this->files()), $this->ran()));
    }

    /**
     * Run every migration that hasn't run yet. Returns their names.
     *
     * @return list<string>
     */
    public function run(): array
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS `'.self::TABLE.'` (
            `migration` VARCHAR(190) NOT NULL,
            `ran_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`migration`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        $ran = [];
        $files = $this->files();
        foreach ($this->pending() as $name) {
            $migration = (static function (string $file) {
                return require $file;
            })($files[$name]);
            if (! is_callable($migration)) {
                throw new RuntimeException("Migration $name does not return a function.");
            }
            try {
                $migration($this);
            } catch (\Throwable $e) {
                throw new RuntimeException("Migration $name failed: ".$e->getMessage(), 0, $e);
            }
            $this->pdo->prepare('INSERT INTO `'.self::TABLE.'` (migration) VALUES (?)')->execute([$name]);
            $ran[] = $name;
        }

        return $ran;
    }

    public function hasTable(string $table): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $statement->execute([$table]);

        return (int) $statement->fetchColumn() > 0;
    }

    public function hasColumn(string $table, string $column): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $statement->execute([$table, $column]);

        return (int) $statement->fetchColumn() > 0;
    }

    public function hasIndex(string $table, string $index): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $statement->execute([$table, $index]);

        return (int) $statement->fetchColumn() > 0;
    }

    public function exec(string $sql): void
    {
        $this->pdo->exec($sql);
    }

    /**
     * Run every statement in an .sql file (such as database/schema.sql).
     */
    public function runSqlFile(string $file): void
    {
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException("Could not read $file.");
        }
        foreach (self::splitStatements($sql) as $statement) {
            $this->pdo->exec($statement);
        }
    }

    /**
     * Split SQL into statements on semicolons outside quotes and comments.
     *
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);
        $quote = null;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            if ($quote !== null) {
                $current .= $char;
                if ($char === '\\' && $quote !== '`') {
                    $current .= $next;
                    $i++;
                } elseif ($char === $quote) {
                    if ($next === $quote) {
                        // A doubled quote is an escaped quote.
                        $current .= $next;
                        $i++;
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $current .= $char;
            } elseif (($char === '-' && $next === '-' && in_array($sql[$i + 2] ?? "\n", [' ', "\t", "\n", "\r"], true)) || $char === '#') {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $length : $end;
                $current .= "\n";
            } elseif ($char === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $length : $end + 1;
                $current .= ' ';
            } elseif ($char === ';') {
                if (trim($current) !== '') {
                    $statements[] = trim($current);
                }
                $current = '';
            } else {
                $current .= $char;
            }
        }
        if (trim($current) !== '') {
            $statements[] = trim($current);
        }

        return $statements;
    }
}
