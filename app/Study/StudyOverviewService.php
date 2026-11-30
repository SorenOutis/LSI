<?php

namespace App\Study;

use App\Models\StudyDailyAward;
use App\Models\StudyDeck;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Small read model shared by the dashboard card and the Activity Hub tab, so
 * both surfaces always agree on what is due today.
 */
final class StudyOverviewService
{
    /**
     * @return array{
     *     due: int,
     *     new: int,
     *     reviews_today: int,
     *     xp_today: int,
     *     practice_today: int,
     *     decks: array<int, array{id: int, title: string, slug: string, due: int, new: int}>
     * }
     */
    public function forUser(User $user, CarbonImmutable $now): array
    {
        $sectionIds = $user->sections()->pluck('sections.id')->all();

        $decks = StudyDeck::query()
            ->withCount([
                'cards',
                'cards as new_cards_count' => fn (Builder $cards) => $cards
                    ->whereDoesntHave('states', fn (Builder $states) => $states->where('user_id', $user->id)),
                'cards as due_cards_count' => fn (Builder $cards) => $cards
                    ->whereHas('states', fn (Builder $states) => $states
                        ->where('user_id', $user->id)
                        ->whereNotNull('due_at')
                        ->where('due_at', '<=', $now)),
            ])
            ->published()
            ->visibleToSections($sectionIds)
            ->orderBy('title')
            ->get();

        $rows = $decks->map(fn (StudyDeck $deck): array => [
            'id' => $deck->id,
            'title' => $deck->title,
            'slug' => $deck->slug,
            'due' => min((int) $deck->due_cards_count, $this->cap($deck->reviews_per_day, 'reviews')),
            'new' => min((int) $deck->new_cards_count, $this->cap($deck->new_cards_per_day, 'new_cards')),
        ])->values();

        $award = StudyDailyAward::query()
            ->withoutGlobalScope('workspace')
            ->where('user_id', $user->id)
            ->whereDate('awarded_on', $now->toDateString())
            ->first();

        return [
            'due' => (int) $rows->sum('due'),
            'new' => (int) $rows->sum('new'),
            'reviews_today' => (int) ($award?->cards_reviewed ?? 0),
            'xp_today' => (int) ($award?->xp_awarded ?? 0),
            'practice_today' => (int) ($award?->practice_completed ?? 0),
            'decks' => $rows->all(),
        ];
    }

    private function cap(?int $value, string $configKey): int
    {
        return max(0, $value ?? (int) config("study.daily.{$configKey}", 0));
    }
}
