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
        'status',
        'source_type',
        'source_exam_id',
        'source_lesson_id',
        'source_material_id',
        'new_cards_per_day',
        'reviews_per_day',
        'practice_mode',
        'explain_with_echo',
        'published_at',
        'generation_status',
        'generation_error',
    ];

    protected function casts(): array
    {
        return [
            'status' => StudyDeckStatus::class,
            'new_cards_per_day' => 'integer',
            'reviews_per_day' => 'integer',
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
        });

        static::deleted(function (StudyDeck $deck): void {
            StudyDeckAnalytics::forget((int) $deck->id);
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

    /** @param  Builder<StudyDeck>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', StudyDeckStatus::Published->value);
    }

    /**
     * Decks with no sections are open to the whole workspace; targeted decks
     * only reach students enrolled in one of their sections.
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
    }

    public function isVisibleTo(User $user): bool
    {
        if ($user->is_admin) {
            return true;
        }

        if (! $this->isPublished()) {
            return false;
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
