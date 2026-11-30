<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\StudyCardStateFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyCardState extends Model
{
    /** @use HasFactory<StudyCardStateFactory> */
    use BelongsToWorkspace, HasFactory;

    public const STATE_NEW = 'new';

    public const STATE_LEARNING = 'learning';

    public const STATE_REVIEW = 'review';

    public const STATE_RELEARNING = 'relearning';

    protected $fillable = [
        'workspace_id',
        'user_id',
        'study_card_id',
        'state',
        'ease_factor',
        'interval_days',
        'repetitions',
        'lapses',
        'stability',
        'difficulty',
        'due_at',
        'last_reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'ease_factor' => 'float',
            'interval_days' => 'integer',
            'repetitions' => 'integer',
            'lapses' => 'integer',
            'stability' => 'float',
            'difficulty' => 'float',
            'due_at' => 'immutable_datetime',
            'last_reviewed_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(StudyCard::class, 'study_card_id');
    }

    /** @param  Builder<StudyCardState>  $query */
    public function scopeDue(Builder $query, \DateTimeInterface $at): void
    {
        $query->whereNotNull('due_at')->where('due_at', '<=', $at);
    }

    public function isNew(): bool
    {
        return $this->state === self::STATE_NEW;
    }
}
