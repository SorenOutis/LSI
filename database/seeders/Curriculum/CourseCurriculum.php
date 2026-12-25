<?php

namespace Database\Seeders\Curriculum;

use App\Enums\StudyCardType;

abstract class CourseCurriculum
{
    /**
     * @return array{name: string, description: string, module_title: string, module_description: string, learner_badge_name: string, learner_badge_description: string}
     */
    abstract public function course(): array;

    /**
     * @return list<array{name: string, slug: string, description: string, sort_order: int}>
     */
    abstract public function categories(): array;

    /**
     * @return list<array{
     *     slug: string,
     *     title: string,
     *     lesson_title: string,
     *     description: string,
     *     subject: string,
     *     category: string,
     *     estimated_minutes: int,
     *     lesson_minutes: int,
     *     content: string,
     *     objectives: list<string>,
     *     key_takeaways: list<string>,
     *     cards: list<array{
     *         type: StudyCardType,
     *         front: string,
     *         back?: string,
     *         options?: list<array{label: string, text: string, is_correct: bool}>,
     *         answer_text?: string,
     *         explanation?: string
     *     }>
     * }>
     */
    abstract public function topics(): array;

    /**
     * Assemble one course topic from its authored parts.
     *
     * @param  list<array{heading: string, body: string, bullets?: list<string>}>  $sections
     * @param  list<string>  $objectives
     * @param  list<string>  $takeaways
     * @param  list<array{0: string, 1: string}>  $basicPairs
     * @param  array{front: string, correct: string, distractors: list<string>, explanation: string}  $mcq
     * @return array<string, mixed>
     */
    protected function topic(
        string $slug,
        string $title,
        string $lessonTitle,
        string $description,
        string $subject,
        string $category,
        int $estimatedMinutes,
        int $lessonMinutes,
        string $introHeading,
        string $introParagraph,
        string $imageSrc,
        string $imageAlt,
        string $imageCaption,
        array $sections,
        string $callout,
        array $objectives,
        array $takeaways,
        array $basicPairs,
        array $mcq,
        string $extraHtml = '',
    ): array {
        $enrichment = CurriculumEnrichments::forTopic($slug);
        $enrichmentHtml = $enrichment !== null
            ? CurriculumEnrichments::renderHtml($enrichment)
            : '';
        $selfChecksHtml = CurriculumEnrichments::renderSelfChecks($basicPairs);

        $combinedExtraHtml = implode("\n\n", array_filter([
            $extraHtml,
            $enrichmentHtml,
            $selfChecksHtml,
        ], static fn (string $part): bool => trim($part) !== ''));

        return [
            'slug' => $slug,
            'title' => $title,
            'lesson_title' => $lessonTitle,
            'description' => $description,
            'subject' => $subject,
            'category' => $category,
            'estimated_minutes' => $estimatedMinutes,
            'lesson_minutes' => $lessonMinutes,
            'content' => $this->buildLessonHtml(
                $introHeading,
                $introParagraph,
                $imageSrc,
                $imageAlt,
                $imageCaption,
                $sections,
                $callout,
                $takeaways,
                $combinedExtraHtml,
            ),
            'objectives' => $objectives,
            'key_takeaways' => $takeaways,
            'cards' => $this->buildCards($basicPairs, $mcq),
        ];
    }

