<?php

/*
 * Oil Analysis setup.
 *
 * Upload this file and an oil-report-vX.Y.Z.zip release (plus its .sha256
 * file) into the site's web folder (public_html), then open
 * https://<your site>/oil-report-setup.php. Don't extract the zip.
 *
 * It works in one of three ways, chosen by what it finds:
 *
 * - Move an existing site (once, from v1.0.0): the old files above the web
 *   folder (app/, cron/, database/, vendor/) become the release "v1.0.0" in a
 *   private folder. config.php and storage/ (uploads, reports, letterheads)
 *   move to the private folder's shared/ folder, the new version is unpacked
 *   next to the old one and switched on, and Oil Analysis finishes the update
 *   when an administrator signs in. If that fails, it switches back by itself.
 * - Upgrade: the site already uses the release layout (for example the
 *   Update Manager can't run). The new version is added and switched on.
 * - First install: nothing is installed yet. It asks for the database and
 *   the first administrator, creates the tables and switches the site on.
 *
 * This is plain PHP on purpose: it runs before the new version exists on the
 * server. The Update Manager also loads it (with OAR_SETUP_LIBRARY defined)
 * to reuse oar_setup_unpack() and oar_setup_publish().
 *
 * Keep it free of PHP features newer than 8.1.
 */

declare(strict_types=1);

const OAR_SETUP_MIN_PHP = '8.1.0';
const OAR_SETUP_RELEASE_PATTERN = '/^v[0-9A-Za-z.\-]+$/';
const OAR_SETUP_ZIP_PREFIX = 'oil-report-';

/**
 * What a v1.0.0 installation keeps next to the web folder. Only these are
 * moved (storage/ separately); anything else there is left where it is.
 */
const OAR_SETUP_LEGACY_ENTRIES = ['app', 'cron', 'database', 'vendor', 'composer.json', 'composer.lock'];

/**
 * The tables a working installation has.
 */
const OAR_SETUP_CORE_TABLES = ['clients', 'users', 'password_resets', 'assets', 'samples', 'jobs', 'reports', 'limits', 'settings', 'audit_log', 'rate_limits'];

/**
 * Release zips found in the web folder.
 *
 * @return list<string>
 */
function oar_setup_find_zips(string $webDir): array
{
    return glob($webDir.'/'.OAR_SETUP_ZIP_PREFIX.'v*.zip') ?: [];
}

/**
 * Suggest a private folder: "oil-report" in the hosting account's home folder.
 */
function oar_setup_default_home(string $webDir): string
{
    $home = null;
    if (str_contains($webDir, '/domains/')) {
        // DirectAdmin: /home/<user>/domains/<domain>/public_html/...
        $home = substr($webDir, 0, (int) strpos($webDir, '/domains/'));
    }
    if (! $home && function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
        $home = posix_getpwuid(posix_geteuid())['dir'] ?? null;
    }
    if (! $home && getenv('HOME')) {
        $home = getenv('HOME');
    }

    return rtrim($home ?: dirname($webDir), '/').'/oil-report';
}

/**
 * Why this private folder can't be used, or null if it can.
 */
function oar_setup_check_home(string $home, string $webDir, ?string $legacyRoot = null): ?string
{
    if (! str_starts_with($home, '/') || str_contains($home, '..')) {
        return 'Enter a full folder path starting with "/".';
    }
    $home = rtrim($home, '/');
    if (str_starts_with($home.'/', rtrim($webDir, '/').'/')
        || preg_match('#/(public_html|private_html|www|htdocs)(/|$)#', $home)) {
        return 'That folder can be reached from the internet. Choose one outside your web folders.';
    }
    if ($legacyRoot !== null) {
        foreach (array_merge(OAR_SETUP_LEGACY_ENTRIES, ['storage', '']) as $entry) {
            $taken = rtrim($legacyRoot.'/'.$entry, '/');
            if ($home === $taken || str_starts_with($home.'/', $taken.'/') && $entry !== '') {
                return 'That folder is part of the existing installation. Choose a new folder, such as the suggested one.';
            }
        }
    }
    if (file_exists($home.'/current.php')) {
        return 'Oil Analysis is already installed in that folder.';
    }

    return null;
}

/**
 * The private folder of an existing installation, read from its front door.
 */
