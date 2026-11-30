<?php

namespace App\Models;

use App\Enums\StudyCardType;
use Database\Factories\StudyCardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyCard extends Model
{
    /** @use HasFactory<StudyCardFactory> */
    use HasFactory;

    protected $fillable = [
        'study_deck_id',
        'type',
        'front',
        'back',
        'options',
        'answer_text',
        'explanation',
        'tags',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'type' => StudyCardType::class,
            'options' => 'array',
            'tags' => 'array',
            'position' => 'integer',
        ];
    }

    public function deck(): BelongsTo
    {
        return $this->belongsTo(StudyDeck::class, 'study_deck_id');
    }

    public function states(): HasMany
    {
        return $this->hasMany(StudyCardState::class);
    }
}
