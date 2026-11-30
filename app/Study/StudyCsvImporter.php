<?php

namespace App\Study;

use App\Enums\StudyCardType;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use Illuminate\Support\Facades\DB;

/**
 * Imports a deck sheet with the columns front, back, type, options, answer and
 * tags. Options are pipe-separated, and a leading "*" marks the correct one
 * ("*Manila|Cebu"). The whole sheet is validated before anything is written, so
 * a bad row never leaves a half-imported deck behind.
 */
final class StudyCsvImporter
{
    public const MAX_ROWS = 1000;

    /** @var array<int, string> */
    public const COLUMNS = ['front', 'back', 'type', 'options', 'answer', 'tags'];

    /**
     * @return array{created: int}
     *
     * @throws StudyCsvImportException
     */
    public function import(StudyDeck $deck, string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new StudyCsvImportException(['The uploaded file could not be opened.']);
        }

        try {
            [$header, $rows] = $this->readCsv($handle);
        } finally {
            fclose($handle);
        }

        $errors = [];
        $cards = [];
        $position = (int) (StudyCard::query()->where('study_deck_id', $deck->id)->max('position') ?? -1) + 1;

        foreach ($rows as $line => $cells) {
            $result = $this->buildCard($cells, $header);

            if ($result['error'] !== null) {
                $errors[] = "Row {$line}: {$result['error']}";

                continue;
            }

            $cards[] = $result['card'] + ['position' => $position++];
        }

        if ($errors !== []) {
            throw new StudyCsvImportException($errors);
        }

        if ($cards === []) {
            throw new StudyCsvImportException(['The file has no data rows.']);
        }

        DB::transaction(function () use ($deck, $cards): void {
            foreach ($cards as $card) {
                StudyCard::create($card + ['study_deck_id' => $deck->id]);
            }
        });

