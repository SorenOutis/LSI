<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\StudyDeck;
use App\Models\User;
use App\Support\StudyPreferences;
use Illuminate\Support\Collection;

/**
 * Builds the course cards for the learning hub. Extracted from the old
 * courses catalog page when the catalog moved into /study, so the hub shows
 * both directly enrolled courses and courses made visible via section-shared
 * study decks. Non-enrolled courses are additionally limited to the subjects
 * the student picked in Study setup (see filterByPreferredSubjects()).
 */
class CourseCatalogService
{
    public function __construct(private readonly CourseProgressService $progress) {}

    /**
     * All course IDs visible to the user (direct enrollment + published decks
     * visible to the user's sections within the user's workspaces).
     *
     * @return Collection<int, int>
     */
    public function visibleCourseIds(User $user): Collection
    {
        $enrolledIds = $user->courses()->pluck('courses.id');
        $activityCourseIds = $this->activityCourseIds($user);

        $sectionIds = $user->sections()->pluck('sections.id')->all();
        $workspaceIds = $user->workspaces()
            ->pluck('workspaces.id')
            ->merge($user->sections()->pluck('sections.workspace_id'))
            ->when($user->current_workspace_id !== null, fn (Collection $ids) => $ids->push($user->current_workspace_id))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $globalCourseIds = Course::withoutGlobalScope('workspace')
            ->where('is_published', true)
            ->where('is_global', true)
            ->pluck('id');

        if ($workspaceIds === []) {
            return $enrolledIds
                ->merge($activityCourseIds)
                ->merge($globalCourseIds)
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values();
        }

        $sectionCourseIds = $sectionIds !== []
            ? Course::query()
                ->whereIn('courses.workspace_id', $workspaceIds)
                ->where('courses.is_published', true)
                ->whereHas('sections', fn ($query) => $query->whereIn('sections.id', $sectionIds))
                ->pluck('courses.id')
            : collect();

        if ($user->isSeniorHighStudent() && $user->hasRespondedToShsCourseOptIn() && ! $user->has_paid_course_access) {
            $sharedDeckCourseIds = $sectionIds !== []
                ? StudyDeck::query()
                    ->whereIn('study_decks.workspace_id', $workspaceIds)
                    ->published()
                    ->whereHas('sections', fn ($query) => $query->whereIn('sections.id', $sectionIds))
                    ->whereNotNull('source_lesson_id')
                    ->with('sourceLesson.module:id,course_id')
                    ->get()
                    ->map(fn (StudyDeck $deck): ?int => $deck->sourceLesson?->module?->course_id !== null
                        ? (int) $deck->sourceLesson->module->course_id
                        : null)
                    ->filter()
                : collect();

            return $enrolledIds
                ->merge($activityCourseIds)
                ->merge($sectionCourseIds)
                ->merge($sharedDeckCourseIds)
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values();
        }

        $deckCourseIds = StudyDeck::query()
            ->whereIn('study_decks.workspace_id', $workspaceIds)
            ->published()
            ->visibleToSections($sectionIds)
            ->whereNotNull('source_lesson_id')
            ->with('sourceLesson.module:id,course_id')
            ->get()
            ->map(fn (StudyDeck $deck): ?int => $deck->sourceLesson?->module?->course_id !== null
                ? (int) $deck->sourceLesson->module->course_id
                : null)
            ->filter();

        return $this->filterByPreferredSubjects($user, $enrolledIds
            ->merge($activityCourseIds)
            ->merge($globalCourseIds)
            ->merge($sectionCourseIds)
            ->merge($deckCourseIds)
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values());
    }

    /**
     * Published courses the user has already started or earned a certificate for.
     *
     * @return Collection<int, int>
     */
    private function activityCourseIds(User $user): Collection
    {
        $certificateCourseIds = CourseCertificate::withoutGlobalScope('workspace')
            ->where('user_id', $user->id)
            ->pluck('course_id');

        $progressLessonIds = LessonUserProgress::query()
            ->where('user_id', $user->id)
            ->pluck('lesson_id');

        $progressCourseIds = $progressLessonIds->isNotEmpty()
            ? Lesson::withoutGlobalScopes()
                ->whereIn('id', $progressLessonIds)
                ->with('module:id,course_id')
                ->get()
                ->map(fn (Lesson $lesson): ?int => $lesson->module?->course_id !== null
                    ? (int) $lesson->module->course_id
                    : null)
                ->filter()
            : collect();

        $candidateIds = $certificateCourseIds
            ->merge($progressCourseIds)
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($candidateIds->isEmpty()) {
            return collect();
        }

        return Course::withoutGlobalScope('workspace')
            ->whereIn('id', $candidateIds->all())
            ->where('is_published', true)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values();
    }

