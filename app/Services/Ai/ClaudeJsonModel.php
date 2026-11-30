<?php
declare(strict_types=1);

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Core\Config;
use RuntimeException;
use Throwable;

/**
 * Claude (Anthropic) through the official PHP SDK (anthropic-ai/sdk, shipped
 * in vendor/ with every release). The lab report PDF is sent as a document
 * next to its extracted text, so Claude reads the tables as printed and
 * scanned reports work too. Answers come back as JSON in the given schema
 * (structured outputs). Server-side fallback is on: if the chosen model
 * declines a request, the API retries it on a substitute model.
 */
final class ClaudeJsonModel implements JsonModel
{
    private const MAX_TOKENS = 16000;
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private Client $client;

    public function __construct(private readonly string $apiKey, private readonly string $model)
    {
        if ($apiKey === '') {
            throw new RuntimeException('No Claude API key is saved. Add it under Settings → AI for reading lab reports.');
        }
        $baseUrl = (string) Config::get('anthropic.base_url', ''); // test-only override
        $this->client = new Client(
            apiKey: $apiKey,
            baseUrl: $baseUrl !== '' ? $baseUrl : null,
            requestOptions: ['timeout' => 300.0, 'maxRetries' => 2],
        );
    }

    public function readsPdfs(): bool
    {
        return true;
    }

    public function json(string $name, string $system, string $text, array $schema, ?string $pdfPath = null, float $temperature = 0.0): array
    {
        $content = [];
        if ($pdfPath !== null && is_file($pdfPath) && is_readable($pdfPath)) {
            $content[] = [
                'type'   => 'document',
                'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode((string) file_get_contents($pdfPath))],
            ];
        }
        $content[] = ['type' => 'text', 'text' => $text];

        try {
            // Claude's current models choose how much to think themselves, and no
            // longer take a temperature, so neither is sent.
            $message = $this->client->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => $content]],
                model: $this->model,
                system: $system,
                outputConfig: ['format' => ['type' => 'json_schema', 'schema' => self::schema($schema)]],
                fallbacks: 'default',
                betas: [self::FALLBACK_BETA],
            );
        } catch (Throwable $e) {
            throw new RuntimeException(self::problem($e), 0, $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude declined to read this report' . ($message->stopDetails?->explanation ? ': ' . $message->stopDetails->explanation : '.'));
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('Claude\'s answer was cut off because it was too long. Try again, or contact support if it keeps happening.');
        }

        $raw = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $raw .= $block->text;
            }
        }
        $data = json_decode($raw, true);

        return [
            'data'  => is_array($data) ? $data : null,
            'raw'   => $raw,
            'usage' => ['prompt' => (int) $message->usage->inputTokens, 'output' => (int) $message->usage->outputTokens],
            'model' => $message->model,
        ];
    }

    public function check(): ?string
    {
        try {
            $this->client->models->retrieve($this->model);

            return null;
        } catch (Throwable $e) {
            return self::problem($e);
        }
    }

    /** A message for the person, most specific error first. */
    private static function problem(Throwable $e): string
    {
        return match (true) {
            $e instanceof AuthenticationException   => 'Claude did not accept the API key. Check you copied all of it.',
            $e instanceof PermissionDeniedException => 'This Claude API key is not allowed to use this model.',
            $e instanceof NotFoundException         => 'Claude does not know this model. Choose another one in Settings.',
            $e instanceof RateLimitException        => 'Claude is busy or the account\'s usage limit was reached. The report will be retried.',
            $e instanceof APIStatusException        => 'Claude answered with an error (' . $e->getMessage() . ').',
            $e instanceof APIConnectionException    => 'Could not reach Claude: ' . $e->getMessage(),
            default                                 => 'Claude request failed: ' . $e->getMessage(),
        };
    }

    /**
     * The schema as Claude's structured outputs take it: a list of types such
     * as ["string", "null"] becomes anyOf of single types.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    public static function schema(array $schema): array
    {
        foreach (['properties'] as $key) {
            if (isset($schema[$key]) && is_array($schema[$key])) {
                foreach ($schema[$key] as $name => $child) {
                    $schema[$key][$name] = self::schema($child);
                }
            }
        }
        if (isset($schema['items']) && is_array($schema['items'])) {
            $schema['items'] = self::schema($schema['items']);
        }

        if (isset($schema['type']) && is_array($schema['type'])) {
            $types = $schema['type'];
            unset($schema['type']);
            $description = $schema['description'] ?? null;
            unset($schema['description']);
            $variants = [];
            foreach ($types as $type) {
                if ($type === 'null') {
                    $variants[] = ['type' => 'null'];
                } elseif ($type === 'object' || $type === 'array') {
                    // The object's or array's own keywords go with that variant.
                    $variants[] = ['type' => $type] + $schema;
                } else {
                    $variants[] = ['type' => $type] + array_intersect_key($schema, array_flip(['enum', 'format']));
                }
            }
            $schema = ['anyOf' => $variants];
            if ($description !== null) {
                $schema['description'] = $description;
            }
        }

        return $schema;
    }
}
