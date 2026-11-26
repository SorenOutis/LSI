<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Setting;
use Laravel\Ai\AiManager;
use RuntimeException;

/**
 * Applies the platform's stored provider credentials/model to the Laravel AI
 * SDK and returns the resolved model name. Extracted from ChatService so queued
 * bot work can configure a provider without booting an HTTP request.
 */
class AiProviderConfigurator
{
    public function prepare(string $provider): ?string
    {
        if (AiSdkProviderService::isRemovedCompatibleProvider($provider)) {
            throw new RuntimeException('The selected OpenAI-compatible provider was removed. Choose another provider in Platform Settings.');
        }

        if ($provider === 'cloudflare') {
            return Setting::get('cloudflare_model', '@cf/zai-org/glm-4.7-flash');
        }

        if ($provider === 'groq') {
            $apiKey = Setting::get('groq_api_key') ?: config('ai.providers.groq.env_key');
            $model = Setting::get('groq_model', 'llama-3.1-8b-instant');
            if (! $apiKey) {
                throw new RuntimeException('Groq is not configured. Paste your API key in Platform Settings.');
            }
            config([
                'ai.providers.groq.key' => $apiKey,
                'ai.providers.groq.models.text.default' => $model,
            ]);
            app(AiManager::class)->forgetInstance('groq');

            return $model;
        }

        if ($provider === 'gemini') {
            $gemini = app(GeminiAIService::class);
            if (! $gemini->apiKey()) {
                throw new RuntimeException('Gemini is not configured. Paste your API key in Platform Settings.');
            }
            $gemini->applyToSdk();

            return $gemini->chatModel();
        }

        if (AiSdkProviderService::isSdkRouted($provider)) {
            $sdkProvider = AiSdkProviderService::for($provider);
            if (! $sdkProvider->isConfigured()) {
                throw new RuntimeException("{$provider} is not configured. Paste its credentials in Platform Settings.");
            }
            $sdkProvider->applyToSdk();

            return $sdkProvider->model();
        }

        throw new RuntimeException("Unsupported AI provider [{$provider}].");
    }

    public function currentProvider(): string
    {
        return (string) Setting::get('ai_provider', 'gemini');
    }

    public function supportsTools(string $provider): bool
    {
        return $provider !== 'cloudflare';
    }

