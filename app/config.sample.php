<?php
/**
 * Copy this file to config.php and fill in your real values.
 * config.php is gitignored and MUST NOT be committed.
 *
 * On DirectAdmin this whole app/ directory lives ABOVE public_html,
 * so config.php is never web-reachable.
 */

return [

    // ---------------------------------------------------------------
    // Application
    // ---------------------------------------------------------------
    'app' => [
        'name'      => 'Oil Analysis Reports',
        'env'       => 'production',        // 'production' | 'development'
        'debug'     => false,               // NEVER true in production
        'url'       => 'https://reports.yourdomain.co.za',
        'timezone'  => 'Africa/Johannesburg',
        'key'       => 'CHANGE_ME_32_RANDOM_BYTES_BASE64', // bin2hex(random_bytes(32))
    ],

    // ---------------------------------------------------------------
    // Database (DirectAdmin: username is usually  dauser_dbuser)
    // ---------------------------------------------------------------
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'dauser_oilreport',
        'user'    => 'dauser_oilrep',
        'pass'    => 'YOUR_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],

    // ---------------------------------------------------------------
    // OpenAI
    // ---------------------------------------------------------------
    'openai' => [
        'api_key'      => 'sk-YOUR-KEY-HERE',
        'model'        => 'gpt-4o',
        'vision_model' => 'gpt-4o',      // used when the PDF is a scan
        'base_url'     => 'https://api.openai.com/v1',
        'timeout'      => 120,
        'max_tokens'   => 4000,
        'temperature'  => 0.2,
    ],

    // ---------------------------------------------------------------
    // Paths. Adjust BASE_PATH if your layout differs.
    // On a server set up with oil-report-setup.php these are ignored:
    // every version uses OAR_HOME/shared/storage.
    // ---------------------------------------------------------------
    'paths' => [
        'storage'    => dirname(__DIR__) . '/storage',
        'uploads'    => dirname(__DIR__) . '/storage/uploads',
        'reports'    => dirname(__DIR__) . '/storage/reports',
        'letterhead' => dirname(__DIR__) . '/storage/letterhead',
        'logs'       => dirname(__DIR__) . '/storage/logs',
        'sessions'   => dirname(__DIR__) . '/storage/sessions',
    ],

    // ---------------------------------------------------------------
    // Uploads
    // ---------------------------------------------------------------
    'upload' => [
        'max_bytes'      => 20 * 1024 * 1024,   // 20 MB
        'allowed_mime'   => ['application/pdf'],
        'max_per_hour'   => 40,                  // per user
    ],

    // ---------------------------------------------------------------
    // Security
    // ---------------------------------------------------------------
    'security' => [
        'session_name'        => 'OARSESS',
        'session_idle_secs'   => 1800,    // 30 min inactivity
        'session_absolute_secs' => 43200, // 12 h hard cap
        'login_max_attempts'  => 5,
        'login_lockout_secs'  => 900,     // 15 min
        'password_min_length' => 12,
        'force_https'         => true,
    ],

    // ---------------------------------------------------------------
    // Mail (DirectAdmin local SMTP or an external relay)
    // ---------------------------------------------------------------
    'mail' => [
        'enabled'    => false,
        'from_email' => 'reports@yourdomain.co.za',
        'from_name'  => 'Oil Analysis Reports',
    ],

    // ---------------------------------------------------------------
    // Updates (Settings -> Updates). The GitHub token is saved from that
    // page, so it doesn't need to be set here.
    // ---------------------------------------------------------------
    'updates' => [
        'repository'    => 'KeeSBeeS/Oil-Report',
        'keep_releases' => 3,       // installed versions kept
        'keep_backups'  => 5,       // database backups kept
        'window'        => 15,      // minutes an update may take before it is undone
    ],
];
