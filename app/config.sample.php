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
    // AI provider
    // ---------------------------------------------------------------
    // Which service reads the lab PDFs. 'openai' uses your OpenAI key below;
    // 'anthropic' uses Claude (a separate Anthropic key). Claude tends to be the
    // most accurate at dense, multi-column lab reports. You can switch any time
    // and re-run a sample to compare - the measured values, limits and severity
    // are still calculated in PHP either way.
    'ai' => [
        'provider' => 'openai',   // 'openai' | 'anthropic'
    ],

    // ---------------------------------------------------------------
    // OpenAI
    // ---------------------------------------------------------------
    'openai' => [
        'api_key'      => 'sk-YOUR-KEY-HERE',
        // gpt-4.1 reads dense tables far better than gpt-4o and is the
        // recommended default. gpt-4o still works if you prefer.
        'model'        => 'gpt-4.1',
        'base_url'     => 'https://api.openai.com/v1',
        'timeout'      => 120,
        'max_tokens'   => 4000,
        'temperature'  => 0.2,

        // Send the original PDF to the model during extraction instead of relying
        // on a text layer. Essential for graphical lab reports (trend charts,
        // vector tables, embedded/subset fonts) and scans, and needs no Imagick
        // or Ghostscript - so it works on plain shared hosting. Requires a model
        // that accepts PDF file input (gpt-4o and newer). Leave true.
        'extract_pdf_native' => true,
    ],

    // ---------------------------------------------------------------
    // Anthropic (Claude) - only used when ai.provider is 'anthropic'
    // ---------------------------------------------------------------
    // Get a key at https://console.anthropic.com/ . Claude reads the PDF
    // natively, so the same no-Imagick / no-Ghostscript approach applies.
    'anthropic' => [
        'api_key'    => 'sk-ant-YOUR-KEY-HERE',
        // claude-opus-5 is the most accurate. claude-sonnet-5 is cheaper and
        // still excellent for this; claude-haiku-4-5 is the cheapest option.
        'model'      => 'claude-opus-5',
        'base_url'   => 'https://api.anthropic.com/v1',
        'version'    => '2023-06-01',
        'timeout'    => 120,
        'max_tokens' => 8000,
    ],

    // ---------------------------------------------------------------
    // Paths. Adjust BASE_PATH if your layout differs.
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
    // ---------------------------------------------------------------
    // Mail. 'method' = 'mail' uses PHP mail() (works on most DirectAdmin
    // hosts out of the box); 'smtp' uses the SMTP block below (an external
    // relay, or when mail() is disabled). Needed for the emailed code that
    // confirms a sample deletion.
    // ---------------------------------------------------------------
    'mail' => [
        'enabled'    => true,
        'method'     => 'mail',                 // 'mail' | 'smtp'
        'from_email' => 'reports@yourdomain.co.za',
        'from_name'  => 'Oil Analysis Reports',

        // Only used when method = 'smtp'.
        'smtp' => [
            'host'       => '',
            'port'       => 587,
            'user'       => '',
            'pass'       => '',
            'encryption' => 'tls',              // 'tls' (port 587) | 'ssl' (port 465) | ''
        ],
    ],
];
