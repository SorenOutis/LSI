<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Settings gate and multi-provider failover pool for Bot Office Chitchat.
 *
 * Keeps casual 3D-workplace banter completely separate from the main Platform
 * Settings AI provider used for real tasks, with per-slot cooldowns so when one
 * free-tier provider/key hits a rate limit, chitchat automatically fails over
 * to the next configured slot.
 */
final class AiBotChitchat
{
    public const ENABLED_KEY = 'ai_bot_chitchat_enabled';

    public const INTERVAL_MINUTES_KEY = 'ai_bot_chitchat_interval_minutes';

    public const DAILY_CAP_KEY = 'ai_bot_chitchat_daily_cap';

    public const PROVIDERS_KEY = 'ai_bot_chitchat_providers';

    public const ENABLED_DEFAULT = '0';

    public const INTERVAL_MINUTES_DEFAULT = 15;

    public const DAILY_CAP_DEFAULT = 48;

    public const COOLDOWN_SECONDS_DEFAULT = 900;

    private const COOLDOWN_CACHE_PREFIX = 'ai_bot_chitchat:cooldown:';

    private const LAST_PROVIDER_CACHE_KEY = 'ai_bot_chitchat:last_provider';

    /** @var array<string, string> */
    public const PROVIDER_OPTIONS = [
        'groq' => 'Groq (Free Tier / Fast)',
        'xai' => 'xAI (Grok)',
        'gemini' => 'Gemini (Google)',
        'openrouter' => 'OpenRouter',
        'mistral' => 'Mistral',
        'deepseek' => 'DeepSeek',
        'openai' => 'OpenAI',
        'anthropic' => 'Anthropic (Claude)',
        'ollama' => 'Ollama (Local)',
        'openai-compatible' => 'OpenAI-Compatible (Custom URL)',
    ];

    /** @var array<string, string> */
    public const DEFAULT_MODELS = [
        'groq' => 'llama-3.1-8b-instant',
        'xai' => 'grok-3-mini',
        'gemini' => 'gemini-2.0-flash',
        'openrouter' => 'openai/gpt-4o-mini',
        'mistral' => 'mistral-small-latest',
        'deepseek' => 'deepseek-chat',
        'openai' => 'gpt-4o-mini',
        'anthropic' => 'claude-haiku-4-5-20251001',
        'ollama' => 'llama3.2:1b',
        'openai-compatible' => 'gpt-4o-mini',
    ];

    /** @return array<string, string> */
    public static function providerOptions(): array
    {
        return self::PROVIDER_OPTIONS;
    }

    public static function defaultModelFor(string $provider): string
    {
        return self::DEFAULT_MODELS[$provider] ?? 'llama-3.1-8b-instant';
    }

    public static function enabled(): bool
    {
        return (string) Setting::get(self::ENABLED_KEY, self::ENABLED_DEFAULT) === '1';
    }

    public static function setEnabled(bool $enabled): void
    {
        Setting::setGlobal(self::ENABLED_KEY, $enabled ? '1' : '0');
    }

    public static function intervalMinutes(): int
    {
        $minutes = (int) Setting::get(self::INTERVAL_MINUTES_KEY, self::INTERVAL_MINUTES_DEFAULT);

        return max(5, min(120, $minutes));
    }

    public static function dailyCap(): int
    {
        $cap = (int) Setting::get(self::DAILY_CAP_KEY, self::DAILY_CAP_DEFAULT);

        return max(1, min(500, $cap));
    }

    /**
     * Raw normalized provider slots saved in Platform Settings.
     *
     * @return list<array{id: string, label: string, provider: string, model: string, api_key: ?string, url: ?string, enabled: bool}>
     */
    public static function providers(): array
    {
        $raw = Setting::get(self::PROVIDERS_KEY, '[]');
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($decoded)) {
            return [];
        }

