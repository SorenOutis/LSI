<?php

namespace App\Support;

use App\Enums\QuestionType;

/**
 * Single source of truth for question points and automatic grading.
 *
 * The exam builder, the student serializers, the submission controller and the
 * printable answer report all read the same shapes from here, so a question can
 * never be worth one value while being graded against another.
 *
 * Stored shapes (inside ExamPart::questions[]):
 *   multiple_choice / true_false : options[] with one is_correct
 *   identification               : correct_answer + accepted_answers[]
 *   matching                     : matching_items[{prompt, answer, points}]
 *   enumeration                  : enumeration_items[{answer, points}] + answer_count
 *   fill_in_blanks               : blanks[{answer, accepted_answers[], points}]
 *   sequencing                   : sequence_items[{text, points}] in the correct order
 *   essay                        : no key, graded by AI or the teacher
 */
final class QuestionGrader
{
    /**
     * Underscores, [blank] and {{blank}} all work as inline blank markers.
     */
    public const BLANK_PATTERN = '/(\[blank\]|\{\{blank\}\}|_{3,})/i';

    /**
     * @param  array<string, mixed>  $question
     */
    public static function type(array $question): QuestionType
    {
        return QuestionType::tryFromStored($question['type'] ?? null) ?? QuestionType::MultipleChoice;
    }

    /**
     * The question's maximum score.
     *
     * Item-scored questions read their per-item points. Everything else falls
     * back to the question's own points, then the part default.
     *
     * @param  array<string, mixed>  $question
     */
    public static function maxPoints(array $question, float $defaultPoints = 1): float
    {
        $type = self::type($question);

        $itemPoints = match (true) {
            $type->usesEnumerationAnswer() => self::enumerationMaxPoints($question),
            $type->usesMatchingAnswer() => MatchingAnswerMatcher::maxPoints($question),
            $type->usesBlankAnswer() => array_sum(array_column(self::blanks($question), 'points')),
            $type->usesSequenceAnswer() => array_sum(array_column(self::sequenceItems($question), 'points')),
            default => null,
        };

        if ($itemPoints !== null) {
            // An item-scored question with no key rows still needs a value so a
            // half-built question does not silently become worth 0.
            return $itemPoints > 0
                ? round($itemPoints, 2)
                : (float) ($question['points'] ?? $defaultPoints);
        }

        return (float) ($question['points'] ?? $defaultPoints);
    }

    /**
     * Grade one answer.
     *
     * @param  array<string, mixed>  $question
     */
    public static function score(array $question, mixed $submittedAnswer): float
    {
        $type = self::type($question);
        $maxPoints = self::maxPoints($question);

        if (self::isBlankAnswer($submittedAnswer)) {
            return 0.0;
        }

        if ($type->usesEnumerationAnswer()) {
            return self::scoreEnumeration($question, $submittedAnswer);
        }

        if ($type->usesMatchingAnswer()) {
            return MatchingAnswerMatcher::score($question, $submittedAnswer);
        }

        if ($type->usesBlankAnswer()) {
            return self::scoreBlanks($question, $submittedAnswer);
        }

        if ($type->usesSequenceAnswer()) {
            return self::scoreSequence($question, $submittedAnswer);
        }

        if ($type->usesChoiceAnswer()) {
            return self::correctChoiceIndex($question) === (int) $submittedAnswer ? $maxPoints : 0.0;
        }

        if ($type === QuestionType::Identification) {
            return IdentificationAnswerMatcher::matches($submittedAnswer, $question) ? $maxPoints : 0.0;
        }

        $expected = (string) ($question['correct_answer'] ?? '');

        return $expected !== ''
            && AnswerNormalizer::normalize($expected) === AnswerNormalizer::normalize((string) $submittedAnswer)
                ? $maxPoints
                : 0.0;
    }

