<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemProgress;
use App\Models\LessonUserProgress;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Finds the student's single best "continue where you left off" point across
 * their enrolled courses: the first incomplete lesson of the most recently
 * updated course, and within it the first incomplete required item.
 */
class CourseResumeService
{
    public function __construct(private readonly CourseCatalogService $catalog) {}

    /**
     * @return array{course: array{id: int, name: string}, lesson: array{id: int, title: string, url: string}, item: array{title: string, type_label: string}|null, completed_lessons: int, total_lessons: int}|null
     */
    public function forUser(User $user): ?array
    {
        if ($user->is_admin) {
            return null;
        }

        $courseIds = $this->catalog->visibleCourseIds($user);

        if ($courseIds->isEmpty()) {
            return null;
        }

        $courses = Course::query()
            ->whereIn('courses.id', $courseIds)
            ->orderByDesc('courses.updated_at')
            ->with(['modules.lessons' => fn ($query) => $query->published()])
            ->get()
            ->filter(fn (Course $candidate): bool => $candidate->isVisibleTo($user) && $this->totalLessons($candidate) > 0);

        /** @var Course|null $course */
        $course = $courses->first(
            fn (Course $candidate): bool => $this->completedLessonIds($user, $candidate)->count()
                < $this->totalLessons($candidate),
        );

        if ($course === null) {
            return null;
        }

        $completedIds = $this->completedLessonIds($user, $course);

        /** @var Lesson|null $lesson */
        $lesson = $course->modules
            ->sortBy('sort_order')
            ->flatMap(fn ($module) => $module->lessons->sortBy([
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ]))
            ->first(fn (Lesson $candidate): bool => ! $completedIds->contains($candidate->id));

        if ($lesson === null) {
            return null;
        }

        $lessonUrl = route('courses.lesson', [
            'course' => $course,
            'lesson' => $lesson,
        ]);

        // Surface the first unfinished step when the lesson is a sequence of
        // items, so the card can name exactly what to do next.
        $completedItemIds = LessonItemProgress::query()
            ->whereIn('lesson_item_id', $lesson->items()->pluck('id'))
            ->where('user_id', $user->id)
            ->where('status', LessonItemProgress::STATUS_COMPLETED)
            ->pluck('lesson_item_id');

        /** @var LessonItem|null $item */
        $item = $lesson->items()
            ->where('is_required', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->first(
                fn (LessonItem $candidate): bool => ! $completedItemIds->contains($candidate->id),
            );

        return [
            'course' => ['id' => (int) $course->id, 'uuid' => (string) $course->uuid, 'name' => (string) $course->name],
            'lesson' => ['id' => (int) $lesson->id, 'uuid' => (string) $lesson->uuid, 'title' => (string) $lesson->title, 'url' => $lessonUrl],
            'item' => $item !== null
                ? [
                    'title' => (string) ($item->title ?? $item->type->label()),
                    'type_label' => $item->type->label(),
                ]
                : null,
            'completed_lessons' => $completedIds->count(),
            'total_lessons' => $this->totalLessons($course),
        ];
    }

    private function totalLessons(Course $course): int
    {
        return (int) $course->modules->sum(fn ($module) => $module->lessons->count());
    }

    /** @return Collection<int, int> */
    private function completedLessonIds(User $user, Course $course): Collection
    {
        $lessonIds = $course->modules->flatMap(fn ($module) => $module->lessons->pluck('id'));

        return LessonUserProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->where('completed', true)
            ->pluck('lesson_id');
    }
}
