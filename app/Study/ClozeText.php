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
}
