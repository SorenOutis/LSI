<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lesson extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'course_module_id',
        'title',
        'content',
        'video_url',
        'objectives',
        'estimated_minutes',
        'key_takeaways',
        'media_attachments',
        'sort_order',
        'workspace_id',
        'admin_id',
    ];

    protected $casts = [
        'media_attachments' => 'array',
        'objectives' => 'array',
        'key_takeaways' => 'array',
        'estimated_minutes' => 'integer',
    ];

    /**
     * Get the module that owns this lesson.
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(CourseModule::class, 'course_module_id');
    }

    /**
     * Get the quiz for this lesson.
     */
    public function quiz(): HasOne
    {
        return $this->hasOne(LessonQuiz::class);
    }

    /**
     * The typed sequence that makes up this lesson (Coursera-style items).
     */
    public function items(): HasMany
    {
        return $this->hasMany(LessonItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Get the progress records for this lesson.
     */
    public function userProgress(): HasMany
    {
        return $this->hasMany(LessonUserProgress::class);
    }
}
