<?php

namespace App\Models;

use App\Enums\StudyCardType;
use App\Study\ClozeText;
use App\Study\StudyDeckAnalytics;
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
        'image_path',
        'image_alt',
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

    protected static function booted(): void
    {
        static::saved(function (StudyCard $card): void {
            if ($card->study_deck_id) {
                StudyDeckAnalytics::forget((int) $card->study_deck_id);
            }
        });

        static::deleted(function (StudyCard $card): void {
            if ($card->study_deck_id) {
                StudyDeckAnalytics::forget((int) $card->study_deck_id);
            }
        });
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

    /** Public URL for the optional card image or SVG diagram. */
    public function imageUrl(): ?string
    {
        $path = trim((string) ($this->image_path ?? ''));

        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, '/') || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return '/storage/'.ltrim($path, '/');
    }

    /**
     * Un-keyed choices shown on the front of multiple-choice review cards so
     * "which of the following" prompts make sense before flipping.
     *
     * @return array<int, array{label: string, text: string}>|null
     */
    public function reviewOptions(): ?array
    {
        if ($this->type !== StudyCardType::MultipleChoice) {
            return null;
        }

        $labels = range('A', 'Z');
        $options = [];

        foreach (array_values($this->options ?? []) as $index => $option) {
            if (! is_array($option)) {
                continue;
            }

            $text = trim((string) ($option['text'] ?? ''));

            if ($text === '') {
                continue;
            }

            $label = trim((string) ($option['label'] ?? ''));
            $options[] = [
                'label' => $label !== '' ? $label : ($labels[$index] ?? (string) ($index + 1)),
                'text' => $text,
            ];
        }

        return $options !== [] ? $options : null;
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
