<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\StudySessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudySession extends Model
{
    /** @use HasFactory<StudySessionFactory> */
    use BelongsToWorkspace, HasFactory;

    public const MODE_REVIEW = 'review';

    public const MODE_PRACTICE = 'practice';

    /** First-pass learning: unseen cards only, no SRS state until "Got it". */
    public const MODE_LEARN = 'learn';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_ABANDONED = 'abandoned';

    protected $fillable = [
        'workspace_id',
        'user_id',
        'study_deck_id',
        'mode',
        'status',
        'cards_total',
        'cards_completed',
        'cards_correct',
        'xp_awarded',
        'started_at',
        'completed_at',
        'last_activity_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'cards_total' => 'integer',
            'cards_completed' => 'integer',
            'cards_correct' => 'integer',
            'xp_awarded' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deck(): BelongsTo
    {
        return $this->belongsTo(StudyDeck::class, 'study_deck_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StudySessionItem::class)->orderBy('position');
    }

    public function isComplete(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}
