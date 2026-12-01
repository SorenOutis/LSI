<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** How a study card asks its question and how the answer is judged. */
enum StudyCardType: string implements HasLabel
{
    case Basic = 'basic';
    case Cloze = 'cloze';
    case MultipleChoice = 'multiple_choice';
    case TrueFalse = 'true_false';
    case Identification = 'identification';

    public function label(): string
    {
        return match ($this) {
            self::Basic => 'Basic',
            self::Cloze => 'Cloze',
            self::MultipleChoice => 'Multiple choice',
            self::TrueFalse => 'True / false',
            self::Identification => 'Identification',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    /**
     * Practice grades these server-side against a stored answer key, reusing
     * the exam matchers. Basic and cloze cards are self-rated instead.
     */
    public function isAutoGraded(): bool
    {
        return in_array($this, [self::MultipleChoice, self::TrueFalse, self::Identification], true);
    }

    /**
     * Backed values of the auto-graded types, ready for a whereIn() clause.
     *
     * @return array<int, string>
     */
    public static function autoGradedValues(): array
    {
        return array_values(array_map(
            static fn (self $type): string => $type->value,
            array_filter(self::cases(), static fn (self $type): bool => $type->isAutoGraded()),
        ));
    }
}
