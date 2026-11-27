<?php

declare(strict_types=1);

namespace App\Services;

use App\Ai\Agents\BotChitchatAgent;
use App\Models\AiBot;
use App\Models\AiBotTeamMessage;
use App\Models\Workspace;
use App\Support\AiBotChitchat;
use App\Support\AiBotsGate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\AiManager;
use Throwable;

/**
 * Generates short casual office banter between two active bots in a workspace
 * using the dedicated multi-provider chitchat failover pool.
 */
class AiBotChitchatService
{
    private const SLOT_PROVIDER_KEY = 'chitchat_slot';

    private const MAX_HISTORY_KEEP = 60;

    private const MAX_LINE_CHARS = 180;

    /**
     * @return list<AiBotTeamMessage>
     */
    public function generateExchange(Workspace $workspace, bool $ignoreInterval = false): array
    {
        if (! AiBotsGate::enabled() || ! AiBotChitchat::enabled()) {
            return [];
        }

        if ($workspace->archived_at !== null) {
            return [];
        }

        $todayMessages = AiBotTeamMessage::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->chitchatToday()
            ->count();

        if (intdiv($todayMessages, 2) >= AiBotChitchat::dailyCap()) {
            return [];
        }

        if (! $ignoreInterval) {
            $latestChitchat = AiBotTeamMessage::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspace->id)
                ->where('kind', AiBotTeamMessage::KIND_CHITCHAT)
                ->latest('created_at')
                ->first(['created_at']);

            if ($latestChitchat?->created_at?->gt(now()->subMinutes(AiBotChitchat::intervalMinutes()))) {
                return [];
            }
        }

        $bots = AiBot::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->active()
            ->orderBy('id')
            ->get();

        if ($bots->count() < 2) {
            return [];
        }

