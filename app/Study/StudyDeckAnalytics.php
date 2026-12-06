<?php

namespace App\Study;

use App\Enums\StudyRating;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Read-only teacher view of how a deck is actually being studied: participation,
 * session completion, the cards students keep missing, and recent activity.
 */
final class StudyDeckAnalytics
{
    public const CACHE_TTL_SECONDS = 600;

    public static function cacheKey(int $deckId): string
    {
        return "study:deck:{$deckId}:analytics";
    }

    public static function forget(int $deckId): void
    {
        Cache::forget(self::cacheKey($deckId));
    }

    /**
     * @return array{
     *     learners: int,
     *     reviewed_cards: int,
     *     reviews: int,
     *     again_rate: int,
     *     completed_sessions: int,
     *     abandoned_sessions: int,
     *     active_sessions: int,
     *     completion_rate: int,
     *     cards: array<int, array{id: int, prompt: string, type: string, reviews: int, again: int, lapses: int}>,
     *     activity: array<int, array{label: string, count: int, height: int}>
     * }
     */
    public function forDeck(StudyDeck $deck, ?CarbonImmutable $now = null, bool $fresh = false): array
    {
        if ($now !== null || $fresh) {
            return $this->compute($deck, $now ?? CarbonImmutable::now());
        }

        return Cache::remember(
            self::cacheKey((int) $deck->id),
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->compute($deck, CarbonImmutable::now()),
        );
    }

    /**
     * @return array{
     *     learners: int,
     *     reviewed_cards: int,
     *     reviews: int,
     *     again_rate: int,
     *     completed_sessions: int,
     *     abandoned_sessions: int,
     *     active_sessions: int,
     *     completion_rate: int,
     *     cards: array<int, array{id: int, prompt: string, type: string, reviews: int, again: int, lapses: int}>,
     *     activity: array<int, array{label: string, count: int, height: int}>
     * }
     */
    private function compute(StudyDeck $deck, CarbonImmutable $now): array
    {
        $cardIds = $deck->cards()->pluck('id');

        $baseLogs = StudyReviewLog::query()->whereIn('study_card_id', $cardIds);
        $reviews = (clone $baseLogs)->count();
        $again = (clone $baseLogs)->where('rating', StudyRating::Again)->count();

        $learners = StudyCardState::query()
            ->whereIn('study_card_id', $cardIds)
            ->distinct()
            ->count('user_id');

        $completed = StudySession::query()
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_REVIEW)
            ->where('status', StudySession::STATUS_COMPLETED)
            ->count();

        $abandoned = StudySession::query()
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_REVIEW)
            ->whereIn('status', [StudySession::STATUS_ABANDONED, StudySession::STATUS_EXPIRED])
            ->count();

        $active = StudySession::query()
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_REVIEW)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', $now))
            ->count();

        $cards = StudyCard::query()
            ->where('study_deck_id', $deck->id)
            ->withCount([
                'reviewLogs as reviews_count',
                'reviewLogs as again_count' => fn ($query) => $query->where('rating', StudyRating::Again),
            ])
            ->withSum('states as lapses_sum', 'lapses')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->sortBy([
                fn (StudyCard $a, StudyCard $b): int => (int) $b->again_count <=> (int) $a->again_count,
                fn (StudyCard $a, StudyCard $b): int => (int) ($b->lapses_sum ?? 0) <=> (int) ($a->lapses_sum ?? 0),
                fn (StudyCard $a, StudyCard $b): int => (int) $b->reviews_count <=> (int) $a->reviews_count,
                fn (StudyCard $a, StudyCard $b): int => (int) $a->position <=> (int) $b->position,
            ])
            ->take(12)
            ->map(fn (StudyCard $card): array => [
                'id' => $card->id,
                'prompt' => $card->promptText(),
                'type' => $card->type->label(),
                'reviews' => (int) $card->reviews_count,
                'again' => (int) $card->again_count,
                'lapses' => (int) ($card->lapses_sum ?? 0),
            ])
            ->values()
            ->all();

        $start = $now->startOfDay()->subDays(13);
        $rows = StudyReviewLog::query()
            ->whereIn('study_card_id', $cardIds)
            ->where('reviewed_at', '>=', $start)
            ->selectRaw('DATE(reviewed_at) as day, COUNT(*) as total')
            ->groupBy(DB::raw('DATE(reviewed_at)'))
            ->pluck('total', 'day');

        $activity = [];
        $peak = 1;

        for ($offset = 0; $offset < 14; $offset++) {
            $date = $start->addDays($offset);
            $count = (int) ($rows[$date->toDateString()] ?? 0);
            $peak = max($peak, $count);
            $activity[] = [
                'label' => $date->format('j M'),
                'count' => $count,
                'height' => 0,
            ];
        }

        $activity = array_map(function (array $day) use ($peak): array {
            $day['height'] = $day['count'] === 0
                ? 4
                : max(10, (int) round(($day['count'] / $peak) * 100));

            return $day;
        }, $activity);

        $settled = $completed + $abandoned;

        return [
            'learners' => $learners,
            'reviewed_cards' => (clone $baseLogs)->distinct()->count('study_card_id'),
            'reviews' => $reviews,
            'again_rate' => $reviews > 0 ? (int) round(($again / $reviews) * 100) : 0,
            'completed_sessions' => $completed,
            'abandoned_sessions' => $abandoned,
            'active_sessions' => $active,
            'completion_rate' => $settled > 0 ? (int) round(($completed / $settled) * 100) : 0,
            'cards' => $cards,
            'activity' => $activity,
        ];
    }
}
