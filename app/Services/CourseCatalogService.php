<?php

namespace App\Services;

use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Builds the course cards for the learning hub. Extracted from the old
 * courses catalog page when the catalog moved into /study, so the hub shows
 * exactly the numbers the catalog used to.
 */
class CourseCatalogService
{
    public function __construct(private readonly CourseProgressService $progress) {}

    /**
     * @return Collection<int, array{id: int, name: string, description: string|null, cover_photo: string|null, totalLessons: int, completedLessons: int, progress: int, xpEarned: int, modulesCount: int}>
     */
    public function forUser(User $user): Collection
    {
        return $user->courses()
            ->withCount('modules')
            ->get()
            ->map(function (Course $course): array {
                // Derived from modules/lessons; the total_lessons column is a
                // legacy fallback that drifts when modules change.
                $totalLessons = $this->progress->totalLessons($course);
                $completedLessons = (int) ($course->pivot->completed_lessons ?? 0);

                return [
                    'id' => $course->id,
                    'name' => $course->name,
                    'description' => $course->description,
                    'cover_photo' => $course->cover_photo_url,
                    'totalLessons' => $totalLessons,
                    'completedLessons' => $completedLessons,
                    'progress' => $totalLessons > 0
                        ? (int) round(($completedLessons / $totalLessons) * 100)
                        : 0,
                    'xpEarned' => (int) ($course->pivot->xp_earned ?? 0),
                    'modulesCount' => (int) $course->modules_count,
                ];
            })
            ->values();
    }
}
