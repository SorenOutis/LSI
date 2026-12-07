<?php

namespace App\Models;

use App\Enums\StudyDeckStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Study\StudyDeckAnalytics;
use Database\Factories\StudyDeckFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class StudyDeck extends Model
{
    /** @use HasFactory<StudyDeckFactory> */
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'workspace_id',
        'admin_id',
        'title',
        'slug',
        'description',
        'subject',
        'study_deck_category_id',
        'estimated_minutes',
        'status',
        'source_type',
        'source_exam_id',
        'source_lesson_id',
        'source_material_id',
        'new_cards_per_day',
        'reviews_per_day',
        'practice_xp',
        'explain_with_echo',
        'practice_mode',
        'published_at',
        'generation_status',
        'generation_error',
    ];

    protected function casts(): array
    {
        return [
            'status' => StudyDeckStatus::class,
            'estimated_minutes' => 'integer',
            'new_cards_per_day' => 'integer',
            'reviews_per_day' => 'integer',
            'practice_xp' => 'integer',
            'explain_with_echo' => 'boolean',
            'published_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (StudyDeck $deck): void {
            $deck->slug ??= static::uniqueSlug($deck);
        });

        static::saved(function (StudyDeck $deck): void {
            StudyDeckAnalytics::forget((int) $deck->id);

            // A deck built from a lesson becomes a required lesson item, so
            // the lesson's completion chain includes studying it.
            if ($deck->source_lesson_id && ($deck->wasRecentlyCreated || $deck->wasChanged('source_lesson_id'))) {
                LessonItem::ensureStudyDeckItem($deck);
            }
        });

        static::deleted(function (StudyDeck $deck): void {
            StudyDeckAnalytics::forget((int) $deck->id);
            LessonItem::query()->where('study_deck_id', $deck->id)->delete();
        });
    }

    public function cards(): HasMany
    {
        return $this->hasMany(StudyCard::class)->orderBy('position');
    }

    public function sections(): BelongsToMany
    {
        return $this->belongsToMany(Section::class, 'study_deck_section')->withTimestamps();
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(StudyDeckCategory::class, 'study_deck_category_id');
    }

    public function sourceExam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'source_exam_id');
    }

    public function sourceLesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'source_lesson_id');
    }

    public function sourceMaterial(): BelongsTo
    {
        return $this->belongsTo(LearningMaterial::class, 'source_material_id');
    }

    public function isPublished(): bool
    {
        return $this->status === StudyDeckStatus::Published;
    }

    public function effectivePracticeXp(): int
    {
        if ($this->practice_xp !== null) {
            return max(0, (int) $this->practice_xp);
        }

        return max(0, (int) config('study.daily.practice_xp', 10));
    }

    /** @param  Builder<StudyDeck>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', StudyDeckStatus::Published->value);
    }

    /**
     * Decks with no sections are open to the whole workspace; targeted decks
     * only reach students enrolled in one of their sections. Decks linked to a
     * course lesson also inherit the lesson's published flag and the parent
     * course's published flag and section restrictions.
     *
     * @param  Builder<StudyDeck>  $query
     * @param  array<int, int|string>  $sectionIds
     */
    public function scopeVisibleToSections(Builder $query, array $sectionIds): void
    {
        $query->where(function (Builder $visible) use ($sectionIds): void {
            $visible->whereDoesntHave('sections');

            if ($sectionIds !== []) {
                $visible->orWhereHas('sections', fn (Builder $sections) => $sections->whereKey($sectionIds));
            }
        });

        $query->where(function (Builder $courseGate) use ($sectionIds): void {
            $courseGate
                ->whereNull('study_decks.source_lesson_id')
                ->orWhereHas('sourceLesson', function (Builder $lessonQuery) use ($sectionIds): void {
                    $lessonQuery
                        ->where('lessons.is_published', true)
                        ->whereHas('module.course', function (Builder $courseQuery) use ($sectionIds): void {
                            $courseQuery
                                ->where('courses.is_published', true)
                                ->where(function (Builder $courseSections) use ($sectionIds): void {
                                    $courseSections->whereDoesntHave('sections');

                                    if ($sectionIds !== []) {
                                        $courseSections->orWhereHas(
                                            'sections',
                                            fn (Builder $sections) => $sections->whereKey($sectionIds),
                                        );
                                    }
                                });
                        });
                });
        });
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->is_admin) {
            return true;
        }

        if (! $this->isPublished()) {
            return false;
        }

        if ($this->source_lesson_id !== null) {
            $lesson = $this->sourceLesson()->with('module.course')->first();

            if ($lesson !== null) {
                if ($lesson->is_published === false) {
                    return false;
                }

                $course = $lesson->module?->course;

                if ($course !== null && ! $course->isVisibleTo($user)) {
                    return false;
                }
            }
        }

        if (! $this->sections()->exists()) {
            return true;
        }

        return $this->sections()
            ->whereIn('sections.id', $user->sections()->pluck('sections.id'))
            ->exists();
    }

    private static function uniqueSlug(StudyDeck $deck): string
    {
        $base = Str::slug($deck->title) ?: 'deck';
        $slug = $base;
        $suffix = 2;

        // The workspace global scope would hide rows from the tenant we are
        // explicitly checking, so bypass scopes and filter on the column.
        while (static::withoutGlobalScopes()
            ->where('workspace_id', $deck->workspace_id)
            ->where('slug', $slug)
            ->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
