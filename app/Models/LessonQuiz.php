<?php

namespace App\Models;

use App\Enums\LessonItemType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonQuiz extends Model
{
    use HasFactory;

    protected $fillable = [
        'lesson_id',
        'questions',
        'pass_score',
        'allowed_attempts',
    ];

    protected $casts = [
        'questions' => 'array',
        'pass_score' => 'integer',
        'allowed_attempts' => 'integer',
    ];

    /**
     * Get the lesson that owns this quiz.
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    protected static function booted(): void
    {
        // A quiz must exist as a lesson item so item-based lessons count it
        // in their required completion chain; deleting the quiz removes the
        // item so the lesson cannot be blocked by a ghost requirement.
        static::created(function (LessonQuiz $quiz): void {
            $quiz->loadMissing('lesson');

            if ($quiz->lesson !== null) {
                LessonItem::ensureQuizItem($quiz->lesson);
            }
        });

        static::deleted(function (LessonQuiz $quiz): void {
            LessonItem::query()
                ->where('lesson_id', $quiz->lesson_id)
                ->where('type', LessonItemType::Quiz->value)
                ->delete();
        });
    }
}
