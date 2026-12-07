<?php

namespace App\Models;

use App\Enums\LessonItemType;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\LessonItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LessonItem extends Model
{
    /** @use HasFactory<LessonItemFactory> */
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'workspace_id',
        'lesson_id',
        'type',
        'title',
        'sort_order',
        'estimated_minutes',
        'is_required',
        'body',
        'video_url',
        'transcript',
        'study_deck_id',
        'exam_id',
        'assignment_id',
        'learning_material_id',
        'settings',
    ];

    protected function casts(): array
    {
        return [
            'type' => LessonItemType::class,
            'estimated_minutes' => 'integer',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
            'settings' => 'array',
        ];
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function deck(): BelongsTo
    {
        return $this->belongsTo(StudyDeck::class, 'study_deck_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class, 'assignment_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(LearningMaterial::class, 'learning_material_id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(LessonItemProgress::class);
    }

    /** Student notepads attached to this item. */
    public function notes(): HasMany
    {
        return $this->hasMany(LessonItemNote::class);
    }

    /** Whether this item links to content a student can actually open. */
    public function isResolvable(): bool
    {
        return in_array($this->type, [
            LessonItemType::StudyDeck,
            LessonItemType::Practice,
            LessonItemType::Exam,
            LessonItemType::Assignment,
            LessonItemType::Resource,
        ], true);
    }

    /**
     * Turn a legacy lesson (content/video/quiz columns) into items. Called
     * by the tenant-wide backfill migration, and whenever a lesson is
     * created through a path that does not author items explicitly. The
     * legacy columns stay frozen — items become the source of truth.
     */
    public static function backfillFromLegacy(Lesson $lesson): void
    {
        if ($lesson->items()->exists()) {
            return;
        }

        $workspaceId = $lesson->workspace_id ?? $lesson->module?->workspace_id;
        $sort = 0;

        $items = [];

        if (filled($lesson->video_url)) {
            $items[] = [
                'type' => LessonItemType::Video,
                'title' => 'Watch',
                'video_url' => $lesson->video_url,
            ];
        }

        if (filled($lesson->content)) {
            $items[] = [
                'type' => LessonItemType::Reading,
                'title' => 'Read',
                'body' => $lesson->content,
            ];
        }

        if ($lesson->relationLoaded('quiz') ? $lesson->quiz !== null : $lesson->quiz()->exists()) {
            $items[] = [
                'type' => LessonItemType::Quiz,
                'title' => 'Knowledge check',
            ];
        }

        foreach ($items as $item) {
            self::query()->firstOrCreate([
                'lesson_id' => $lesson->id,
                'type' => $item['type'],
            ], $item + [
                'workspace_id' => $workspaceId,
                'sort_order' => $sort++,
            ]);
        }
    }

    /**
     * Keep the reading item in step with the lesson body. AI-created lessons
     * store their body on the legacy column first, but the student page reads
     * items; this creates the missing reading step or refreshes its body.
     */
    public static function syncReadingItem(Lesson $lesson): void
    {
        $body = trim((string) $lesson->content);

        if ($body === '') {
            return;
        }

        $reading = self::query()
            ->withoutGlobalScope('workspace')
            ->where('lesson_id', $lesson->id)
            ->where('type', LessonItemType::Reading)
            ->first();

        if ($reading !== null) {
            if ($reading->body !== $body) {
                $reading->update(['body' => $body]);
            }

            return;
        }

        self::query()->create([
            'workspace_id' => $lesson->workspace_id ?? $lesson->module?->workspace_id,
            'lesson_id' => $lesson->id,
            'type' => LessonItemType::Reading,
            'title' => 'Read',
            'body' => $body,
            'sort_order' => 0,
        ]);
    }

    /**
     * Ensure a deck built from a lesson is represented as that lesson's
     * study-deck item (idempotent per deck).
     */
    public static function ensureStudyDeckItem(StudyDeck $deck): void
    {
        $lesson = Lesson::find($deck->source_lesson_id);

        if ($lesson === null) {
            return;
        }

        self::query()->firstOrCreate([
            'lesson_id' => $lesson->id,
            'study_deck_id' => $deck->id,
        ], [
            'workspace_id' => $lesson->workspace_id ?? $lesson->module?->workspace_id,
            'type' => LessonItemType::StudyDeck,
            'title' => $deck->title,
            'sort_order' => (int) $lesson->items()->count(),
        ]);
    }

    /** Ensure a lesson's quiz is represented as a lesson item. Also backfills
     *  video/reading items from legacy columns, so a quiz added later to a
     *  legacy lesson still produces the full item sequence. */
    public static function ensureQuizItem(Lesson $lesson): void
    {
        self::backfillFromLegacy($lesson);
    }
}
