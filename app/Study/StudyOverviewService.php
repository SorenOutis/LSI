<?php

namespace App\Study;

use App\Models\Course;
use App\Models\StudyDailyAward;
use App\Models\StudyDeck;
use App\Models\User;
use App\Services\CourseCatalogService;
use App\Support\StudyPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Small read model shared by the dashboard card and the AI study tool, so
 * both surfaces always agree on what is due today.
 *
 * Today's review only counts decks that belong to a course the student can
 * open, and (for non-enrolled courses) to a subject the student picked in
 * Study setup. Standalone decks (no course lesson) and decks from courses
 * that are not available to the student are left out entirely, so the
 * dashboard shows a short course list instead of every lesson deck.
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
     *     courses: array<int, array{id: int, title: string, due: int, new: int, total_due: int, total_new: int, decks: array<int, array{id: int, title: string, slug: string, due: int, new: int, total_due: int, total_new: int, lesson_title: string|null}>}>,
     *     decks: array<int, array{id: int, title: string, slug: string, due: int, new: int, total_due: int, total_new: int, subject: string|null, lesson_title: string|null, course_id: int|null, course_title: string|null}>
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
            ->with('sourceLesson:id,title,course_module_id')
            ->with('sourceLesson.module:id,course_id,title')
            ->with('sourceLesson.module.course:id,name')
            ->published()
            ->visibleToSections($sectionIds)
            ->whereNotNull('study_decks.source_lesson_id')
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
                'subject' => $deck->subject,
                'lesson_title' => $deck->sourceLesson?->title,
                'course_id' => $deck->sourceLesson?->module?->course_id !== null
                    ? (int) $deck->sourceLesson->module->course_id
                    : null,
                'course_title' => $deck->sourceLesson?->module?->course?->name,
            ];
        })->values();

        // Only keep decks from courses an SHS student explicitly opted into
        // (or courses assigned to their section).
        if ($user->isSeniorHighStudent() && $user->hasRespondedToShsCourseOptIn()) {
            $visibleCourseIds = app(CourseCatalogService::class)->visibleCourseIds($user);
            $rows = $rows
                ->filter(fn (array $deck): bool => $deck['course_id'] !== null && $visibleCourseIds->contains($deck['course_id']))
                ->values();
        }

        // Only keep decks from subjects the student picked in Study setup.
        // Enrolled courses are exempt — a teacher enrolment stays visible.
        // Admins and students without saved subjects are unfiltered.
        $preferredSubjects = $user->is_admin ? [] : StudyPreferences::for($user)->subjects();

        if ($preferredSubjects !== []) {
            $enrolledCourseIds = $user->courses()->pluck('courses.id')
                ->map(fn ($id): int => (int) $id);

            $rows = $rows->filter(fn (array $deck): bool => $deck['course_id'] !== null
                && ($enrolledCourseIds->contains($deck['course_id']) || in_array($deck['subject'] ?? null, $preferredSubjects, true)))->values();

            // A picked subject with no mapped deck must not empty the
            // overview: courses whose decks carry no subject stay visible
            // when none of the picked subjects resolve to any course.
            if ($rows->isEmpty()) {
                $unfilteredRows = $decks->map(function (StudyDeck $deck) use ($remaining): array {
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
                        'subject' => $deck->subject,
                        'lesson_title' => $deck->sourceLesson?->title,
                        'course_id' => $deck->sourceLesson?->module?->course_id !== null
                            ? (int) $deck->sourceLesson->module->course_id
                            : null,
                        'course_title' => $deck->sourceLesson?->module?->course?->name,
                    ];
                })->values();

                $unmappedRows = $unfilteredRows->filter(fn (array $deck): bool => $deck['course_id'] !== null
                    && ($deck['subject'] ?? null) === null)->values();

                if ($unmappedRows->isNotEmpty()) {
                    $rows = $unmappedRows;
                }
            }
        }

        // Only keep decks from courses this student can actually open.
        // Course::isVisibleTo() also covers direct enrollment, section
        // assignment, and open courses with a published visible deck.
        $visibleCourseIds = $this->visibleCourseIds($user, $rows->pluck('course_id')->unique()->filter()->values(), $sectionIds);

        $rows = $rows->filter(fn (array $deck): bool => $deck['course_id'] !== null
            && $visibleCourseIds->contains($deck['course_id']))->values();

        $courses = $this->groupByCourse($rows);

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
            'courses' => $courses,
            'decks' => $rows->all(),
        ];
    }

    /**
     * Course ids among $candidateIds that the user can open.
     *
     * @param  Collection<int, int>  $candidateIds
     * @param  array<int, int>  $sectionIds
     * @return Collection<int, int>
     */
    private function visibleCourseIds(User $user, Collection $candidateIds, array $sectionIds): Collection
    {
        if ($candidateIds->isEmpty()) {
            return collect();
        }

        if ($user->is_admin) {
            return $candidateIds->values();
        }

        $enrolledIds = $user->courses()
            ->whereIn('courses.id', $candidateIds)
            ->pluck('courses.id')
            ->map(fn ($id): int => (int) $id);

        $sectionCourseIds = $sectionIds !== []
            ? $this->courseIdsViaSections($candidateIds->all(), $sectionIds)
            : collect();

        $assignedCourseIds = Course::query()
            ->whereIn('id', $candidateIds->all())
            ->where('is_published', true)
            ->whereHas('sections')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);

        $openCandidateIds = $candidateIds
            ->diff($assignedCourseIds)
            ->diff($enrolledIds)
            ->diff($sectionCourseIds)
            ->values();

        // Open courses (no section restriction): visible when the student
        // has at least one published, section-visible deck in the course.
        // The $rows already only contain such decks, so every remaining
        // candidate qualifies here.
        return $enrolledIds
            ->merge($sectionCourseIds)
            ->merge($openCandidateIds)
            ->unique()
            ->values();
    }

    /**
     * @param  array<int, int>  $courseIds
     * @param  array<int, int>  $sectionIds
     * @return Collection<int, int>
     */
    private function courseIdsViaSections(array $courseIds, array $sectionIds): Collection
    {
        return Course::query()
            ->whereIn('id', $courseIds)
            ->where('is_published', true)
            ->whereHas('sections', fn (Builder $query) => $query->whereIn('sections.id', $sectionIds))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values();
    }

    /**
     * Group deck rows by course, newest due work first.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array{id: int, title: string, due: int, new: int, total_due: int, total_new: int, decks: array<int, array{id: int, title: string, slug: string, due: int, new: int, total_due: int, total_new: int, lesson_title: string|null}>}>
     */
    private function groupByCourse(Collection $rows): array
    {
        return $rows
            ->groupBy('course_id')
            ->map(function (Collection $group): array {
                $first = $group->first();
                $courseTitle = $first['course_title'] ?? null;
                if ($courseTitle === null || $courseTitle === '') {
                    $course = Course::query()->find($first['course_id']);
                    $courseTitle = $course?->name;
                }

                $deckRows = $group->map(fn (array $deck): array => [
                    'id' => $deck['id'],
                    'title' => $deck['title'],
                    'slug' => $deck['slug'],
                    'due' => $deck['due'],
                    'new' => $deck['new'],
                    'total_due' => $deck['total_due'],
                    'total_new' => $deck['total_new'],
                    'lesson_title' => $deck['lesson_title'],
                ])->values()->all();

                return [
                    'id' => (int) $first['course_id'],
                    'title' => (string) ($courseTitle ?? 'Course'),
                    'due' => (int) $group->sum('due'),
                    'new' => (int) $group->sum('new'),
                    'total_due' => (int) $group->sum('total_due'),
                    'total_new' => (int) $group->sum('total_new'),
                    'decks' => $deckRows,
                ];
            })
            ->values()
            ->sortByDesc(fn (array $course): int => $course['due'] + $course['new'])
            ->values()
            ->all();
    }
}
