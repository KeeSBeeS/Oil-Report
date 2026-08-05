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
// ---------------------------------------------------------------------
$configFile = APP_PATH . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Configuration missing. Copy app/config.sample.php to app/config.php.');
}
$config = require $configFile;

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

// ---------------------------------------------------------------------
// Overlay admin-editable settings (Settings page) on top of config.php.
// The DB is authoritative for these when set; config.php stays the fallback.
// Guarded so a fresh install (no DB / no settings table yet) still boots.
// ---------------------------------------------------------------------
(static function (): void {
    try {
        $rows = \App\Core\Database::select('SELECT key_name, value FROM settings');
    } catch (\Throwable $e) {
        return; // DB not ready - use config.php values only
    }

    $s = [];
    foreach ($rows as $r) {
        $s[$r['key_name']] = (string) $r['value'];
    }

    // Only overlay a value when the admin actually set something, so an empty
    // field never wipes out a working config.php fallback.
    $put = static function (string $dbKey, string $cfgKey) use ($s): void {
        if (isset($s[$dbKey]) && trim($s[$dbKey]) !== '') {
            \App\Core\Config::set($cfgKey, $s[$dbKey]);
        }
    };

    $put('ai_provider',      'ai.provider');
    $put('openai_api_key',   'openai.api_key');
    $put('openai_model',     'openai.model');
    $put('anthropic_api_key','anthropic.api_key');
    $put('anthropic_model',  'anthropic.model');

    $put('mail_method',      'mail.method');
    $put('mail_from_email',  'mail.from_email');
    $put('mail_from_name',   'mail.from_name');
    $put('smtp_host',        'mail.smtp.host');
    $put('smtp_user',        'mail.smtp.user');
    $put('smtp_pass',        'mail.smtp.pass');
    $put('smtp_encryption',  'mail.smtp.encryption');
    if (isset($s['smtp_port']) && $s['smtp_port'] !== '') {
        \App\Core\Config::set('mail.smtp.port', (int) $s['smtp_port']);
    }
    // Booleans are explicit (the checkbox always writes 0 or 1).
    if (isset($s['mail_enabled'])) {
        \App\Core\Config::set('mail.enabled', $s['mail_enabled'] === '1');
    }
})();
