<?php
declare(strict_types=1);

/*
 * The whole life of a site, through real HTTP requests to PHP's built-in web
 * server, a fake GitHub and a real MySQL: a v1.0.0 site is moved by the
 * setup file, finished, updated, switched back, given a broken update and a
 * crashing one (both undone by themselves), recovered with the recovery key,
 * and upgraded again with the setup file. Plus a first install.
 *
 * v1.0.0 is taken from git history (the first commit with app/bootstrap.php),
 * so this needs a checkout with history.
 */

require_once dirname(__DIR__).'/Support/servers.php';

/**
 * The v1.0.0 code from git history, unpacked into $dir.
 */
function legacy_source(string $dir): void
{
    $root = escapeshellarg(OAR_TEST_ROOT);
    $commit = trim((string) shell_exec("git -C $root rev-list --reverse HEAD -- app/bootstrap.php 2>/dev/null | head -n 1"));
    if ($commit === '' || trim((string) shell_exec("git -C $root cat-file -t $commit:app/http.php 2>/dev/null")) !== '') {
        skip('v1.0.0 is not in this checkout\'s git history (clone with full history).');
    }
    exec("git -C $root archive $commit | tar -x -C ".escapeshellarg($dir), $output, $status);
    assert_same(0, $status, 'v1.0.0 unpacked from git');
}

function admin_login(Browser $browser, string $email, string $password): array
{
    $browser->get('/login');

    return $browser->post('/login', ['email' => $email, 'password' => $password]);
}

/**
 * Change part of a settings file (it returns an array).
 */
function change_config(string $file, callable $change): void
{
    $config = (static fn () => require $file)();
    $config = $change($config);
    file_put_contents($file, '<?php return '.var_export($config, true).";\n");
}