    /**
     * Keep only courses whose source decks match one of the subjects the
     * student picked in Study setup. Enrolled courses always stay visible:
     * a teacher-owned enrolment should not disappear because the student's
     * current subject picks differ. Admins and students without saved
     * subjects are unfiltered (they get the full catalog).
     *
     * A picked subject with no published deck yet must not hide every
     * visible course: when none of the picked subjects resolve to a course,
     * the catalog stays unfiltered. The same applies to courses whose decks
     * carry no subject — with no mapping to match against, a subject pick
     * cannot hide them, so they stay visible above only when no picks
     * resolve. Once some picks do resolve, unmapped courses drop out.
     *
     * @param  Collection<int, int>  $courseIds
     * @return Collection<int, int>
     */
    private function filterByPreferredSubjects(User $user, Collection $courseIds): Collection
    {
        if ($user->is_admin || $courseIds->isEmpty()) {
            return $courseIds;
        }

        $subjects = StudyPreferences::for($user)->subjects();

        if ($subjects === []) {
            return $courseIds;
        }

        $enrolledIds = $user->courses()->pluck('courses.id')
            ->map(fn ($id): int => (int) $id);
        $activityCourseIds = $this->activityCourseIds($user);

        $matchingIds = StudyDeck::query()
            ->published()
            ->whereIn('subject', $subjects)
            ->whereNotNull('source_lesson_id')
            ->whereHas('sourceLesson.module', fn ($query) => $query->whereIn('course_id', $courseIds->all()))
            ->with('sourceLesson.module:id,course_id')
            ->get()
            ->map(fn (StudyDeck $deck): ?int => $deck->sourceLesson?->module?->course_id !== null
                ? (int) $deck->sourceLesson->module->course_id
                : null)
            ->filter()
            ->unique()
            ->values();

        // The subject filter only narrows the catalog when at least one
        // picked subject actually resolves to a course. Otherwise every
        // course would vanish when the picked subjects have no decks yet,
        // including unmapped courses that no subject pick can match.
        if ($matchingIds->isEmpty()) {
            return $courseIds;
        }

        return $courseIds
            ->filter(fn (int $id): bool => $enrolledIds->contains($id) || $activityCourseIds->contains($id) || $matchingIds->contains($id))
            ->values();
    }

    /**
     * @return Collection<int, array{id: int, name: string, description: string|null, cover_photo: string|null, totalLessons: int, completedLessons: int, progress: int, xpEarned: int, modulesCount: int, estimatedMinutes: int, nextLesson: array{id: int, title: string, url: string}|null}>
     */
    public function forUser(User $user): Collection
    {
        $courseIds = $this->visibleCourseIds($user);

        if ($courseIds->isEmpty()) {
            return collect();
        }

        $pivotMap = $user->courses()
            ->whereIn('courses.id', $courseIds)
            ->get()
            ->keyBy('id');

        $courses = Course::query()
            ->whereIn('courses.id', $courseIds)
            ->withCount('modules')
            ->with(['modules' => function ($query) use ($user): void {
                $query->orderBy('sort_order')->with(['lessons' => function ($lessonQuery) use ($user): void {
                    $lessonQuery
                        ->when(! $user->is_admin, fn ($q) => $q->published())
                        ->orderBy('sort_order')
                        ->orderBy('id');
                }]);
            }])
            ->get()
            ->filter(fn (Course $course): bool => $course->isVisibleTo($user))
            ->values();

        $allLessonIds = $courses
            ->flatMap(fn (Course $course) => $course->modules->flatMap(fn ($module) => $module->lessons->pluck('id')))
            ->unique()
            ->values();

        $completedLessonIds = $allLessonIds->isNotEmpty()
            ? LessonUserProgress::query()
                ->where('user_id', $user->id)
                ->whereIn('lesson_id', $allLessonIds)
                ->where('completed', true)
                ->pluck('lesson_id')
                ->flip()
            : collect();

        $certificatesByCourse = CourseCertificate::query()
            ->where('user_id', $user->id)
            ->whereIn('course_id', $courses->pluck('id'))
            ->pluck('id', 'course_id');

        return $courses
            ->map(function (Course $course) use ($completedLessonIds, $pivotMap, $certificatesByCourse): array {
                $lessons = $course->modules->flatMap(fn ($module) => $module->lessons);
                $totalLessons = $lessons->count();
                $completedLessons = $lessons->filter(fn (Lesson $lesson): bool => $completedLessonIds->has($lesson->id))->count();
                $estimatedMinutes = (int) $lessons->sum(fn (Lesson $lesson): int => (int) ($lesson->estimated_minutes ?? 0));

                if ($estimatedMinutes === 0 && $totalLessons > 0) {
                    $estimatedMinutes = max(3, $totalLessons * 5);
                }

                /** @var Lesson|null $nextLesson */
                $nextLesson = $lessons->first(fn (Lesson $lesson): bool => ! $completedLessonIds->has($lesson->id));
                $enrolled = $pivotMap->get($course->id);
                $certificateStatus = $course->certificateStatus();
                $certificateId = $course->certificatesEnabled() ? $certificatesByCourse->get($course->id) : null;

                return [
                    'id' => (int) $course->id,
                    'uuid' => (string) $course->uuid,
                    'name' => (string) $course->name,
                    'description' => $course->description,
                    'cover_photo' => $course->cover_photo_url,
                    'totalLessons' => $totalLessons,
                    'completedLessons' => $completedLessons,
                    'progress' => $totalLessons > 0
                        ? (int) round(($completedLessons / $totalLessons) * 100)
                        : 0,
                    'xpEarned' => (int) ($enrolled?->pivot?->xp_earned ?? 0),
                    'modulesCount' => (int) $course->modules_count,
                    'estimatedMinutes' => $estimatedMinutes,
                    'certificateStatus' => $certificateStatus,
                    'certificateId' => $certificateId !== null ? (int) $certificateId : null,
                    'learnerBadgeName' => $course->learner_badge_name,
                    'learnerBadgeImageUrl' => $course->learner_badge_image_url,
                    'nextLesson' => $nextLesson !== null ? [
                        'id' => (int) $nextLesson->id,
                        'uuid' => (string) $nextLesson->uuid,
                        'title' => (string) $nextLesson->title,
                        'url' => route('courses.lesson', [
                            'course' => $course,
                            'lesson' => $nextLesson,
                        ]),
                    ] : null,
                ];
            })
            ->values();
    }
}
