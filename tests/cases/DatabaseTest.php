<?php
declare(strict_types=1);

use App\Updates\DatabaseBackup;
use App\Updates\Migrator;

/*
 * Migrations and database backups, against a real MySQL or MariaDB.
 */

/**
 * @return list<string>
 */
function table_names(PDO $pdo): array
{
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0);
    sort($tables);

    return $tables;
}

test('the first migration builds an empty database from schema.sql and seed.sql', function () {
    [, $pdo] = fresh_database('migrate');
    $migrator = new Migrator($pdo, OAR_TEST_ROOT.'/database');

    $all = array_keys($migrator->files());
    assert_same('0001_initial_schema', $all[0]);
    assert_same($all, $migrator->pending());
    assert_same($all, $migrator->run());
    assert_same([], $migrator->pending());
    assert_same(12, count(table_names($pdo)), '11 tables and schema_migrations');
    assert_same('admin@example.com', $pdo->query("SELECT email FROM users WHERE role = 'admin'")->fetchColumn());
    assert_true((int) $pdo->query('SELECT COUNT(*) FROM limits')->fetchColumn() > 50, 'the limits are seeded');

    assert_same([], $migrator->run(), 'running again does nothing');
});

test('the first migration leaves an existing installation alone', function () {
    [, $pdo] = fresh_database('existing');
    $migrator = new Migrator($pdo, OAR_TEST_ROOT.'/database');
    $migrator->runSqlFile(OAR_TEST_ROOT.'/database/schema.sql');
    $migrator->runSqlFile(OAR_TEST_ROOT.'/database/seed.sql');
    $pdo->exec("INSERT INTO clients (name) VALUES ('Real client')");

    assert_same(array_keys($migrator->files()), $migrator->run());
    assert_same('1', (string) $pdo->query("SELECT COUNT(*) FROM clients WHERE name = 'Real client'")->fetchColumn(), 'data is kept');
});

test('the first migration refuses a partly set up database', function () {
    [, $pdo] = fresh_database('partial');
    $pdo->exec('CREATE TABLE users (id INT PRIMARY KEY)');
    $migrator = new Migrator($pdo, OAR_TEST_ROOT.'/database');

    assert_throws(fn () => $migrator->run(), 'only partly set up');
    assert_same(['schema_migrations', 'users'], table_names($pdo), 'nothing was dropped');
});

test('a backup restores the database exactly, and drops tables added since', function () {
    [$settings, $pdo] = fresh_database('backup');
    (new Migrator($pdo, OAR_TEST_ROOT.'/database'))->run();

    $awkward = "Ünïcödé 'quotes' \"double\" back\\slash\nnew line -- oar:end\n-- oar:end";
    $ip = inet_pton('2001:db8::1');
    $pdo->prepare('INSERT INTO audit_log (action, detail, ip) VALUES (?, ?, ?)')->execute(['test', $awkward, $ip]);
    $pdo->prepare('INSERT INTO audit_log (action, detail, ip) VALUES (?, NULL, ?)')->execute(['empty-ip', '']);
    for ($i = 0; $i < 450; $i++) {
        $pdo->prepare('INSERT INTO rate_limits (bucket, hits) VALUES (?, ?)')->execute(["bucket-$i", $i]);
    }
    $limit = $pdo->query('SELECT * FROM limits ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $before = [];
    foreach (table_names($pdo) as $table) {
        $before[$table] = $pdo->query("CHECKSUM TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    }

    $dir = temp_dir('backups');
    $backups = new DatabaseBackup($settings, $dir);
    $file = $backups->create('v1.1.0-before-v1.2.0');
    assert_true(str_ends_with($file, '-v1.1.0-before-v1.2.0.sql.gz'));
    assert_same([], glob("$dir/*.partial"), 'no partial file is left');

    // Change everything, then restore.
    $pdo->exec('DELETE FROM rate_limits');
    $pdo->exec("UPDATE audit_log SET detail = 'changed'");
    $pdo->exec('CREATE TABLE added_later (id INT PRIMARY KEY)');
    $backups->restore($file);

    foreach (table_names($pdo) as $table) {
        assert_same($before[$table] ?? 'missing', $pdo->query("CHECKSUM TABLE `$table`")->fetch(PDO::FETCH_NUM)[1], "$table is identical");
    }
    assert_same(array_keys($before), table_names($pdo), 'the table added later is gone');
    $row = $pdo->query("SELECT detail, ip FROM audit_log WHERE action = 'test'")->fetch(PDO::FETCH_ASSOC);
    assert_same($awkward, $row['detail']);
    assert_same($ip, $row['ip']);
    assert_same('', $pdo->query("SELECT ip FROM audit_log WHERE action = 'empty-ip'")->fetchColumn());
    assert_same($limit, $pdo->query('SELECT * FROM limits ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC), 'decimal limits are exact');
});

test('old backups are pruned, but never one the history still needs', function () {
    $dir = temp_dir('prune');
    $files = [];
    foreach (['20260101-000000', '20260102-000000', '20260103-000000', '20260104-000000'] as $stamp) {
        $files[] = $file = "$dir/$stamp-x.sql.gz";
        touch($file);
    }
    (new DatabaseBackup([], $dir))->prune(2, [$files[0]]);
    assert_same([$files[0], $files[2], $files[3]], glob("$dir/*.sql.gz"));
});
