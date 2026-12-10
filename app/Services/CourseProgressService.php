<?php

namespace App\Services;

use App\Enums\LessonItemType;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemProgress;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\SectionProgress;
use App\Models\StudyDeck;
use App\Models\User;
use App\Support\GamificationSyncContext;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Single writer for lesson completion.
 *
 * `lesson_user_progress` is the source of truth for whether a lesson is
 * complete; the `course_user` pivot (`completed_lessons`, `xp_earned`) is a
 * derived counter that this service — and only this service — keeps in
 * sync. Controllers must never update the pivot or mark progress directly,
 * or the two representations drift again (they already did once: the pivot
 * was written only on quiz pass, so quiz-less lessons could never count).
 */
class CourseProgressService
{
    /**
     * Mark one lesson item complete and re-derive the lesson.
     *
     * Quiz items are completed by passing the quiz, never by hand. XP is
     * paid only when this completion flips the whole lesson from incomplete
     * to complete — item completions themselves pay nothing, so a lesson
     * with five parts cannot be farmed five times.
     *
     * @return array{newly_completed: bool, lesson_newly_completed: bool, xp_awarded: int}
     */
    public function completeItem(User $user, Lesson $lesson, LessonItem $item, CarbonImmutable $now): array
    {
        return DB::transaction(function () use ($user, $lesson, $item, $now): array {
            $progress = LessonItemProgress::query()
                ->where('user_id', $user->id)
                ->where('lesson_item_id', $item->id)
                ->lockForUpdate()
                ->first();

            if ($progress?->isCompleted()) {
                return ['newly_completed' => false, 'lesson_newly_completed' => false, 'xp_awarded' => 0];
            }

            $attributes = [
                'status' => LessonItemProgress::STATUS_COMPLETED,
                'completed_at' => $progress?->completed_at ?? $now,
            ];

            if ($item->type === LessonItemType::StudyDeck) {
                $attributes['reviewed_at'] = $progress?->reviewed_at ?? $now;
            }

            LessonItemProgress::query()->updateOrCreate([
                'user_id' => $user->id,
                'lesson_item_id' => $item->id,
            ], $attributes);

            $lessonResult = $this->syncLessonFromItems($user, $lesson, $now);

            return [
                'newly_completed' => true,
                'lesson_newly_completed' => $lessonResult['newly_completed'],
                'xp_awarded' => $lessonResult['xp_awarded'],
            ];
        }, 3);
    }

    /**
     * Complete every lesson item that references this deck, for a student
     * who just finished a study session on it. Called by the study session
     * lifecycle; each item completion is idempotent, so revisiting the deck
     * never re-pays course XP. Silently skips lessons unless the user is
     * directly enrolled or the source deck is targeted to one of their
     * sections in the same workspace. Workspace-wide visibility alone does
     * not imply course progress participation.
     */
    public function completeDeckItem(User $user, StudyDeck $deck, CarbonImmutable $now): void
    {
        $this->completeDeckItemsOfType($user, $deck, $now, [LessonItemType::StudyDeck]);
    }

    /**
     * Complete the lesson's practice item after a graded practice drill on
     * the deck, so "practice" is a real step instead of a hand-ticked box.
     * Uses the same enrollment/section gate as deck items.
     */
    public function completePracticeItem(User $user, StudyDeck $deck, CarbonImmutable $now): void
    {
        $this->completeDeckItemsOfType($user, $deck, $now, [LessonItemType::Practice]);

        // A course test is the terminal assessment for its lesson, so passing
        // it completes the lesson even when optional reading or review steps
        // were skipped. Review remains repeatable; only the graded test is
        // one-shot.
        $lesson = $deck->sourceLesson()->with('module.course')->first();
        $course = $lesson?->module?->course;

        if (
            $lesson === null
            || $course === null
            || (int) $course->workspace_id !== (int) $deck->workspace_id
            || ! $course->isVisibleTo($user)
        ) {
            return;
        }

        $this->completeLessonFromTest($user, $course, $lesson, $now);
    }