    /**
     * Build the six standard lesson blocks from authored parts.
     *
     * @param  array{0: string, 1: string, 2: string}  $estimate  The lead line, then the two sizing lines.
     * @param  list<string>  $steps  Four ordered actions.
     * @param  array{avoid: string, prefer: string}  $pair
     * @param  array<string, string>  $glossary  Two terms mapped to their definitions.
     */
    protected function contentBlocks(
        array $estimate,
        array $steps,
        array $pair,
        string $tip,
        array $glossary,
    ): string {
        $stepItems = implode("\n", array_map(
            static fn (string $step): string => "    <li>{$step}</li>",
            $steps,
        ));

        $glossaryItems = [];

        foreach ($glossary as $term => $definition) {
            $glossaryItems[] = "    <dt>{$term}</dt>";
            $glossaryItems[] = "    <dd>{$definition}</dd>";
        }

        $glossaryHtml = implode("\n", $glossaryItems);

        return <<<HTML
<aside class="lesson-estimate" data-label="Estimate">
    <p>{$estimate[0]}</p>
    <p>{$estimate[1]}<br>
    {$estimate[2]}</p>
</aside>

<ol class="lesson-steps">
{$stepItems}
</ol>

<div class="lesson-pair">
    <div class="lesson-avoid">
        <p>{$pair['avoid']}</p>
    </div>
    <div class="lesson-prefer">
        <p>{$pair['prefer']}</p>
    </div>
</div>

<aside class="callout callout--tip" data-label="Tip">
    <p>{$tip}</p>
</aside>

<dl class="lesson-glossary">
{$glossaryHtml}
</dl>
HTML;
    }

    /**
     * Build canonical lesson HTML with an embedded topic SVG figure.
     *
     * @param  list<array{heading: string, body: string, bullets?: list<string>}>  $sections
     * @param  list<string>  $takeaways
     */
    protected function buildLessonHtml(
        string $introHeading,
        string $introParagraph,
        string $imageSrc,
        string $imageAlt,
        string $imageCaption,
        array $sections,
        string $callout,
        array $takeaways,
        string $extraHtml = '',
    ): string {
        $parts = [];
        $parts[] = "<h2>{$introHeading}</h2>";
        $parts[] = "<p>{$introParagraph}</p>";
        $parts[] = "<figure>\n    <img src=\"{$imageSrc}\" alt=\"{$imageAlt}\" loading=\"lazy\">\n    <figcaption>{$imageCaption}</figcaption>\n</figure>";

        foreach ($sections as $section) {
            $parts[] = "<h2>{$section['heading']}</h2>";
            $parts[] = "<p>{$section['body']}</p>";

            if (! empty($section['bullets'])) {
                $items = array_map(
                    static fn (string $bullet): string => "    <li>{$bullet}</li>",
                    $section['bullets'],
                );
                $parts[] = "<ul>\n".implode("\n", $items)."\n</ul>";
            }
        }

        $parts[] = "<blockquote>{$callout}</blockquote>";

        if ($extraHtml !== '') {
            $parts[] = $extraHtml;
        }

        $takeawayItems = array_map(
            static fn (string $point): string => "    <li>{$point}</li>",
            $takeaways,
        );
        $parts[] = "<h2>Key takeaways</h2>\n<ul>\n".implode("\n", $takeawayItems)."\n</ul>";

        return implode("\n\n", $parts);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $basicPairs
     * @param  array{front: string, correct: string, distractors: list<string>, explanation: string}  $mcq
     * @return list<array<string, mixed>>
     */
    protected function buildCards(array $basicPairs, array $mcq): array
    {
        $cards = [];

        $options = [
            ['label' => 'A', 'text' => $mcq['correct'], 'is_correct' => true],
            ['label' => 'B', 'text' => $mcq['distractors'][0], 'is_correct' => false],
            ['label' => 'C', 'text' => $mcq['distractors'][1], 'is_correct' => false],
        ];

        $cards[] = [
            'type' => StudyCardType::Basic,
            'front' => $basicPairs[0][0],
            'back' => $basicPairs[0][1],
        ];

        $cards[] = [
            'type' => StudyCardType::MultipleChoice,
            'front' => $mcq['front'],
            'options' => $options,
            'answer_text' => 'A',
            'explanation' => $mcq['explanation'],
        ];

        foreach (array_slice($basicPairs, 1) as [$front, $back]) {
            $cards[] = [
                'type' => StudyCardType::Basic,
                'front' => $front,
                'back' => $back,
            ];
        }

        return $cards;
    }
}
