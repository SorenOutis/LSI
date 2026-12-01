<?php

namespace App\Models;

use App\Enums\StudyCardType;
use App\Study\ClozeText;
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

    public function reviewLogs(): HasMany
    {
        return $this->hasMany(StudyReviewLog::class);
    }

    /** Prompt shown before reveal; cloze blanks are masked. */
    public function promptText(): string
    {
        $front = (string) $this->front;

        return $this->type === StudyCardType::Cloze ? ClozeText::mask($front) : $front;
    }

    /** Answer shown after reveal for every card type. */
    public function answerText(): string
    {
        if ($this->type === StudyCardType::Cloze) {
            $revealed = ClozeText::reveal((string) $this->front);

            return filled($this->back) ? $revealed."\n\n".$this->back : $revealed;
        }

        if (filled($this->back)) {
            return (string) $this->back;
        }

        if ($this->type === StudyCardType::Identification) {
            return str_replace('|', ' or ', (string) $this->answer_text);
        }

        foreach ($this->options ?? [] as $option) {
            if (($option['is_correct'] ?? false) === true) {
                return (string) ($option['text'] ?? '');
            }
        }

        return '';
    }
}
