<?php

use App\Models\User;
use App\Services\Documents\DocumentExportService;
use App\Services\Documents\LibreOfficePdfConverter;
use App\Services\Documents\PdfConverter;
use App\Support\WorkspaceContext;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

/**
 * These tests run the real LibreOffice binary and skip on machines (and CI
 * images) that do not ship it, exactly like the feature does in production.
 */
function livePdfConverter(): LibreOfficePdfConverter
{
    return new LibreOfficePdfConverter(
        binary: (string) (getenv('DOCUMENTS_PDF_BINARY') ?: 'soffice'),
        timeout: 120,
        lockWait: 60,
    );
}

/**
 * @param  array<string, mixed>  $draft
 * @return array<string, mixed>
 */
function exportWithLivePdf(array $draft): array
{
    $converter = livePdfConverter();

    if (! $converter->available()) {
        test()->markTestSkipped('LibreOffice is not installed on this machine.');
    }

    test()->actingAs(User::factory()->admin()->create());
    Storage::fake('local');
    app()->instance(PdfConverter::class, $converter);

    return app(DocumentExportService::class)->export(
        $draft,
        (int) auth()->id(),
        (int) app(WorkspaceContext::class)->id(),
    );
}

it('converts a lesson plan into a PDF that keeps the drafted text', function () {
    $export = exportWithLivePdf([
        'kind' => 'document',
        'template' => 'lesson_plan',
        'title' => 'Introduction to Computer Networks',
        'subtitle' => 'Grade 12 · Week 3 · 90 minutes',
        'format' => 'pdf',
        'content' => [
            ['type' => 'paragraph', 'text' => 'This lesson introduces the OSI reference model and its seven layers.'],
            ['type' => 'heading', 'level' => 1, 'text' => 'Learning Objectives'],
            ['type' => 'bullets', 'items' => ['Name the seven OSI layers in order.', 'Explain encapsulation in one sentence.']],
            ['type' => 'table', 'headers' => ['Layer', 'Function'], 'rows' => [['Application', 'User services'], ['Transport', 'End-to-end delivery']]],
        ],
    ]);

    $pdf = (string) Storage::disk('local')->get($export['path']);
    $pages = (new Parser)->parseContent($pdf)->getPages();
    $text = implode(' ', array_map(fn ($page): string => $page->getText(), $pages));

    expect($export['format'])->toBe('pdf')
        ->and($export['mime'])->toBe('application/pdf')
        ->and($pdf)->toStartWith('%PDF-')
        ->and(count($pages))->toBeGreaterThanOrEqual(1)
        ->and($text)->toContain('Introduction to Computer Networks')
        ->and($text)->toContain('Name the seven OSI layers in order.')
        ->and($text)->toContain('End-to-end delivery');

    Storage::disk('local')->assertExists($export['path']);
    expect(Storage::disk('local')->allFiles('ai-reports'))->toHaveCount(2);
});

it('converts slides and workbooks into PDFs too', function () {
    $deck = exportWithLivePdf([
        'kind' => 'slides',
        'template' => 'deck',
        'title' => 'OSI in Twenty Minutes',
        'format' => 'pdf',
        'content' => [
            ['layout' => 'section', 'title' => 'Why a reference model?', 'bullets' => ['Interoperability', 'Faster troubleshooting']],
            ['layout' => 'content', 'title' => 'The seven layers', 'bullets' => ['Physical', 'Data link', 'Network', 'Transport']],
        ],
    ]);

    $deckPdf = (string) Storage::disk('local')->get($deck['path']);
    $deckPages = (new Parser)->parseContent($deckPdf)->getPages();

    expect($deckPdf)->toStartWith('%PDF-')
        ->and(count($deckPages))->toBeGreaterThanOrEqual(3);

    $sheet = exportWithLivePdf([
        'kind' => 'spreadsheet',
        'template' => 'grade_sheet',
        'title' => 'Quarterly Grade Book',
        'format' => 'pdf',
        'content' => [[
            'name' => 'Grade 12 - Rizal',
            'columns' => [
                ['label' => 'Student', 'type' => 'text', 'width' => 28],
                ['label' => 'Prelim', 'type' => 'number'],
            ],
            'rows' => [['Maria Clara', 92], ['Jose Rizal', 88]],
        ]],
    ]);

    $sheetPdf = (string) Storage::disk('local')->get($sheet['path']);
    $sheetPages = (new Parser)->parseContent($sheetPdf)->getPages();
    $sheetText = implode(' ', array_map(fn ($page): string => $page->getText(), $sheetPages));

    expect($sheetPdf)->toStartWith('%PDF-')
        ->and($sheetText)->toContain('Maria Clara');
});
