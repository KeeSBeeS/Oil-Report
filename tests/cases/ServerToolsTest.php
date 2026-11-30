<?php
declare(strict_types=1);

/*
 * The plain-PHP server tools (installer/stubs/tools.php.stub) and the setup
 * file's library functions, without a database.
 */

/**
 * A stand-in release folder with just enough to count as installed.
 */
function fake_release(string $home, string $version, bool $updateManager = true): string
{
    $dir = "$home/releases/$version";
    mkdir("$dir/app/Updates", 0755, true);
    file_put_contents("$dir/app/bootstrap.php", "<?php\n");
    if ($updateManager) {
        file_put_contents("$dir/app/Updates/Updater.php", "<?php\n");
    }

    return $dir;
}

/**
 * A zip of $files (path => contents) for oar_setup_unpack().
 *
 * @param  array<string, string>  $files
 */
function make_zip(string $path, array $files): string
{
    $zip = new ZipArchive();
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();

    return $path;
}

test('state files are written atomically and read back fresh', function () {
    $dir = temp_dir('tools');
    oar_write_php("$dir/state.php", ['a' => 1, 'b' => "quote ' and \"double\""]);
    assert_same(['a' => 1, 'b' => "quote ' and \"double\""], oar_read_php("$dir/state.php"));
    oar_write_php("$dir/state.php", 'v1.2.3');
    assert_same('v1.2.3', oar_read_php("$dir/state.php"), 'a rewrite is seen at once');
    assert_same(null, oar_read_php("$dir/missing.php"));
    assert_same([], glob("$dir/*.tmp-*"), 'no temporary files are left');
});

test('versions must look like v1.2.3', function () {
    assert_true(oar_valid_version('v1.1.0'));
    assert_true(oar_valid_version('v2.0.0-rc1'));
    assert_same(false, oar_valid_version('1.1.0'));
    assert_same(false, oar_valid_version('v1/../../etc'));
    assert_same(false, oar_valid_version(null));
});

test('switching only accepts installed releases', function () {
    $home = temp_dir('switch');
    fake_release($home, 'v1.1.0');
    oar_switch($home, 'v1.1.0');
    assert_same('v1.1.0', oar_read_php("$home/current.php"));
    assert_throws(fn () => oar_switch($home, 'v9.9.9'), 'not installed');
    assert_throws(fn () => oar_switch($home, '../v1.1.0'), 'not installed');
});

test('installed releases are listed newest first', function () {
    $home = temp_dir('installed');
    foreach (['v1.0.0', 'v1.10.0', 'v1.2.0'] as $version) {
        fake_release($home, $version);
    }
    mkdir("$home/releases/v3.0.0");      // no app/bootstrap.php: not a release
    mkdir("$home/releases/.unpack-1234"); // a half-unpacked zip
    assert_same(['v1.10.0', 'v1.2.0', 'v1.0.0'], oar_installed_releases($home));
});

test('maintenance mode lets only the way to finish an update through', function () {
    foreach (['/settings/updates', '/settings/updates/finish', '/login', '/logout', '/account/password', '/settings/updates/'] as $path) {
        assert_true(oar_maintenance_allows($path), "$path is allowed");
    }
    foreach (['/', '/reports', '/settings/updates/install', '/settings', '/samples/upload'] as $path) {
        assert_same(false, oar_maintenance_allows($path), "$path is blocked");
    }
    $home = temp_dir('down');
    assert_same(false, oar_is_down($home));
    oar_go_down($home);
    assert_true(oar_is_down($home));
    oar_bring_up($home);
    assert_same(false, oar_is_down($home));
});

test('an unfinished update is undone and the reason kept', function () {
    $home = temp_dir('revert');
    fake_release($home, 'v1.1.0');
    fake_release($home, 'v1.2.0');
    oar_switch($home, 'v1.2.0');
    oar_go_down($home);
    oar_write_php("$home/update-pending.php", ['from' => 'v1.1.0', 'to' => 'v1.2.0', 'token' => 't', 'backup' => null, 'migrated' => false, 'until' => 0]);

    oar_revert_pending($home, 'It broke.', false);

    assert_same('v1.1.0', oar_read_php("$home/current.php"));
    assert_same(false, is_file("$home/update-pending.php"));
    assert_same(false, oar_is_down($home));
    $failure = oar_read_php("$home/update-failed.php");
    assert_same('v1.2.0', $failure['version']);
    assert_same('It broke.', $failure['reason']);
    assert_same(false, $failure['database_restored']);
});

