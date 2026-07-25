<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** Send baseline security headers. */
    public static function securityHeaders(): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "img-src 'self' data:; "
            . "style-src 'self' 'unsafe-inline'; "
            . "script-src 'self'; "
            . "font-src 'self'; "
            . "form-action 'self'; "
            . "frame-ancestors 'none'; "
            . "base-uri 'self'"
        );
        if (Session::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
        header_remove('X-Powered-By');
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . $path, true, 302);
        exit;
    }

    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function abort(int $code, string $message = ''): never
    {
        http_response_code($code);
        $titles = [
            400 => 'Bad request',
            403 => 'Not allowed',
            404 => 'Not found',
            413 => 'File too large',
            429 => 'Too many requests',
            500 => 'Something went wrong',
        ];
        $title = $titles[$code] ?? 'Error';
        $body  = $message !== '' ? $message : $title;
        View::render('error', ['code' => $code, 'title' => $title, 'message' => $body], 'Error ' . $code);
        exit;
    }
}