        $recentSpeakerIds = AiBotTeamMessage::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->where('kind', AiBotTeamMessage::KIND_CHITCHAT)
            ->latest('id')
            ->limit(6)
            ->pluck('bot_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $orderedBots = $bots->sortBy(function (AiBot $bot) use ($recentSpeakerIds): int {
            $pos = array_search((int) $bot->id, $recentSpeakerIds, true);

            return $pos === false ? -1000 : (100 - $pos);
        })->values();

        /** @var AiBot $botA */
        $botA = $orderedBots->get(0);
        /** @var AiBot $botB */
        $botB = $orderedBots->get(1);

        $slots = $this->orderedSlots(AiBotChitchat::effectiveProviders());
        if ($slots === []) {
            return [];
        }

        $recentLines = AiBotTeamMessage::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->where('kind', AiBotTeamMessage::KIND_CHITCHAT)
            ->with('bot:id,name')
            ->latest('id')
            ->limit(3)
            ->get()
            ->reverse()
            ->map(fn (AiBotTeamMessage $msg): string => ($msg->bot?->name ?? 'Bot').': '.$msg->body)
            ->values()
            ->all();

        $instructions = $this->buildInstructions();
        $prompt = $this->buildPrompt($botA, $botB, $recentLines);

        foreach ($slots as $slot) {
            try {
                try {
                    $rawText = $this->runSlot($slot, $instructions, $prompt);
                } catch (Throwable $firstException) {
                    if (
                        $slot['provider'] === 'groq'
                        && $slot['model'] !== 'openai/gpt-oss-20b'
                        && str_contains($firstException->getMessage(), 'does not exist or you do not have access')
                    ) {
                        $fallbackSlot = array_merge($slot, ['model' => 'openai/gpt-oss-20b']);
                        $rawText = $this->runSlot($fallbackSlot, $instructions, $prompt);
                    } else {
                        throw $firstException;
                    }
                }
                $lines = $this->parseExchange($rawText);

                if ($lines === null) {
                    continue;
                }

                $first = AiBotTeamMessage::query()->create([
                    'workspace_id' => $workspace->id,
                    'bot_id' => $botA->id,
                    'kind' => AiBotTeamMessage::KIND_CHITCHAT,
                    'severity' => null,
                    'body' => $lines['opener'],
                    'finding_id' => null,
                ]);

                $second = AiBotTeamMessage::query()->create([
                    'workspace_id' => $workspace->id,
                    'bot_id' => $botB->id,
                    'kind' => AiBotTeamMessage::KIND_CHITCHAT,
                    'severity' => null,
                    'body' => $lines['reply'],
                    'finding_id' => null,
                ]);

                AiBotChitchat::clearCooldown($slot['id']);
                AiBotChitchat::recordLastUsedProvider($slot);
                $this->pruneOldChitchat($workspace->id);

                return [$first, $second];
            } catch (Throwable $exception) {
                AiBotChitchat::markProviderCooldown($slot['id']);
                Log::warning('Bot office chitchat slot failed; failing over if another slot exists.', [
                    'workspace_id' => $workspace->id,
                    'slot_id' => $slot['id'],
                    'slot_label' => $slot['label'],
                    'provider' => $slot['provider'],
                    'error' => Str::limit($exception->getMessage(), 300, ''),
                ]);
            }
        }

        return [];
    }

    /**
     * Non-cooling-down slots first, cooling-down slots last as fallback.
     *
     * @param  list<array{id: string, label: string, provider: string, model: string, api_key: ?string, url: ?string, enabled: bool}>  $slots
     * @return list<array{id: string, label: string, provider: string, model: string, api_key: ?string, url: ?string, enabled: bool}>
     */
    private function orderedSlots(array $slots): array
    {
        $ready = [];
        $cooling = [];

        foreach ($slots as $slot) {
            if (AiBotChitchat::isProviderCoolingDown($slot['id'])) {
                $cooling[] = $slot;
            } else {
                $ready[] = $slot;
            }
        }

        return array_merge($ready, $cooling);
    }

    /**
     * Configure an ephemeral `chitchat_slot` provider on AiManager and clean it
     * up in `finally` so Octane workers never leak chitchat keys.
     *
     * @param  array{id: string, label: string, provider: string, model: string, api_key: ?string, url: ?string, enabled: bool}  $slot
     */
    private function runSlot(array $slot, string $instructions, string $prompt): string
    {
        $driver = $slot['provider'] === 'openai-compatible'
            ? 'openai'
            : $slot['provider'];

        $providerConfig = array_filter([
            'driver' => $driver,
            'key' => $slot['api_key'] ?? '',
            'url' => $slot['url'],
            'models' => [
                'text' => [
                    'default' => $slot['model'],
                ],
            ],
        ], fn (mixed $value): bool => $value !== null);

        $manager = app(AiManager::class);
        config(['ai.providers.'.self::SLOT_PROVIDER_KEY => $providerConfig]);
        $manager->forgetInstance(self::SLOT_PROVIDER_KEY);

        try {
            $agent = new BotChitchatAgent(
                chitchatInstructions: $instructions,
                providerName: self::SLOT_PROVIDER_KEY,
                modelName: $slot['model'],
            );

            $response = $agent->prompt($prompt, timeout: 8);

            return trim((string) $response);
        } finally {
            $manager->forgetInstance(self::SLOT_PROVIDER_KEY);
            config(['ai.providers.'.self::SLOT_PROVIDER_KEY => null]);
        }
    }

    private function buildInstructions(): string
    {
        return implode("\n", [
            'You write a brief, collegial 2-line workplace dialogue between two team members.',
            'Rules:',
            '- Address each other naturally by their actual names (NEVER say "Bot A", "Bot B", or "bot").',
            '- Keep it lighthearted and workplace-themed (coffee bar, personal offices, patrol shifts, gaming breaks, keeping operations smooth).',
            '- Never mention real student names, grades, emails, or confidential data.',
            '- Each line must be 1 short sentence, under 130 characters.',
            '- Reply ONLY with valid JSON: {"opener": "...", "reply": "..."} and nothing else.',
        ]);
    }

    /**
     * @param  list<string>  $recentLines
     */
    private function buildPrompt(AiBot $botA, AiBot $botB, array $recentLines): string
    {
        $roleA = $botA->title ?: ($botA->isCoordinator() ? 'Chief of Staff' : 'Specialist');
        $roleB = $botB->title ?: ($botB->isCoordinator() ? 'Chief of Staff' : 'Specialist');

        $lines = [
            "First speaker: {$botA->name} ({$roleA})",
            "Second speaker: {$botB->name} ({$roleB})",
        ];

        if ($recentLines !== []) {
            $lines[] = 'Recent office chatter (avoid repeating):';
            foreach ($recentLines as $line) {
                $lines[] = '- '.$line;
            }
        }

        $lines[] = "Write {$botA->name}'s opener and {$botB->name}'s reply as JSON.";

        return implode("\n", $lines);
    }

    /**
     * @return array{opener: string, reply: string}|null
     */
    private function parseExchange(string $raw): ?array
    {
        $cleaned = trim($raw);
        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $cleaned) ?? $cleaned;

        $decoded = json_decode($cleaned, true);
        if (is_array($decoded) && is_string($decoded['opener'] ?? null) && is_string($decoded['reply'] ?? null)) {
            $opener = $this->sanitizeLine($decoded['opener']);
            $reply = $this->sanitizeLine($decoded['reply']);

            if ($opener !== '' && $reply !== '') {
                return ['opener' => $opener, 'reply' => $reply];
            }
        }

        // Fallback if a small model outputs 2 plain lines instead of JSON.
        $parts = array_values(array_filter(array_map(
            fn (string $line): string => $this->sanitizeLine($line),
            preg_split('/\r?\n+/', $cleaned) ?: [],
        )));

        if (count($parts) >= 2) {
            return ['opener' => $parts[0], 'reply' => $parts[1]];
        }

        return null;
    }

    private function sanitizeLine(string $line): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', strip_tags($line)));
        $clean = trim($clean, "\"' ");

        return Str::limit($clean, self::MAX_LINE_CHARS, '');
    }

    private function pruneOldChitchat(int $workspaceId): void
    {
        $keepIds = AiBotTeamMessage::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->where('kind', AiBotTeamMessage::KIND_CHITCHAT)
            ->latest('id')
            ->limit(self::MAX_HISTORY_KEEP)
            ->pluck('id');

        if ($keepIds->count() < self::MAX_HISTORY_KEEP) {
            return;
        }

        AiBotTeamMessage::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->where('kind', AiBotTeamMessage::KIND_CHITCHAT)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }
}
