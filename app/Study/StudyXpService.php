<?php

namespace App\Study;

use App\Models\Season;
use App\Models\SectionProgress;
use App\Models\StudyDailyAward;
use App\Models\StudyReviewLog;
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

    /** Award one practice completion, capped per day. */
    public function awardPracticeCompletion(User $user, CarbonImmutable $now): int
    {
        return $this->award(
            user: $user,
            now: $now,
            cards: 0,
            xp: max(0, (int) config('study.daily.practice_xp', 10)),
            xpCap: null,
            reason: 'Practice Session',
            description: 'Completed a practice session',
            practiceCap: max(0, (int) config('study.daily.practice_daily_cap', 2)),
        );
    }

    private function award(
        User $user,
        CarbonImmutable $now,
        int $cards,
        int $xp,
        ?int $xpCap,
        string $reason,
        string $description,
        int $practiceCap = 0,
    ): int {
        return DB::transaction(function () use ($user, $now, $cards, $xp, $xpCap, $reason, $description, $practiceCap): int {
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

            /** @var StudyDailyAward $row */
            $row = StudyDailyAward::query()
                ->whereKey($row->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $delta = 0;

            if ($practiceCap > 0) {
                if ($row->practice_completed >= $practiceCap) {
                    return 0;
                }

                $row->practice_completed++;
                $delta = $xp;
                $row->practice_xp += $delta;
            } else {
                $row->cards_reviewed += $cards;
                $delta = $xpCap === null ? $xp : max(0, min($xp, $xpCap - $row->xp_awarded));
                $row->xp_awarded += $delta;
            }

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