function oar_setup_existing_home(string $webDir): ?string
{
    $frontDoor = is_file($webDir.'/index.php') ? (string) file_get_contents($webDir.'/index.php') : '';
    if ($frontDoor !== '' && preg_match("/define\\('OAR_HOME', '([^']+)'\\);/", $frontDoor, $match)
        && is_file($match[1].'/current.php')) {
        return $match[1];
    }

    return null;
}

/**
 * The folder holding a v1.0.0 installation (app/, cron/, storage/ next to
 * the web folder), or null if there is none.
 */
function oar_setup_legacy_root(string $webDir): ?string
{
    $root = dirname($webDir);
    $frontDoor = is_file($webDir.'/index.php') ? (string) file_get_contents($webDir.'/index.php') : '';
    if (! str_contains($frontDoor, '/app/bootstrap.php') || str_contains($frontDoor, 'OAR_HOME')
        || ! is_file("$root/app/bootstrap.php") || ! is_dir("$root/app/Controllers")) {
        return null;
    }

    return $root;
}

function oar_setup_legacy_version(string $root): string
{
    $version = is_file("$root/VERSION") ? 'v'.ltrim(trim((string) file_get_contents("$root/VERSION")), 'v') : '';

    return preg_match(OAR_SETUP_RELEASE_PATTERN, $version) && $version !== 'v' ? $version : 'v1.0.0';
}

/**
 * The folders every release shares.
 */
function oar_setup_shared_dirs(string $home): void
{
    foreach (['releases', 'backups', 'updates', 'shared/storage/uploads', 'shared/storage/reports', 'shared/storage/letterhead',
        'shared/storage/logs', 'shared/storage/sessions', 'shared/storage/mpdf-tmp'] as $dir) {
        if (! is_dir("$home/$dir") && ! mkdir("$home/$dir", 0750, true)) {
            throw new RuntimeException("Could not create the folder $home/$dir. Check the permissions in DirectAdmin's File Manager.");
        }
    }
    foreach (["$home/.htaccess", "$home/shared/storage/.htaccess"] as $file) {
        if (! is_file($file)) {
            file_put_contents($file, "# This directory must never be web-reachable.\nRequire all denied\nDeny from all\n");
        }
    }
}

/**
 * Check the zip and unpack it into $home/releases/<version>. Returns the version.
 *
 * @throws RuntimeException with a message meant for the person installing
 */
function oar_setup_unpack(string $zipPath, string $home): string
{
    if (! class_exists(ZipArchive::class)) {
        throw new RuntimeException('The PHP "zip" extension is not enabled. Turn it on in DirectAdmin\'s PHP settings.');
    }

    // If the checksum file is present, make sure the zip is complete and unchanged.
    if (is_file($zipPath.'.sha256')) {
        $expected = strtok((string) file_get_contents($zipPath.'.sha256'), " \t\n");
        if (! hash_equals((string) $expected, (string) hash_file('sha256', $zipPath))) {
            throw new RuntimeException('The zip does not match its checksum: it is damaged or incomplete. Download and upload it again.');
        }
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        throw new RuntimeException('Could not open '.basename($zipPath).'. Download and upload it again.');
    }

    // Every entry must sit inside one "oil-report-vX.Y.Z/" folder, with no tricks like "../".
    $root = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        $first = explode('/', $name)[0];
        $root ??= $first;
        if ($first !== $root || str_starts_with($name, '/') || str_contains($name, '\\')
            || in_array('..', explode('/', $name), true)) {
            $zip->close();
            throw new RuntimeException('The zip contains unexpected files. Use a release downloaded from GitHub.');
        }
    }
    $version = str_starts_with((string) $root, OAR_SETUP_ZIP_PREFIX) ? substr((string) $root, strlen(OAR_SETUP_ZIP_PREFIX)) : '';
    if (! preg_match(OAR_SETUP_RELEASE_PATTERN, $version)) {
        $zip->close();
        throw new RuntimeException('This does not look like an Oil Analysis release zip.');
    }

    try {
        oar_setup_shared_dirs($home);
    } catch (RuntimeException $e) {
        $zip->close();
        throw $e;
    }

    $release = "$home/releases/$version";
    if (file_exists($release)) {
        $zip->close();
        throw new RuntimeException("$release already exists. Remove it in File Manager, then try again.");
    }
    $unpack = "$home/releases/.unpack-".bin2hex(random_bytes(4));
    if (! $zip->extractTo($unpack)) {
        $zip->close();
        oar_setup_delete_tree($unpack);
        throw new RuntimeException('Unpacking the zip failed. Check there is enough disk space.');
    }
    $zip->close();
    if (! is_file("$unpack/$root/app/bootstrap.php")) {
        oar_setup_delete_tree($unpack);
        throw new RuntimeException('This does not look like an Oil Analysis release zip.');
    }
    rename("$unpack/$root", $release);
    rmdir($unpack);

    return $version;
}

