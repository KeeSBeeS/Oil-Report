<?php
declare(strict_types=1);

/*
 * Test runner: php tests/run.php [filter]
 *
 * Plain PHP, no test framework. Each file in tests/cases/ calls test().
 *
 * Tests that need MySQL run when these are set (the release workflow sets them):
 *   OAR_TEST_MYSQL_HOST, OAR_TEST_MYSQL_PORT, OAR_TEST_MYSQL_DATABASE,
 *   OAR_TEST_MYSQL_USERNAME, OAR_TEST_MYSQL_PASSWORD
 * The user must be allowed to create and drop databases named after
 * OAR_TEST_MYSQL_DATABASE with a suffix.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (! (error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('OAR_TEST_ROOT', dirname(__DIR__));

/** @var array<string, callable> $tests */
$tests = [];
$skipped = [];

function test(string $name, callable $body): void
{
    $GLOBALS['tests'][$name] = $body;
}

final class SkipTest extends RuntimeException
{
}

function skip(string $why): never
{
    throw new SkipTest($why);
}

function assert_true(mixed $value, string $message = 'Expected true'): void
{
    if ($value !== true) {
        throw new RuntimeException($message.' (got '.var_export($value, true).')');
    }
}

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($message !== '' ? $message.': ' : '')
            .'expected '.var_export($expected, true).', got '.var_export($actual, true));
    }
}

function assert_contains(string $needle, string $haystack, string $message = ''): void
{
    if (! str_contains($haystack, $needle)) {
        throw new RuntimeException(($message !== '' ? $message.': ' : '')."expected to find '$needle' in:\n"
            .mb_substr(trim(strip_tags($haystack)), 0, 1500));
    }
}

function assert_throws(callable $body, string $messagePart = ''): void
{
    try {
        $body();
    } catch (Throwable $e) {
        if ($messagePart !== '' && ! str_contains($e->getMessage(), $messagePart)) {
            throw new RuntimeException("Expected an error containing '$messagePart', got: ".$e->getMessage());
        }

        return;
    }
    throw new RuntimeException('Expected an error, but none was thrown.');
}

/**
 * A fresh, empty temporary folder, removed after the run.
 */
function temp_dir(string $name): string
{
    $dir = sys_get_temp_dir().'/oar-test-'.$name.'-'.bin2hex(random_bytes(4));
    mkdir($dir, 0755, true);
    $GLOBALS['temp_dirs'][] = $dir;

    return realpath($dir);
}

function remove_tree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);

        return;
    }
    if (! is_dir($path)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}

/**
 * MySQL settings for tests, or null when none are configured.
 *
 * @return array{host: string, port: int, name: string, user: string, pass: string}|null
 */
function mysql_settings(): ?array
{
    if (! getenv('OAR_TEST_MYSQL_DATABASE')) {
        return null;
    }

    return [
        'host' => getenv('OAR_TEST_MYSQL_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('OAR_TEST_MYSQL_PORT') ?: 3306),
        'name' => (string) getenv('OAR_TEST_MYSQL_DATABASE'),
        'user' => (string) getenv('OAR_TEST_MYSQL_USERNAME'),
        'pass' => (string) getenv('OAR_TEST_MYSQL_PASSWORD'),
    ];
}

/**
 * A new empty database for one test. Returns its settings and a connection.
 *
 * @return array{0: array{host: string, port: int, name: string, user: string, pass: string, charset: string}, 1: PDO}
 */
function fresh_database(string $suffix): array
{
    $settings = mysql_settings() ?? skip('No test MySQL configured (OAR_TEST_MYSQL_*).');
    $server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $settings['host'], $settings['port']),
        $settings['user'], $settings['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $name = $settings['name'].'_'.$suffix;
    $server->exec("DROP DATABASE IF EXISTS `$name`");
    $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $GLOBALS['temp_databases'][] = [$server, $name];
    $settings['name'] = $name;
    $settings['charset'] = 'utf8mb4';

    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $settings['host'], $settings['port'], $name),
        $settings['user'], $settings['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    return [$settings, $pdo];
}

define('BASE_PATH', OAR_TEST_ROOT);
define('APP_PATH', OAR_TEST_ROOT.'/app');
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = APP_PATH.'/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// mPDF and the PDF parser, when installed (composer install).
if (is_file(OAR_TEST_ROOT.'/vendor/autoload.php')) {
    require OAR_TEST_ROOT.'/vendor/autoload.php';
}

require_once OAR_TEST_ROOT.'/installer/stubs/tools.php.stub';
define('OAR_SETUP_LIBRARY', true);
require_once OAR_TEST_ROOT.'/installer/oil-report-setup.php';
require_once OAR_TEST_ROOT.'/app/Updates/Migrator.php';

foreach (glob(__DIR__.'/cases/*.php') ?: [] as $file) {
    require $file;
}

$filter = $argv[1] ?? '';
$failed = 0;
$passed = 0;
foreach ($tests as $name => $body) {
    if ($filter !== '' && ! str_contains($name, $filter)) {
        continue;
    }
    $started = microtime(true);
    try {
        $body();
        $passed++;
        printf("  ok    %s (%.1fs)\n", $name, microtime(true) - $started);
    } catch (SkipTest $e) {
        $skipped[] = $name;
        printf("  skip  %s: %s\n", $name, $e->getMessage());
    } catch (Throwable $e) {
        $failed++;
        printf("  FAIL  %s\n        %s\n        at %s:%d\n", $name, str_replace("\n", "\n        ", $e->getMessage()), $e->getFile(), $e->getLine());
    }
}

foreach (array_reverse($GLOBALS['cleanups'] ?? []) as $cleanup) {
    $cleanup();
}
foreach ($GLOBALS['temp_dirs'] ?? [] as $dir) {
    remove_tree($dir);
}
foreach ($GLOBALS['temp_databases'] ?? [] as [$server, $name]) {
    $server->exec("DROP DATABASE IF EXISTS `$name`");
}

printf("\n%d passed, %d failed, %d skipped\n", $passed, $failed, count($skipped));
exit($failed > 0 ? 1 : 0);
