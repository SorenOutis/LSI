<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\StudyDeck;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Builds the course cards for the learning hub. Extracted from the old
 * courses catalog page when the catalog moved into /study, so the hub shows
 * both directly enrolled courses and courses made visible via section-shared
 * study decks.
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

        $sectionIds = $user->sections()->pluck('sections.id')->all();
        $workspaceIds = $user->workspaces()
            ->pluck('workspaces.id')
            ->merge($user->sections()->pluck('sections.workspace_id'))
            ->when($user->current_workspace_id !== null, fn (Collection $ids) => $ids->push($user->current_workspace_id))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($workspaceIds === []) {
            return $enrolledIds->map(fn ($id): int => (int) $id)->unique()->values();
        }

        $sectionCourseIds = $sectionIds !== []
            ? Course::query()
                ->whereIn('courses.workspace_id', $workspaceIds)
                ->where('courses.is_published', true)
                ->whereHas('sections', fn ($query) => $query->whereIn('sections.id', $sectionIds))
                ->pluck('courses.id')
            : collect();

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

        return $enrolledIds
            ->merge($sectionCourseIds)
            ->merge($deckCourseIds)
            ->map(fn ($id): int => (int) $id)
            ->unique()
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
