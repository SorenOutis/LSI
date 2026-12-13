<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Converts lesson body sources into the canonical lesson HTML contract that
 * the student-facing lesson renderer (`LessonProse.vue`) styles and enhances.
 *
 * Accepted sources:
 *  - Markdown (preferred for AI/admin authoring): `#`/`##` sections, `###`
 *    subsections, lists, GFM tables, fenced code, `> **Tip:**` blockquotes and
 *    `:::tip ... :::` callouts.
 *  - Legacy pasted text or flat HTML (`<p>` soup) — upscaled with heuristics
 *    that detect section titles, label/value grids, calculation lines and
 *    Note/Tip/Warning lines.
 *
 * Canonical output:
 *  - `<h2 id="...">` / `<h3 id="...">` / `<h4 id="...">` with stable anchor ids
 *  - `<p>`, `<ul>`/`<ol>`, `<pre data-lang="...">`, `<blockquote>`, `<hr>`
 *  - `<div class="table-wrap"><table>…</table></div>` for data tables
 *  - `<aside class="callout callout--tip|note|warning|example" data-label="…">`
 *  - `<figure><img>…<figcaption>` for images with captions
 *
 * @phpstan-type Heading array{id: string, text: string, level: int}
 */
class LessonContentFormatter
{
    /**
     * Map of callout keywords to canonical variants and their display labels.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const CALLOUTS = [
        'tip' => ['tip', 'Tip'],
        'note' => ['note', 'Note'],
        'reminder' => ['note', 'Note'],
        'remember' => ['note', 'Note'],
        'important' => ['note', 'Important'],
        'warning' => ['warning', 'Watch out'],
        'caution' => ['warning', 'Watch out'],
        'example' => ['example', 'Worked example'],
        'think' => ['think', 'Think it through'],
        'estimate' => ['estimate', 'Estimate'],
    ];

    /**
     * Convert any accepted source (Markdown, flat HTML or legacy text) into
     * canonical lesson HTML.
     */
    public function toHtml(string $source): string
    {
        $source = trim($source);

        if ($source === '') {
            return '';
        }

        $html = $this->looksStructured($source)
            ? $this->normalizeHtml($source)
            : $this->upscale($source);

        return $this->promoteLoneSubsections($html);
    }

