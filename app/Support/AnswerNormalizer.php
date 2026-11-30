<?php

namespace App\Support;

/**
 * One normalization rule for every short-text answer in the exam system.
 *
 * Case, surrounding whitespace, internal whitespace runs and punctuation are
 * ignored so "  Off-page SEO! " and "off page seo" compare equal. Matching,
 * identification, enumeration and fill-in-the-blanks share this rule, so a
 * student never passes one question type and fails another for a formatting
 * difference.
 */
final class AnswerNormalizer
{
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        $text = preg_replace('/[^\w\s]/u', '', $text) ?? '';

        return trim($text);
    }

    /**
     * @param  array<int, string>  $acceptedAnswers
     */
    public static function matchesAny(mixed $submittedAnswer, array $acceptedAnswers): bool
    {
        $normalizedSubmitted = self::normalize((string) $submittedAnswer);

        if ($normalizedSubmitted === '') {
            return false;
        }

        foreach ($acceptedAnswers as $acceptedAnswer) {
            if (self::normalize($acceptedAnswer) === $normalizedSubmitted) {
                return true;
            }
        }

        return false;
    }
}
