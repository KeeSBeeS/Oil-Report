<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    public static function path(): string
    {
        $uri  = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        return '/' . trim($path, '/');
    }

    public static function post(string $key, ?string $default = null): ?string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    public static function postInt(string $key, ?int $default = null): ?int
    {
        $v = $_POST[$key] ?? null;
        return is_numeric($v) ? (int) $v : $default;
    }

    public static function query(string $key, ?string $default = null): ?string
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    public static function queryInt(string $key, ?int $default = null): ?int
    {
        $v = $_GET[$key] ?? null;
        return is_numeric($v) ? (int) $v : $default;
    }

    /** Client IP as packed binary for the audit log. */
    public static function ipBinary(): ?string
    {
        $ip = self::ip();
        $packed = @inet_pton($ip);
        return $packed === false ? null : $packed;
    }

    public static function ip(): string
    {
        // Only trust proxy headers if you actually sit behind a known proxy.
        return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public static function userAgent(): string
    {
        return substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }
}