    /**
     * Return curated selectable models for the active provider so Super Admins
     * can switch between fast and reasoning models directly from the chat UI.
     *
     * @return list<array{id: string, label: string, tier: string}>
     */
    public function availableModels(string $provider, ?string $currentModel = null): array
    {
        $catalog = match ($provider) {
            'gemini' => [
                ['id' => 'gemini-3.5-flash-lite', 'label' => 'Gemini 3.5 Flash-Lite', 'tier' => 'Fast'],
                ['id' => 'gemini-3.5-flash', 'label' => 'Gemini 3.5 Flash', 'tier' => 'Balanced'],
                ['id' => 'gemini-3.1-flash-lite', 'label' => 'Gemini 3.1 Flash-Lite', 'tier' => 'Fast'],
                ['id' => 'gemini-2.5-pro', 'label' => 'Gemini 2.5 Pro', 'tier' => 'Reasoning'],
            ],
            'groq' => [
                ['id' => 'llama-3.1-8b-instant', 'label' => 'Llama 3.1 8B Instant', 'tier' => 'Fast'],
                ['id' => 'llama-3.3-70b-versatile', 'label' => 'Llama 3.3 70B Versatile', 'tier' => 'Balanced'],
                ['id' => 'llama-3.1-70b-versatile', 'label' => 'Llama 3.1 70B Versatile', 'tier' => 'Balanced'],
                ['id' => 'mixtral-8x7b-32768', 'label' => 'Mixtral 8x7B', 'tier' => 'Balanced'],
            ],
            'openai' => [
                ['id' => 'gpt-4o-mini', 'label' => 'GPT-4o mini', 'tier' => 'Fast'],
                ['id' => 'gpt-4o', 'label' => 'GPT-4o', 'tier' => 'Balanced'],
                ['id' => 'o3-mini', 'label' => 'o3-mini', 'tier' => 'Reasoning'],
            ],
            'anthropic' => [
                ['id' => 'claude-haiku-4-5-20251001', 'label' => 'Claude Haiku 4.5', 'tier' => 'Fast'],
                ['id' => 'claude-sonnet-4-5-20250929', 'label' => 'Claude Sonnet 4.5', 'tier' => 'Balanced'],
                ['id' => 'claude-opus-4-1-20250805', 'label' => 'Claude Opus 4.1', 'tier' => 'Reasoning'],
            ],
            'deepseek' => [
                ['id' => 'deepseek-chat', 'label' => 'DeepSeek Chat', 'tier' => 'Balanced'],
                ['id' => 'deepseek-reasoner', 'label' => 'DeepSeek Reasoner', 'tier' => 'Reasoning'],
            ],
            'mistral' => [
                ['id' => 'mistral-small-latest', 'label' => 'Mistral Small', 'tier' => 'Fast'],
                ['id' => 'mistral-medium-latest', 'label' => 'Mistral Medium', 'tier' => 'Balanced'],
                ['id' => 'mistral-large-latest', 'label' => 'Mistral Large', 'tier' => 'Reasoning'],
            ],
            'xai' => [
                ['id' => 'grok-3-mini', 'label' => 'Grok 3 Mini', 'tier' => 'Fast'],
                ['id' => 'grok-3', 'label' => 'Grok 3', 'tier' => 'Reasoning'],
            ],
            'cloudflare' => [
                ['id' => '@cf/zai-org/glm-4.7-flash', 'label' => 'GLM-4.7 Flash', 'tier' => 'Fast'],
                ['id' => '@cf/meta/llama-3.1-8b-instruct', 'label' => 'Llama 3.1 8B', 'tier' => 'Balanced'],
            ],
            default => [],
        };

        if ($catalog === [] && str_starts_with($provider, 'openai-compatible-')) {
            $isAgFamily = is_string($currentModel) && (str_starts_with($currentModel, 'ag/') || str_starts_with($currentModel, 'agy/'));
            if ($isAgFamily) {
                $catalog = [
                    ['id' => 'ag/gemini-3.8-flash-low', 'label' => 'Gemini 3.8 Flash Low', 'tier' => 'Fast'],
                    ['id' => 'ag/gemini-3.8-pro-medium', 'label' => 'Gemini 3.8 Pro Medium', 'tier' => 'Balanced'],
                    ['id' => 'ag/claude-opus-4-6-thinking', 'label' => 'Claude Opus 4.6 Thinking', 'tier' => 'Reasoning'],
                ];
            }
        }

        $trimmed = trim((string) $currentModel);
        if ($trimmed !== '' && ! collect($catalog)->contains(fn (array $item): bool => $item['id'] === $trimmed)) {
            array_unshift($catalog, [
                'id' => $trimmed,
                'label' => $trimmed,
                'tier' => 'Active',
            ]);
        }

        return $catalog;
    }

    /**
     * Persist a new active chat model for the given provider globally.
     */
    public function updateActiveModel(string $provider, string $newModel): string
    {
        $cleanModel = trim($newModel);
        if ($cleanModel === '' || strlen($cleanModel) > 160 || preg_match('/\s/', $cleanModel)) {
            throw new RuntimeException('Provide a valid model identifier without spaces.');
        }

        if ($provider === 'gemini') {
            Setting::setGlobal('gemini_chat_model', $cleanModel);
        } elseif ($provider === 'groq') {
            Setting::setGlobal('groq_model', $cleanModel);
        } elseif ($provider === 'cloudflare') {
            Setting::setGlobal('cloudflare_model', $cleanModel);
        } elseif ($provider === 'azure') {
            Setting::setGlobal('azure_deployment', $cleanModel);
        } elseif (str_starts_with($provider, 'openai-compatible-')) {
            $id = substr($provider, strlen('openai-compatible-'));
            $stored = Setting::get(AiSdkProviderService::OPENAI_COMPATIBLE_SETTINGS_KEY, '[]');
            $providers = is_string($stored) ? json_decode($stored, true) : $stored;
            if (! is_array($providers)) {
                $providers = [];
            }

            $found = false;
            foreach ($providers as $idx => $entry) {
                if (is_array($entry) && (string) ($entry['id'] ?? '') === $id) {
                    $providers[$idx]['model'] = $cleanModel;
                    $found = true;
                    break;
                }
            }

            if (! $found) {
                throw new RuntimeException('The configured OpenAI-compatible provider could not be found.');
            }

            Setting::setGlobal(AiSdkProviderService::OPENAI_COMPATIBLE_SETTINGS_KEY, json_encode($providers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } elseif (AiSdkProviderService::isSdkRouted($provider)) {
            Setting::setGlobal("{$provider}_model", $cleanModel);
        } else {
            throw new RuntimeException("Unsupported AI provider [{$provider}].");
        }

        return $cleanModel;
    }
}