/**
 * Write the server files from a release's stubs: tools.php and cron.php in
 * the private folder; the front door, recovery.php, .htaccess and the public
 * assets in the web folder. The stubs work with any release, so the newest
 * ones are always used.
 */
function oar_setup_publish(string $releaseDir, string $home, string $webDir): void
{
    $stubs = "$releaseDir/installer/stubs";
    $exportedHome = var_export($home, true);

    foreach (['tools.php' => 'tools.php.stub', 'cron.php' => 'cron.php.stub'] as $target => $stub) {
        copy("$stubs/$stub", "$home/$target.tmp");
        rename("$home/$target.tmp", "$home/$target");
    }
    foreach (['index.php' => 'index.php.stub', 'recovery.php' => 'recovery.php.stub'] as $target => $stub) {
        $contents = str_replace('{{OAR_HOME}}', $exportedHome, (string) file_get_contents("$stubs/$stub"));
        file_put_contents("$webDir/$target.tmp", $contents);
        rename("$webDir/$target.tmp", "$webDir/$target");
    }
    if (is_file("$releaseDir/public_html/.htaccess")) {
        copy("$releaseDir/public_html/.htaccess", "$webDir/.htaccess");
    }
    oar_setup_copy_public("$releaseDir/public_html", $webDir);

    foreach (["$home/tools.php", "$home/cron.php", "$webDir/index.php", "$webDir/recovery.php"] as $file) {
        clearstatcache(true, $file);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }
}

/**
 * Tables of a working installation that already exist in this database.
 *
 * @return list<string>
 */
function oar_setup_core_tables(PDO $pdo): array
{
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0);

    return array_values(array_intersect(OAR_SETUP_CORE_TABLES, $tables));
}

/**
 * First install of the release in $zipPath: settings file, tables, the first
 * administrator. Returns the installed version.
 *
 * @param  array{host: string, port: string, name: string, user: string, pass: string}  $db
 * @param  array{name: string, email: string, password: string}  $admin
 *
 * @throws RuntimeException with a message meant for the person installing
 */
