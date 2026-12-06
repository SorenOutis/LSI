<?php

namespace App\Ai\Tools;

use App\Study\StudyOverviewService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class StudyTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Get the current student\'s spaced-repetition study decks, cards due today, new cards available, study XP earned today, and practice sessions completed today.';
    }

    public function handle(Request $request): Stringable|string
    {
        $user = auth()->user();

        if (! $user) {
            return 'No user is currently authenticated.';
        }

        $overview = app(StudyOverviewService::class)->forUser($user, CarbonImmutable::now());
        $search = mb_strtolower(trim((string) ($request['search'] ?? '')));

        $decks = collect($overview['decks'])
            ->when($search !== '', fn ($items) => $items->filter(
                fn (array $deck): bool => str_contains(mb_strtolower($deck['title']), $search)
            ))
            ->map(fn (array $deck): array => [
                'id' => $deck['id'],
                'title' => $deck['title'],
                'due_today' => $deck['due'],
                'new_today' => $deck['new'],
                'url' => '/study/decks/'.$deck['id'],
            ])
            ->values()
            ->all();

        return (string) json_encode([
            'study_hub_url' => '/study',
            'due_today' => $overview['due'],
            'new_available_today' => $overview['new'],
            'daily_limit_reached' => $overview['limited'],
            'reviews_today' => $overview['reviews_today'],
            'xp_today' => $overview['xp_today'],
            'practice_sessions_today' => $overview['practice_today'],
            'decks' => $decks,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Optional deck title keyword filter.'),
        ];
    }
}