    /**
     * Convert Markdown into canonical lesson HTML.
     */
    public function fromMarkdown(string $markdown): string
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);

        $lines = explode("\n", $markdown);

        return trim(implode("\n", $this->parseBlocks($lines)));
    }

    /**
     * Upscale legacy pasted text or flat HTML into canonical lesson HTML.
     */
    public function upscale(string $legacy): string
    {
        $source = $this->looksLikeHtml($legacy) ? $this->htmlToSource($legacy) : $legacy;

        return $this->fromMarkdown($this->legacyToMarkdown($source));
    }

    /**
     * A lesson written as one broad section with several h3 subsections cannot
     * drive the student topic stepper. Promote those subsections to topics so
     * legacy and AI-created lessons still read as a sequence of sections.
     */
    private function promoteLoneSubsections(string $html): string
    {
        if (preg_match_all('/<h2[\s>]/i', $html) !== 1 || preg_match_all('/<h3[\s>]/i', $html) < 2) {
            return $html;
        }

        return preg_replace_callback(
            '/<(\/?)h3(\s[^>]*)?>/i',
            static fn (array $match): string => '<'.$match[1].'h2'.($match[2] ?? '').'>',
            $html,
        ) ?? $html;
    }

    /**
     * Normalize already-structured HTML: give headings stable anchor ids,
     * promote label-prefixed blockquotes to callouts and turn label/value
     * code grids into real tables. Everything else passes through untouched.
     */
    public function normalizeHtml(string $html): string
    {
        $used = [];

        foreach ($this->headings($html) as $heading) {
            $used[$heading['id']] = true;
        }

        $html = preg_replace_callback(
            '/<h([2-4])([^>]*)>(.*?)<\/h\1>/is',
            function (array $match) use (&$used): string {
                if (preg_match('/\bid\s*=/i', $match[2])) {
                    return $match[0];
                }

                $id = $this->slug(html_entity_decode(strip_tags($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $used);

                return "<h{$match[1]}{$match[2]} id=\"{$id}\">{$match[3]}</h{$match[1]}>";
            },
            $html,
        ) ?? $html;

        $html = preg_replace_callback(
            '/<blockquote[^>]*>(.*?)<\/blockquote>/is',
            fn (array $match): string => $this->blockquoteToCallout($match[1]),
            $html,
        ) ?? $html;

        // Label/value code grids (legacy mono tables) become real tables.
        $html = preg_replace_callback(
            '/<pre[^>]*>(.*?)<\/pre>/is',
            function (array $match): string {
                $inner = html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $rows = array_values(array_filter(array_map('trim', explode("\n", $inner)), fn (string $line): bool => $line !== ''));
                $allLabels = count($rows) >= 2
                    && ! in_array(false, array_map(fn (string $line): bool => $this->isLabelLine($line), $rows), true);

                return $allLabels
                    ? $this->table(array_map(fn (string $row): string => $this->labelRow($row), $rows))
                    : $match[0];
            },
            $html,
        ) ?? $html;

        return trim($html);
    }

    /**
     * Extract the lesson outline (headings with anchor ids) from canonical HTML.
     *
     * @return list<Heading>
     */
    public function headings(string $html): array
    {
        preg_match_all(
            '/<h([2-4])[^>]*\bid="([^"]+)"[^>]*>(.*?)<\/h\1>/is',
            $html,
            $matches,
            PREG_SET_ORDER,
        );

        return array_map(
            fn (array $match): array => [
                'level' => (int) $match[1],
                'id' => $match[2],
                'text' => trim(html_entity_decode(strip_tags($match[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            ],
            $matches,
        );
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function parseBlocks(array $lines): array
    {
        $html = [];
        $used = [];
        $count = count($lines);
        $i = 0;

        while ($i < $count) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;

                continue;
            }

            // Fenced code block
            if (preg_match('/^```(\S*)\s*$/', $line, $match)) {
                $lang = $match[1];
                $code = [];
                $i++;

                while ($i < $count && ! preg_match('/^```\s*$/', $lines[$i])) {
                    $code[] = $lines[$i];
                    $i++;
                }

                $i++;
                $html[] = $this->codeBlock(implode("\n", $code), $lang);

                continue;
            }

            // :::variant … ::: callout
            if (preg_match('/^:::(\w+)(?:\s+(.*))?$/', trim($line), $match)) {
                $body = [];
                $i++;

                while ($i < $count && trim($lines[$i]) !== ':::') {
                    $body[] = $lines[$i];
                    $i++;
                }

                $i++;
                $html[] = $this->callout(strtolower($match[1]), trim($match[2] ?? ''), implode("\n", $body));

                continue;
            }

            // Heading
            if (preg_match('/^(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $match)) {
                $level = strlen($match[1]) >= 3 ? min(strlen($match[1]), 4) : 2;
                $text = trim($match[2]);
                $id = $this->slug(
                    html_entity_decode(strip_tags($this->inline($text)), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    $used,
                );

                $html[] = "<h{$level} id=\"{$id}\">{$this->inline($text)}</h{$level}>";
                $i++;

                continue;
            }

            // Table
            if (str_starts_with(ltrim($line), '|')) {
                $rows = [];

                while ($i < $count && str_starts_with(ltrim($lines[$i]), '|')) {
                    $rows[] = $lines[$i];
                    $i++;
                }

                $html[] = $this->table($rows);

                continue;
            }

            // Blockquote (promoted to a callout when it carries a label)
            if (preg_match('/^\s*>\s?(.*)$/', $line)) {
                $inner = [];

                while ($i < $count && preg_match('/^\s*>\s?(.*)$/', $lines[$i], $match)) {
                    $inner[] = $match[1];
                    $i++;
                }

                $innerHtml = implode("\n", $this->parseBlocks($inner));
                $html[] = $this->blockquoteToCallout($innerHtml);

                continue;
            }

            // Horizontal rule
            if (preg_match('/^(-{3,}|\*{3,}|_{3,})\s*$/', $line)) {
                $html[] = '<hr>';
                $i++;

                continue;
            }

            // List
            if (preg_match('/^(\s*)([-*+]|\d+[.)])\s+\S/', $line)) {
                $items = [];

                while ($i < $count && preg_match('/^(\s*)([-*+]|\d+[.)])\s+(.*)$/', $lines[$i], $match)) {
                    $items[] = [
                        'level' => min(intdiv(strlen(str_replace("\t", '  ', $match[1])), 2) + 1, 3),
                        'ordered' => (bool) preg_match('/^\d/', $match[2]),
                        'text' => trim($match[3]),
                    ];
                    $i++;
                }

                $html[] = $this->renderList($items, $items[0]['ordered'] ? 'ol' : 'ul');

                continue;
            }

            // Paragraph: join soft-wrapped lines
            $paragraph = [];

            while ($i < $count && trim($lines[$i]) !== '' && ! $this->startsBlock($lines[$i])) {
                $paragraph[] = trim($lines[$i]);
                $i++;
            }

            if ($paragraph !== []) {
                $html[] = '<p>'.$this->inline(implode(' ', $paragraph)).'</p>';
            }
        }

        return $html;
    }

    private function startsBlock(string $line): bool
    {
        return (bool) preg_match('/^(#{1,6}\s|```|:::|\s*>|[-*+]\s|\d+[.)]\s|\s*[-*+]\s|\s*\d+[.)]\s|\|)/', $line)
            || preg_match('/^(-{3,}|\*{3,}|_{3,})\s*$/', $line);
    }

    /**
     * @param  list<string>  $items
     */
    private function renderList(array $items, string $tag): string
    {
        $html = "<{$tag}>";
        $count = count($items);
        $i = 0;

        while ($i < $count) {
            $item = $items[$i];
            $nested = [];
            $j = $i + 1;

            while ($j < $count && $items[$j]['level'] > $item['level']) {
                $nested[] = $items[$j];
                $j++;
            }

            $html .= '<li>'.$this->inline($item['text']);

            if ($nested !== []) {
                $html .= $this->renderList($nested, $nested[0]['ordered'] ? 'ol' : 'ul');
            }

            $html .= '</li>';
            $i = $j;
        }

        return $html."</{$tag}>";
    }

    /**
     * @param  list<string>  $rows
     */
    private function table(array $rows): string
    {
        $cells = [];

        foreach ($rows as $row) {
            $trimmed = trim($row);

            if (preg_match('/^\|?[\s|:-]+\|?$/', $trimmed) && str_contains($trimmed, '-')) {
                continue;
            }

            $parts = explode('|', $trimmed);
            array_shift($parts);

            if (str_ends_with($trimmed, '|')) {
                array_pop($parts);
            }

            $cells[] = array_map(fn (string $cell): string => trim($cell), $parts);
        }

        if ($cells === []) {
            return '';
        }

        $hasHeader = count($cells) > 1
            && count(array_filter($rows, fn (string $row): bool => (bool) preg_match('/^\|?[\s|:-]+\|?$/', trim($row)) && str_contains($row, '-'))) > 0;

        $html = '<div class="table-wrap"><table>';

        if ($hasHeader) {
            $header = array_shift($cells);
            $html .= '<thead><tr>';

            foreach ($header as $cell) {
                $html .= '<th>'.$this->inline($cell).'</th>';
            }

            $html .= '</tr></thead>';
        }

        $html .= '<tbody>';

        foreach ($cells as $row) {
            $html .= '<tr>';

            foreach ($row as $cell) {
                $html .= '<td>'.$this->inline($cell).'</td>';
            }

            $html .= '</tr>';
        }

        return $html.'</tbody></table></div>';
    }

    private function codeBlock(string $code, string $lang): string
    {
        $attr = $lang !== '' ? ' data-lang="'.e($lang).'"' : '';

        return "<pre{$attr}><code>".e($code).'</code></pre>';
    }

    private function callout(string $variant, string $title, string $body): string
    {
        [$canonical, $label] = self::CALLOUTS[$variant] ?? self::CALLOUTS['note'];
        $label = $title !== '' ? $title : $label;
        $inner = implode("\n", $this->parseBlocks(explode("\n", $body)));

        return '<aside class="callout callout--'.$canonical.'" data-label="'.e($label).'">'.$inner.'</aside>';
    }

    private function blockquoteToCallout(string $innerHtml): string
    {
        $labelMatch = preg_match(
            '/^\s*<p[^>]*>\s*(?:<strong>)?\s*('.implode('|', array_keys(self::CALLOUTS)).')\s*:?\s*(?:<\/strong>)?\s*/i',
            $innerHtml,
            $match,
        );

        if (! $labelMatch) {
            return '<blockquote>'.$innerHtml.'</blockquote>';
        }

        $variant = strtolower($match[1]);
        [$canonical, $label] = self::CALLOUTS[$variant];
        $inner = substr($innerHtml, strlen($match[0]));

        return '<aside class="callout callout--'.$canonical.'" data-label="'.e($label).'">'.$inner.'</aside>';
    }

    /**
     * Inline Markdown: escape HTML, then code spans, images, links, bold,
     * italic and strikethrough.
     */
    private function inline(string $text): string
    {
        $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // Code spans first so their content is never re-markuped.
        $codeSpans = [];
        $text = preg_replace_callback(
            '/`([^`\n]+)`/',
            function (array $match) use (&$codeSpans): string {
                $codeSpans[] = $match[1];
                $key = "\x00".(count($codeSpans) - 1)."\x00";

                return $key;
            },
            $text,
        ) ?? $text;

        $text = preg_replace(
            '/!\[([^\]]*)\]\(([^)\s]+)\)/',
            '<img src="$2" alt="$1">',
            $text,
        ) ?? $text;

        $text = preg_replace_callback(
            '/\[([^\]]+)\]\(([^)\s]+)\)/',
            function (array $match): string {
                $url = $match[2];

                if (preg_match('/^\s*(javascript|data|vbscript):/i', html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
                    return $match[1];
                }

                $external = (bool) preg_match('/^https?:\/\//i', $url);
                $attrs = $external ? ' target="_blank" rel="noopener noreferrer"' : '';

                return "<a href=\"{$url}\"{$attrs}>{$match[1]}</a>";
            },
            $text,
        ) ?? $text;

        $text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<![\w*])\*([^*\n]+)\*(?![\w*])/', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/(?<![\w_])_([^_\n]+)_(?![\w_])/', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/~~(.+?)~~/s', '<del>$1</del>', $text) ?? $text;

        foreach ($codeSpans as $index => $code) {
            $text = str_replace("\x00{$index}\x00", '<code>'.$code.'</code>', $text);
        }

        return $text;
    }

    /**
     * Detect sources that already carry meaningful structure (headings,
     * tables, code, callouts …). Those only need normalization.
     */
    private function looksStructured(string $source): bool
    {
        return (bool) preg_match('/<(h[1-6]|table|pre|aside|blockquote|figure|ul|ol)[\s>]/i', $source)
            && (bool) preg_match('/<(h[2-6]|table|pre|aside|blockquote|figure)[\s>]/i', $source);
    }

    private function looksLikeHtml(string $source): bool
    {
        return (bool) preg_match('/<(p|br|div|span|strong|em|b|i|code|ul|ol|li|h[1-6]|table)[\s\/>]/i', $source);
    }

    /**
     * Flatten legacy HTML to a line source, preserving inline emphasis as
     * Markdown so it survives the upscale.
     */
    private function htmlToSource(string $html): string
    {
        $html = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $html) ?? $html;
        $html = preg_replace('#<\s*(strong|b)\s*>(.*?)</\s*\1\s*>#is', '**$2**', $html) ?? $html;
        $html = preg_replace('#<\s*(em|i)\s*>(.*?)</\s*\1\s*>#is', '*$2*', $html) ?? $html;
        $html = preg_replace_callback(
            '#<\s*code[^>]*>(.*?)</\s*code\s*>#is',
            function (array $match): string {
                $inner = html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return str_contains($inner, "\n") ? "\n```\n{$inner}\n```\n" : "`{$inner}`";
            },
            $html,
        ) ?? $html;
        $html = preg_replace('#<\s*li[^>]*>#i', "\n- ", $html) ?? $html;
        $html = preg_replace('#</\s*(p|div|tr|h[1-6]|li|blockquote|table)\s*>#i', "\n", $html) ?? $html;
        $html = strip_tags($html);

        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Turn legacy line soup into Markdown: section-title lines become
     * headings, label/value grids become tables, calculation lines become
     * code blocks and Note/Tip/Warning lines become callouts. Markdown
     * constructs already present pass through untouched.
     */
    private function legacyToMarkdown(string $source): string
    {
        $source = str_replace(["\r\n", "\r"], "\n", $source);
        $source = str_replace("\t", '  ', $source);

        $lines = explode("\n", $source);
        $count = count($lines);
        $out = [];
        $i = 0;

        $flushParagraph = function (array &$paragraph) use (&$out): void {
            if ($paragraph !== []) {
                $out[] = implode(' ', $paragraph);
                $out[] = '';
                $paragraph = [];
            }
        };

        $paragraph = [];

        while ($i < $count) {
            $line = $lines[$i];
            $trimmed = trim($line);

            $next = null;

            for ($j = $i + 1; $j < $count; $j++) {
                if (trim($lines[$j]) !== '') {
                    $next = trim($lines[$j]);

                    break;
                }
            }

            if ($trimmed === '') {
                $flushParagraph($paragraph);
                $i++;

                continue;
            }

            // Keep fenced code and ::: callout bodies verbatim, unless the
            // fence is a label/value grid (legacy mono tables) — those become
            // real tables.
            if (preg_match('/^(```|:::)/', $trimmed)) {
                $flushParagraph($paragraph);
                $isFence = str_starts_with($trimmed, '```');
                $closing = $isFence ? '/^```\s*$/' : '/^:::\s*$/';
                $body = [];
                $i++;

                while ($i < $count && ! preg_match($closing, trim($lines[$i]))) {
                    $body[] = $lines[$i];
                    $i++;
                }

                if ($i < $count) {
                    $i++;
                }

                $rows = array_values(array_filter(array_map('trim', $body), fn (string $line): bool => $line !== ''));
                $allLabels = count($rows) >= 2
                    && ! in_array(false, array_map(fn (string $line): bool => $this->isLabelLine($line), $rows), true);

                if ($isFence && $allLabels) {
                    $out[] = implode("\n", array_map(fn (string $row): string => $this->labelRow($row), $rows));
                } else {
                    $out[] = '```';
                    $out[] = implode("\n", $body);
                    $out[] = '```';
                }

                $out[] = '';

                continue;
            }

            // Pass other Markdown constructs through verbatim.
            if (preg_match('/^(#{1,6}\s|\s*>|\|)/', $trimmed)) {
                $flushParagraph($paragraph);
                $out[] = $line;
                $i++;

                continue;
            }

            if (preg_match('/^[-*+•]\s+/', $trimmed) || preg_match('/^\d+[.)]\s+/', $trimmed)) {
                $flushParagraph($paragraph);
                $out[] = preg_replace('/^•\s+/u', '- ', $trimmed) ?? $trimmed;
                $i++;

                continue;
            }

            // "Note:" / "Tip:" / "Warning:" line → callout block.
            if (preg_match('/^(Tip|Note|Reminder|Remember|Warning|Important|Example)\s*:\s*(.+)$/iu', $trimmed, $match)) {
                $flushParagraph($paragraph);
                $variant = strtolower($match[1]);
                $body = [trim($match[2])];
                $i++;

                while ($i < $count && trim($lines[$i]) !== '' && ! $this->startsBlock($lines[$i]) && ! $this->isLabelLine(trim($lines[$i])) && ! $this->isCalcLine(trim($lines[$i]))) {
                    $body[] = trim($lines[$i]);
                    $i++;
                }

                $out[] = ":::{$variant}";
                $out[] = implode(' ', $body);
                $out[] = ':::';
                $out[] = '';

                continue;
            }

            // Label/value grid → Markdown table rows.
            if ($this->isLabelLine($trimmed) && $next !== null && $this->isLabelLine($next)) {
                $flushParagraph($paragraph);
                $rows = [];

                while ($i < $count) {
                    while ($i < $count && trim($lines[$i]) === '') {
                        $i++;
                    }

                    if ($i >= $count || ! $this->isLabelLine(trim($lines[$i]))) {
                        break;
                    }

                    $rows[] = $this->labelRow(trim($lines[$i]));
                    $i++;
                }

                $out[] = implode("\n", $rows);
                $out[] = '';

                continue;
            }

            // Calculation run → fenced block.
            if ($this->isCalcLine($trimmed)) {
                $flushParagraph($paragraph);
                $calc = [];

                while ($i < $count) {
                    while ($i < $count && trim($lines[$i]) === '') {
                        $i++;
                    }

                    if ($i >= $count || ! $this->isCalcLine(trim($lines[$i]))) {
                        break;
                    }

                    $calc[] = trim($lines[$i]);
                    $i++;
                }

                $out[] = '```';
                $out[] = implode("\n", $calc);
                $out[] = '```';
                $out[] = '';

                continue;
            }

            // Section title line → heading.
            if ($this->isTitleLine($trimmed, $next)) {
                $flushParagraph($paragraph);
                $out[] = '# '.$trimmed;
                $out[] = '';
                $i++;

                continue;
            }

            // Plain line: join soft-wrapped lines, but treat a fresh line after
            // a terminal sentence as a new paragraph (legacy sources are often
            // written one sentence per line).
            if ($paragraph !== [] && preg_match('/[.!?;:]$/u', $paragraph[count($paragraph) - 1]) && preg_match('/^\p{Lu}/u', $trimmed)) {
                $flushParagraph($paragraph);
            }

            $paragraph[] = $trimmed;
            $i++;
        }

        $flushParagraph($paragraph);

        return implode("\n", $out);
    }

    private function isLabelLine(string $line): bool
    {
        return (bool) preg_match('/^[\p{L}][\p{L}\p{N} \'’()\/-]{0,30}:\s+\S/u', $line)
            && ! str_ends_with($line, '.');
    }

    /**
     * Render one label/value line as a two-column Markdown table row; purely
     * numeric grids render in mono so place values stay aligned.
     */
    private function labelRow(string $row): string
    {
        preg_match('/^([^:]{1,32}):\s+(.*)$/u', $row, $match);
        $label = trim($match[1]);
        $value = trim($match[2]);
        $valueCell = preg_match('/^[\d\s+\-*\/=^_().,]+$/u', $value) ? "`{$value}`" : $value;

        return "| {$label} | {$valueCell} |";
    }

    private function isCalcLine(string $line): bool
    {
        $line = trim($line);

        if ($line === '' || mb_strlen($line) > 80 || str_ends_with($line, '.')) {
            return false;
        }

        if (! preg_match('/^[\p{L}\p{N}\s+\-*\/=^_().,:]+$/u', $line) || ! preg_match('/\d/u', $line)) {
            return false;
        }

        return str_contains($line, '=')
            || str_contains($line, '+')
            || (bool) preg_match('/^[\d\s+\-*\/=^_().,]+$/u', $line);
    }

    private function isTitleLine(string $line, ?string $next): bool
    {
        $line = trim($line);

        if ($line === '' || mb_strlen($line) > 70 || mb_strlen($line) < 3) {
            return false;
        }

        if (preg_match('/[.!?:;,…"”\')\]]$/u', $line)) {
            return false;
        }

        if (! preg_match('/^\p{Lu}/u', $line) || ! preg_match('/^[\p{L}\p{N}\s\'’()\-&,\/]+$/u', $line)) {
            return false;
        }

        if ($this->isCalcLine($line) || $this->isLabelLine($line)) {
            return false;
        }

        // Must be followed by real body content, not end of document.
        if ($next === null || $next === '') {
            return false;
        }

        return mb_strlen($next) > 30
            || (bool) preg_match('/^[\d\s+\-*\/=^_().,]+$/', $next);
    }

    private function slug(string $text, array &$used): string
    {
        $slug = Str::slug($text);

        if ($slug === '') {
            $slug = 'section';
        }

        $candidate = $slug;
        $suffix = 2;

        while (isset($used[$candidate])) {
            $candidate = "{$slug}-{$suffix}";
            $suffix++;
        }

        $used[$candidate] = true;

        return $candidate;
    }
}
