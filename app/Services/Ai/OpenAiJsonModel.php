<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Services\OpenAiClient;
use RuntimeException;

/**
 * OpenAI (GPT) through the existing Chat Completions client. Reads only the
 * extracted text, not the PDF itself.
 */
final class OpenAiJsonModel implements JsonModel
{
    private OpenAiClient $client;

    public function __construct(string $apiKey, private readonly string $model)
    {
        if ($apiKey === '') {
            throw new RuntimeException('No OpenAI API key is saved. Add it under Settings → AI for reading lab reports.');
        }
        $this->client = new OpenAiClient($apiKey);
    }

    public function readsPdfs(): bool
    {
        return false;
    }

    public function json(string $name, string $system, string $text, array $schema, ?string $pdfPath = null, float $temperature = 0.0): array
    {
        $response = $this->client->chat([
            'model'       => $this->model,
            'temperature' => $temperature,
            'max_tokens'  => 4000,
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => $name, 'strict' => true, 'schema' => $schema],
            ],
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $text],
            ],
        ]);

        $raw = OpenAiClient::textFrom($response);
        $data = json_decode($raw, true);

        return [
            'data'  => is_array($data) ? $data : null,
            'raw'   => $raw,
            'usage' => OpenAiClient::usageFrom($response),
            'model' => (string) ($response['model'] ?? $this->model),
        ];
    }

    public function check(): ?string
    {
        try {
            $this->client->model($this->model);

            return null;
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }
    }
}
