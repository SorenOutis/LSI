<?php

namespace App\Study;

use App\Contracts\StudyScheduler;
use App\Enums\StudyRating;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\StudySessionItem;
use App\Models\User;
use App\Services\CourseProgressService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Owns the lifecycle of a review session: building its queue, handing out the
 * next card, applying a rating through the scheduler, and closing it out.
 */
class StudySessionService
{
    public function __construct(
        private readonly StudyScheduler $scheduler,
        private readonly StudyXpService $xp,
        private readonly StudyDailyLimits $dailyLimits,
        private readonly CourseProgressService $courseProgress,
    ) {}

    /**
     * Resume the student's open session for this deck, or queue a fresh one.
     * Expired sessions are abandoned so they cannot block today's queue.
     */
    public function open(StudyDeck $deck, User $user, CarbonImmutable $now): ?StudySession
    {
        $existing = StudySession::query()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_REVIEW)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->latest('id')
            ->first();

        if ($existing !== null) {
            if ($this->isExpired($existing, $now)) {
                $this->abandon($existing, $now, StudySession::STATUS_EXPIRED);
            } elseif ($this->nextItem($existing) !== null) {
                return $existing;
            } else {
                $this->complete($existing, $now);
            }
        }

        return $this->start($deck, $user, $now);
    }

    /**
     * Resume the student's open Learn session for this deck, or start one.
     * Learn mode is the first pass through unseen cards; it never touches
     * SRS state until the student answers "Got it".
     */
    public function openLearn(StudyDeck $deck, User $user, CarbonImmutable $now, bool $includeSeenFallback = false): ?StudySession
    {
        $existing = StudySession::query()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_LEARN)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->latest('id')
            ->first();

        if ($existing !== null) {
            if ($this->isExpired($existing, $now)) {
                $this->abandon($existing, $now, StudySession::STATUS_EXPIRED);
            } elseif ($this->nextItem($existing) !== null) {
                return $existing;
            } else {
                $this->complete($existing, $now);
            }
        }

        return $this->startLearn($deck, $user, $now, $includeSeenFallback);
    }

    /** Queue only the cards the student has never seen, within the daily new-card allowance. */
    public function startLearn(StudyDeck $deck, User $user, CarbonImmutable $now, bool $includeSeenFallback = false): ?StudySession
    {
        $remaining = $this->dailyLimits->forDeck($deck, $user, $now);

        $cardIds = StudyCard::query()
            ->where('study_deck_id', $deck->id)
            ->whereDoesntHave('states', fn (Builder $state) => $state->where('user_id', $user->id))
            ->orderBy('position')
            ->orderBy('id')
            ->limit(max(0, $remaining['new']))
            ->pluck('id');

        if ($cardIds->isEmpty() && $includeSeenFallback) {
            $cardIds = StudyCard::query()
                ->where('study_deck_id', $deck->id)
                ->orderBy('position')
                ->orderBy('id')
                ->limit(max(1, (int) ($deck->new_cards_per_day ?: 20)))
                ->pluck('id');
        }

        if ($cardIds->isEmpty()) {
            return null;
        }

        return $this->createSession($deck, $user, $now, StudySession::MODE_LEARN, $cardIds);
    }

    /** Queue due reviews first, then unseen cards, within the remaining daily allowance. */
    public function start(StudyDeck $deck, User $user, CarbonImmutable $now): ?StudySession
    {
        $cardIds = $this->queueCardIds($deck, $user, $now);

        if ($cardIds->isEmpty()) {
            return null;
        }

        return $this->createSession($deck, $user, $now, StudySession::MODE_REVIEW, $cardIds);
    }

    /** Create the session row and its card queue in one transaction. */
    private function createSession(
        StudyDeck $deck,
        User $user,
        CarbonImmutable $now,
        string $mode,
        Collection $cardIds,
    ): StudySession {
        return DB::transaction(function () use ($deck, $user, $now, $mode, $cardIds): StudySession {
            $session = StudySession::create([
                'workspace_id' => $deck->workspace_id,
                'user_id' => $user->id,
                'study_deck_id' => $deck->id,
                'mode' => $mode,
                'status' => StudySession::STATUS_ACTIVE,
                'cards_total' => $cardIds->count(),
                'cards_completed' => 0,
                'cards_correct' => 0,
                'xp_awarded' => 0,
                'started_at' => $now,
                'last_activity_at' => $now,
                'expires_at' => $now->addHours($this->sessionTtlHours()),
            ]);

            $timestamp = $now->toDateTimeString();

            StudySessionItem::query()->insert($cardIds->map(fn (int $cardId, int $index): array => [
                'study_session_id' => $session->id,
                'study_card_id' => $cardId,
                'position' => $index,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ])->all());

            return $session;
        });
    }

    public function nextItem(StudySession $session): ?StudySessionItem
    {
        return $session->items()
            ->whereNull('answered_at')
            ->orderBy('position')
            ->orderBy('id')
            ->first();
    }

    /**
     * Apply one answer. "Again" sends the card back to the end of the queue and
     * keeps the item open, so a session only completes on a passing rating.
     *
     * The session and item are locked so a double-submit (two tabs, retry, or
     * fast double click) can only consume the card once.
     */
    public function answer(
        StudySession $session,
        StudySessionItem $item,
        StudyRating $rating,
        ?int $elapsedMs = null,
        ?CarbonImmutable $now = null,
    ): StudySession {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($session, $item, $rating, $elapsedMs, $now): StudySession {
            $session = StudySession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($session->status !== StudySession::STATUS_ACTIVE) {
                throw new DomainException('This study session is no longer active.');
            }

            $item = StudySessionItem::query()
                ->whereKey($item->id)
                ->where('study_session_id', $session->id)
                ->lockForUpdate()
                ->first();

            if ($item === null || $item->isAnswered()) {
                throw new DomainException('This card was already answered. Reloading the next card.');
            }

            $next = $this->nextItem($session);

            if ($next === null || $next->id !== $item->id) {
                throw new DomainException('This card is no longer the next card. Reloading the queue.');
            }

            $card = $item->card;

            // Learn mode defers all SRS bookkeeping: "Still learning" only
            // re-queues the card, and a passing answer is the first time the
            // card enters the scheduler (was_new_card = true).
            $recordsState = $session->mode !== StudySession::MODE_LEARN
                || $rating !== StudyRating::Again;

            if ($recordsState) {
                [$state, $snapshot] = $this->stateSnapshot($session->user_id, $card);

                $isNew = $state === null;
                $result = $this->scheduler->schedule($snapshot, $rating, $now);
                $state ??= new StudyCardState([
                    'user_id' => $session->user_id,
                    'study_card_id' => $card->id,
                ]);

                $state->fill([
                    'workspace_id' => $session->workspace_id,
                    'state' => $result->state,
                    'ease_factor' => $result->easeFactor,
                    'interval_days' => $result->intervalDays,
                    'repetitions' => $result->repetitions,
                    'lapses' => $result->lapses,
                    'due_at' => $result->dueAt,
                    'last_reviewed_at' => $now,
                ])->save();

                StudyReviewLog::create([
                    'workspace_id' => $session->workspace_id,
                    'user_id' => $session->user_id,
                    'study_card_id' => $card->id,
                    'study_session_id' => $session->id,
                    'rating' => $rating,
                    'was_new_card' => $isNew,
                    'previous_interval_days' => $snapshot->intervalDays,
                    'next_interval_days' => $result->intervalDays,
                    'previous_ease' => $snapshot->easeFactor,
                    'next_ease' => $result->easeFactor,
                    'elapsed_ms' => $elapsedMs !== null ? max(0, min(3_600_000, $elapsedMs)) : null,
                    'reviewed_at' => $now,
                ]);

                $awardedXp = $this->xp->awardCardReview($session->user, $card->id, $now);
                $session->xp_awarded = ((int) $session->xp_awarded) + $awardedXp;
            }

            if ($rating === StudyRating::Again) {
                $item->forceFill([
                    'answered_at' => null,
                    'rating' => null,
                    'is_correct' => null,
                    'position' => ((int) $session->items()->max('position')) + 1,
                ])->save();
            } else {
                $item->forceFill([
                    'answered_at' => $now,
                    'rating' => $rating,
                    'is_correct' => $rating->passes(),
                ])->save();

                $session->cards_completed++;
                $session->cards_correct++;
            }

            $session->last_activity_at = $now;
            $session->expires_at = $now->addHours($this->sessionTtlHours());
            $session->save();

            if ($this->nextItem($session) === null) {
                $this->complete($session, $now);
            }

            return $session->refresh();
        });
    }

    /**
     * Preview the next interval for every rating without changing SRS state.
     *
     * @return array{again: string, hard: string, good: string, easy: string}
     */
    public function previewIntervals(StudyCard $card, User $user, CarbonImmutable $now): array
    {
        [, $snapshot] = $this->stateSnapshot($user->id, $card);

        $intervals = [];

        foreach (StudyRating::cases() as $rating) {
            $result = $this->scheduler->schedule($snapshot, $rating, $now);
            $intervals[$rating->value] = $this->formatInterval($result->dueAt, $now);
        }

        /** @var array{again: string, hard: string, good: string, easy: string} $intervals */
        return $intervals;
    }

    public function complete(StudySession $session, CarbonImmutable $now): void
    {
        $session->forceFill([
            'status' => StudySession::STATUS_COMPLETED,
            'completed_at' => $session->completed_at ?? $now,
            'last_activity_at' => $now,
            'expires_at' => null,
        ])->save();

        if ($session->study_deck_id) {
            StudyDeckAnalytics::forget((int) $session->study_deck_id);

            // Finishing a session on a lesson-sourced deck completes that
            // deck's lesson item; the lesson completion then derives from
            // its items as usual. Idempotent per item, so repeated sessions
            // never double-pay course XP.
            $deck = $session->deck;

            if ($deck !== null) {
                $this->courseProgress->completeDeckItem($session->user, $deck, $now);
            }
        }
    }

    public function expireIfStale(StudySession $session, CarbonImmutable $now): bool
    {
        if ($session->status !== StudySession::STATUS_ACTIVE || ! $this->isExpired($session, $now)) {
            return false;
        }

        $this->abandon($session, $now, StudySession::STATUS_EXPIRED);

        return true;
    }

    public function abandon(
        StudySession $session,
        CarbonImmutable $now,
        string $status = StudySession::STATUS_ABANDONED,
    ): void {
        if ($session->status !== StudySession::STATUS_ACTIVE) {
            return;
        }

        $session->forceFill([
            'status' => $status,
            'completed_at' => $now,
            'last_activity_at' => $now,
            'expires_at' => null,
        ])->save();

        if ($session->study_deck_id) {
            StudyDeckAnalytics::forget((int) $session->study_deck_id);
        }
    }

    /**
     * @return Collection<int, int>
     */
    private function queueCardIds(StudyDeck $deck, User $user, CarbonImmutable $now): Collection
    {
        $remaining = $this->dailyLimits->forDeck($deck, $user, $now);

        $due = StudyCardState::query()
            ->where('user_id', $user->id)
            ->whereNotNull('due_at')
            ->where('due_at', '<=', $now)
            ->whereHas('card', fn (Builder $card) => $card->where('study_deck_id', $deck->id))
            ->orderBy('due_at')
            ->limit($remaining['reviews'])
            ->pluck('study_card_id');

        $new = StudyCard::query()
            ->where('study_deck_id', $deck->id)
            ->whereDoesntHave('states', fn (Builder $state) => $state->where('user_id', $user->id))
            ->orderBy('position')
            ->orderBy('id')
            ->limit($remaining['new'])
            ->pluck('id');

        return $due->merge($new)->unique()->values();
    }

    /**
     * @return array{0: StudyCardState|null, 1: CardStateSnapshot}
     */
    private function stateSnapshot(int $userId, StudyCard $card): array
    {
        /** @var StudyCardState|null $state */
        $state = StudyCardState::query()
            ->where('user_id', $userId)
            ->where('study_card_id', $card->id)
            ->first();

        return [
            $state,
            new CardStateSnapshot(
                state: $state?->state ?? StudyCardState::STATE_NEW,
                easeFactor: $state?->ease_factor ?? (float) config('study.srs.initial_ease', 2.5),
                intervalDays: $state?->interval_days ?? 0,
                repetitions: $state?->repetitions ?? 0,
                lapses: $state?->lapses ?? 0,
            ),
        ];
    }

    private function isExpired(StudySession $session, CarbonImmutable $now): bool
    {
        return $session->expires_at !== null && $session->expires_at->lessThanOrEqualTo($now);
    }

    private function sessionTtlHours(): int
    {
        return max(1, (int) config('study.session_ttl_hours', 24));
    }

    private function formatInterval(CarbonImmutable $dueAt, CarbonImmutable $now): string
    {
        $minutes = max(1, (int) ceil($now->diffInMinutes($dueAt)));

        if ($minutes < 60) {
            return $minutes.'m';
        }

        if ($minutes < 1440) {
            return max(1, (int) round($minutes / 60)).'h';
        }

        return max(1, (int) round($minutes / 1440)).'d';
    }
}
