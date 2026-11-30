<?php

namespace App\Enums;

enum QuestionType: string
{
    case MultipleChoice = 'multiple_choice';
    case Identification = 'identification';
    case TrueFalse = 'true_false';
    case Matching = 'matching';
    case Enumeration = 'enumeration';
    case FillInBlanks = 'fill_in_blanks';
    case Sequencing = 'sequencing';
    case Essay = 'essay';

    public function label(): string
    {
        return match ($this) {
            self::MultipleChoice => 'Multiple Choice',
            self::Identification => 'Identification',
            self::TrueFalse => 'True/False',
            self::Matching => 'Matching Type',
            self::Enumeration => 'Enumeration',
            self::FillInBlanks => 'Fill in the Blanks',
            self::Sequencing => 'Sequencing',
            self::Essay => 'Essay',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::MultipleChoice => 'Choose the correct answer from the given options.',
            self::Identification => 'Identify the correct term, word, or concept.',
            self::TrueFalse => 'Determine whether a statement is correct or incorrect.',
            self::Matching => 'Match items in Column A with their corresponding answers in Column B.',
            self::Enumeration => 'List the required items, steps, examples, or components.',
            self::FillInBlanks => 'Complete a sentence using the correct word or phrase.',
            self::Sequencing => 'Arrange steps or procedures in the correct order.',
            self::Essay => 'Answer in complete sentences, graded by AI or by the teacher.',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }

    public static function tryFromStored(mixed $value): ?self
    {
        return is_string($value) ? self::tryFrom(strtolower(trim($value))) : null;
    }

    public static function labelFor(mixed $value): string
    {
        return self::tryFromStored($value)?->label() ?? self::MultipleChoice->label();
    }

    public function usesChoiceAnswer(): bool
    {
        return $this === self::MultipleChoice || $this === self::TrueFalse;
    }

    public function usesEnumerationAnswer(): bool
    {
        return $this === self::Enumeration;
    }

    public function usesMatchingAnswer(): bool
    {
        return $this === self::Matching;
    }

    public function usesBlankAnswer(): bool
    {
        return $this === self::FillInBlanks;
    }

    public function usesSequenceAnswer(): bool
    {
        return $this === self::Sequencing;
    }

    public function usesTextAnswer(): bool
    {
        return $this === self::Identification || $this === self::Essay;
    }

    /**
     * Item-scored questions keep a points value on every sub-item instead of
     * one question-level score. The builder hides the question-level Points
     * field for these types, and grades them item by item.
     */
    public function usesItemPoints(): bool
    {
        return $this === self::Enumeration
            || $this === self::Matching
            || $this === self::FillInBlanks
            || $this === self::Sequencing;
    }

    /**
     * Types the answer key can be represented as a list of accepted strings.
     */
    public function usesAcceptedAnswers(): bool
    {
        return $this === self::Identification || $this === self::FillInBlanks;
    }
}
