<?php

namespace App\Models;

use App\Enums\StudyRating;
use Database\Factories\StudySessionItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudySessionItem extends Model
{
    /** @use HasFactory<StudySessionItemFactory> */
    use HasFactory;

    protected $fillable = [
        'study_session_id',
        'study_card_id',
        'position',
        'answered_at',
        'rating',
        'is_correct',
        'response',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'answered_at' => 'immutable_datetime',
            'rating' => StudyRating::class,
            'is_correct' => 'boolean',
            'response' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(StudySession::class, 'study_session_id');
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(StudyCard::class, 'study_card_id');
    }

    public function isAnswered(): bool
    {
        return $this->answered_at !== null;
    }
}
