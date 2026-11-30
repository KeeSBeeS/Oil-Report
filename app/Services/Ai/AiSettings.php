<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Config;
use App\Core\Database;
use Throwable;

/**
 * Which AI reads the lab reports, and its key and model (Settings → AI for
 * reading lab reports). Keys are kept in the settings table and never shown
 * back on any page. An OpenAI key in config.php still works when none is
 * saved in Settings.
 */
final class AiSettings
{
    public const PROVIDERS = [
        'anthropic' => 'Anthropic (Claude)',
        'openai'    => 'OpenAI (GPT)',
    ];

    /** Claude models offered in Settings; the first is the default. */
    public const CLAUDE_MODELS = [
        'claude-opus-5-5'   => 'Claude Opus 5.5 (most accurate, recommended)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (faster, lower cost)',
        'claude-haiku-5-5'  => 'Claude Haiku 5.5 (fastest, lowest cost)',
    ];

    public const DEFAULT_OPENAI_MODEL = 'gpt-4o';

    /** @param array<string, string>|null $settings all settings rows, or null to read them */
    public static function provider(?array $settings = null): string
    {
        $settings ??= self::settings();
        $provider = (string) ($settings['ai_provider'] ?? '');

        if (isset(self::PROVIDERS[$provider])) {
            return $provider;
        }

        // Sites from before this setting keep using OpenAI.
        return 'openai';
    }

    /** @param array<string, string>|null $settings */
    public static function anthropicKey(?array $settings = null): string
    {
        $settings ??= self::settings();

        return trim((string) ($settings['anthropic_api_key'] ?? ''));
    }

    /** @param array<string, string>|null $settings */
    public static function claudeModel(?array $settings = null): string
    {
        $settings ??= self::settings();
        $model = trim((string) ($settings['anthropic_model'] ?? ''));

        return isset(self::CLAUDE_MODELS[$model]) ? $model : array_key_first(self::CLAUDE_MODELS);
    }

    /** @param array<string, string>|null $settings */
    public static function openAiKey(?array $settings = null): string
    {
        $settings ??= self::settings();
        $key = trim((string) ($settings['openai_api_key'] ?? ''));
        if ($key !== '') {
            return $key;
        }
        $config = trim((string) Config::get('openai.api_key', ''));

        return str_starts_with($config, 'sk-YOUR') ? '' : $config;
    }

    /** @param array<string, string>|null $settings */
    public static function openAiModel(?array $settings = null): string
    {
        $settings ??= self::settings();
        $model = trim((string) ($settings['ai_model'] ?? ''));

        return $model !== '' ? $model : (string) Config::get('openai.model', self::DEFAULT_OPENAI_MODEL);
    }

    /** The model that reads the reports, for the chosen provider. */
    public static function make(?array $settings = null): JsonModel
    {
        $settings ??= self::settings();

        return self::provider($settings) === 'anthropic'
            ? new ClaudeJsonModel(self::anthropicKey($settings), self::claudeModel($settings))
            : new OpenAiJsonModel(self::openAiKey($settings), self::openAiModel($settings));
    }

    /** @return array<string, string> */
    public static function settings(): array
    {
        $out = [];
        try {
            foreach (Database::select('SELECT key_name, value FROM settings') as $row) {
                $out[(string) $row['key_name']] = (string) $row['value'];
            }
        } catch (Throwable) {
            // No settings table yet: defaults apply.
        }

        return $out;
    }
}
