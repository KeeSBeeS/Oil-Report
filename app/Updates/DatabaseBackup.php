<?php
declare(strict_types=1);

namespace App\Updates;

use PDO;
use RuntimeException;

/**
 * Backs up and restores the MySQL database in plain PHP, so it works on
 * shared hosting where mysqldump may not be available.
 *
 * A backup is a gzipped list of SQL statements, each followed by a line
 * containing only "-- oar:end". oar_restore_backup() in
 * installer/stubs/tools.php.stub reads it back.
 */
final class DatabaseBackup
{
    private const ROWS_PER_INSERT = 200;

    /**
     * @param  array<string, mixed>  $db  the "db" settings
     */
    public function __construct(
        private readonly array $db,
        private readonly string $directory,
    ) {
    }

    /**
     * Back up every table. Returns the backup file's path.
     */
    public function create(string $label): string
    {
        is_dir($this->directory) || mkdir($this->directory, 0750, true);
        $label = (string) preg_replace('/[^A-Za-z0-9.\-]+/', '-', $label);
        $path = $this->directory.'/'.gmdate('Ymd-His').'-'.$label.'.sql.gz';

        $pdo = $this->pdo();
        $out = gzopen($path.'.partial', 'wb6');
        if ($out === false) {
            throw new RuntimeException("Could not write the backup file $path.");
        }

        try {
            $write = function (string $statement) use ($out): void {
                if (gzwrite($out, $statement."\n-- oar:end\n") === false) {
                    throw new RuntimeException('Could not write the backup. Check there is enough disk space.');
                }
            };

            foreach ($this->tables($pdo) as $table) {
                $quoted = $this->quoteName($table);
                $create = $pdo->query("SHOW CREATE TABLE $quoted")->fetch(PDO::FETCH_NUM)[1];
                $write("DROP TABLE IF EXISTS $quoted");
                $write($create);

                // Binary columns (packed IP addresses) are written as hex, so
                // they survive the trip exactly. Computed (generated) columns
                // are skipped: MySQL fills them in itself. Only those: MySQL 8
                // also labels every DEFAULT CURRENT_TIMESTAMP column
                // "DEFAULT_GENERATED", and those values must be kept.
                $columns = [];
                foreach ($pdo->query("SHOW COLUMNS FROM $quoted")->fetchAll(PDO::FETCH_ASSOC) as $column) {
                    if (!preg_match('/\b(VIRTUAL|STORED|PERSISTENT) GENERATED\b/i', (string) $column['Extra'])) {
                        $columns[(string) $column['Field']] = (bool) preg_match('/binary|blob/i', (string) $column['Type']);
                    }
                }
                $list = '('.implode(', ', array_map($this->quoteName(...), array_keys($columns))).')';
                $select = 'SELECT '.implode(', ', array_map($this->quoteName(...), array_keys($columns)))." FROM $quoted";

                // Stream rows instead of loading a whole table into memory:
                // shared hosts stop PHP long before a big table fits.
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $rows = $pdo->query($select, PDO::FETCH_ASSOC);
                $batch = [];
                foreach ($rows as $row) {
                    $values = [];
                    foreach ($row as $name => $value) {
                        $values[] = match (true) {
                            $value === null => 'NULL',
                            $columns[$name] && $value === '' => "X''",
                            $columns[$name] => '0x'.bin2hex((string) $value),
                            default => $pdo->quote((string) $value),
                        };
                    }
                    $batch[] = '('.implode(', ', $values).')';
                    if (count($batch) === self::ROWS_PER_INSERT) {
                        $write("INSERT INTO $quoted $list VALUES ".implode(', ', $batch));
                        $batch = [];
                    }
                }
                $rows->closeCursor();
                $rows = null;
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                if ($batch) {
                    $write("INSERT INTO $quoted $list VALUES ".implode(', ', $batch));
                }
            }
        } catch (\Throwable $e) {
            gzclose($out);
            @unlink($path.'.partial');
            throw $e;
        }
        gzclose($out);

        // Only a complete backup gets its real name.
        rename($path.'.partial', $path);
        @chmod($path, 0600);

        return $path;
    }

    public function restore(string $path): void
    {
        Server::loadTools();
        oar_restore_backup(oar_pdo(['db' => $this->db]), $path);
    }

    /**
     * Keep the newest $keep backups, plus any in $protect.
     *
     * @param  list<string>  $protect
     */
    public function prune(int $keep, array $protect = []): void
    {
        $backups = glob($this->directory.'/*.sql.gz') ?: [];
        rsort($backups);
        foreach (array_slice($backups, $keep) as $backup) {
            if (! in_array($backup, $protect, true)) {
                @unlink($backup);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function tables(PDO $pdo): array
    {
        return $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0);
    }

    private function quoteName(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    /**
     * A connection of its own that returns every value exactly as MySQL
     * prints it (no conversion of numbers to PHP floats).
     */
    private function pdo(): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $this->db['host'] ?? 'localhost', (int) ($this->db['port'] ?? 3306), $this->db['name'] ?? '');

        return new PDO($dsn, (string) ($this->db['user'] ?? ''), (string) ($this->db['pass'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => true,
            PDO::ATTR_STRINGIFY_FETCHES => true,
        ]);
    }
}
