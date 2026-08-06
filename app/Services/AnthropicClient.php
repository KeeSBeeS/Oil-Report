<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use RuntimeException;

/**
 * Minimal Anthropic (Claude) Messages API client.
 *
 * Plain cURL, like OpenAiClient - no SDK to install on shared hosting. Claude
 * reads PDFs natively via a `document` content block, so the same no-Imagick,
 * no-Ghostscript approach used for OpenAI applies here.
 */
final class AnthropicClient
{
    private string $apiKey;
    private string $baseUrl;
    private string $version;
    private int    $timeout;

    public function __construct()
    {
        $this->apiKey  = (string) Config::get('anthropic.api_key', '');
        $this->baseUrl = rtrim((string) Config::get('anthropic.base_url', 'https://api.anthropic.com/v1'), '/');
        $this->version = (string) Config::get('anthropic.version', '2023-06-01');
        $this->timeout = (int) Config::get('anthropic.timeout', 120);

        if ($this->apiKey === '' || str_starts_with($this->apiKey, 'sk-ant-YOUR')) {
            throw new RuntimeException('Anthropic API key is not configured in app/config.php.');
        }
    }

    /**
     * POST /messages.
     *
     * @param array $payload full request body
     * @return array decoded response
     */
    public function messages(array $payload): array
    {
        $url  = $this->baseUrl . '/messages';
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($body === false) {
            throw new RuntimeException('Could not encode the request payload.');
        }

        $attempt    = 0;
        $maxRetries = 2;

        while (true) {
            $attempt++;

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 20,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'x-api-key: ' . $this->apiKey,
                    'anthropic-version: ' . $this->version,
                ],
            ]);

            $response = curl_exec($ch);
            $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            curl_close($ch);

            if ($response === false) {
                if ($attempt <= $maxRetries) {
                    sleep(2 * $attempt);
                    continue;
                }
                throw new RuntimeException('Could not reach the Anthropic API: ' . $curlErr);
            }

            if (in_array($status, [429, 500, 502, 503, 504, 529], true) && $attempt <= $maxRetries) {
                sleep(3 * $attempt);
                continue;
            }

            $decoded = json_decode((string) $response, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('The Anthropic API returned a response that could not be read.');
            }

            if ($status !== 200) {
                $msg = $decoded['error']['message'] ?? ('HTTP ' . $status);
                throw new RuntimeException('Anthropic API error: ' . $msg);
            }

            return $decoded;
        }
    }

    /** Concatenate the text blocks of a Messages response. */
    public static function textFrom(array $response): string
    {
        $out = '';
        foreach (($response['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $out .= (string) ($block['text'] ?? '');
            }
        }
        return $out;
    }

    /** @return array{prompt:int, output:int} */
    public static function usageFrom(array $response): array
    {
        return [
            'prompt' => (int) ($response['usage']['input_tokens'] ?? 0),
            'output' => (int) ($response['usage']['output_tokens'] ?? 0),
        ];
    }

    /** Build a base64 PDF `document` content block for a user message. */
    public static function pdfBlock(string $bytes): array
    {
        return [
            'type'   => 'document',
            'source' => [
                'type'       => 'base64',
                'media_type' => 'application/pdf',
                'data'       => base64_encode($bytes),
            ],
        ];
    }
}