test('cron.php undoes an update whose time ran out, and skips the worker while one is pending', function () {
    $home = temp_dir('cron');
    copy(OAR_TEST_ROOT.'/installer/stubs/tools.php.stub', "$home/tools.php");
    copy(OAR_TEST_ROOT.'/installer/stubs/cron.php.stub', "$home/cron.php");
    foreach (['v1.1.0', 'v1.2.0'] as $version) {
        $dir = fake_release($home, $version);
        mkdir("$dir/cron");
        file_put_contents("$dir/cron/worker.php", "<?php echo 'worker $version';\n");
    }
    oar_switch($home, 'v1.2.0');
    $run = fn (): string => (string) shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg("$home/cron.php").' 2>&1');

    oar_write_php("$home/update-pending.php", ['from' => 'v1.1.0', 'to' => 'v1.2.0', 'token' => 't', 'backup' => null, 'migrated' => false, 'until' => time() + 600]);
    assert_same('', $run(), 'no jobs run while an update is pending');
    assert_same('v1.2.0', oar_read_php("$home/current.php"));

    oar_write_php("$home/update-pending.php", ['from' => 'v1.1.0', 'to' => 'v1.2.0', 'token' => 't', 'backup' => null, 'migrated' => false, 'until' => time() - 1]);
    assert_same('worker v1.1.0', $run(), 'switched back, then ran the old version\'s worker');
    assert_contains('not finished in time', oar_read_php("$home/update-failed.php")['reason']);

    oar_write_php("$home/maintenance.php", ['since' => time() - 3600]);
    assert_same('worker v1.1.0', $run(), 'stale maintenance is lifted');
    assert_same(false, oar_is_down($home));
});

test('release zips are checked before unpacking', function () {
    $dir = temp_dir('unpack');
    $home = "$dir/home";
    $good = ['oil-report-v1.2.0/app/bootstrap.php' => "<?php\n", 'oil-report-v1.2.0/VERSION' => "1.2.0\n"];

    $zip = make_zip("$dir/oil-report-v1.2.0.zip", $good);
    assert_same('v1.2.0', oar_setup_unpack($zip, $home));
    assert_true(is_file("$home/releases/v1.2.0/app/bootstrap.php"));
    foreach (['shared/storage/uploads', 'shared/storage/sessions', 'backups', 'releases'] as $folder) {
        assert_true(is_dir("$home/$folder"), "$folder is created");
    }
    assert_throws(fn () => oar_setup_unpack($zip, $home), 'already exists');

    $evil = make_zip("$dir/evil.zip", ['oil-report-v1.3.0/app/bootstrap.php' => '', 'oil-report-v1.3.0/../../escape.php' => '<?php']);
    assert_throws(fn () => oar_setup_unpack($evil, $home), 'unexpected files');
    $twoRoots = make_zip("$dir/two.zip", ['oil-report-v1.3.0/app/bootstrap.php' => '', 'other/x.php' => '']);
    assert_throws(fn () => oar_setup_unpack($twoRoots, $home), 'unexpected files');
    $otherApp = make_zip("$dir/other.zip", ['laravel-v1.3.0/app/bootstrap.php' => '']);
    assert_throws(fn () => oar_setup_unpack($otherApp, $home), 'does not look like');

    $damaged = make_zip("$dir/oil-report-v1.4.0.zip", ['oil-report-v1.4.0/app/bootstrap.php' => '']);
    file_put_contents("$damaged.sha256", str_repeat('0', 64)."  oil-report-v1.4.0.zip\n");
    assert_throws(fn () => oar_setup_unpack($damaged, $home), 'checksum');
    assert_same(['v1.2.0'], oar_installed_releases($home), 'nothing else was unpacked');
});

test('the private folder must be outside the web folder and the old installation', function () {
    $web = '/home/u/public_html';
    assert_same(null, oar_setup_check_home('/home/u/oil-report', $web, '/home/u'));
    assert_contains('internet', (string) oar_setup_check_home('/home/u/public_html/private', $web));
    assert_contains('internet', (string) oar_setup_check_home('/home/u/domains/x.co.za/public_html', $web));
    assert_contains('full folder path', (string) oar_setup_check_home('oil-report', $web));
    assert_contains('full folder path', (string) oar_setup_check_home('/home/u/../etc', $web));
    assert_contains('part of the existing', (string) oar_setup_check_home('/home/u', $web, '/home/u'));
    assert_contains('part of the existing', (string) oar_setup_check_home('/home/u/app/x', $web, '/home/u'));
    assert_contains('part of the existing', (string) oar_setup_check_home('/home/u/storage', $web, '/home/u'));
    assert_same('/home/u/oil-report', oar_setup_default_home('/home/u/domains/x.co.za/public_html'));
});

test('SQL files are split into statements outside quotes and comments', function () {
    $statements = \App\Updates\Migrator::splitStatements(
        "-- a comment; with a semicolon\nCREATE TABLE a (x INT);\n/* block; comment */\n"
        ."INSERT INTO a VALUES ('semi;colon', 'it''s', 'back\\\\slash\\';');\n# hash comment;\nSELECT `odd;name` FROM a"
    );
    assert_same(3, count($statements));
    assert_same('CREATE TABLE a (x INT)', $statements[0]);
    assert_contains("'semi;colon'", $statements[1]);
    assert_contains("'back\\\\slash\\';'", $statements[1]);
    assert_same('SELECT `odd;name` FROM a', $statements[2]);

    $schema = \App\Updates\Migrator::splitStatements((string) file_get_contents(OAR_TEST_ROOT.'/database/schema.sql'));
    assert_same(11, count(array_filter($schema, fn ($s) => str_starts_with($s, 'CREATE TABLE'))), 'schema.sql has 11 tables');
});