test('a v1.0.0 site is moved, updated, switched back, protected from bad updates and recovered', function () {
    if (! function_exists('curl_init')) {
        skip('The curl extension is needed.');
    }
    [$db, $pdo] = fresh_database('e2e');
    $dir = temp_dir('e2e');
    $account = "$dir/home/u";               // the hosting account's home folder
    $web = "$account/public_html";
    $oarHome = "$account/oil-report";
    $releases = "$dir/github";
    mkdir($account, 0755, true);
    mkdir($releases);

    // ---- A v1.0.0 site, installed as its README says ----------------------
    legacy_source($account);
    foreach (['README.md', '.gitignore'] as $file) {
        @unlink("$account/$file");
    }
    (new \App\Updates\Migrator($pdo, "$account/database"))->runSqlFile("$account/database/schema.sql");
    (new \App\Updates\Migrator($pdo, "$account/database"))->runSqlFile("$account/database/seed.sql");
    $config = (string) file_get_contents("$account/app/config.sample.php");
    $config = strtr($config, [
        "'host'    => 'localhost'" => "'host'    => ".var_export($db['host'], true),
        "'port'    => 3306" => "'port'    => ".$db['port'],
        "'dauser_oilreport'" => var_export($db['name'], true),
        "'dauser_oilrep'" => var_export($db['user'], true),
        "'YOUR_DB_PASSWORD'" => var_export($db['pass'], true),
        "'CHANGE_ME_32_RANDOM_BYTES_BASE64'" => var_export(bin2hex(random_bytes(32)), true),
    ]);
    $config = (string) preg_replace("/'force_https'\\s*=> true/", "'force_https' => false", $config);
    $config = (string) preg_replace("/'debug'\\s*=> false/", "'debug' => true", $config);
    file_put_contents("$account/app/config.php", $config);
    file_put_contents("$account/storage/uploads/sample-1.pdf", '%PDF-1.4 an uploaded sample');

    $site = start_server($web, web_router($dir), "$dir/web.log");
    $browser = new Browser($site);
    assert_contains('Sign in', $browser->get('/login')['body'], 'v1.0.0 runs');

    // ---- Move it with the setup file --------------------------------------
    $v110 = build_release_zip('v1.1.0', $dir);
    copy($v110, "$web/".basename($v110));
    copy("$v110.sha256", "$web/".basename($v110).'.sha256');
    copy(OAR_TEST_ROOT.'/installer/oil-report-setup.php', "$web/oil-report-setup.php");

    $page = $browser->get('/oil-report-setup.php');
    assert_contains('v1.0.0 is installed in', $page['body']);
    assert_contains('Move and upgrade', $page['body']);
    $page = $browser->post('/oil-report-setup.php', ['home' => $oarHome]);
    assert_contains('Done. The old version v1.0.0 was moved', $page['body']);
    assert_same(1, preg_match('#/settings/updates/finish\?token=([0-9a-f]{40})#', $page['body'], $match), 'a finish link');
    $finishLink = "/settings/updates/finish?token={$match[1]}";

    assert_same('v1.1.0', oar_read_php("$oarHome/current.php"));
    assert_true(is_file("$oarHome/update-pending.php"));
    assert_true(is_file("$oarHome/releases/v1.0.0/app/bootstrap.php"), 'v1.0.0 is kept as a release');
    assert_true(is_file("$oarHome/releases/v1.0.0/public_html/index.php"), 'with its own front controller');
    assert_true(is_file("$oarHome/shared/config.php"), 'settings are shared');
    assert_same('%PDF-1.4 an uploaded sample', file_get_contents("$oarHome/shared/storage/uploads/sample-1.pdf"), 'uploads moved');
    assert_same('%PDF-1.4 an uploaded sample', file_get_contents("$oarHome/releases/v1.0.0/storage/uploads/sample-1.pdf"), 'v1.0.0 still finds them');
    assert_same(false, file_exists("$account/app"), 'the code left the account folder');
    assert_true(is_file("$account/cron/worker.php"), 'the old cron job keeps working');
    assert_same(false, file_exists("$web/oil-report-setup.php"), 'the setup file deleted itself');
    assert_same(false, file_exists($web.'/'.basename($v110)), 'and the zip');
    assert_contains("define('OAR_HOME'", (string) file_get_contents("$web/index.php"));

    // The old cron job runs the new cron.php, which leaves the database alone until the update is finished.
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg("$account/cron/worker.php").' 2>&1', $output, $status);
    assert_same(0, $status, 'old cron job: '.implode("\n", $output));

    // ---- Sign in and finish -----------------------------------------------
    $page = $browser->get($finishLink);
    assert_contains('Sign in to continue', $page['body']);
    $page = admin_login($browser, 'admin@example.com', 'ChangeMe!2026');
    assert_contains('Change', $page['body'], 'the seeded admin must change the password first');
    $password = 'A-much-longer-password-'.bin2hex(random_bytes(3));
    $page = $browser->post('/account/password', ['current_password' => 'ChangeMe!2026', 'new_password' => $password, 'confirm_password' => $password]);
    assert_contains('Oil Analysis is now running v1.1.0', $page['body'], 'signing in led back to the finish step');
    assert_same(false, is_file("$oarHome/update-pending.php"));
    assert_same(1, count(glob("$oarHome/backups/*-v1.0.0-before-v1.1.0.sql.gz")), 'the database was backed up');
    assert_same('0001_initial_schema', $pdo->query('SELECT migration FROM schema_migrations')->fetchColumn());

    assert_same(1, preg_match('#class="recovery-key mono">([A-Z0-9-]{29})<#', $page['body'], $match), 'the recovery key is shown once');
    $recoveryKey = $match[1];
    assert_contains('v1.0.0', $page['body']);
    assert_contains('Only from the recovery page', $page['body'], 'v1.0.0 has no Update Manager');
    assert_same(0, preg_match('#class="recovery-key#', $browser->get('/settings/updates')['body']), 'only once');

    // Maintenance mode answers "being updated" except on the update pages.
    oar_go_down($oarHome);
    assert_same(503, $browser->get('/reports')['status']);
    assert_same(200, $browser->get('/settings/updates')['status']);
    oar_bring_up($oarHome);

    // ---- Check for updates and connect GitHub -----------------------------
    $github = fake_github($dir, $releases);
    change_config("$oarHome/shared/config.php", function (array $config) use ($github): array {
        $config['updates'] = ['api_url' => $github];

        return $config;
    });
    build_release_zip('v1.1.1', $releases);

    $browser->get('/settings/updates');
    $page = $browser->post('/settings/updates/check');
    assert_contains('Checked for updates just now', $page['body']);
    assert_contains('v1.1.1 is available', $page['body']);
    assert_contains('Notes for v1.1.1', $page['body']);
    assert_contains('Oil Analysis v1.1.1 is available', $browser->get('/')['body'], 'administrators see it on every page');

    $page = $browser->post('/settings/updates/token', ['token' => 'wrong-token']);
    assert_contains('did not accept this token', $page['body']);
    $page = $browser->post('/settings/updates/token', ['token' => 'good-token']);
    assert_contains('GitHub token saved', $page['body']);
    assert_same('good-token', oar_read_php("$oarHome/shared/github-token.php")['token']);

    // cron.php checks GitHub once an hour and runs the worker.
    @unlink("$oarHome/update-check.php");
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg("$oarHome/cron.php").' 2>&1', $output, $status);
    assert_same(0, $status, 'cron.php: '.implode("\n", $output));
    assert_same('v1.1.1', oar_read_php("$oarHome/update-check.php")['release']['version'], 'cron.php checked GitHub');

    // ---- Install v1.1.1 ---------------------------------------------------
    $page = $browser->post('/settings/updates/install', ['version' => 'v1.1.1']);
    assert_contains('Oil Analysis is now running v1.1.1', $page['body']);
    assert_same('v1.1.1', oar_read_php("$oarHome/current.php"));
    assert_same(false, oar_is_down($oarHome));
    assert_same("oil-report-v1.1.1.zip.sha256 no-token\noil-report-v1.1.1.zip no-token\n", file_get_contents("$releases/downloads.log"),
        'the token is never sent to the storage host');
    assert_same(['v1.1.1', 'v1.1.0', 'v1.0.0'], oar_installed_releases($oarHome));
    assert_contains('Oil Analysis Reporting Platform v1.1.1', $browser->get('/')['body']);
    $history = oar_read_php("$oarHome/update-history.php");
    assert_same(['update', 'v1.1.0', 'v1.1.1'], [$history[0]['type'], $history[0]['from'], $history[0]['to']]);

    // ---- Switch back to v1.1.0, with the database --------------------------
    $pdo->exec("INSERT INTO clients (name) VALUES ('Added on v1.1.1')");
    $browser->get('/settings/updates');
    $page = $browser->post('/settings/updates/rollback', ['version' => 'v1.1.0', 'mode' => 'database']);
    assert_contains('now running v1.1.0, with the database as that version left it', $page['body']);
    assert_same('v1.1.0', oar_read_php("$oarHome/current.php"));
    assert_same('0', (string) $pdo->query("SELECT COUNT(*) FROM clients WHERE name = 'Added on v1.1.1'")->fetchColumn(), 'the database went back too');

    $page = $browser->post('/settings/updates/rollback', ['version' => 'v1.0.0', 'mode' => 'code']);
    assert_contains('has no Update Manager', $page['body'], 'switching to a version that cannot update again is refused');

    // ---- A release whose database change fails is undone ------------------
    unlink("$releases/oil-report-v1.1.1.zip");
    build_release_zip('v1.1.2', $releases, function (string $stage): void {
        file_put_contents("$stage/database/migrations/0002_broken.php", "<?php\nreturn static function (App\\Updates\\Migrator \$db): void {\n"
            ."    \$db->exec('CREATE TABLE broken_marker (id INT PRIMARY KEY)');\n    throw new RuntimeException('Deliberately broken.');\n};\n");
    });
    $browser->post('/settings/updates/check');
    $page = $browser->post('/settings/updates/install', ['version' => 'v1.1.2']);
    assert_contains('The update was undone, so nothing changed', $page['body']);
    assert_contains('Deliberately broken', $page['body']);
    assert_same('v1.1.0', oar_read_php("$oarHome/current.php"));
    assert_same('0', (string) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'broken_marker'")->fetchColumn(),
        'the database was restored');
    assert_same(false, oar_is_down($oarHome));
    $page = $browser->get('/settings/updates');
    assert_contains('The update to v1.1.2 was undone and the database restored', $page['body']);
    assert_same(false, is_dir("$oarHome/releases/v1.1.2"), 'the failed version was removed');
    $page = $browser->post('/settings/updates/dismiss');
    assert_same(0, substr_count($page['body'], 'was undone'), 'dismissed');

    // ---- A release that crashes on start is undone by the front door -------
    unlink("$releases/oil-report-v1.1.2.zip");
    build_release_zip('v1.1.3', $releases, function (string $stage): void {
        $http = (string) file_get_contents("$stage/app/http.php");
        file_put_contents("$stage/app/http.php", str_replace("require __DIR__ . '/bootstrap.php';", "require __DIR__ . '/bootstrap.php';\noar_this_function_does_not_exist();", $http));
    });
    $browser->post('/settings/updates/check');
    $page = $browser->post('/settings/updates/install', ['version' => 'v1.1.3']);
    assert_contains('The update to v1.1.3 was undone', $page['body']);
    assert_contains('could not start', $page['body']);
    assert_same('v1.1.0', oar_read_php("$oarHome/current.php"));
    assert_same(false, oar_is_down($oarHome));
    assert_same(false, is_file("$oarHome/update-pending.php"));
    $browser->post('/settings/updates/dismiss');

    // ---- The recovery page ------------------------------------------------
    $recovery = new Browser($site);
    assert_contains('Recovery key', $recovery->get('/recovery.php')['body']);
    assert_contains('not correct', $recovery->post('/recovery.php', ['key' => 'WRONG', 'version' => 'v1.0.0'])['body']);
    $page = $recovery->post('/recovery.php', ['key' => strtolower($recoveryKey), 'version' => 'v1.0.0']);
    assert_contains('Oil Analysis now runs v1.0.0', $page['body']);
    $page = $browser->get('/');
    assert_contains('Dashboard', $page['body'], 'v1.0.0 runs again, with the same session and data');
    assert_same(0, substr_count($page['body'], 'Oil Analysis Reporting Platform v'), 'it is the old code');
    $page = $recovery->post('/recovery.php', ['key' => $recoveryKey, 'version' => 'v1.1.0']);
    assert_contains('Oil Analysis now runs v1.1.0', $page['body']);
    assert_contains('Oil Analysis Reporting Platform v1.1.0', $browser->get('/')['body']);

    // ---- Upgrade with the setup file (when the Updates page can't be used) --
    $v114 = build_release_zip('v1.1.4', $dir);
    copy($v114, "$web/".basename($v114));
    copy(OAR_TEST_ROOT.'/installer/oil-report-setup.php', "$web/oil-report-setup.php");
    assert_contains('This will upgrade it', $browser->get('/oil-report-setup.php')['body']);
    $page = $browser->post('/oil-report-setup.php');
    assert_same(1, preg_match('#/settings/updates/finish\?token=([0-9a-f]{40})#', $page['body'], $match));
    $page = $browser->get("/settings/updates/finish?token={$match[1]}");
    assert_contains('Oil Analysis is now running v1.1.4', $page['body']);
    assert_same(3, count(oar_installed_releases($oarHome)), 'only the last 3 versions are kept');
    assert_true(is_dir("$oarHome/releases/v1.1.0"), 'including the one just left');
});

