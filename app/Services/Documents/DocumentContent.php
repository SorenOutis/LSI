<?php

declare(strict_types=1);

namespace App\Services\Documents;

use InvalidArgumentException;

/**
 * Normalises the free-form content a model proposes for a generated document.
 *
 * Every value a renderer receives has already been cast, trimmed, and bounded
 * here, so the renderers describe layout only and never re-validate input.
 */
final class DocumentContent
{
    public const KIND_DOCUMENT = 'document';

    public const KIND_SLIDES = 'slides';

    public const KIND_SPREADSHEET = 'spreadsheet';

    /** @var list<string> */
    public const KINDS = [self::KIND_DOCUMENT, self::KIND_SLIDES, self::KIND_SPREADSHEET];

    public const MAX_BLOCKS = 80;

    public const MAX_SLIDES = 40;

    public const MAX_SHEETS = 6;

    public const MAX_ROWS = 200;

    public const MAX_TOTAL_ROWS = 4;

    /**
     * @var array<string, array{label: string, kinds: list<string>}>
     */
    private const TEMPLATES = [
        'lesson_plan' => ['label' => 'Lesson Plan', 'kinds' => [self::KIND_DOCUMENT]],
        'exam_paper' => ['label' => 'Exam Paper', 'kinds' => [self::KIND_DOCUMENT]],
        'module_pack' => ['label' => 'Module Pack', 'kinds' => [self::KIND_DOCUMENT]],
        'rubric' => ['label' => 'Rubric', 'kinds' => [self::KIND_DOCUMENT]],
        'report' => ['label' => 'Report', 'kinds' => [self::KIND_DOCUMENT]],
        'deck' => ['label' => 'Presentation', 'kinds' => [self::KIND_SLIDES]],
        'grade_sheet' => ['label' => 'Grade Sheet', 'kinds' => [self::KIND_SPREADSHEET]],
        'tracker' => ['label' => 'Tracker', 'kinds' => [self::KIND_SPREADSHEET]],
    ];

    /**
     * @var array<string, string>
     */
    private const DEFAULT_TEMPLATES = [
        self::KIND_DOCUMENT => 'report',
        self::KIND_SLIDES => 'deck',
        self::KIND_SPREADSHEET => 'tracker',
    ];

    /** Every kind also converts to PDF; the converter is optional at runtime. */
    public const FORMAT_PDF = 'pdf';

    /**
     * The file format each kind renders natively before any conversion.
     *
     * @var array<string, string>
     */
    private const NATIVE_FORMATS = [
        self::KIND_DOCUMENT => 'docx',
        self::KIND_SLIDES => 'pptx',
        self::KIND_SPREADSHEET => 'xlsx',
    ];

    /**
     * @return array<string, list<string>>
     */
    public static function templates(): array
    {
        $grouped = [];

        foreach (self::TEMPLATES as $key => $template) {
            $grouped[$key] = $template['kinds'];
        }

        return $grouped;
    }

    public static function defaultTemplate(string $kind): string
    {
        return self::DEFAULT_TEMPLATES[$kind] ?? 'report';
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *     kind: string,
     *     template: string,
     *     template_label: string,
     *     format: string,
     *     render_format: string,
     *     title: string,
     *     subtitle: string,
     *     content: list<array<string, mixed>>
     * }
     */
    public function normalize(array $input): array
    {
        $kind = strtolower(trim((string) ($input['kind'] ?? '')));
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('kind must be document, slides, or spreadsheet.');
        }

        $template = strtolower(trim((string) ($input['template'] ?? '')));
        $template = $template === '' ? self::DEFAULT_TEMPLATES[$kind] : $template;

        if (! isset(self::TEMPLATES[$template])) {
            throw new InvalidArgumentException('template must be one of: '.implode(', ', array_keys(self::TEMPLATES)).'.');
        }

        if (! in_array($kind, self::TEMPLATES[$template]['kinds'], true)) {
            throw new InvalidArgumentException("template {$template} cannot be used for {$kind} content.");
        }

