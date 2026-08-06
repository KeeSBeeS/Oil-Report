<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use RuntimeException;

/**
 * Minimal outbound mailer.
 *
 * Two backends, chosen by config `mail.method`:
 *   - 'mail' (default): PHP mail(), which works out of the box on DirectAdmin
 *     and most shared hosts via the local MTA.
 *   - 'smtp': a small SMTP client (AUTH LOGIN, optional STARTTLS/SSL) for hosts
 *     where mail() is disabled or an external relay is required.
 *
 * send() throws RuntimeException on any failure so callers can surface a clear
 * message (e.g. "we couldn't email your confirmation code").
 */
final class Mailer
{
    public static function isEnabled(): bool
    {
        return (bool) Config::get('mail.enabled', false);
    }

    public static function send(string $to, string $subject, string $body): void
    {
        if (!self::isEnabled()) {
            throw new RuntimeException('Email is turned off. Set mail.enabled in app/config.php.');
        }
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('No valid recipient email address.');
        }

        $method = strtolower((string) Config::get('mail.method', 'mail'));
        if ($method === 'smtp') {
            self::sendSmtp($to, $subject, $body);
        } else {
            self::sendMail($to, $subject, $body);
        }
    }

    private static function fromEmail(): string
    {
        return (string) Config::get('mail.from_email', 'no-reply@localhost');
    }

    private static function fromName(): string
    {
        return (string) Config::get('mail.from_name', 'Oil Analysis');
    }

    // ------------------------------------------------------------------
    // PHP mail()
    // ------------------------------------------------------------------
    private static function sendMail(string $to, string $subject, string $body): void
    {
        $from    = self::fromEmail();
        $name    = self::encodeHeader(self::fromName());
        $subject = self::encodeHeader($subject);

        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'From: ' . $name . ' <' . $from . '>',
            'Reply-To: ' . $from,
            'X-Mailer: OilAnalysis',
        ];

        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $ok = @mail($to, $subject, $body, implode("\r\n", $headers), '-f' . $from);
        if (!$ok) {
            throw new RuntimeException('The server could not send the email (mail() failed).');
        }
    }

    private static function encodeHeader(string $v): string
    {
        // Keep ASCII headers as-is; MIME-encode anything else.
        return preg_match('/[\x80-\xff]/', $v)
            ? '=?UTF-8?B?' . base64_encode($v) . '?='
            : $v;
    }

    // ------------------------------------------------------------------
    // SMTP
    // ------------------------------------------------------------------
    private static function sendSmtp(string $to, string $subject, string $body): void
    {
        $host = (string) Config::get('mail.smtp.host', '');
        $port = (int) Config::get('mail.smtp.port', 587);
        $user = (string) Config::get('mail.smtp.user', '');
        $pass = (string) Config::get('mail.smtp.pass', '');
        $enc  = strtolower((string) Config::get('mail.smtp.encryption', 'tls'));

        if ($host === '') {
            throw new RuntimeException('SMTP host is not configured.');
        }

        $transport = ($enc === 'ssl') ? 'ssl://' . $host : $host;
        $fp = @fsockopen($transport, $port, $errno, $errstr, 15);
        if (!$fp) {
            throw new RuntimeException("Could not connect to SMTP server: {$errstr}");
        }
        stream_set_timeout($fp, 15);

        $expect = static function ($fp, string $codes) {
            $line = '';
            do {
                $line = fgets($fp, 515);
                if ($line === false) {
                    throw new RuntimeException('SMTP connection dropped.');
                }
            } while (isset($line[3]) && $line[3] === '-'); // multi-line reply
            $code = substr($line, 0, 3);
            if (strpos($codes, $code) === false) {
                throw new RuntimeException('Unexpected SMTP reply: ' . trim($line));
            }
            return $line;
        };
        $cmd = static function ($fp, string $line): void {
            fwrite($fp, $line . "\r\n");
        };

        $host_name = (string) (parse_url((string) Config::get('app.url', 'localhost'), PHP_URL_HOST) ?: 'localhost');

        try {
            $expect($fp, '220');
            $cmd($fp, 'EHLO ' . $host_name);
            $expect($fp, '250');

            if ($enc === 'tls') {
                $cmd($fp, 'STARTTLS');
                $expect($fp, '220');
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('Could not start TLS with the SMTP server.');
                }
                $cmd($fp, 'EHLO ' . $host_name);
                $expect($fp, '250');
            }

            if ($user !== '') {
                $cmd($fp, 'AUTH LOGIN');
                $expect($fp, '334');
                $cmd($fp, base64_encode($user));
                $expect($fp, '334');
                $cmd($fp, base64_encode($pass));
                $expect($fp, '235');
            }

            $from = self::fromEmail();
            $cmd($fp, 'MAIL FROM:<' . $from . '>');
            $expect($fp, '250');
            $cmd($fp, 'RCPT TO:<' . $to . '>');
            $expect($fp, '250251');

            $cmd($fp, 'DATA');
            $expect($fp, '354');

            $headers = 'From: ' . self::encodeHeader(self::fromName()) . ' <' . $from . '>' . "\r\n"
                . 'To: <' . $to . '>' . "\r\n"
                . 'Subject: ' . self::encodeHeader($subject) . "\r\n"
                . 'MIME-Version: 1.0' . "\r\n"
                . 'Content-Type: text/plain; charset=UTF-8' . "\r\n"
                . 'Date: ' . date('r') . "\r\n\r\n";

            // Normalise newlines and dot-stuff lines beginning with '.'.
            $body = str_replace(["\r\n", "\r"], "\n", $body);
            $body = preg_replace('/^\./m', '..', $body);
            $data = $headers . str_replace("\n", "\r\n", $body) . "\r\n.";

            $cmd($fp, $data);
            $expect($fp, '250');

            $cmd($fp, 'QUIT');
        } finally {
            @fclose($fp);
        }
    }
}