    /**
     * Complete any study-deck lesson item for this deck that the student has
     * already reviewed (reviewed_at set), so finishing the Answer Cards
     * practice drill also completes the deck step without bypassing the review
     * gate for unreviewed decks.
     */
    public function completeReviewedDeckItem(User $user, StudyDeck $deck, CarbonImmutable $now): void
    {
        $items = LessonItem::query()
            ->where('study_deck_id', $deck->id)
            ->where('type', LessonItemType::StudyDeck->value)
            ->whereHas('progress', fn (Builder $progress) => $progress
                ->where('user_id', $user->id)
                ->whereNotNull('reviewed_at'))
            ->with(['lesson.module.course:id,name,workspace_id'])
            ->get();

        foreach ($items as $item) {
            $lesson = $item->lesson;
            $course = $lesson?->module?->course;

            if ($lesson === null || $course === null) {
                continue;
            }

            if (! $this->userTracksDeckCourse($user, $course, $deck)) {
                continue;
            }

            $this->completeItem($user, $lesson, $item, $now);
        }
    }

    /**
     * @param  array<int, LessonItemType>  $types
     */
    private function completeDeckItemsOfType(User $user, StudyDeck $deck, CarbonImmutable $now, array $types): void
    {
        $items = LessonItem::query()
            ->where('study_deck_id', $deck->id)
            ->whereIn('type', array_map(fn (LessonItemType $type): string => $type->value, $types))
            ->with(['lesson.module.course:id,name,workspace_id'])
            ->get();

        foreach ($items as $item) {
            $lesson = $item->lesson;
            $course = $lesson?->module?->course;

            if ($lesson === null || $course === null) {
                continue;
            }

            if (! $this->userTracksDeckCourse($user, $course, $deck)) {
                continue;
            }

            $this->completeItem($user, $lesson, $item, $now);
        }
    }

    /**
     * Whether a student participates in this deck's source course, either by
     * direct enrollment or through a shared section in the same workspace.
     * Course-test completion uses course visibility instead, so a student
     * learning through the open workspace catalog still gets credit.
     */
    private function userTracksDeckCourse(User $user, Course $course, StudyDeck $deck): bool
    {
        if ((int) $course->workspace_id !== (int) $deck->workspace_id) {
            return false;
        }

        if ($course->users()->whereKey($user->id)->exists()) {
            return true;
        }

        return $deck->sections()
            ->where('sections.workspace_id', $deck->workspace_id)
            ->whereIn('sections.id', $user->sections()
                ->where('sections.workspace_id', $deck->workspace_id)
                ->select('sections.id'))
            ->exists();
    }

    /**
     * Mark the lesson's quiz item complete (called after a quiz pass) and
     * re-derive the lesson from its items. No-op for lessons without items.
     *
     * @return array{newly_completed: bool, xp_awarded: int}
     */
    public function completeQuizItem(User $user, Lesson $lesson, CarbonImmutable $now): array
    {
        $item = $lesson->items()->where('type', LessonItemType::Quiz->value)->first();

        if ($item === null) {
            return ['newly_completed' => false, 'xp_awarded' => 0];
        }

        $result = $this->completeItem($user, $lesson, $item, $now);

        return [
            'newly_completed' => $result['lesson_newly_completed'],
            'xp_awarded' => $result['xp_awarded'],
        ];
    }

    /**
     * Derive lesson completion from its items: complete when every required
     * item is complete (a lesson whose items are all optional requires none).
     * Awards XP exactly once on the false → true transition and recounts
     * the pivot. No-op for lessons without items.
     *
     * @return array{newly_completed: bool, xp_awarded: int}
     */
    public function syncLessonFromItems(User $user, Lesson $lesson, CarbonImmutable $now): array
    {
        $itemIds = $lesson->items()->pluck('id');

        if ($itemIds->isEmpty()) {
            return ['newly_completed' => false, 'xp_awarded' => 0];
        }

        $requiredIds = $lesson->items()->where('is_required', true)->pluck('id');

        $completedIds = LessonItemProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('lesson_item_id', $itemIds)
            ->where('status', LessonItemProgress::STATUS_COMPLETED)
            ->pluck('lesson_item_id');

        $lessonComplete = $requiredIds->isEmpty()
            ? false
            : $requiredIds->every(fn ($id) => $completedIds->contains($id));

        return DB::transaction(function () use ($user, $lesson, $lessonComplete, $now): array {
            $progress = $this->lockProgress($user->id, $lesson->id);
            $wasCompleted = (bool) ($progress?->completed ?? false);

            // Completion is monotonic: a lesson finished by its graded test
            // must not flip back to incomplete when a reading or review item
            // is completed afterwards.
            if ($wasCompleted) {
                if ($progress !== null && $progress->completed_at === null) {
                    $progress->forceFill(['completed_at' => $now])->save();
                }

                return ['newly_completed' => false, 'xp_awarded' => 0];
            }

            if (! $lessonComplete) {
                return ['newly_completed' => false, 'xp_awarded' => 0];
            }

            $progress ??= new LessonUserProgress([
                'user_id' => $user->id,
                'lesson_id' => $lesson->id,
            ]);

            $progress->forceFill([
                'completed' => true,
                'completed_at' => $now,
            ])->save();

            $xp = $this->awardLessonXp($user, (int) $lesson->module->course_id, $lesson);
            $this->recountPivot($user, (int) $lesson->module->course_id, $xp);

            if ($lesson->module?->course !== null) {
                app(CourseCertificateService::class)->issueIfEligible($user, $lesson->module->course, $now);
            }

            return ['newly_completed' => true, 'xp_awarded' => $xp];
        }, 3);
    }

