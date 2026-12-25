<?php

namespace Database\Seeders\Curriculum;

use Database\Seeders\Curriculum\Enrichments\CoreEngineeringEnrichments;
use Database\Seeders\Curriculum\Enrichments\PlatformAndAiEnrichments;

/**
 * Provides topic-specific worked examples, troubleshooting tables, and
 * hands-on mini-labs so every catalog lesson reads like a rich, practical
 * course module rather than a short summary.
 */
final class CurriculumEnrichments
{
    /**
     * @return array{
     *     example_intro: string,
     *     example_code: string,
     *     example_walkthrough: string,
     *     pitfalls: list<array{0: string, 1: string, 2: string}>,
     *     lab: string,
     *     lab_verify: string,
     * }|null
     */
    public static function forTopic(string $slug): ?array
    {
        static $catalog = null;

        if ($catalog === null) {
            $catalog = array_merge(
                CoreEngineeringEnrichments::all(),
                PlatformAndAiEnrichments::all(),
            );
        }

        return $catalog[$slug] ?? null;
    }

    /**
     * Render the worked example, pitfalls table, and hands-on mini-lab HTML.
     *
     * @param  array{
     *     example_intro: string,
     *     example_code: string,
     *     example_walkthrough: string,
     *     pitfalls: list<array{0: string, 1: string, 2: string}>,
     *     lab: string,
     *     lab_verify: string,
     * }  $data
     */
    public static function renderHtml(array $data): string
    {
        $code = htmlspecialchars($data['example_code'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $rows = [];
        foreach ($data['pitfalls'] as [$symptom, $why, $fix]) {
            $rows[] = "        <tr>\n"
                .'            <td>'.htmlspecialchars($symptom, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</td>\n"
                .'            <td>'.htmlspecialchars($why, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</td>\n"
                .'            <td>'.htmlspecialchars($fix, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')."</td>\n"
                .'        </tr>';
        }
        $rowsHtml = implode("\n", $rows);

        $intro = htmlspecialchars($data['example_intro'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $walkthrough = htmlspecialchars($data['example_walkthrough'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lab = htmlspecialchars($data['lab'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $labVerify = htmlspecialchars($data['lab_verify'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return <<<HTML
<h2>Worked example</h2>
<p>{$intro}</p>
<pre><code>{$code}</code></pre>
<p>{$walkthrough}</p>

<h2>Common pitfalls and how to fix them</h2>
<table>
    <thead>
        <tr>
            <th>Mistake / Symptom</th>
            <th>Why it breaks</th>
            <th>Reliable fix</th>
        </tr>
    </thead>
    <tbody>
{$rowsHtml}
    </tbody>
</table>

<h2>Try it yourself</h2>
<p>{$lab}</p>
<aside class="callout callout--tip" data-label="Check your result">
    <p>{$labVerify}</p>
</aside>
HTML;
    }

    /**
     * Render interactive native `<details>` self-check cards from the topic's Q&A pairs.
     *
     * @param  list<array{0: string, 1: string}>  $basicPairs
     */
    public static function renderSelfChecks(array $basicPairs): string
    {
        if ($basicPairs === []) {
            return '';
        }

        $items = [];
        foreach ($basicPairs as [$question, $answer]) {
            $q = htmlspecialchars($question, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $a = htmlspecialchars($answer, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $items[] = <<<HTML
<details class="lesson-self-check">
    <summary>{$q}</summary>
    <div class="lesson-self-check__body">
        <p>{$a}</p>
    </div>
</details>
HTML;
        }

        return "<h2>Check your understanding</h2>\n<p>Try answering each prompt in your own words before expanding the explanation.</p>\n\n".implode("\n\n", $items);
    }
}