    /**
     * The index of the option flagged as correct, or null when none is marked.
     *
     * @param  array<string, mixed>  $question
     */
    public static function correctChoiceIndex(array $question): ?int
    {
        foreach (array_values((array) ($question['options'] ?? [])) as $index => $option) {
            if (is_array($option) && (bool) ($option['is_correct'] ?? false)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<int, array{answer: string, points: float}>
     */
    public static function enumerationItems(array $question): array
    {
        return collect((array) ($question['enumeration_items'] ?? []))
            ->filter(fn ($item): bool => is_array($item))
            ->map(fn (array $item): array => [
                'answer' => trim((string) ($item['answer'] ?? '')),
                'points' => (float) ($item['points'] ?? 1),
            ])
            ->filter(fn (array $item): bool => $item['answer'] !== '')
            ->values()
            ->all();
    }

    /**
     * How many answers the student is asked to give.
     *
     * The teacher may list more accepted answers than this (a bank of valid
     * items), and the student fills exactly this many slots. Never more slots
     * than accepted answers, never fewer than one.
     *
     * @param  array<string, mixed>  $question
     */
    public static function enumerationSlots(array $question): int
    {
        $itemCount = count(self::enumerationItems($question));

        if ($itemCount === 0) {
            return 0;
        }

        $requested = (int) ($question['answer_count'] ?? 0);

        if ($requested < 1) {
            return $itemCount;
        }

        return min($requested, $itemCount);
    }

    /**
     * Points for the best possible enumeration answer: the highest-value
     * `answer_count` accepted items.
     *
     * @param  array<string, mixed>  $question
     */
    public static function enumerationMaxPoints(array $question): float
    {
        $slots = self::enumerationSlots($question);

        if ($slots === 0) {
            return 0.0;
        }

        $points = array_column(self::enumerationItems($question), 'points');
        rsort($points, SORT_NUMERIC);

        return round(array_sum(array_slice($points, 0, $slots)), 2);
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<int, array{answer: string, accepted: array<int, string>, points: float}>
     */
    public static function blanks(array $question): array
    {
        return collect((array) ($question['blanks'] ?? []))
            ->filter(fn ($blank): bool => is_array($blank))
            ->map(function (array $blank): array {
                $answer = trim((string) ($blank['answer'] ?? ''));
                $accepted = [];

                foreach ((array) ($blank['accepted_answers'] ?? []) as $alternative) {
                    $value = is_array($alternative) ? ($alternative['answer'] ?? null) : $alternative;

                    if (is_string($value) && trim($value) !== '') {
                        $accepted[] = trim($value);
                    }
                }

                return [
                    'answer' => $answer,
                    'accepted' => array_values(array_unique($accepted)),
                    'points' => (float) ($blank['points'] ?? 1),
                ];
            })
            ->filter(fn (array $blank): bool => $blank['answer'] !== '')
            ->values()
            ->all();
    }

    /**
     * Opaque, order-independent identifiers for the sequencing steps.
     *
     * The taking screen must never receive the correct position (the stored
     * index), or the answer key is readable from the network payload. Each
     * step therefore gets an HMAC token derived from its text and true
     * position; the server can map a submitted token back, but a student
     * cannot work out the order from the token itself.
     *
     * @param  array<string, mixed>  $question
     * @return array<int, string>
     */
    public static function sequenceTokens(array $question): array
    {
        $questionText = (string) ($question['text'] ?? '');
        // Unit tests use a bare container without the config repository;
        // feature tests and real requests always use the configured key.
        $secret = app()->bound('config')
            ? (string) config('app.key')
            : 'exam-sequencing';

        return collect(self::sequenceItems($question))
            ->map(fn (array $item, int $index): string => hash_hmac(
                'sha256',
                $questionText.'|'.$index.'|'.$item['text'],
                $secret,
            ))
            ->values()
            ->all();
    }

    /**
     * Convert a sequencing answer made of opaque tokens into the stored
     * indices the grader understands. Unknown values are left untouched so
     * normal request validation rejects them.
     *
     * @param  array<string, mixed>  $question
     */
    public static function normalizeSequenceAnswer(array $question, mixed $answer): mixed
    {
        if (! is_array($answer)) {
            return $answer;
        }

        $indices = array_flip(self::sequenceTokens($question));

        return array_map(
            fn (mixed $value): mixed => is_string($value) && isset($indices[$value])
                ? $indices[$value]
                : $value,
            $answer,
        );
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<int, array{text: string, points: float}>
     */
    public static function sequenceItems(array $question): array
    {
        return collect((array) ($question['sequence_items'] ?? []))
            ->filter(fn ($item): bool => is_array($item))
            ->map(fn (array $item): array => [
                'text' => trim((string) ($item['text'] ?? '')),
                'points' => (float) ($item['points'] ?? 1),
            ])
            ->filter(fn (array $item): bool => $item['text'] !== '')
            ->values()
            ->all();
    }

    /**
     * How many inline blank markers the question text carries.
     *
     * @param  array<string, mixed>  $question
     */
    public static function inlineBlankCount(array $question): int
    {
        return (int) preg_match_all(self::BLANK_PATTERN, (string) ($question['text'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<int, array{answer: string, submitted: string, points: float, earned: float, matched: bool}>
     */
    public static function enumerationBreakdown(array $question, mixed $submittedAnswer): array
    {
        $submitted = is_array($submittedAnswer) ? array_values($submittedAnswer) : [];
        $used = [];

        return collect(self::enumerationItems($question))
            ->map(function (array $item) use ($submitted, &$used): array {
                $matched = false;
                $answer = '';

                foreach ($submitted as $index => $candidate) {
                    if (isset($used[$index])) {
                        continue;
                    }

                    if (AnswerNormalizer::normalize((string) $candidate) === AnswerNormalizer::normalize($item['answer'])) {
                        $used[$index] = true;
                        $answer = trim((string) $candidate);
                        $matched = true;

                        break;
                    }
                }

                return [
                    'answer' => $item['answer'],
                    'submitted' => $answer,
                    'points' => $item['points'],
                    'earned' => $matched ? $item['points'] : 0.0,
                    'matched' => $matched,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<int, array{index: int, answer: string, submitted: string, points: float, earned: float, matched: bool}>
     */
    public static function blankBreakdown(array $question, mixed $submittedAnswer): array
    {
        $submitted = is_array($submittedAnswer) ? array_values($submittedAnswer) : [];

        return collect(self::blanks($question))
            ->map(function (array $blank, int $index) use ($submitted): array {
                $answer = trim((string) ($submitted[$index] ?? ''));
                $matched = self::blankIsCorrect($blank, $answer);

                return [
                    'index' => $index + 1,
                    'answer' => $blank['answer'],
                    'submitted' => $answer,
                    'points' => $blank['points'],
                    'earned' => $matched ? $blank['points'] : 0.0,
                    'matched' => $matched,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<int, array{position: int, expected: string, submitted: string, points: float, earned: float, matched: bool}>
     */
    public static function sequenceBreakdown(array $question, mixed $submittedAnswer): array
    {
        $submitted = is_array($submittedAnswer) ? array_values($submittedAnswer) : [];
        $items = self::sequenceItems($question);

        return collect($items)
            ->map(function (array $item, int $position) use ($submitted, $items): array {
                $chosenIndex = isset($submitted[$position]) ? (int) $submitted[$position] : -1;
                $chosen = $items[$chosenIndex]['text'] ?? '';
                $matched = $chosenIndex === $position;

                return [
                    'position' => $position + 1,
                    'expected' => $item['text'],
                    'submitted' => $chosen,
                    'points' => $item['points'],
                    'earned' => $matched ? $item['points'] : 0.0,
                    'matched' => $matched,
                ];
            })
            ->values()
            ->all();
    }

    public static function isBlankAnswer(mixed $answer): bool
    {
        if (is_array($answer)) {
            return $answer === [] || collect($answer)->every(fn ($item): bool => self::isBlankAnswer($item));
        }

        return $answer === null || (is_string($answer) && trim($answer) === '');
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private static function scoreEnumeration(array $question, mixed $submittedAnswer): float
    {
        if (! is_array($submittedAnswer)) {
            return 0.0;
        }

        $items = self::enumerationItems($question);
        $used = [];
        $score = 0.0;

        foreach ($submittedAnswer as $answer) {
            $normalized = AnswerNormalizer::normalize((string) $answer);

            if ($normalized === '') {
                continue;
            }

            foreach ($items as $index => $item) {
                if (isset($used[$index])) {
                    continue;
                }

                if (AnswerNormalizer::normalize($item['answer']) === $normalized) {
                    $score += $item['points'];
                    $used[$index] = true;

                    break;
                }
            }
        }

        return round(min($score, self::enumerationMaxPoints($question)), 2);
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private static function scoreBlanks(array $question, mixed $submittedAnswer): float
    {
        if (! is_array($submittedAnswer)) {
            return 0.0;
        }

        $submitted = array_values($submittedAnswer);
        $score = 0.0;

        foreach (self::blanks($question) as $index => $blank) {
            if (self::blankIsCorrect($blank, trim((string) ($submitted[$index] ?? '')))) {
                $score += $blank['points'];
            }
        }

        return round($score, 2);
    }

    /**
     * @param  array{answer: string, accepted: array<int, string>, points: float}  $blank
     */
    private static function blankIsCorrect(array $blank, string $submitted): bool
    {
        return AnswerNormalizer::matchesAny($submitted, array_merge([$blank['answer']], $blank['accepted']));
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private static function scoreSequence(array $question, mixed $submittedAnswer): float
    {
        if (! is_array($submittedAnswer)) {
            return 0.0;
        }

        $submitted = array_values($submittedAnswer);
        $score = 0.0;

        foreach (self::sequenceItems($question) as $position => $item) {
            if (isset($submitted[$position]) && (int) $submitted[$position] === $position) {
                $score += $item['points'];
            }
        }

        return round($score, 2);
    }
}