function oar_setup_install(string $webDir, string $home, string $zipPath, string $appUrl, array $db, array $admin, string $openAiKey): string
{
    if (version_compare(PHP_VERSION, OAR_SETUP_MIN_PHP, '<')) {
        throw new RuntimeException('Oil Analysis needs PHP '.OAR_SETUP_MIN_PHP.' or newer; this site runs PHP '.PHP_VERSION.'. Change it in DirectAdmin.');
    }
    if ($error = oar_setup_check_home($home, $webDir)) {
        throw new RuntimeException($error);
    }
    $home = rtrim($home, '/');
    if (trim($admin['name']) === '' || ! filter_var($admin['email'], FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Enter the administrator\'s name and a valid email address.');
    }
    if (mb_strlen($admin['password']) < 12) {
        throw new RuntimeException('The administrator\'s password must be at least 12 characters.');
    }

    try {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], (int) $db['port'], $db['name']),
            $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    } catch (Throwable $e) {
        throw new RuntimeException('Could not connect to the database with these details: '.$e->getMessage());
    }
    if ($existing = oar_setup_core_tables($pdo)) {
        throw new RuntimeException('This database already has Oil Analysis tables ('.implode(', ', $existing).'). Use an empty database.');
    }

    $version = oar_setup_unpack($zipPath, $home);
    $release = "$home/releases/$version";
    require_once "$release/installer/stubs/tools.php.stub";
    require_once "$release/app/Updates/Migrator.php";

    $configFile = "$home/shared/config.php";
    $wroteConfig = false;
    try {
        if (! is_file($configFile)) {
            // The sample settings with this site's values filled in.
            $config = (static function (string $file) {
                return require $file;
            })("$release/app/config.sample.php");
            $config['app']['url'] = $appUrl;
            $config['app']['key'] = bin2hex(random_bytes(32));
            $config['db'] = ['host' => $db['host'], 'port' => (int) $db['port'], 'name' => $db['name'],
                'user' => $db['user'], 'pass' => $db['pass'], 'charset' => 'utf8mb4'];
            if (trim($openAiKey) !== '') {
                $config['openai']['api_key'] = trim($openAiKey);
            }
            $shared = "$home/shared/storage";
            $config['paths'] = ['storage' => $shared, 'uploads' => "$shared/uploads", 'reports' => "$shared/reports",
                'letterhead' => "$shared/letterhead", 'logs' => "$shared/logs", 'sessions' => "$shared/sessions"];
            $body = "<?php\n\n// Oil Analysis settings, shared by every installed version. Written by the setup file.\n\nreturn "
                .var_export($config, true).";\n";
            if (file_put_contents($configFile, $body) === false) {
                throw new RuntimeException("Could not write $configFile.");
            }
            @chmod($configFile, 0600);
            $wroteConfig = true;
        }

        (new \App\Updates\Migrator($pdo, "$release/database"))->run();

        // The seed's administrator becomes the person installing.
        $pdo->prepare("UPDATE users SET email = ?, full_name = ?, password_hash = ?, must_change_pw = 0
                        WHERE email = 'admin@example.com' AND role = 'admin'")
            ->execute([strtolower(trim($admin['email'])), trim($admin['name']), password_hash($admin['password'], PASSWORD_DEFAULT)]);

        oar_setup_publish($release, $home, $webDir);
        oar_switch($home, $version);
    } catch (Throwable $e) {
        // Leave the database and folder as they were, so the setup can simply be tried again.
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach (array_merge(oar_setup_core_tables($pdo), ['schema_migrations']) as $table) {
                $pdo->exec("DROP TABLE IF EXISTS `$table`");
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        } catch (Throwable) {
        }
        if ($wroteConfig) {
            @unlink($configFile);
        }
        oar_remove("$home/current.php");
        oar_setup_delete_tree($release);
        throw $e;
    }

    oar_remove($zipPath, $zipPath.'.sha256');

    return $version;
}

/**
 * Upgrade an existing installation to the release in $zipPath, keeping all
 * data. Oil Analysis finishes the update (database changes, health check)
 * at /settings/updates/finish once an administrator signs in.
 *
 * @return array{from: string, to: string, token: string}
 *
 * @throws RuntimeException with a message meant for the person installing
 */
function oar_setup_upgrade(string $webDir, string $home, string $zipPath): array
{
    if (version_compare(PHP_VERSION, OAR_SETUP_MIN_PHP, '<')) {
        throw new RuntimeException('Oil Analysis needs PHP '.OAR_SETUP_MIN_PHP.' or newer; this site runs PHP '.PHP_VERSION.'. Change it in DirectAdmin.');
    }
    $from = (string) (require "$home/current.php");
    if (is_file("$home/update-pending.php")) {
        throw new RuntimeException('Another update is still being finished. Sign in and open Settings → Updates.');
    }

    $version = oar_setup_unpack($zipPath, $home);
    if (version_compare(ltrim($version, 'v'), ltrim($from, 'v'), '<=')) {
        oar_setup_delete_tree("$home/releases/$version");
        throw new RuntimeException("This zip is $version, but $from is already running. Use a newer release.");
    }
    $release = "$home/releases/$version";
    require_once "$release/installer/stubs/tools.php.stub";

    $token = bin2hex(random_bytes(20));
    oar_setup_publish($release, $home, $webDir);
    oar_write_php("$home/update-pending.php", [
        'from' => $from,
        'to' => $version,
        'token' => $token,
        'backup' => null,
        'migrated' => false,
        // Time to sign in and finish; cron.php switches back after this.
        'until' => time() + 86400,
    ]);
    oar_switch($home, $version);

    oar_remove($zipPath, $zipPath.'.sha256');

    return ['from' => $from, 'to' => $version, 'token' => $token];
}