        return ['created' => count($cards)];
    }

    /**
     * @param  resource  $handle
     * @return array{0: array<string, int>, 1: array<int, array<int, string>>}
     */
    private function readCsv($handle): array
    {
        $headerRow = null;
        $rows = [];
        $line = 0;

        while (($cells = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            $line++;

            if ($line === 1) {
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cells[0] ?? ''));
            }

            $cells = array_map(fn ($cell): string => trim((string) $cell), $cells);

            if (implode('', $cells) === '') {
                continue;
            }

            if ($headerRow === null) {
                $headerRow = array_map(fn (string $cell): string => strtolower($cell), $cells);

                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw new StudyCsvImportException(['The file has more than '.self::MAX_ROWS.' rows. Split it into smaller imports.']);
            }

            $rows[$line] = $cells;
        }

        if ($headerRow === null) {
            throw new StudyCsvImportException(['The file is empty.']);
        }

        $header = [];

        foreach ($headerRow as $index => $name) {
            if ($name !== '' && ! isset($header[$name])) {
                $header[$name] = $index;
            }
        }

        if (! isset($header['front'])) {
            throw new StudyCsvImportException(['The first row must be a header containing at least "front".']);
        }

        return [$header, $rows];
    }

    /**
     * @param  array<int, string>  $cells
     * @param  array<string, int>  $header
     * @return array{card: array<string, mixed>, error: ?string}
     */
    private function buildCard(array $cells, array $header): array
    {
        $cell = fn (string $column): string => (string) ($cells[$header[$column] ?? -1] ?? '');

        $front = $cell('front');

        if ($front === '') {
            return $this->failed('front is required.');
        }

        $type = $this->type($cell('type'));

        if ($type === null) {
            return $this->failed('unknown type "'.$cell('type').'". Use basic, cloze, multiple_choice, true_false or identification.');
        }

        $parsed = $this->options($cell('options'));

        if ($parsed['error'] !== null) {
            return $this->failed($parsed['error']);
        }

        $options = $parsed['options'];
        $answer = $cell('answer');
        $back = $cell('back');
        $answerText = null;

        if ($type === StudyCardType::MultipleChoice) {
            $graded = $this->gradeChoice($options, $answer, false);

            if ($graded['error'] !== null) {
                return $this->failed($graded['error']);
            }

            $options = $graded['options'];
            $answerText = $graded['label'];
            $back = $back !== '' ? $back : $graded['text'];
        }

        if ($type === StudyCardType::TrueFalse) {
            $options = $options === []
                ? [
                    ['label' => 'A', 'text' => 'True', 'is_correct' => true],
                    ['label' => 'B', 'text' => 'False', 'is_correct' => false],
                ]
                : $options;

            $graded = $this->gradeChoice($options, $answer, true);

            if ($graded['error'] !== null) {
                return $this->failed($graded['error']);
            }

            $options = $graded['options'];
            $answerText = $graded['text'];
            $back = $back !== '' ? $back : $graded['text'];
        }

        if ($type === StudyCardType::Identification) {
            if (trim($answer) === '') {
                return $this->failed('answer is required for identification cards.');
            }

            $answerText = trim($answer);
            $back = $back !== '' ? $back : $answerText;
        }

        if ($type === StudyCardType::Basic || $type === StudyCardType::Cloze) {
            $options = [];
        }

        return [
            'card' => [
                'type' => $type,
                'front' => $front,
                'back' => $back !== '' ? $back : null,
                'options' => $options === [] ? null : $options,
                'answer_text' => $answerText,
                'tags' => $this->tags($cell('tags')),
            ],
            'error' => null,
        ];
    }

    private function type(string $value): ?StudyCardType
    {
        $value = strtolower(trim($value));

        return match ($value) {
            '', 'basic', 'card' => StudyCardType::Basic,
            'cloze' => StudyCardType::Cloze,
            'multiple_choice', 'multiple choice', 'mcq', 'choice' => StudyCardType::MultipleChoice,
            'true_false', 'true false', 'true/false', 'tf', 't/f' => StudyCardType::TrueFalse,
            'identification', 'typed', 'short_answer', 'short answer' => StudyCardType::Identification,
            default => null,
        };
    }

    /**
     * @return array{options: array<int, array{label: string, text: string, is_correct: bool}>, error: ?string}
     */
    private function options(string $value): array
    {
        if (trim($value) === '') {
            return ['options' => [], 'error' => null];
        }

        $options = [];
        $labels = range('A', 'Z');

        foreach (explode('|', $value) as $index => $raw) {
            $text = trim($raw);

            if ($text === '') {
                continue;
            }

            $isCorrect = str_starts_with($text, '*') || str_ends_with($text, '*');
            $text = trim($text, "* \t\n\r\0\x0B");

            if ($text === '') {
                return ['options' => [], 'error' => 'an option is empty.'];
            }

            $options[] = [
                'label' => $labels[count($options)] ?? (string) (count($options) + 1),
                'text' => $text,
                'is_correct' => $isCorrect,
            ];
        }

        if (count($options) > 10) {
            return ['options' => [], 'error' => 'at most 10 options are allowed per card.'];
        }

        return ['options' => $options, 'error' => null];
    }

    /**
     * Resolve the single correct option from either the "*" markers or the
     * answer column (a label such as "A" or the option text itself).
     *
     * @param  array<int, array{label: string, text: string, is_correct: bool}>  $options
     * @return array{options: array<int, array{label: string, text: string, is_correct: bool}>, label: string, text: string, error: ?string}
     */
    private function gradeChoice(array $options, string $answer, bool $trueFalse): array
    {
        if ($options === []) {
            return $this->choiceFailure('options are required for this card type.');
        }

        $marked = array_keys(array_filter($options, fn (array $option): bool => $option['is_correct']));

        if (count($marked) > 1) {
            return $this->choiceFailure('only one option may be marked correct with "*".');
        }

        if ($marked === []) {
            $match = $this->matchOption($options, $answer);

            if ($match === null) {
                return $this->choiceFailure($trueFalse
                    ? 'mark the correct option with "*" or set answer to True or False.'
                    : 'mark the correct option with "*" or set answer to its label (A, B, …) or text.');
            }

            $options[$match]['is_correct'] = true;
            $marked = [$match];
        }

        $correct = $options[$marked[0]];

        return [
            'options' => $options,
            'label' => $correct['label'],
            'text' => $correct['text'],
            'error' => null,
        ];
    }

    /**
     * @param  array<int, array{label: string, text: string, is_correct: bool}>  $options
     */
    private function matchOption(array $options, string $answer): ?int
    {
        $answer = trim($answer);

        if ($answer === '') {
            return null;
        }

        if (strcasecmp($answer, 'true') === 0 || strcasecmp($answer, 't') === 0) {
            $answer = 'true';
        }

        if (strcasecmp($answer, 'false') === 0 || strcasecmp($answer, 'f') === 0) {
            $answer = 'false';
        }

        foreach ($options as $index => $option) {
            if (strcasecmp($option['label'], $answer) === 0
                || strcasecmp($option['text'], $answer) === 0) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function tags(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        return collect(preg_split('/[|;]/', $value) ?: [])
            ->map(fn (string $tag): string => trim($tag))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** @return array{card: array<string, mixed>, error: string} */
    private function failed(string $error): array
    {
        return ['card' => [], 'error' => $error];
    }

    /** @return array{options: array<int, array{label: string, text: string, is_correct: bool}>, label: string, text: string, error: string} */
    private function choiceFailure(string $error): array
    {
        return ['options' => [], 'label' => '', 'text' => '', 'error' => $error];
    }
}
