<?php

namespace App\Study;

use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\User;
use App\Support\StudyPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Remaining new/review allowance for the current calendar day.
 *
 * Limits are per deck and per student. A new card only spends the new-card
 * allowance on the day it is first introduced; later same-day repetitions do
 * not consume review slots. Review logs are the source of truth so an
 * abandoned or restarted session cannot hand out a fresh allowance.
 */
class StudyDailyLimits
{
    /**
     * @param  iterable<int, StudyDeck>  $decks
     * @return array<int, array{new: int, reviews: int, introduced: int, reviewed: int, new_limit: int, review_limit: int}>
     */
    public function forDecks(iterable $decks, User $user, ?CarbonImmutable $now = null): array
    {
        $decks = $decks instanceof Collection ? $decks->all() : $decks;
        $deckIds = [];

        foreach ($decks as $deck) {
            $deckIds[] = (int) $deck->id;
        }

        if ($deckIds === []) {
            return [];
        }

        $now ??= CarbonImmutable::now();

        $rows = StudyReviewLog::query()
            ->join('study_cards', 'study_cards.id', '=', 'study_review_logs.study_card_id')
            ->where('study_review_logs.user_id', $user->id)
            ->whereIn('study_cards.study_deck_id', $deckIds)
            ->whereBetween('study_review_logs.reviewed_at', [$now->startOfDay(), $now->endOfDay()])
            ->select([
                'study_review_logs.study_card_id',
                'study_cards.study_deck_id',
                'study_review_logs.was_new_card',
            ])
            ->get();

        $introducedCardIds = [];

        foreach ($rows as $row) {
            if ((bool) $row->was_new_card) {
                $introducedCardIds[(int) $row->study_card_id] = true;
            }
        }

        /** @var array<int, array<int, true>> $introduced */
        $introduced = [];
        /** @var array<int, array<int, true>> $reviewed */
        $reviewed = [];

        foreach ($rows as $row) {
            $deckId = (int) $row->study_deck_id;
            $cardId = (int) $row->study_card_id;

            if (isset($introducedCardIds[$cardId])) {
                $introduced[$deckId][$cardId] = true;

                continue;
            }

            $reviewed[$deckId][$cardId] = true;
        }

        $result = [];
        $userNewCardCap = StudyPreferences::for($user)->dailyMinutes();

        foreach ($decks as $deck) {
            $deckId = (int) $deck->id;
            $newLimit = max(0, (int) ($deck->new_cards_per_day ?? config('study.daily.new_cards')));

            if ($userNewCardCap !== null) {
                $newLimit = min($newLimit, $userNewCardCap);
            }

            $reviewLimit = max(0, (int) ($deck->reviews_per_day ?? config('study.daily.reviews')));
            $introducedCount = count($introduced[$deckId] ?? []);
            $reviewedCount = count($reviewed[$deckId] ?? []);

            $result[$deckId] = [
                'new' => max(0, $newLimit - $introducedCount),
                'reviews' => max(0, $reviewLimit - $reviewedCount),
                'introduced' => $introducedCount,
                'reviewed' => $reviewedCount,
                'new_limit' => $newLimit,
                'review_limit' => $reviewLimit,
            ];
        }

        return $result;
    }

    /**
     * @return array{new: int, reviews: int, introduced: int, reviewed: int, new_limit: int, review_limit: int}
     */
    public function forDeck(StudyDeck $deck, User $user, ?CarbonImmutable $now = null): array
    {
        return $this->forDecks([$deck], $user, $now)[(int) $deck->id];
    }
}
