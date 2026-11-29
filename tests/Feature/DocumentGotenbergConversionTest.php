<?php

use App\Models\User;
use App\Services\Documents\DocumentExportService;
use App\Support\WorkspaceContext;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

/**
 * These tests talk to a real Gotenberg sidecar: CI starts one, locally it
 * needs DOCUMENTS_PDF_GOTENBERG_URL. Without a sidecar they skip, exactly
 * like the feature does in production.
 */
beforeEach(function () {
    if (trim((string) config('documents.pdf.gotenberg_url', '')) === '') {
        $this->markTestSkipped('No Gotenberg sidecar is configured.');
    }

    test()->actingAs(User::factory()->admin()->create());
    Storage::fake('local');
});

/**
 * @param  array<string, mixed>  $draft
 * @return string Extracted text of the converted PDF.
 */
function gotenbergExportText(array $draft): string
{
    $export = app(DocumentExportService::class)->export(
        $draft,
        (int) auth()->id(),
        (int) app(WorkspaceContext::class)->id(),
    );

    expect($export['format'])->toBe('pdf')
        ->and($export['mime'])->toBe('application/pdf');

    $pdf = (string) Storage::disk('local')->get($export['path']);

    expect($pdf)->toStartWith('%PDF-');

    $pages = (new Parser)->parseContent($pdf)->getPages();

    expect(count($pages))->toBeGreaterThanOrEqual(1);

    return implode(' ', array_map(fn ($page): string => $page->getText(), $pages));
}

it('converts a lesson plan through the sidecar', function () {
    $text = gotenbergExportText([
        'kind' => 'document',
        'template' => 'lesson_plan',
        'title' => 'Introduction to Computer Networks',
        'subtitle' => 'Grade 12 · Week 3 · 90 minutes',
        'format' => 'pdf',
        'content' => [
            ['type' => 'paragraph', 'text' => 'This lesson introduces the OSI reference model and its seven layers.'],
            ['type' => 'bullets', 'items' => ['Name the seven OSI layers in order.', 'Explain encapsulation in one sentence.']],
        ],
    ]);

    expect($text)->toContain('Introduction to Computer Networks')
        ->and($text)->toContain('Name the seven OSI layers in order.');
});

it('converts a slide deck through the sidecar and keeps the editable file', function () {
    $text = gotenbergExportText([
        'kind' => 'slides',
        'template' => 'deck',
        'title' => 'OSI in Twenty Minutes',
        'format' => 'pdf',
        'content' => [
            ['layout' => 'section', 'title' => 'Why a reference model?', 'bullets' => ['Interoperability', 'Faster troubleshooting']],
            ['layout' => 'content', 'title' => 'The seven layers', 'bullets' => ['Physical', 'Data link']],
        ],
    ]);

    expect($text)->toContain('Why a reference model?')
        ->and(Storage::disk('local')->allFiles('ai-reports'))->toHaveCount(2);
});
