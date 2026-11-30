<?php

namespace App\Models;

use App\Enums\StudyRating;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\StudyReviewLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyReviewLog extends Model
{
    /** @use HasFactory<StudyReviewLogFactory> */
    use BelongsToWorkspace, HasFactory;

    protected $fillable = [
        'workspace_id',
        'user_id',
        'study_card_id',
        'study_session_id',
        'rating',
        'was_new_card',
        'previous_interval_days',
        'next_interval_days',
        'previous_ease',
        'next_ease',
        'elapsed_ms',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => StudyRating::class,
            'was_new_card' => 'boolean',
            'previous_interval_days' => 'integer',
            'next_interval_days' => 'integer',
            'previous_ease' => 'float',
            'next_ease' => 'float',
            'elapsed_ms' => 'integer',
            'reviewed_at' => 'immutable_datetime',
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

    public function session(): BelongsTo
    {
        return $this->belongsTo(StudySession::class, 'study_session_id');
    }
}