        return self::normalizeProviders($decoded);
    }

    /**
     * Normalize an array of provider slot rows from form input or storage.
     *
     * @param  array<int, mixed>  $rows
     * @return list<array{id: string, label: string, provider: string, model: string, api_key: ?string, url: ?string, enabled: bool}>
     */
    public static function normalizeProviders(array $rows): array
    {
        return collect($rows)
            ->filter(fn (mixed $row): bool => is_array($row))
            ->map(function (array $row): ?array {
                $provider = trim((string) ($row['provider'] ?? ''));

                if (! array_key_exists($provider, self::PROVIDER_OPTIONS)) {
                    return null;
                }

                $id = trim((string) ($row['id'] ?? ''));
                if ($id === '') {
                    $id = (string) Str::uuid();
                }

                $model = trim((string) ($row['model'] ?? ''));
                if ($model === '') {
                    $model = self::defaultModelFor($provider);
                }

                $label = trim((string) ($row['label'] ?? ''));
                if ($label === '') {
                    $label = self::PROVIDER_OPTIONS[$provider];
                }

                $apiKey = trim((string) ($row['api_key'] ?? ''));
                $url = trim((string) ($row['url'] ?? ''));

                return [
                    'id' => $id,
                    'label' => $label,
                    'provider' => $provider,
                    'model' => $model,
                    'api_key' => $apiKey !== '' ? $apiKey : null,
                    'url' => $url !== '' ? $url : null,
                    'enabled' => (bool) ($row['enabled'] ?? true),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Enabled provider slots that currently have usable credentials.
     *
     * When no explicit chitchat slots are saved yet, automatically falls back
     * to a single Groq slot if a Groq key is already configured in Platform
     * Settings or `.env`.
     *
     * @return list<array{id: string, label: string, provider: string, model: string, api_key: ?string, url: ?string, enabled: bool}>
     */
    public static function effectiveProviders(): array
    {
        $configured = self::providers();

        if ($configured === []) {
            $groqKey = self::fallbackApiKeyFor('groq');
            if (filled($groqKey)) {
                return [[
                    'id' => 'default-groq',
                    'label' => 'Groq (Platform key)',
                    'provider' => 'groq',
                    'model' => (string) (Setting::get('groq_model') ?: self::defaultModelFor('groq')),
                    'api_key' => $groqKey,
                    'url' => null,
                    'enabled' => true,
                ]];
            }

            return [];
        }

        return collect($configured)
            ->filter(fn (array $slot): bool => $slot['enabled'])
            ->map(function (array $slot): array {
                $slot['api_key'] = $slot['api_key'] ?: self::fallbackApiKeyFor($slot['provider']);
                $slot['url'] = $slot['url'] ?: self::fallbackUrlFor($slot['provider']);

                return $slot;
            })
            ->filter(function (array $slot): bool {
                if ($slot['provider'] === 'ollama') {
                    return filled($slot['url']);
                }

                if ($slot['provider'] === 'openai-compatible') {
                    return filled($slot['url']) && filled($slot['model']);
                }

                return filled($slot['api_key']);
            })
            ->values()
            ->all();
    }

    public static function fallbackApiKeyFor(string $provider): ?string
    {
        if ($provider === 'ollama' || $provider === 'openai-compatible') {
            return null;
        }

        $settingKey = Setting::get("{$provider}_api_key");
        if (is_string($settingKey) && trim($settingKey) !== '') {
            return trim($settingKey);
        }

        $envKey = config("ai.providers.{$provider}.env_key");

        return is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
    }

    public static function fallbackUrlFor(string $provider): ?string
    {
        if ($provider === 'ollama') {
            return Setting::get('ollama_url')
                ?: config('ai.providers.ollama.env_url', 'http://localhost:11434');
        }

        if ($provider === 'groq') {
            return config('ai.providers.groq.env_url', 'https://api.groq.com/openai/v1');
        }

        $settingUrl = Setting::get("{$provider}_url");
        if (is_string($settingUrl) && trim($settingUrl) !== '') {
            return trim($settingUrl);
        }

        $envUrl = config("ai.providers.{$provider}.env_url");

        return is_string($envUrl) && trim($envUrl) !== '' ? trim($envUrl) : null;
    }

    public static function markProviderCooldown(string $slotId, int $seconds = self::COOLDOWN_SECONDS_DEFAULT): void
    {
        Cache::put(self::COOLDOWN_CACHE_PREFIX.$slotId, now()->addSeconds($seconds)->getTimestamp(), $seconds);
    }

    public static function isProviderCoolingDown(string $slotId): bool
    {
        return Cache::has(self::COOLDOWN_CACHE_PREFIX.$slotId);
    }

    public static function clearCooldown(string $slotId): void
    {
        Cache::forget(self::COOLDOWN_CACHE_PREFIX.$slotId);
    }

    /**
     * @param  array{id: string, label: string, provider: string, model: string}  $slot
     */
    public static function recordLastUsedProvider(array $slot): void
    {
        Cache::put(self::LAST_PROVIDER_CACHE_KEY, [
            'id' => $slot['id'],
            'label' => $slot['label'],
            'provider' => $slot['provider'],
            'model' => $slot['model'],
            'used_at' => now()->toIso8601String(),
        ], now()->addDays(7));
    }

    /**
     * @return array{id: string, label: string, provider: string, model: string, used_at: string}|null
     */
    public static function lastUsedProvider(): ?array
    {
        $value = Cache::get(self::LAST_PROVIDER_CACHE_KEY);

        return is_array($value) ? $value : null;
    }
}
