<?php
declare(strict_types=1);

/**
 * Application bootstrap.
 * Loaded by public_html/index.php and by cron/worker.php.
 */

define('APP_PATH',  __DIR__);
define('BASE_PATH', dirname(__DIR__));

// ---------------------------------------------------------------------
// Config
//
// On the server each version lives in OAR_HOME/releases/<version>, started
// by the front door or cron.php, which define OAR_HOME. Settings and stored
// files live in OAR_HOME/shared, so they survive updates and rollbacks.
// ---------------------------------------------------------------------
$configFile = defined('OAR_HOME') ? OAR_HOME . '/shared/config.php' : APP_PATH . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit(defined('OAR_HOME')
        ? 'Configuration missing: shared/config.php in the private folder.'
        : 'Configuration missing. Copy app/config.sample.php to app/config.php.');
}
$config = require $configFile;

if (defined('OAR_HOME')) {
    $shared = OAR_HOME . '/shared/storage';
    $config['paths'] = array_merge($config['paths'] ?? [], [
        'storage'    => $shared,
        'uploads'    => $shared . '/uploads',
        'reports'    => $shared . '/reports',
        'letterhead' => $shared . '/letterhead',
        'logs'       => $shared . '/logs',
        'sessions'   => $shared . '/sessions',
    ]);
}

// ---------------------------------------------------------------------
// Errors: log everything, display nothing in production
// ---------------------------------------------------------------------
$logDir = $config['paths']['logs'];
if (!is_dir($logDir)) {
    @mkdir($logDir, 0750, true);
}
ini_set('log_errors', '1');
ini_set('error_log', $logDir . '/php-error.log');
error_reporting(E_ALL);
ini_set('display_errors', $config['app']['debug'] ? '1' : '0');

date_default_timezone_set($config['app']['timezone'] ?? 'UTC');

// ---------------------------------------------------------------------
// PSR-4-ish autoloader for App\*
// ---------------------------------------------------------------------
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = APP_PATH . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// Optional Composer autoloader (pdfparser / mpdf / otphp)
$composer = BASE_PATH . '/vendor/autoload.php';
if (is_file($composer)) {
    require $composer;
}

// ---------------------------------------------------------------------
// Container-lite: share config + PDO
// ---------------------------------------------------------------------
\App\Core\Config::load($config);