    /**
     * Mark a quiz-less lesson complete, awarding XP exactly once.
     *
     * Quiz lessons and lessons with items are rejected: their completion is
     * earned by passing the quiz or finishing every required item — the
     * mark-complete path exists because quiz-less lessons previously had
     * no completion path at all and course progress stalled forever.
     *
     * @return array{newly_completed: bool, xp_awarded: int}
     */
    public function completeLesson(User $user, Course $course, Lesson $lesson, CarbonImmutable $now): array
    {
        if ($lesson->quiz()->exists() || $lesson->items()->exists()) {
            return ['newly_completed' => false, 'xp_awarded' => 0, 'rejected' => true];
        }

        return $this->markLessonComplete($user, $course, $lesson, $now);
    }

    /**
     * Complete a lesson after its course test has been graded.
     *
     * The test is the lesson's terminal assessment, so it can finish a lesson
     * whose reading or review items were skipped. Completion remains monotonic
     * and XP is paid only on the first transition.
     *
     * @return array{newly_completed: bool, xp_awarded: int}
     */
    public function completeLessonFromTest(User $user, Course $course, Lesson $lesson, CarbonImmutable $now): array
    {
        if ($lesson->module === null || (int) $lesson->module->course_id !== (int) $course->id) {
            return ['newly_completed' => false, 'xp_awarded' => 0];
        }

        return $this->markLessonComplete($user, $course, $lesson, $now);
    }

    /**
     * @return array{newly_completed: bool, xp_awarded: int}
     */
    private function markLessonComplete(User $user, Course $course, Lesson $lesson, CarbonImmutable $now): array
    {
        return DB::transaction(function () use ($user, $course, $lesson, $now): array {
            $progress = $this->lockProgress($user->id, $lesson->id);

            if ($progress?->completed) {
                return ['newly_completed' => false, 'xp_awarded' => 0];
            }

            $progress ??= new LessonUserProgress([
                'user_id' => $user->id,
                'lesson_id' => $lesson->id,
            ]);

            $progress->forceFill([
                'completed' => true,
                'completed_at' => $now,
            ])->save();

            $xp = $this->awardLessonXp($user, (int) $course->id, $lesson);
            $this->recountPivot($user, (int) $course->id, $xp);
            app(CourseCertificateService::class)->issueIfEligible($user, $course, $now);

            return ['newly_completed' => true, 'xp_awarded' => $xp];
        }, 3);
    }

    /**
     * Persist a quiz attempt, completing the lesson only on pass.
     *
     * A completed lesson never un-completes: a later failed attempt keeps
     * `completed` (and its original `completed_at`) intact, and XP is paid
     * only on the false → true transition. Lessons built from items derive
     * completion from those items instead — the quiz attempt then only
     * completes the quiz item.
     *
     * @param  array<int, array<string, mixed>>  $answers  Validated quiz answers payload.
     * @return array{newly_completed: bool, xp_awarded: int}
     */
    public function applyQuizOutcome(
        User $user,
        Course $course,
        Lesson $lesson,
        int $score,
        bool $passed,
        array $answers,
        CarbonImmutable $now,
    ): array {
        return DB::transaction(function () use ($user, $course, $lesson, $score, $passed, $answers, $now): array {
            $progress = $this->lockProgress($user->id, $lesson->id);
            $wasCompleted = (bool) ($progress?->completed ?? false);

            $progress ??= new LessonUserProgress([
                'user_id' => $user->id,
                'lesson_id' => $lesson->id,
            ]);

            $progress->forceFill([
                'completed' => $wasCompleted || $passed,
                'quiz_score' => $score,
                'quiz_answers' => $answers,
                'attempts' => ((int) ($progress->attempts ?? 0)) + 1,
                'completed_at' => $wasCompleted
                    ? ($progress->completed_at ?? $now)
                    : ($passed ? $now : null),
            ])->save();

            if (! $wasCompleted && ! $passed) {
                return ['newly_completed' => false, 'xp_awarded' => 0];
            }

            if ($wasCompleted) {
                $this->recountPivot($user, (int) $course->id, 0);

                return ['newly_completed' => false, 'xp_awarded' => 0];
            }

            $xp = $this->awardLessonXp($user, (int) $course->id, $lesson);
            $this->recountPivot($user, (int) $course->id, $xp);
            app(CourseCertificateService::class)->issueIfEligible($user, $course, $now);

            return ['newly_completed' => true, 'xp_awarded' => $xp];
        }, 3);
    }