/**
 * Move a v1.0.0 installation (app/, cron/, storage/ next to the web folder)
 * to the release layout and switch to the release in $zipPath, keeping all
 * data.
 *
 * The old files become releases/<old version>, so the front door, cron.php
 * and recovery.php can switch back to it. config.php is copied, and
 * storage/ moved, to shared/; the old release's storage/ points there.
 *
 * @return array{from: string, to: string, token: string, root: string}
 *
 * @throws RuntimeException with a message meant for the person installing
 */
function oar_setup_migrate_legacy(string $webDir, string $home, string $zipPath): array
{
    if (version_compare(PHP_VERSION, OAR_SETUP_MIN_PHP, '<')) {
        throw new RuntimeException('Oil Analysis needs PHP '.OAR_SETUP_MIN_PHP.' or newer; this site runs PHP '.PHP_VERSION.'. Change it in DirectAdmin.');
    }
    $root = oar_setup_legacy_root($webDir);
    if ($root === null) {
        throw new RuntimeException('No existing installation found next to this folder.');
    }
    if (! is_file("$root/app/config.php")) {
        throw new RuntimeException("The existing installation has no $root/app/config.php, so its settings cannot be kept.");
    }
    if ($error = oar_setup_check_home($home, $webDir, $root)) {
        throw new RuntimeException($error);
    }
    $home = rtrim($home, '/');
    $from = oar_setup_legacy_version($root);
    $old = "$home/releases/$from";
    if (file_exists($old)) {
        throw new RuntimeException("$old already exists. Remove it in File Manager, then try again.");
    }

    $version = oar_setup_unpack($zipPath, $home);
    $release = "$home/releases/$version";
    if (version_compare(ltrim($version, 'v'), ltrim($from, 'v'), '<=')) {
        oar_setup_delete_tree($release);
        throw new RuntimeException("This zip is $version, but $from is already installed. Use a newer release.");
    }
    require_once "$release/installer/stubs/tools.php.stub";

    mkdir($old, 0755, true);
    $moved = [];
    $storageMoved = false;
    $wroteConfig = false;

    try {
        // The old version's web files, so it can still be switched back to.
        mkdir("$old/public_html", 0755, true);
        foreach (['index.php', '.htaccess'] as $file) {
            if (is_file("$webDir/$file")) {
                copy("$webDir/$file", "$old/public_html/$file");
            }
        }
        if (is_dir("$webDir/assets")) {
            oar_setup_copy_tree("$webDir/assets", "$old/public_html/assets");
        }

        // Move the old code into its release folder.
        foreach (OAR_SETUP_LEGACY_ENTRIES as $entry) {
            if (file_exists("$root/$entry") || is_link("$root/$entry")) {
                if (! rename("$root/$entry", "$old/$entry")) {
                    throw new RuntimeException("Could not move $root/$entry. Check its permissions in File Manager.");
                }
                $moved[] = $entry;
            }
        }

        // Settings and stored files are shared by every version from now on.
        if (! is_file("$home/shared/config.php")) {
            copy("$old/app/config.php", "$home/shared/config.php");
            @chmod("$home/shared/config.php", 0600);
            $wroteConfig = true;
        }
        if (is_dir("$root/storage") && ! is_link("$root/storage")) {
            oar_setup_delete_tree("$home/shared/storage");
            if (! rename("$root/storage", "$home/shared/storage")) {
                throw new RuntimeException('Could not move the stored files (storage/) to the private folder.');
            }
            $storageMoved = true;
        }
        oar_setup_shared_dirs($home);
        @unlink("$home/shared/storage/worker.lock");

        // The old version finds its files where they were.
        if (! @symlink("$home/shared/storage", "$old/storage")) {
            // No symbolic links on this host: give the old version its own copy.
            oar_setup_copy_tree("$home/shared/storage", "$old/storage");
        }

        // The old cron job (php <root>/cron/worker.php >> <root>/storage/logs/worker.log)
        // keeps working until it is replaced with the new one.
        if (! @symlink("$home/shared/storage", "$root/storage")) {
            mkdir("$root/storage/logs", 0750, true);
        }
        mkdir("$root/cron", 0750, true);
        file_put_contents("$root/cron/worker.php", "<?php\n\n// Oil Analysis moved to ".$home.".\n"
            ."// Change the cron job to: php ".$home."/cron.php\n\nrequire ".var_export("$home/cron.php", true).";\n");
        file_put_contents("$root/cron/.htaccess", "Require all denied\nDeny from all\n");

        oar_setup_publish($release, $home, $webDir);
        $token = bin2hex(random_bytes(20));
        oar_write_php("$home/update-pending.php", [
            'from' => $from,
            'to' => $version,
            'token' => $token,
            'backup' => null,
            'migrated' => false,
            // Time to sign in and finish; cron.php switches back after this.
            'until' => time() + 86400,
        ]);
        oar_switch($home, $version);
    } catch (Throwable $e) {
        // Put everything back where it was.
        oar_remove("$home/update-pending.php", "$home/current.php", "$root/cron/worker.php", "$root/cron/.htaccess");
        @rmdir("$root/cron");
        if (is_link("$root/storage")) {
            unlink("$root/storage");
        } elseif ($storageMoved && is_dir("$root/storage/logs")) {
            @rmdir("$root/storage/logs");
            @rmdir("$root/storage");
        }
        if (is_link("$old/storage")) {
            unlink("$old/storage");
        } else {
            oar_setup_delete_tree("$old/storage");
        }
        $stuck = [];
        if ($storageMoved && ! (! file_exists("$root/storage") && @rename("$home/shared/storage", "$root/storage"))) {
            $stuck[] = "$home/shared/storage → $root/storage";
        }
        foreach (array_reverse($moved) as $entry) {
            if (! @rename("$old/$entry", "$root/$entry")) {
                $stuck[] = "$old/$entry → $root/$entry";
            }
        }
        foreach (['index.php', '.htaccess'] as $file) {
            if (is_file("$old/public_html/$file")) {
                copy("$old/public_html/$file", "$webDir/$file");
            }
        }
        if (is_dir("$old/public_html/assets")) {
            oar_setup_copy_tree("$old/public_html/assets", "$webDir/assets");
        }
        if (is_file("$webDir/recovery.php") && str_contains((string) file_get_contents("$webDir/recovery.php"), "define('OAR_HOME'")) {
            unlink("$webDir/recovery.php");
        }
        oar_setup_delete_tree($release);
        if ($stuck) {
            // Never delete files that could not be moved back.
            throw new RuntimeException($e->getMessage().' Moving these back also failed, so move them by hand in File Manager: '
                .implode('; ', $stuck).'.', 0, $e);
        }
        if ($wroteConfig) {
            @unlink("$home/shared/config.php");
        }
        oar_setup_delete_tree($old);
        throw $e;
    }

    oar_remove($zipPath, $zipPath.'.sha256');

    return ['from' => $from, 'to' => $version, 'token' => $token, 'root' => $root];
}

