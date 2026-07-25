<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Per-session CSRF token. Verified on every state-changing request.
 */
final class Csrf
{
    private const KEY = '_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::KEY];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function check(?string $token): bool
    {
        $expected = $_SESSION[self::KEY] ?? '';
        return is_string($token)
            && $expected !== ''
            && hash_equals($expected, $token);
    }

    /** Aborts the request with 419 if the token is bad. */
    public static function verifyOrDie(): void
    {
        $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!self::check(is_string($token) ? $token : null)) {
            http_response_code(419);
            exit('Your session expired or the form token was invalid. Go back and try again.');
        }
    }

    /** Rotate after login / privilege change. */
    public static function rotate(): void
    {
        unset($_SESSION[self::KEY]);
        self::token();
    }
}
