<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Hardened session handling.
 *
 * On shared hosting the default session.save_path (/tmp) can be readable
 * by other accounts on the same box, so we relocate it into private storage.
 */
final class Session
{
    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;
            return;
        }

        $path = Config::get('paths.sessions');
        if ($path && is_dir($path) && is_writable($path)) {
            session_save_path($path);
        }

        $https = self::isHttps();

        session_name(Config::get('security.session_name', 'OARSESS'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', (string) Config::get('security.session_absolute_secs', 43200));

        session_start();
        self::$started = true;

        self::enforceTimeouts();
        self::bindFingerprint();
    }

    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') {
            return true;
        }
        return (int)($_SERVER['SERVER_PORT'] ?? 80) === 443;
    }

    /** Idle + absolute timeout. */
    private static function enforceTimeouts(): void
    {
        $now      = time();
        $idle     = (int) Config::get('security.session_idle_secs', 1800);
        $absolute = (int) Config::get('security.session_absolute_secs', 43200);

        if (isset($_SESSION['_created_at'])) {
            if ($now - (int)$_SESSION['_created_at'] > $absolute) {
                self::destroy();
                self::start();
                return;
            }
        } else {
            $_SESSION['_created_at'] = $now;
        }

        if (isset($_SESSION['_last_seen']) && $now - (int)$_SESSION['_last_seen'] > $idle) {
            self::destroy();
            self::start();
            $_SESSION['_flash']['warning'] = 'Your session timed out. Sign in again.';
            return;
        }
        $_SESSION['_last_seen'] = $now;
    }

    /**
     * Weak binding to user agent. Deliberately does NOT bind to IP:
     * mobile users roam between networks and would be logged out constantly.
     */
    private static function bindFingerprint(): void
    {
        $fp = hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? '') . Config::get('app.key', ''));
        if (!isset($_SESSION['_fp'])) {
            $_SESSION['_fp'] = $fp;
        } elseif (!hash_equals($_SESSION['_fp'], $fp)) {
            self::destroy();
            self::start();
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        session_regenerate_id(true);
        $_SESSION['_created_at'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
        self::$started = false;
    }

    // ---------------- flash messages ----------------

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][$type] = $message;
    }

    public static function takeFlash(): array
    {
        $flash = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return is_array($flash) ? $flash : [];
    }
}
