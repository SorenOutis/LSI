<?php

namespace App\Support;

final class IdentificationAnswerMatcher
{
    /**
     * @param  array<string, mixed>  $question
     * @return array<int, string>
     */
    public static function acceptedAnswers(array $question): array
    {
        $answers = [];
        $primary = $question['correct_answer'] ?? null;

        if (is_string($primary) && trim($primary) !== '') {
            $answers[] = trim($primary);
        }

        foreach ((array) ($question['accepted_answers'] ?? []) as $accepted) {
            $value = is_array($accepted) ? ($accepted['answer'] ?? null) : $accepted;

            if (is_string($value) && trim($value) !== '') {
                $answers[] = trim($value);
            }
        }

        return collect($answers)
            ->unique(fn (string $answer): string => AnswerNormalizer::normalize($answer))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $question
     */
    public static function matches(mixed $submittedAnswer, array $question): bool
    {
        return AnswerNormalizer::matchesAny($submittedAnswer, self::acceptedAnswers($question));
    }

    /**
     * @param  array<string, mixed>  $question
     */
    public static function display(array $question): string
    {
        $answers = self::acceptedAnswers($question);

        return $answers === [] ? 'No answer key set' : implode(' or ', $answers);
    }
}
