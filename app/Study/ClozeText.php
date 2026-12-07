<?php

namespace App\Study;

/**
 * Minimal Anki-style cloze syntax: {{c1::answer}} or {{c1::answer::hint}}.
 *
 * The student sees the hint (or an ellipsis) in place of the answer until the
 * card is revealed. Non-cloze text is returned unchanged.
 */
final class ClozeText
{
    private const PATTERN = '/\{\{c\d+::(.*?)(?:::(.*?))?\}\}/su';

    public static function hasBlanks(string $text): bool
    {
        return (bool) preg_match(self::PATTERN, $text);
    }

    public static function mask(string $text): string
    {
        return (string) preg_replace_callback(
            self::PATTERN,
            static function (array $matches): string {
                $hint = trim((string) ($matches[2] ?? ''));

                return '['.($hint !== '' ? $hint : '...').']';
            },
            $text,
        );
    }

    public static function reveal(string $text): string
    {
        return (string) preg_replace(self::PATTERN, '$1', $text);
    }

    /**
     * Extract all cloze target answers in order of appearance.
     *
     * @return array<int, string>
     */
    public static function answers(string $text): array
    {
        if (! preg_match_all(self::PATTERN, $text, $matches)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (string $answer): string => trim($answer), $matches[1]),
            static fn (string $answer): bool => $answer !== '',
        ));
    }
}
