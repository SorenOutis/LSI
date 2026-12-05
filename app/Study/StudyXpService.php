<?php

namespace App\Study;

use App\Models\Season;
use App\Models\SectionProgress;
use App\Models\StudyDailyAward;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\User;
use App\Support\GamificationSyncContext;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Daily study XP. One ledger row per user/day records reviews and practice
 * completions, and XP is only paid while the row is under its cap. Mirroring
 * follows ClaimXpService so section leaderboards stay in parity with the
 * amount written to gamification history.
 */
final class StudyXpService
{
    /**
     * Award XP for one reviewed card. Call this AFTER the review log row is
     * written: a second review of the same card on the same day pays nothing,
     * which is the anti-farm rule.
     */
    public function awardCardReview(User $user, int $cardId, CarbonImmutable $now): int
    {
        $alreadyReviewedToday = StudyReviewLog::query()
            ->where('user_id', $user->id)
            ->where('study_card_id', $cardId)
            ->where('reviewed_at', '>=', $now->startOfDay())
            ->where('reviewed_at', '<=', $now->endOfDay())
            ->count() > 1;

        return $this->award(
            user: $user,
            now: $now,
            cards: 1,
            xp: $alreadyReviewedToday ? 0 : max(0, (int) config('study.daily.xp_per_card', 1)),
            xpCap: max(0, (int) config('study.daily.xp_daily_cap', 40)),
            reason: 'Study Review',
            description: 'Reviewed a flashcard',
        );
    }