test('the setup file installs a new site with its first administrator', function () {
    if (! function_exists('curl_init')) {
        skip('The curl extension is needed.');
    }
    [$db, $pdo] = fresh_database('fresh');
    $dir = temp_dir('fresh');
    $web = "$dir/home/v/public_html";
    $oarHome = "$dir/home/v/oil-report";
    mkdir($web, 0755, true);

    $zip = build_release_zip('v1.1.0', $dir);
    copy($zip, "$web/".basename($zip));
    copy("$zip.sha256", "$web/".basename($zip).'.sha256');
    copy(OAR_TEST_ROOT.'/installer/oil-report-setup.php', "$web/oil-report-setup.php");
    $site = start_server($web, web_router($dir), "$dir/web.log");
    $browser = new Browser($site);

    assert_contains('First administrator', $browser->get('/oil-report-setup.php')['body']);
    $form = ['home' => $oarHome, 'db_host' => $db['host'], 'db_port' => (string) $db['port'], 'db_name' => $db['name'],
        'db_user' => $db['user'], 'db_pass' => $db['pass'], 'admin_name' => 'Kees Admin', 'admin_email' => 'Admin@Example.org',
        'admin_password' => 'short', 'openai_key' => 'sk-test'];
    assert_contains('at least 12 characters', $browser->post('/oil-report-setup.php', $form)['body']);
    $form['admin_password'] = 'A-long-enough-password';
    $page = $browser->post('/oil-report-setup.php', $form);
    assert_contains('v1.1.0 is installed in', $page['body']);
    assert_contains("$oarHome/cron.php", $page['body'], 'the cron job is shown');

    $config = oar_config($oarHome);
    assert_same('sk-test', $config['openai']['api_key']);
    assert_same(64, strlen($config['app']['key']));
    // The test server speaks plain http.
    change_config("$oarHome/shared/config.php", function (array $config): array {
        $config['security']['force_https'] = false;

        return $config;
    });

    $page = admin_login($browser, 'admin@example.org', 'A-long-enough-password');
    assert_contains('Dashboard', $page['body'], 'the new administrator can sign in straight away');
    assert_contains('Oil Analysis Reporting Platform v1.1.0', $page['body']);
    assert_same('0', (string) $pdo->query("SELECT COUNT(*) FROM users WHERE email = 'admin@example.com'")->fetchColumn(), 'no default password left');

    $page = $browser->get('/settings/updates');
    assert_contains('Save your recovery key', $page['body']);
    assert_contains('v1.1.0', $page['body']);

    // Settings → Report letterhead, and the sample report it previews (the print view: this stand-in has no mPDF).
    $page = $browser->get('/settings');
    assert_contains('Report letterhead', $page['body']);
    assert_contains('data:image/jpeg;base64,', $page['body'], 'the standard letterhead is shown');
    $page = $browser->post('/settings', ['report_company' => 'Acme Lubrication', 'report_phone' => '011 000 0000', 'report_address' => '',
        'report_email' => '', 'report_website' => '', 'report_disclaimer' => '', 'report_prefix' => 'OA', 'ai_model' => 'gpt-4o', 'require_review' => '1']);
    assert_contains('Settings saved', $page['body']);
    $preview = $browser->get('/settings/letterhead/preview')['body'];
    assert_contains('Oil analysis report', $preview);
    assert_contains('Acme Lubrication', $preview);
    assert_contains('Tel 011 000 0000', $preview);
    assert_contains('info@iiso.co.za', $preview, 'empty fields use the standard details');

    // Settings → AI for reading lab reports: a saved key is never shown again, and an empty field keeps it.
    $browser->get('/settings');
    $page = $browser->post('/settings', ['ai_provider' => 'anthropic', 'anthropic_api_key' => 'sk-ant-secret-test-key',
        'anthropic_model' => 'claude-sonnet-5-5', 'report_prefix' => 'OA', 'require_review' => '1']);
    assert_contains('Settings saved', $page['body']);
    assert_same(0, substr_count($page['body'], 'sk-ant-secret-test-key'), 'the key is not shown back');
    assert_contains('Saved. Leave empty to keep it.', $page['body']);
    assert_contains('value="claude-sonnet-5-5" selected', $page['body']);
    $browser->post('/settings', ['ai_provider' => 'anthropic', 'anthropic_api_key' => '', 'report_prefix' => 'OA', 'require_review' => '1']);
    assert_same('sk-ant-secret-test-key', (string) $pdo->query("SELECT value FROM settings WHERE key_name = 'anthropic_api_key'")->fetchColumn(),
        'saving with the field empty keeps the key');
    assert_same('anthropic', (string) $pdo->query("SELECT value FROM settings WHERE key_name = 'ai_provider'")->fetchColumn());
});
