<?php

use App\Services\LessonContentFormatter;

test('converts markdown into canonical lesson html', function () {
    $html = (new LessonContentFormatter)->fromMarkdown(<<<'MD'
    # Bits and binary

    A bit is **either 0 or 1**. Eight bits make a `byte`. See the [docs](https://example.com).

    - First point
    - Second point

    | Binary | Value |
    | --- | --- |
    | 1010 | 10 |

    ```text
    1011
    + 0110
    ```
    MD);

    expect($html)
        ->toContain('<h2 id="bits-and-binary">Bits and binary</h2>')
        ->toContain('<strong>either 0 or 1</strong>')
        ->toContain('<code>byte</code>')
        ->toContain('<ul><li>First point</li><li>Second point</li></ul>')
        ->toContain('<div class="table-wrap"><table>')
        ->toContain('<th>Binary</th>')
        ->toContain('<td>1010</td>')
        ->toContain('<pre data-lang="text"><code>1011')
        ->toContain('<a href="https://example.com" target="_blank" rel="noopener noreferrer">docs</a>');
});

test('maps markdown heading levels onto the lesson outline', function () {
    $html = (new LessonContentFormatter)->fromMarkdown("# Section\n\n## Also a section\n\n### Subsection\n\n#### Deeper");

    expect($html)
        ->toContain('<h2 id="section">Section</h2>')
        ->toContain('<h2 id="also-a-section">Also a section</h2>')
        ->toContain('<h3 id="subsection">Subsection</h3>')
        ->toContain('<h4 id="deeper">Deeper</h4>');
});

test('deduplicates heading anchor ids', function () {
    $html = (new LessonContentFormatter)->fromMarkdown("# Recap\n\nSome body.\n\n# Recap");

    expect($html)
        ->toContain('<h2 id="recap">Recap</h2>')
        ->toContain('<h2 id="recap-2">Recap</h2>');
});

test('converts labeled quotes and ::: fences into callouts', function () {
    $html = (new LessonContentFormatter)->fromMarkdown(<<<'MD'
    > **Tip:** Count from the right.

    :::warning
    Watch for overflow.
    :::
    MD);

    expect($html)
        ->toContain('<aside class="callout callout--tip" data-label="Tip">')
        ->toContain('Count from the right.')
        ->toContain('<aside class="callout callout--warning" data-label="Watch out">')
        ->toContain('Watch for overflow.')
        ->not->toContain('<blockquote>');
});

test('maps think and estimate quotes onto the lesson blocks', function () {
    $html = (new LessonContentFormatter)->fromMarkdown(<<<'MD'
    > **Think:** Decide first, then pick a model.

    > **Estimate:** 1,000 rows and 12 features.
    MD);

    expect($html)
        ->toContain('<aside class="callout callout--think" data-label="Think it through">')
        ->toContain('Decide first, then pick a model.')
        ->toContain('<aside class="callout callout--estimate" data-label="Estimate">')
        ->toContain('1,000 rows and 12 features.');
});

test('upscales legacy pasted text into structured lesson html', function () {
    $html = (new LessonContentFormatter)->upscale(<<<'TXT'
    Bits and binary place value
    A bit is the smallest unit of digital information: it is either 0 or 1. Eight bits make a byte.
    Binary:  1  1  0  1  0
    Place value:  16  8  4  2  1
    Calculation:  16 + 8 + 0 + 2 + 0 = 26
    Convert decimal to binary
    Find the largest power of two that fits, subtract it, and repeat with smaller powers. For 45 the selected values are 32, 8, 4 and 1:
    45 = 32 + 8 + 4 + 1
    Note: keep a 0 in every skipped place.
    TXT);

    expect($html)
        ->toContain('<h2 id="bits-and-binary-place-value">Bits and binary place value</h2>')
        ->toContain('<h2 id="convert-decimal-to-binary">Convert decimal to binary</h2>')
        ->toContain('<p>A bit is the smallest unit of digital information: it is either 0 or 1. Eight bits make a byte.</p>')
        ->toContain('<div class="table-wrap"><table>')
        ->toContain('<td>Binary</td>')
        ->toContain('<td><code>1  1  0  1  0</code></td>')
        ->toContain('<pre><code>45 = 32 + 8 + 4 + 1</code></pre>')
        ->toContain('<aside class="callout callout--note" data-label="Note">')
        ->toContain('keep a 0 in every skipped place.');
});

test('upscales flat html paragraph soup', function () {
    $html = (new LessonContentFormatter)->upscale(
        '<p>Bits and binary place value</p>'
            .'<p>A bit is the smallest unit of digital information: it is either 0 or 1. Eight bits make a byte and more.</p>'
            .'<p>Binary:  1  1  0</p>'
            .'<p>Place value:  4  2  1</p>',
    );

    expect($html)
        ->toContain('<h2 id="bits-and-binary-place-value">Bits and binary place value</h2>')
        ->toContain('<div class="table-wrap"><table>')
        ->toContain('<td>Place value</td>')
        ->not->toContain('<p>Bits and binary place value</p>');
});

test('normalizes structured html with anchor ids and callouts', function () {
    $html = (new LessonContentFormatter)->normalizeHtml(
        '<h2>First</h2><p>Body</p><h2>First</h2><blockquote><p><strong>Tip:</strong> Hi.</p></blockquote>',
    );

    expect($html)
        ->toContain('<h2 id="first">First</h2>')
        ->toContain('<h2 id="first-2">First</h2>')
        ->toContain('<aside class="callout callout--tip" data-label="Tip">')
        ->toContain('Hi.')
        ->not->toContain('<blockquote>');
});

test('leaves already canonical html untouched', function () {
    $canonical = (new LessonContentFormatter)->fromMarkdown("# Title\n\nBody.");

    expect((new LessonContentFormatter)->toHtml($canonical))->toBe($canonical);
});

test('promotes subsections when a lesson has a single top-level section', function () {
    $html = (new LessonContentFormatter)->toHtml(<<<'MD'
    # Why sorting matters

    Sorting makes the next step faster.

    ### Start with search

    Binary search needs order.

    ### Keep it stable

    Equal records keep their order.
    MD);

    expect($html)
        ->toContain('<h2 id="why-sorting-matters">Why sorting matters</h2>')
        ->toContain('<h2 id="start-with-search">Start with search</h2>')
        ->toContain('<h2 id="keep-it-stable">Keep it stable</h2>')
        ->not->toContain('<h3');
});

test('promotes subsections in already-structured html with one section', function () {
    $html = (new LessonContentFormatter)->toHtml(
        '<h2>Sorting</h2><p>Intro.</p><h3>Search</h3><p>Binary search.</p><h3>Stability</h3><p>Ties keep order.</p>',
    );

    expect($html)
        ->toContain('<h2 id="sorting">Sorting</h2>')
        ->toContain('<h2 id="search">Search</h2>')
        ->toContain('<h2 id="stability">Stability</h2>')
        ->not->toContain('<h3');
});

test('keeps subsections when a lesson already has multiple top-level sections', function () {
    $html = (new LessonContentFormatter)->toHtml(<<<'MD'
    # First topic

    ### A subsection

    Body.

    # Second topic

    More body.
    MD);

    expect($html)
        ->toContain('<h2 id="first-topic">First topic</h2>')
        ->toContain('<h3 id="a-subsection">A subsection</h3>')
        ->toContain('<h2 id="second-topic">Second topic</h2>');
});

test('converts label-grid code blocks in structured html into tables', function () {
    $html = (new LessonContentFormatter)->normalizeHtml(
        '<h2>Bits</h2>'
            .'<pre><code>Binary:  1  1  0'."\n".'Place value:  4  2  1</code></pre>'
            .'<pre><code>45 = 32 + 8 + 4 + 1'."\n".'Place: 32  16  8</code></pre>',
    );

    expect($html)
        ->toContain('<div class="table-wrap"><table>')
        ->toContain('<td>Binary</td>')
        ->toContain('<pre><code>45 = 32 + 8 + 4 + 1');
});

test('extracts the lesson outline from canonical html', function () {
    $outline = (new LessonContentFormatter)->headings('<h2 id="a">Alpha</h2><h3 id="b">Beta</h3>');

    expect($outline)->toBe([
        ['level' => 2, 'id' => 'a', 'text' => 'Alpha'],
        ['level' => 3, 'id' => 'b', 'text' => 'Beta'],
    ]);
});

test('turns legacy multi-line code grids into tables, keeping real examples fenced', function () {
    $table = (new LessonContentFormatter)->upscale(
        '<p>Binary grids follow.</p><code>Binary:  1  1  0'."\n".'Place value:  4  2  1</code>',
    );

    expect($table)
        ->toContain('<div class="table-wrap"><table>')
        ->toContain('<td>Binary</td>')
        ->toContain('<td><code>1  1  0</code></td>')
        ->not->toContain('`');

    $calc = (new LessonContentFormatter)->upscale(
        '<p>Worked example:</p><code>45 = 32 + 8 + 4 + 1'."\n".'Place: 32  16   8   4   2   1'."\n".'Bit:    1   0   1   1   0   1</code>',
    );

    expect($calc)
        ->toContain('<pre><code>45 = 32 + 8 + 4 + 1')
        ->toContain('Bit:    1   0   1   1   0   1')
        ->not->toContain('<table');
});

test('escapes raw html and neutralizes dangerous links', function () {
    $html = (new LessonContentFormatter)->fromMarkdown(
        'Hello <script>alert(1)</script> and [click](javascript:alert(1)) and [docs](https://example.com).',
    );

    expect($html)
        ->toContain('&lt;script&gt;')
        ->not->toContain('<script>')
        ->not->toContain('href="javascript')
        ->toContain('click')
        ->toContain('<a href="https://example.com" target="_blank" rel="noopener noreferrer">docs</a>');
});
