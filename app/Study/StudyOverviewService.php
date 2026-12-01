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
    public function __construct(private readonly StudyDailyLimits $dailyLimits) {}

    /**
     * @return array{
     *     due: int,
     *     new: int,
     *     limited: bool,
     *     reviews_today: int,
     *     xp_today: int,
     *     practice_today: int,
     *     decks: array<int, array{id: int, title: string, slug: string, due: int, new: int, total_due: int, total_new: int}>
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

        $remaining = $this->dailyLimits->forDecks($decks, $user, $now);

        $rows = $decks->map(function (StudyDeck $deck) use ($remaining): array {
            $deckRemaining = $remaining[$deck->id] ?? ['new' => 0, 'reviews' => 0];
            $totalDue = (int) $deck->due_cards_count;
            $totalNew = (int) $deck->new_cards_count;

            return [
                'id' => $deck->id,
                'title' => $deck->title,
                'slug' => $deck->slug,
                'due' => min($totalDue, $deckRemaining['reviews']),
                'new' => min($totalNew, $deckRemaining['new']),
                'total_due' => $totalDue,
                'total_new' => $totalNew,
            ];
        })->values();

        $award = StudyDailyAward::query()
            ->where('user_id', $user->id)
            ->whereDate('awarded_on', $now->toDateString())
            ->first();

        return [
            'due' => (int) $rows->sum('due'),
            'new' => (int) $rows->sum('new'),
            'limited' => $rows->contains(fn (array $deck): bool => $deck['due'] === 0
                && $deck['new'] === 0
                && ($deck['total_due'] > 0 || $deck['total_new'] > 0)),
            'reviews_today' => (int) ($award?->cards_reviewed ?? 0),
            'xp_today' => (int) ($award?->xp_awarded ?? 0) + (int) ($award?->practice_xp ?? 0),
            'practice_today' => (int) ($award?->practice_completed ?? 0),
            'decks' => $rows->all(),
        ];
    }
}