/**
 * Copy a release's public files (assets/ ...) into the web folder.
 */
function oar_setup_copy_public(string $from, string $to): void
{
    if (! is_dir($from)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($items as $item) {
        $relative = substr($item->getPathname(), strlen($from) + 1);
        if (in_array($relative, ['index.php', '.htaccess'], true)) {
            continue;
        }
        $target = "$to/$relative";
        if ($item->isDir()) {
            is_dir($target) || mkdir($target, 0755, true);
        } else {
            copy($item->getPathname(), $target);
        }
    }
}

function oar_setup_copy_tree(string $from, string $to): void
{
    is_dir($to) || mkdir($to, 0755, true);
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($items as $item) {
        $target = $to.'/'.substr($item->getPathname(), strlen($from) + 1);
        if ($item->isDir()) {
            is_dir($target) || mkdir($target, 0755, true);
        } else {
            copy($item->getPathname(), $target);
        }
    }
}

function oar_setup_delete_tree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);

        return;
    }
    if (! is_dir($path)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($items as $item) {
        $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}

function oar_setup_page(string $body): void
{
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">',
    '<meta name="robots" content="noindex"><title>Oil Analysis setup</title><style>',
    'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f6f8fa;color:#0f1720;',
    'font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;padding:16px;box-sizing:border-box}',
    'main{width:100%;max-width:34rem;background:#fff;border:1px solid #d5dce4;border-top:3px solid #c8791a;border-radius:6px;padding:24px;box-sizing:border-box}',
    'h1{margin:0 0 16px;font-size:1.25rem;text-align:center}h2{font-size:1rem;margin:20px 0 0}',
    'label{display:block;font-size:14px;font-weight:600;margin:12px 0 4px}',
    'input{width:100%;box-sizing:border-box;padding:10px;border-radius:4px;border:1px solid #d5dce4;background:#fff;color:#0f1720;font:15px monospace}',
    'button,a.button{display:block;width:100%;margin-top:16px;padding:12px;border:0;border-radius:4px;background:#0f1720;color:#fff;font-weight:600;',
    'text-align:center;text-decoration:none;cursor:pointer;font-size:16px;box-sizing:border-box}',
    '.error{background:#fbecea;border:1px solid #eec4bf;color:#8c251b;padding:8px 12px;border-radius:4px}',
    'small{color:#5b6b7c}code{color:#8a5210;overflow-wrap:anywhere}pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f6f8fa;border:1px solid #e8edf2;',
    'padding:8px;border-radius:4px;font-size:13px}ul{padding-left:20px}</style></head><body><main><h1>Oil Analysis</h1>',
    $body, '</main></body></html>';
}

if (defined('OAR_SETUP_LIBRARY')) {
    return;
}

header('Cache-Control: no-store');
header('X-Frame-Options: DENY');

$webDir = __DIR__;
$zips = oar_setup_find_zips($webDir);
$e = fn (string $value): string => htmlspecialchars($value, ENT_QUOTES);
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

if (count($zips) !== 1) {
    oar_setup_page('<p class="error">'.(count($zips) === 0
        ? 'No release zip found. Upload <code>'.OAR_SETUP_ZIP_PREFIX.'vX.Y.Z.zip</code> into this folder next to this file, then reload.'
        : 'More than one release zip is in this folder. Delete all but the one you want to install, then reload.').'</p>');

    return;
}

$finishLink = fn (string $token): string => '<a class="button" href="/settings/updates/finish?token='.$e($token).'">Sign in and finish the update</a>';
$cronLine = fn (string $home): string => '<pre>/usr/local/bin/php '.$e($home).'/cron.php &gt;&gt; '.$e($home).'/shared/storage/logs/worker.log 2&gt;&amp;1</pre>';
$existingHome = oar_setup_existing_home($webDir);
$legacyRoot = $existingHome ? null : oar_setup_legacy_root($webDir);
$home = $existingHome ?? (string) ($_POST['home'] ?? oar_setup_default_home($webDir));
$error = null;

// Upgrade: the release layout is already in place.
if ($existingHome) {
    if ($isPost) {
        try {
            $upgrade = oar_setup_upgrade($webDir, $existingHome, $zips[0]);
            @unlink(__FILE__);
            oar_setup_page('<p>'.$e($upgrade['to']).' is unpacked next to '.$e($upgrade['from']).' and switched on. '
                .'This setup file and the zip have been deleted.</p><p>Sign in as an administrator to finish the update: '
                .'the database is backed up, changes are applied and the site checks itself. If anything is wrong, it switches back to '.$e($upgrade['from']).'.</p>'
                .$finishLink($upgrade['token']));

            return;
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }
    }

    $current = (string) (require $existingHome.'/current.php');
    oar_setup_page(
        '<p>Oil Analysis '.$e($current).' is installed in <code>'.$e($existingHome).'</code>. '
        .'This will upgrade it with <code>'.$e(basename($zips[0])).'</code>, keeping all your data and accounts.</p>'
        .($error ? '<p class="error">'.$e($error).'</p>' : '')
        .'<form method="post"><button>Upgrade</button></form>'
    );

    return;
}

// Move a v1.0.0 installation (code next to the web folder) to the release layout.
if ($legacyRoot) {
    $legacyVersion = oar_setup_legacy_version($legacyRoot);
    if ($isPost) {
        try {
            $moved = oar_setup_migrate_legacy($webDir, $home, $zips[0]);
            @unlink(__FILE__);
            $home = rtrim($home, '/');
            oar_setup_page('<p>Done. The old version '.$e($moved['from']).' was moved to <code>'.$e($home.'/releases/'.$moved['from']).'</code>, '
                .'your settings and stored files (uploads, reports, letterheads) to <code>'.$e($home.'/shared').'</code>, and '.$e($moved['to']).' is switched on. '
                .'This setup file and the zip have been deleted.</p>'
                .'<p>Sign in as an administrator to finish the update: the database is backed up, changes are applied and the site checks itself. '
                .'If anything is wrong, it switches back to '.$e($moved['from']).'.</p>'
                .'<h2>Then change the cron job</h2>'
                .'<p><small>In DirectAdmin → Cron Jobs, replace the old <code>cron/worker.php</code> job with this one. The old job keeps working until you do.</small></p>'
                .$cronLine($home)
                .$finishLink($moved['token']));

            return;
        } catch (Throwable $exception) {
            $error = $exception->getMessage();
        }
    }

    oar_setup_page(
        '<p>Oil Analysis '.$e($legacyVersion).' is installed in <code>'.$e($legacyRoot).'</code>. '
        .'This moves it to a private folder of its own and installs <code>'.$e(basename($zips[0])).'</code> next to it, '
        .'keeping all your data, accounts, uploads and reports. From then on, updates are installed from Settings → Updates.</p>'
        .'<p><small>Take a backup of the site and the database in DirectAdmin first.</small></p>'
        .($error ? '<p class="error">'.$e($error).'</p>' : '')
        .'<form method="post"><label for="home">Private folder</label>'
        .'<input id="home" name="home" value="'.$e($home).'" required>'
        .'<p><small>Every version, the settings and the stored files go here, where they can never be downloaded. The suggestion is usually right.</small></p>'
        .'<button>Move and upgrade</button></form>'
    );

    return;
}

// First install.
$db = [
    'host' => (string) ($_POST['db_host'] ?? 'localhost'),
    'port' => (string) ($_POST['db_port'] ?? '3306'),
    'name' => (string) ($_POST['db_name'] ?? ''),
    'user' => (string) ($_POST['db_user'] ?? ''),
    'pass' => (string) ($_POST['db_pass'] ?? ''),
];
$admin = [
    'name' => (string) ($_POST['admin_name'] ?? ''),
    'email' => (string) ($_POST['admin_email'] ?? ''),
    'password' => (string) ($_POST['admin_password'] ?? ''),
];
if ($isPost) {
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    try {
        if (! preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
            throw new RuntimeException('Could not tell this site\'s address.');
        }
        $installed = oar_setup_install($webDir, $home, $zips[0], 'https://'.$host, $db, $admin, (string) ($_POST['openai_key'] ?? ''));
        @unlink(__FILE__);
        $home = rtrim($home, '/');
        oar_setup_page('<p>'.$e($installed).' is installed in <code>'.$e($home).'</code> and the database tables are created. '
            .'This setup file and the zip have been deleted.</p>'
            .'<h2>Add the cron job</h2>'
            .'<p><small>Nothing is analysed until it runs. In DirectAdmin → Cron Jobs, add this job to run every minute:</small></p>'
            .$cronLine($home)
            .'<p><small>Other settings, such as the OpenAI key, are in <code>'.$e($home).'/shared/config.php</code>.</small></p>'
            .'<a class="button" href="/login">Sign in</a>');

        return;
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}

$field = fn (string $name, string $label, string $value, string $type = 'text', bool $required = true): string => '<label for="'.$name.'">'.$label.'</label>'
    .'<input id="'.$name.'" name="'.$name.'" type="'.$type.'" value="'.$e($value).'"'.($required ? ' required' : '').'>';

oar_setup_page(
    '<p>This will install <code>'.$e(basename($zips[0])).'</code>.</p>'
    .($error ? '<p class="error">'.$e($error).'</p>' : '')
    .'<form method="post" autocomplete="off">'
    .$field('home', 'Private folder', $home)
    .'<p><small>The code, settings and stored files go here, outside the web folder. The suggestion is usually right.</small></p>'
    .'<h2>Database</h2>'
    .$field('db_host', 'Database host', $db['host'])
    .$field('db_port', 'Database port', $db['port'])
    .$field('db_name', 'Database name', $db['name'])
    .$field('db_user', 'Database user', $db['user'])
    .$field('db_pass', 'Database password', '', 'password', false)
    .'<p><small>Create an empty database and its user in DirectAdmin → MySQL Management first.</small></p>'
    .'<h2>First administrator</h2>'
    .$field('admin_name', 'Full name', $admin['name'])
    .$field('admin_email', 'Email address', $admin['email'], 'email')
    .$field('admin_password', 'Password (at least 12 characters)', '', 'password')
    .'<h2>OpenAI</h2>'
    .$field('openai_key', 'API key (optional, can be added later)', '', 'password', false)
    .'<button>Install</button></form>'
);
