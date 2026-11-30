<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use RuntimeException;

/**
 * Minimal OpenAI Chat Completions client.
 * Plain cURL so there is no SDK dependency to install on shared hosting.
 */
final class OpenAiClient
{
    private string $apiKey;
    private string $baseUrl;
    private int    $timeout;

    /** @param string|null $apiKey the key from Settings; null reads config.php */
    public function __construct(?string $apiKey = null)
    {
        $this->apiKey  = $apiKey ?? (string) Config::get('openai.api_key', '');
        $this->baseUrl = rtrim((string) Config::get('openai.base_url', 'https://api.openai.com/v1'), '/');
        $this->timeout = (int) Config::get('openai.timeout', 120);

        if ($this->apiKey === '' || str_starts_with($this->apiKey, 'sk-YOUR')) {
            throw new RuntimeException('No OpenAI API key is saved. Add it under Settings → AI for reading lab reports.');
        }
    }

    /** Look a model up, to check the key and model work. Throws with a message for the person. */
    public function model(string $id): array
    {
        $ch = curl_init($this->baseUrl . '/models/' . rawurlencode($id));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $this->apiKey],
        ]);
        $response = curl_exec($ch);
        $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('Could not reach OpenAI: ' . $error);
        }
        $decoded = json_decode((string) $response, true);

        return match (true) {
            $status === 200 && is_array($decoded) => $decoded,
            $status === 401 => throw new RuntimeException('OpenAI did not accept the API key. Check you copied all of it.'),
            $status === 404 => throw new RuntimeException('OpenAI does not know this model. Check the model name in Settings.'),
            default => throw new RuntimeException('OpenAI answered with an error (' . ($decoded['error']['message'] ?? 'HTTP ' . $status) . ').'),
        };
    }

    /**
     * @param array $payload full request body
     * @return array decoded response
     */
    public function chat(array $payload): array
    {
        $url  = $this->baseUrl . '/chat/completions';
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
                    'Authorization: Bearer ' . $this->apiKey,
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
                throw new RuntimeException('Could not reach the OpenAI API: ' . $curlErr);
            }

            // Retry on transient errors.
            if (in_array($status, [429, 500, 502, 503, 504], true) && $attempt <= $maxRetries) {
                sleep(3 * $attempt);
                continue;
            }

            $decoded = json_decode((string) $response, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('The OpenAI API returned a response that could not be read.');
            }

            if ($status !== 200) {
                $msg = $decoded['error']['message'] ?? ('HTTP ' . $status);
                throw new RuntimeException('OpenAI API error: ' . $msg);
            }

            return $decoded;
        }
    }

    /** Pull the assistant text out of a chat completion response. */
    public static function textFrom(array $response): string
    {
        return (string) ($response['choices'][0]['message']['content'] ?? '');
    }

    /** @return array{prompt:int, output:int} */
    public static function usageFrom(array $response): array
    {
        return [
            'prompt' => (int) ($response['usage']['prompt_tokens'] ?? 0),
            'output' => (int) ($response['usage']['completion_tokens'] ?? 0),
        ];
    }
}
