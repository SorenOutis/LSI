<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Support\PublicFileUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'name',
        'description',
        'total_lessons',
        'cover_photo',
        'workspace_id',
        'admin_id',
    ];

    protected $casts = [
        'total_lessons' => 'integer',
    ];

    /**
     * Get the cover photo URL.
     */
    public function getCoverPhotoUrlAttribute(): ?string
    {
        return PublicFileUrl::resolve($this->cover_photo);
    }

    /**
     * The users (students) enrolled in this course.
     */
    public function users()
    {
        return $this->belongsToMany(User::class)
            ->using(CourseUser::class)
            ->withPivot('completed_lessons', 'xp_earned', 'next_deadline')
            ->withTimestamps();
    }

    /**
     * Whether a student may open this course. Direct enrollment counts, as
     * does a published source deck visible within the course's workspace — either
     * through a section share or because the deck is open to that workspace.
     */
    public function isVisibleTo(User $user): bool
    {
        if ($user->is_admin) {
            return true;
        }

        if ($this->users()->whereKey($user->id)->exists()) {
            return true;
        }

        $sectionIds = $user->sections()->pluck('sections.id')->all();

        return StudyDeck::query()
            ->where('study_decks.workspace_id', $this->workspace_id)
            ->published()
            ->whereHas('sourceLesson.module', fn ($query) => $query->where('course_id', $this->id))
            ->visibleToSections($sectionIds)
            ->exists();
    }

    /**
     * The modules in this course.
     */
    public function modules()
    {
        return $this->hasMany(CourseModule::class)->orderBy('sort_order');
    }

    /**
     * Get completed lesson count for a specific user.
     */
    public function completedLessonsForUser(User $user): int
    {
        $lessonIds = $this->modules()
            ->with('lessons')
            ->get()
            ->pluck('lessons.*.id')
            ->flatten();

        return LessonUserProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->where('completed', true)
            ->count();
    }

    /**
     * Get total lessons count across all modules.
     */
    public function getTotalLessonsCountAttribute(): int
    {
        return $this->modules()
            ->withCount('lessons')
            ->get()
            ->sum('lessons_count');
    }
}