    /**
     * Number of lessons in the course, derived from modules/lessons.
     *
     * The `courses.total_lessons` column is a legacy fallback; this count
     * is the number students progress against.
     */
    public function totalLessons(Course $course): int
    {
        return Lesson::query()
            ->published()
            ->whereIn('course_module_id', $course->modules()->select('id'))
            ->count();
    }

    public function lessonXp(): int
    {
        return max(0, (int) config('courses.lesson_xp', 10));
    }

    /**
     * Award lesson XP, mirrored to sections + active season exactly like
     * Study XP so leaderboards stay in parity with the history row.
     *
     * Unenrolled users (e.g. admin preview) complete the lesson without XP.
     */
    private function awardLessonXp(User $user, int $courseId, Lesson $lesson): int
    {
        $amount = $this->lessonXp();

        if ($amount <= 0) {
            return 0;
        }

        $enrolled = $user->courses()->where('course_id', $courseId)->exists();

        if (! $enrolled) {
            return 0;
        }

        $this->mirrorIntoProgress($user, $amount);

        $user->recordGamificationHistory(
            $amount,
            0,
            'Course Lesson',
            "Completed {$lesson->title}",
            null,
            Season::current()?->id,
            null,
            false,
        );

        return $amount;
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
            ->when($workspaceId !== null, fn (Builder $query) => $query->where('sections.workspace_id', $workspaceId))
            ->get(['sections.id']);

        foreach ($sections as $section) {
            $progress = $user->activeSectionProgress($section->id);

            $context->withoutSectionPropagation(function () use ($progress, $amount): void {
                $progress->increment('exp', $amount);
            });
        }

        $season = Season::current();

        if ($season !== null) {
            $seasonProgress = $user->seasonProgress()->firstOrCreate(
                ['season_id' => $season->id],
                ['exp' => 0, 'level' => 1, 'points' => 0],
            );

            $context->withoutAutomaticHistory(function () use ($seasonProgress, $amount): void {
                $seasonProgress->increment('exp', $amount);
                $seasonProgress->save();
            });

            return;
        }

        $user->increment('exp', $amount);
        $user->level = SectionProgress::levelFromExp($user->exp);
        $user->save();
    }

    /**
     * Recompute the pivot `completed_lessons` counter from the progress
     * table, and apply the XP delta to pivot `xp_earned`.
     *
     * Counting (rather than incrementing) self-heals any drift between the
     * two representations. `xp_earned` is delta-only because lesson XP
     * has no separate ledger; it only ever grows on the false → true
     * transition inside this service.
     */
    private function recountPivot(User $user, int $courseId, int $xpDelta): void
    {
        if (! $user->courses()->where('course_id', $courseId)->exists()) {
            return;
        }

        $completedCount = LessonUserProgress::query()
            ->where('user_id', $user->id)
            ->where('completed', true)
            ->whereIn('lesson_id', function ($query) use ($courseId): void {
                $query->select('id')
                    ->from('lessons')
                    ->whereIn('course_module_id', function ($inner) use ($courseId): void {
                        $inner->select('id')->from('course_modules')->where('course_id', $courseId);
                    });
            })
            ->count();

        $user->courses()->updateExistingPivot($courseId, [
            'completed_lessons' => $completedCount,
            'xp_earned' => DB::raw('xp_earned + '.$xpDelta),
        ]);
    }

    private function lockProgress(int $userId, int $lessonId): ?LessonUserProgress
    {
        return LessonUserProgress::query()
            ->where('user_id', $userId)
            ->where('lesson_id', $lessonId)
            ->lockForUpdate()
            ->first();
    }
}