    /** Check whether the student has already claimed the one-time practice XP for a deck. */
    public function hasClaimedPracticeXp(User $user, int $deckId): bool
    {
        return StudySession::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deckId)
            ->where('mode', StudySession::MODE_PRACTICE)
            ->where('xp_awarded', '>', 0)
            ->exists();
    }

    /**
     * Award one-time practice completion XP per deck. Students can still
     * practice the same deck as many times as they want without earning
     * repeated XP.
     */
    public function awardPracticeCompletion(User $user, CarbonImmutable $now, ?StudySession $session = null): int
    {
        return DB::transaction(function () use ($user, $now, $session): int {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $row = $this->lockDailyAwardRow($user, $now);
            $row->practice_completed++;

            $alreadyClaimed = $session?->study_deck_id !== null
                ? $this->hasClaimedPracticeXp($user, (int) $session->study_deck_id)
                : (StudySession::withoutGlobalScopes()
                    ->where('user_id', $user->id)
                    ->where('mode', StudySession::MODE_PRACTICE)
                    ->where('xp_awarded', '>', 0)
                    ->exists() || $row->practice_xp > 0);

            $deck = $session !== null
                ? ($session->relationLoaded('deck') ? $session->deck : $session->deck()->first())
                : null;
            $configuredXp = $deck !== null
                ? $deck->effectivePracticeXp()
                : max(0, (int) config('study.daily.practice_xp', 10));

            $delta = $alreadyClaimed ? 0 : $configuredXp;
            $row->practice_xp += $delta;
            $row->save();

            if ($delta <= 0) {
                return 0;
            }

            if ($session !== null) {
                $session->forceFill(['xp_awarded' => $delta])->save();
            }

            $this->mirrorIntoProgress($user, $delta);
            $user->recordGamificationHistory(
                $delta,
                0,
                'Practice Session',
                'Completed deck practice session',
                null,
                Season::current()?->id,
                null,
                false,
            );

            return $delta;
        }, 3);
    }

    /**
     * Build an accumulated-XP snapshot for a study session.
     *
     * @return array{
     *     session_xp: int,
     *     total_xp: int,
     *     level: int,
     *     prev_level: int,
     *     leveled_up: bool,
     *     level_xp: int,
     *     prev_level_xp: int,
     *     level_target_xp: int,
     *     xp_to_next_level: int,
     *     today_xp: int,
     *     review_xp_today: int,
     *     review_xp_cap: int,
     *     practice_xp_today: int,
     *     practice_xp_reward: int,
     *     deck_xp_claimed: bool
     * }
     */
    public function summaryForSession(User $user, StudySession $session): array
    {
        $sessionXp = max(0, (int) $session->xp_awarded);
        $season = Season::current();
        $totalXp = $season !== null
            ? max(0, (int) ($user->seasonProgress()->where('season_id', $season->id)->value('exp') ?? 0))
            : max(0, (int) $user->exp);
        $prevTotalXp = max(0, $totalXp - $sessionXp);

        $level = SectionProgress::levelFromExp($totalXp);
        $prevLevel = SectionProgress::levelFromExp($prevTotalXp);
        $leveledUp = $sessionXp > 0 && $level > $prevLevel;
        $levelXp = $totalXp % 100;
        $prevLevelXp = $leveledUp ? 0 : ($prevTotalXp % 100);

        $awardDate = ($session->completed_at ?? CarbonImmutable::now())->toDateString();
        $award = StudyDailyAward::query()
            ->where('user_id', $user->id)
            ->whereDate('awarded_on', $awardDate)
            ->first(['xp_awarded', 'practice_xp']);

        $reviewXpCap = max(0, (int) config('study.daily.xp_daily_cap', 40));
        $deck = $session->relationLoaded('deck')
            ? $session->deck
            : ($session->study_deck_id !== null ? $session->deck()->first() : null);
        $practiceXpReward = $deck !== null
            ? $deck->effectivePracticeXp()
            : max(0, (int) config('study.daily.practice_xp', 10));
        $reviewXpToday = max(0, (int) ($award?->xp_awarded ?? 0));
        $practiceXpToday = max(0, (int) ($award?->practice_xp ?? 0));
        $deckXpClaimed = $session->mode === StudySession::MODE_PRACTICE && $session->study_deck_id !== null
            ? $this->hasClaimedPracticeXp($user, (int) $session->study_deck_id)
            : false;

        return [
            'session_xp' => $sessionXp,
            'total_xp' => $totalXp,
            'level' => $level,
            'prev_level' => $prevLevel,
            'leveled_up' => $leveledUp,
            'level_xp' => $levelXp,
            'prev_level_xp' => $prevLevelXp,
            'level_target_xp' => 100,
            'xp_to_next_level' => 100 - $levelXp,
            'today_xp' => $reviewXpToday + $practiceXpToday,
            'review_xp_today' => $reviewXpToday,
            'review_xp_cap' => $reviewXpCap,
            'practice_xp_today' => $practiceXpToday,
            'practice_xp_reward' => $practiceXpReward,
            'deck_xp_claimed' => $deckXpClaimed,
        ];
    }

    private function lockDailyAwardRow(User $user, CarbonImmutable $now): StudyDailyAward
    {
        $workspaceId = app(WorkspaceContext::class)->id() ?? $user->current_workspace_id;
        $lookup = [
            'workspace_id' => $workspaceId,
            'user_id' => $user->id,
            'awarded_on' => $now->startOfDay(),
        ];

        try {
            $row = StudyDailyAward::query()->firstOrCreate($lookup, [
                'cards_reviewed' => 0,
                'xp_awarded' => 0,
                'practice_completed' => 0,
                'practice_xp' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request created today's ledger row first.
            $row = StudyDailyAward::query()
                ->where($lookup)
                ->firstOrFail();
        }

        /** @var StudyDailyAward $locked */
        $locked = StudyDailyAward::query()
            ->whereKey($row->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }

    private function award(
        User $user,
        CarbonImmutable $now,
        int $cards,
        int $xp,
        ?int $xpCap,
        string $reason,
        string $description,
    ): int {
        return DB::transaction(function () use ($user, $now, $cards, $xp, $xpCap, $reason, $description): int {
            $row = $this->lockDailyAwardRow($user, $now);

            $row->cards_reviewed += $cards;
            $delta = $xpCap === null ? $xp : max(0, min($xp, $xpCap - $row->xp_awarded));
            $row->xp_awarded += $delta;
            $row->save();

            if ($delta <= 0) {
                return 0;
            }

            $this->mirrorIntoProgress($user, $delta);
            $user->recordGamificationHistory(
                $delta,
                0,
                $reason,
                $description,
                null,
                Season::current()?->id,
                null,
                false,
            );

            return $delta;
        }, 3);
    }

    /**
     * Mirror an award to enrolled sections and the active season without
     * double-applying it to the user's global total.
     */
    private function mirrorIntoProgress(User $user, int $amount): void
    {
        $context = app(GamificationSyncContext::class);
        $workspaceId = app(WorkspaceContext::class)->id();
        $sections = $user->sections()
            ->when($workspaceId !== null, fn ($query) => $query->where('sections.workspace_id', $workspaceId))
            ->get(['sections.id']);

        foreach ($sections as $section) {
            $progress = $user->activeSectionProgress($section->id);

            $context->withoutSectionPropagation(function () use ($progress, $amount): void {
                $progress->increment('exp', $amount);
            });
        }

        $season = Season::current();

        if ($season !== null) {
            $progress = $user->seasonProgress()->firstOrCreate(
                ['season_id' => $season->id],
                ['exp' => 0, 'level' => 1, 'points' => 0],
            );

            $context->withoutAutomaticHistory(function () use ($progress, $amount): void {
                $progress->increment('exp', $amount);
                $progress->save();
            });

            return;
        }

        $user->increment('exp', $amount);
        $user->level = SectionProgress::levelFromExp($user->exp);
        $user->save();
    }
}