        $nativeFormat = self::NATIVE_FORMATS[$kind];
        $format = strtolower(trim((string) ($input['format'] ?? '')));
        $format = $format === '' ? $nativeFormat : $format;

        if ($format !== $nativeFormat && $format !== self::FORMAT_PDF) {
            throw new InvalidArgumentException("format must be {$nativeFormat} or pdf for {$kind} content.");
        }

        $title = $this->text($input['title'] ?? null, 'title', 160, true);
        $subtitle = $this->text($input['subtitle'] ?? null, 'subtitle', 160);

        $content = $input['content'] ?? null;
        if (! is_array($content) || $content === []) {
            throw new InvalidArgumentException('content must be a non-empty list of '.$this->contentNoun($kind).'.');
        }

        $normalised = match ($kind) {
            self::KIND_DOCUMENT => $this->blocks($content),
            self::KIND_SLIDES => $this->slides($content, $title, $subtitle),
            self::KIND_SPREADSHEET => $this->sheets($content),
        };

        return [
            'kind' => $kind,
            'template' => $template,
            'template_label' => self::TEMPLATES[$template]['label'],
            'format' => $format,
            'render_format' => $nativeFormat,
            'title' => $title,
            'subtitle' => $subtitle,
            'content' => $normalised,
        ];
    }

    /**
     * Human-readable size of a normalised document, used in the approval card.
     *
     * @param  array<string, mixed>  $document
     */
    public function describe(array $document): string
    {
        $content = is_array($document['content'] ?? null) ? $document['content'] : [];

        return match ($document['kind'] ?? '') {
            self::KIND_SLIDES => count($content).' slide'.(count($content) === 1 ? '' : 's').' · 16:9 widescreen',
            self::KIND_SPREADSHEET => $this->describeSheets($content),
            default => $this->describeDocument($content),
        };
    }

    /**
     * @param  array<mixed>  $content
     * @return list<array<string, mixed>>
     */
    private function blocks(array $content): array
    {
        if (count($content) > self::MAX_BLOCKS) {
            throw new InvalidArgumentException('A document is limited to '.self::MAX_BLOCKS.' content blocks.');
        }

        $blocks = [];

        foreach (array_values($content) as $index => $block) {
            $position = $index + 1;

            if (! is_array($block)) {
                throw new InvalidArgumentException("Block {$position} must be an object with a type.");
            }

            $type = strtolower(trim((string) ($block['type'] ?? '')));

            $blocks[] = match ($type) {
                'heading' => [
                    'type' => 'heading',
                    'level' => max(1, min(2, (int) ($block['level'] ?? 1))),
                    'text' => $this->text($block['text'] ?? null, "block {$position} text", 160, true),
                ],
                'paragraph' => [
                    'type' => 'paragraph',
                    'text' => $this->text($block['text'] ?? null, "block {$position} text", 4000, true),
                ],
                'bullets' => [
                    'type' => 'bullets',
                    'items' => $this->strings($block['items'] ?? null, "block {$position} items", 12, 400),
                ],
                'table' => $this->table($block, $position),
                'callout' => [
                    'type' => 'callout',
                    'text' => $this->text($block['text'] ?? null, "block {$position} text", 800, true),
                ],
                default => throw new InvalidArgumentException(
                    "Block {$position} type must be heading, paragraph, bullets, table, or callout."
                ),
            };
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function table(array $block, int $position): array
    {
        $headers = $this->strings($block['headers'] ?? null, "block {$position} table headers", 6, 120);

        if (count($headers) < 2) {
            throw new InvalidArgumentException("Block {$position} table needs at least 2 columns.");
        }

        $rows = $block['rows'] ?? null;

        if (! is_array($rows) || $rows === []) {
            throw new InvalidArgumentException("Block {$position} table rows must be a non-empty list.");
        }

        if (count($rows) > 40) {
            throw new InvalidArgumentException("Block {$position} table is limited to 40 rows.");
        }

        $width = count($headers);
        $cells = [];

        foreach (array_values($rows) as $rowIndex => $row) {
            if (! is_array($row)) {
                throw new InvalidArgumentException("Block {$position} table row ".($rowIndex + 1).' must be a list of cells.');
            }

            if (count($row) !== $width) {
                throw new InvalidArgumentException(
                    "Block {$position} table row ".($rowIndex + 1)." must have {$width} cells."
                );
            }

            $cells[] = array_map(
                fn (mixed $cell): string => $this->text($cell, "block {$position} cell", 300),
                array_values($row),
            );
        }

        return ['type' => 'table', 'headers' => $headers, 'rows' => $cells];
    }

    /**
     * @param  array<mixed>  $content
     * @return list<array<string, mixed>>
     */
    private function slides(array $content, string $title, string $subtitle): array
    {
        if (count($content) > self::MAX_SLIDES) {
            throw new InvalidArgumentException('A deck is limited to '.self::MAX_SLIDES.' slides.');
        }

        $slides = [];

        foreach (array_values($content) as $index => $slide) {
            $position = $index + 1;

            if (! is_array($slide)) {
                throw new InvalidArgumentException("Slide {$position} must be an object.");
            }

            $layout = strtolower(trim((string) ($slide['layout'] ?? 'content')));

            if (! in_array($layout, ['title', 'section', 'content', 'quote'], true)) {
                throw new InvalidArgumentException("Slide {$position} layout must be title, section, content, or quote.");
            }

            $bullets = [];

            if (in_array($layout, ['content', 'section'], true) && ! empty($slide['bullets'])) {
                $bullets = $this->strings($slide['bullets'], "slide {$position} bullets", 6, 240);
            }

            $slides[] = [
                'layout' => $layout,
                'title' => $this->text($slide['title'] ?? null, "slide {$position} title", 140, $layout !== 'quote'),
                'subtitle' => $this->text($slide['subtitle'] ?? null, "slide {$position} subtitle", 140),
                'text' => $this->text($slide['text'] ?? null, "slide {$position} text", 600),
                'bullets' => $bullets,
            ];
        }

        if (($slides[0]['layout'] ?? null) !== 'title') {
            array_unshift($slides, [
                'layout' => 'title',
                'title' => $title,
                'subtitle' => $subtitle !== '' ? $subtitle : ($slides[0]['title'] ?? ''),
                'text' => '',
                'bullets' => [],
            ]);
        }

        return $slides;
    }

    /**
     * @param  array<mixed>  $content
     * @return list<array<string, mixed>>
     */
    private function sheets(array $content): array
    {
        if (count($content) > self::MAX_SHEETS) {
            throw new InvalidArgumentException('A workbook is limited to '.self::MAX_SHEETS.' sheets.');
        }

        $sheets = [];
        $usedNames = [];

        foreach (array_values($content) as $index => $sheet) {
            $position = $index + 1;

            if (! is_array($sheet)) {
                throw new InvalidArgumentException("Sheet {$position} must be an object.");
            }

            $name = $this->sheetName($this->text($sheet['name'] ?? null, "sheet {$position} name", 31, true), $usedNames);
            $usedNames[] = $name;

            $columns = $this->columns($sheet['columns'] ?? null, $position);

            $rawRows = $sheet['rows'] ?? null;
            if (! is_array($rawRows)) {
                throw new InvalidArgumentException("Sheet {$position} rows must be a list.");
            }

            if (count($rawRows) > self::MAX_ROWS) {
                throw new InvalidArgumentException("Sheet {$position} is limited to ".self::MAX_ROWS.' rows.');
            }

            $rows = [];

            foreach (array_values($rawRows) as $rowIndex => $row) {
                if (! is_array($row)) {
                    throw new InvalidArgumentException("Sheet {$position} row ".($rowIndex + 1).' must be a list of cells.');
                }

                $cells = array_values($row);
                if (count($cells) > count($columns)) {
                    throw new InvalidArgumentException(
                        "Sheet {$position} row ".($rowIndex + 1).' has more cells than columns.'
                    );
                }

                $normalisedRow = [];

                foreach ($columns as $columnIndex => $column) {
                    $value = $cells[$columnIndex] ?? null;
                    $normalisedRow[] = $column['type'] === 'number'
                        ? $this->number($value)
                        : $this->text($value, "sheet {$position} cell", 300);
                }

                $rows[] = $normalisedRow;
            }

            $sheets[] = [
                'name' => $name,
                'columns' => $columns,
                'rows' => $rows,
                'totals' => $this->totals($sheet['totals'] ?? null, $columns, $position),
            ];
        }

        return $sheets;
    }

    /**
     * @return list<array{label: string, type: string, width: int}>
     */
    private function columns(mixed $columns, int $position): array
    {
        if (! is_array($columns) || $columns === []) {
            throw new InvalidArgumentException("Sheet {$position} columns must be a non-empty list.");
        }

        if (count($columns) > 12) {
            throw new InvalidArgumentException("Sheet {$position} is limited to 12 columns.");
        }

        $normalised = [];
        $labels = [];

        foreach (array_values($columns) as $columnIndex => $column) {
            if (! is_array($column)) {
                throw new InvalidArgumentException("Sheet {$position} column ".($columnIndex + 1).' must be an object.');
            }

            $label = $this->text($column['label'] ?? null, "sheet {$position} column label", 60, true);

            if (in_array(mb_strtolower($label), $labels, true)) {
                throw new InvalidArgumentException("Sheet {$position} column labels must be unique; \"{$label}\" repeats.");
            }
            $labels[] = mb_strtolower($label);

            $type = strtolower(trim((string) ($column['type'] ?? 'text')));
            if (! in_array($type, ['text', 'number'], true)) {
                throw new InvalidArgumentException("Sheet {$position} column type must be text or number.");
            }

            $width = (int) ($column['width'] ?? 0);

            $normalised[] = [
                'label' => $label,
                'type' => $type,
                'width' => $width >= 8 && $width <= 60 ? $width : 0,
            ];
        }

        return $normalised;
    }

    /**
     * @param  list<array{label: string, type: string, width: int}>  $columns
     * @return list<array{label: string, aggregate: string, indexes: list<int>}>
     */
    private function totals(mixed $totals, array $columns, int $position): array
    {
        if ($totals === null || $totals === []) {
            return [];
        }

        if (! is_array($totals)) {
            throw new InvalidArgumentException("Sheet {$position} totals must be a list.");
        }

        if (count($totals) > self::MAX_TOTAL_ROWS) {
            throw new InvalidArgumentException("Sheet {$position} is limited to ".self::MAX_TOTAL_ROWS.' total rows.');
        }

        $numeric = [];
        foreach ($columns as $index => $column) {
            if ($column['type'] === 'number') {
                $numeric[mb_strtolower($column['label'])] = $index;
            }
        }

        $normalised = [];

        foreach (array_values($totals) as $totalIndex => $total) {
            if (! is_array($total)) {
                throw new InvalidArgumentException("Sheet {$position} total ".($totalIndex + 1).' must be an object.');
            }

            $aggregate = strtolower(trim((string) ($total['aggregate'] ?? 'sum')));
            if (! in_array($aggregate, ['sum', 'average'], true)) {
                throw new InvalidArgumentException("Sheet {$position} total aggregate must be sum or average.");
            }

            $requested = $total['columns'] ?? null;
            if (! is_array($requested) || $requested === []) {
                throw new InvalidArgumentException("Sheet {$position} total ".($totalIndex + 1).' needs a list of columns.');
            }

            $indexes = [];

            foreach (array_values($requested) as $label) {
                $key = mb_strtolower(trim((string) $label));

                if (! isset($numeric[$key])) {
                    throw new InvalidArgumentException(
                        "Sheet {$position} total ".($totalIndex + 1)." can only total number columns; \"{$label}\" is not one."
                    );
                }

                if ($numeric[$key] === 0) {
                    throw new InvalidArgumentException(
                        "Sheet {$position} total ".($totalIndex + 1).' cannot total the first column; it holds the row labels.'
                    );
                }

                $indexes[] = $numeric[$key];
            }

            $normalised[] = [
                'label' => $this->text($total['label'] ?? null, "sheet {$position} total label", 60, true),
                'aggregate' => $aggregate,
                'indexes' => $indexes,
            ];
        }

        return $normalised;
    }

    /**
     * @param  list<string>  $used
     */
    private function sheetName(string $name, array $used): string
    {
        $clean = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $name));
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
        $clean = mb_substr($clean === '' ? 'Sheet' : $clean, 0, 31);

        $candidate = $clean;
        $suffix = 2;

        while (in_array(mb_strtolower($candidate), array_map('mb_strtolower', $used), true)) {
            $suffixText = ' ('.$suffix.')';
            $candidate = mb_substr($clean, 0, 31 - mb_strlen($suffixText)).$suffixText;
            $suffix++;
        }

        return $candidate;
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value, string $field, int $maxItems, int $maxLength): array
    {
        if (! is_array($value) || $value === []) {
            throw new InvalidArgumentException("{$field} must be a non-empty list.");
        }

        if (count($value) > $maxItems) {
            throw new InvalidArgumentException("{$field} is limited to {$maxItems} items.");
        }

        $items = [];

        foreach (array_values($value) as $item) {
            $text = $this->text($item, $field, $maxLength);

            if ($text !== '') {
                $items[] = $text;
            }
        }

        if ($items === []) {
            throw new InvalidArgumentException("{$field} must contain at least one non-empty item.");
        }

        return $items;
    }

    private function text(mixed $value, string $field, int $max, bool $required = false): string
    {
        if (is_array($value) || is_object($value)) {
            throw new InvalidArgumentException("{$field} must be text.");
        }

        $text = trim((string) $value);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
        $text = trim($text);

        if ($required && $text === '') {
            throw new InvalidArgumentException("{$field} is required.");
        }

        if ($max > 0 && mb_strlen($text) > $max) {
            $text = mb_substr($text, 0, $max - 1).'…';
        }

        return $text;
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_bool($value)) {
            return $value ? 1.0 : 0.0;
        }

        $clean = preg_replace('/[^0-9.\-]/', '', (string) $value) ?? '';

        return is_numeric($clean) ? (float) $clean : null;
    }

    private function contentNoun(string $kind): string
    {
        return match ($kind) {
            self::KIND_SLIDES => 'slides',
            self::KIND_SPREADSHEET => 'sheets',
            default => 'content blocks',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $content
     */
    private function describeDocument(array $content): string
    {
        $headings = 0;
        $words = 0;

        foreach ($content as $block) {
            if (($block['type'] ?? '') === 'heading') {
                $headings++;
            }

            $words += str_word_count((string) ($block['text'] ?? ''));

            foreach ((array) ($block['items'] ?? []) as $item) {
                $words += str_word_count((string) $item);
            }

            foreach ((array) ($block['rows'] ?? []) as $row) {
                foreach ((array) $row as $cell) {
                    $words += str_word_count((string) $cell);
                }
            }
        }

        $parts = [count($content).' block'.(count($content) === 1 ? '' : 's')];

        if ($headings > 0) {
            $parts[] = $headings.' section'.($headings === 1 ? '' : 's');
        }

        $parts[] = number_format($words).' words';

        return implode(' · ', $parts);
    }

    /**
     * @param  list<array<string, mixed>>  $sheets
     */
    private function describeSheets(array $sheets): string
    {
        $rows = 0;
        $columns = 0;

        foreach ($sheets as $sheet) {
            $rows += count((array) ($sheet['rows'] ?? []));
            $columns += count((array) ($sheet['columns'] ?? []));
        }

        return count($sheets).' sheet'.(count($sheets) === 1 ? '' : 's')
            .' · '.number_format($rows).' rows'
            .' · '.$columns.' columns';
    }
}
