<?php

use App\Ai\Agents\AdminAssistantAgent;
use App\Ai\Support\AdminAssistantIntent;
use App\Ai\Support\ArtifactDraftPresenter;
use App\Ai\Support\ToolRegistry;
use App\Ai\Tools\CreateDocumentTool;
use App\Models\PendingAiAction;
use App\Models\User;
use App\Services\Documents\DocumentExportService;
use App\Services\Documents\PdfConversionException;
use App\Services\Documents\PdfConverter;
use App\Services\PendingAiActionService;
use App\Support\WorkspaceContext;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;

/**
 * @return array<string, mixed>
 */
function documentDraft(): array
{
    return [
        'kind' => 'document',
        'template' => 'lesson_plan',
        'title' => 'Introduction to Computer Networks',
        'subtitle' => 'Grade 12 · Week 3 · 90 minutes',
        'content' => [
            ['type' => 'paragraph', 'text' => 'This lesson introduces the OSI reference model and its seven layers.'],
            ['type' => 'heading', 'level' => 1, 'text' => 'Learning Objectives'],
            ['type' => 'bullets', 'items' => ['Name the seven OSI layers in order.', 'Explain encapsulation in one sentence.']],
            ['type' => 'heading', 'level' => 2, 'text' => 'Materials'],
            ['type' => 'table', 'headers' => ['Layer', 'Function'], 'rows' => [['Application', 'User services'], ['Transport', 'End-to-end delivery']]],
            ['type' => 'callout', 'text' => 'Remind students that the OSI model is conceptual.'],
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function deckDraft(): array
{
    return [
        'kind' => 'slides',
        'template' => 'deck',
        'title' => 'OSI in Twenty Minutes',
        'subtitle' => 'Computer Networks · Week 3',
        'content' => [
            ['layout' => 'section', 'title' => 'Why a reference model?', 'bullets' => ['Interoperability', 'Faster troubleshooting']],
            ['layout' => 'content', 'title' => 'The seven layers', 'bullets' => ['Physical', 'Data link', 'Network', 'Transport']],
            ['layout' => 'quote', 'text' => 'All models are wrong, but some are useful.', 'subtitle' => 'George Box'],
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function workbookDraft(): array
{
    return [
        'kind' => 'spreadsheet',
        'template' => 'grade_sheet',
        'title' => 'Quarterly Grade Book',
        'content' => [[
            'name' => 'Grade 12 - Rizal',
            'columns' => [
                ['label' => 'Student', 'type' => 'text', 'width' => 28],
                ['label' => 'Prelim', 'type' => 'number'],
                ['label' => 'Midterm', 'type' => 'number'],
                ['label' => 'Final', 'type' => 'number'],
            ],
            'rows' => [
                ['Maria Clara', 92, 95, '94.5'],
                ['Jose Rizal', 88, 91, 90],
                ['Andres Bonifacio', 76, 84, 81],
                ['Gabriela Silang', 98, 96, 97],
            ],
            'totals' => [['label' => 'Class average', 'aggregate' => 'average', 'columns' => ['Prelim', 'Midterm', 'Final']]],
        ]],
    ];
}

/**
 * @return array<string, mixed>
 */
function exportDraft(array $draft): array
{
    $workspaceId = app(WorkspaceContext::class)->id();

    return app(DocumentExportService::class)->export($draft, (int) auth()->id(), (int) $workspaceId);
}

/**
 * A stand-in for the LibreOffice converter so the suite never needs the binary.
 */
function stubPdfConverter(bool $available = true, ?Throwable $failure = null, string $pdf = "%PDF-1.7\n%%EOF\n"): PdfConverter
{
    return new class($available, $failure, $pdf) implements PdfConverter
    {
        public function __construct(
            private readonly bool $available,
            private readonly ?Throwable $failure,
            private readonly string $pdf,
        ) {}

        public function available(): bool
        {
            return $this->available;
        }

        public function convert(string $bytes, string $sourceFormat, string $title): string
        {
            if ($this->failure !== null) {
                throw $this->failure;
            }

            return $this->pdf;
        }
    };
}

it('stages a Word draft without creating a file', function () {
    $this->actingAs(User::factory()->admin()->create());
    Storage::fake('local');

    $result = (string) (new CreateDocumentTool)->handle(new Request(documentDraft()));

    expect($result)->toContain('PENDING HUMAN APPROVAL')
        ->toContain('format: docx')
        ->not->toContain('http');

    $action = PendingAiAction::query()->where('action_type', 'create_document')->firstOrFail();

    expect($action->status)->toBe(PendingAiAction::STATUS_PENDING)
        ->and($action->payload['kind'])->toBe('document')
        ->and($action->payload['format'])->toBe('docx')
        ->and($action->payload['content'])->toHaveCount(6)
        ->and($action->title)->toContain('Create Lesson Plan');

    expect(Storage::disk('local')->allFiles('ai-reports'))->toBe([]);
});

it('stages slides and workbooks with the matching office format', function () {
    $this->actingAs(User::factory()->admin()->create());
    Storage::fake('local');

    $deck = (string) (new CreateDocumentTool)->handle(new Request(deckDraft()));
    $workbook = (string) (new CreateDocumentTool)->handle(new Request(workbookDraft()));

    expect($deck)->toContain('format: pptx')
        ->and($workbook)->toContain('format: xlsx');

    $formats = PendingAiAction::query()
        ->where('action_type', 'create_document')
        ->get()
        ->map(fn (PendingAiAction $action): string => (string) $action->payload['format'])
        ->sort()
        ->values()
        ->all();

    expect($formats)->toBe(['pptx', 'xlsx']);
});

it('rejects malformed content before staging anything', function () {
    $this->actingAs(User::factory()->admin()->create());

    $result = (string) (new CreateDocumentTool)->handle(new Request([
        'kind' => 'document',
        'title' => 'Broken outline',
        'content' => [['type' => 'table', 'headers' => ['A', 'B'], 'rows' => [['only one cell']]]],
    ]));

    expect($result)->toStartWith('Error:')
        ->toContain('2 cells');

    expect(PendingAiAction::query()->count())->toBe(0);
});

it('rejects a mismatched template and kind', function () {
    $this->actingAs(User::factory()->admin()->create());

    $result = (string) (new CreateDocumentTool)->handle(new Request([
        'kind' => 'slides',
        'template' => 'lesson_plan',
        'title' => 'Wrong template',
        'content' => [['layout' => 'content', 'title' => 'Slide']],
    ]));

    expect($result)->toBe('Error: template lesson_plan cannot be used for slides content.');
});

it('refuses to stage documents for non-admins', function () {
    $this->actingAs(User::factory()->create());

    $result = (string) (new CreateDocumentTool)->handle(new Request(documentDraft()));

    expect($result)->toBe('Only admins can use this tool.');
    expect(PendingAiAction::query()->count())->toBe(0);
});

it('renders a DOCX package that Word can read back', function () {
    $this->actingAs(User::factory()->admin()->create());

    $export = exportDraft(documentDraft());

    expect($export['format'])->toBe('docx')
        ->and($export['mime'])->toContain('wordprocessingml')
        ->and($export['filename'])->toEndWith('.docx')
        ->and($export['url'])->toContain('signature=');

    Storage::disk('local')->assertExists($export['path']);

    $path = Storage::disk('local')->path($export['path']);
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $documentXml = $zip->getFromName('word/document.xml');
    expect($documentXml)->not->toBeFalse();

    $dom = new DOMDocument;
    expect($dom->loadXML((string) $documentXml))->toBeTrue();

    $text = $dom->textContent;
    expect($text)->toContain('Introduction to Computer Networks')
        ->toContain('LEARNING OBJECTIVES')
        ->toContain('Name the seven OSI layers in order.')
        ->toContain('End-to-end delivery')
        ->toContain('Remind students that the OSI model is conceptual.');

    $zip->close();

    $document = WordIOFactory::load($path);
    expect($document->getSections())->toHaveCount(1);
});

it('renders an XLSX workbook with frozen headers, numbers, and formula totals', function () {
    $this->actingAs(User::factory()->admin()->create());

    $export = exportDraft(workbookDraft());

    expect($export['format'])->toBe('xlsx')
        ->and($export['mime'])->toContain('spreadsheetml');

    Storage::disk('local')->assertExists($export['path']);

    $path = Storage::disk('local')->path($export['path']);
    $workbook = SpreadsheetIOFactory::load($path);

    expect($workbook->getSheetNames())->toBe(['Grade 12 - Rizal']);

    $sheet = $workbook->getSheetByName('Grade 12 - Rizal');

    expect($sheet->getCell('A1')->getValue())->toBe('STUDENT')
        ->and($sheet->getCell('A2')->getValue())->toBe('Maria Clara')
        ->and($sheet->getCell('B2')->getValue())->toBe(92.0)
        ->and($sheet->getCell('D2')->getValue())->toBe(94.5)
        ->and($sheet->getCell('B7')->getValue())->toBe('=AVERAGE(B2:B5)')
        ->and($sheet->getFreezePane())->toBe('A2')
        ->and($sheet->getStyle('B2')->getNumberFormat()->getFormatCode())->toBe('#,##0.##');

    $workbook->disconnectWorksheets();
});

it('renders a valid PPTX package with one part per slide', function () {
    $this->actingAs(User::factory()->admin()->create());

    $export = exportDraft(deckDraft());

    expect($export['format'])->toBe('pptx')
        ->and($export['mime'])->toContain('presentationml');

    $path = Storage::disk('local')->path($export['path']);
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $names = [];

    for ($index = 0; $index < $zip->numFiles; $index++) {
        $names[] = (string) $zip->getNameIndex($index);
    }

    // The cover slide is added automatically, so three slides become four.
    expect($names)->toContain('ppt/slides/slide1.xml')
        ->toContain('ppt/slides/slide4.xml')
        ->not->toContain('ppt/slides/slide5.xml')
        ->toContain('ppt/slideMasters/slideMaster1.xml')
        ->toContain('ppt/slideLayouts/slideLayout1.xml');

    $contentTypes = (string) $zip->getFromName('[Content_Types].xml');

    expect($contentTypes)->toContain('presentationml.presentation.main+xml');

    foreach ($names as $name) {
        if (! str_ends_with($name, '.xml') && ! str_ends_with($name, '.rels')) {
            continue;
        }

        $dom = new DOMDocument;

        expect($dom->loadXML((string) $zip->getFromName($name)))
            ->toBeTrue("The package part {$name} is not well-formed XML.");
    }

    $presentation = new DOMDocument;
    $presentation->loadXML((string) $zip->getFromName('ppt/presentation.xml'));
    $size = $presentation->getElementsByTagName('sldSz')->item(0);

    expect($size?->getAttribute('cx'))->toBe('12192000')
        ->and($size?->getAttribute('cy'))->toBe('6858000');

    expect((string) $zip->getFromName('ppt/slides/slide1.xml'))->toContain('OSI in Twenty Minutes');

    $zip->close();
});

it('serves a generated file through the signed download route', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $export = exportDraft(documentDraft());

    $this->get($export['url'])->assertOk();

    $this->actingAs(User::factory()->admin()->create())
        ->get($export['url'])
        ->assertForbidden();
});

it('executes the staged document on approval and exposes the download', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $workspaceId = (int) app(WorkspaceContext::class)->id();

    (new CreateDocumentTool)->handle(new Request(documentDraft()));

    $action = PendingAiAction::query()->where('action_type', 'create_document')->firstOrFail();
    $nonce = app(PendingAiActionService::class)->present($action)['nonce'];

    $this->postJson("/api/ai-actions/{$action->public_id}/approve", ['nonce' => $nonce])
        ->assertOk()
        ->assertJsonPath('data.status', PendingAiAction::STATUS_EXECUTED);

    $action->refresh();

    expect($action->status)->toBe(PendingAiAction::STATUS_EXECUTED)
        ->and((string) $action->result)->toContain('Download:');

    $presented = ArtifactDraftPresenter::present($action);

    expect($presented['kind'])->toBe('report')
        ->and($presented['format'])->toBe('docx')
        ->and($presented['formatLabel'])->toBe('Download .DOCX')
        ->and($presented['downloadUrl'])->toStartWith('http');

    $files = Storage::disk('local')->allFiles('ai-reports/'.$workspaceId);
    expect($files)->not->toBe([]);
});

it('mounts create_document for document requests', function () {
    $groups = AdminAssistantIntent::detect('Create a Word lesson plan about the OSI model');

    expect($groups)->toContain(AdminAssistantIntent::EXPORT);
    expect(ToolRegistry::keysForIntent(AdminAssistantIntent::EXPORT))->toContain('create_document');
    expect(ToolRegistry::isWrite('create_document'))->toBeTrue();
});

it('mounts create_document when the deliverable is named but the format is not', function () {
    $formatless = [
        'I need a lesson plan about the OSI model',
        'draft a study guide for week 3',
        'I need a module pack on subnetting',
        'build a grade book for Section A',
    ];

    foreach ($formatless as $message) {
        $groups = AdminAssistantIntent::detect($message);

        expect($groups)->toContain(AdminAssistantIntent::EXPORT)
            ->and($groups)->not->toContain(AdminAssistantIntent::ALL);
    }
});

it('tells Echo to confirm the format before drafting an ambiguous document', function () {
    $this->app->instance(PdfConverter::class, stubPdfConverter(available: false));

    $instructions = (string) (new AdminAssistantAgent)->instructions();

    expect($instructions)->toContain(
        'FORMAT FIRST',
        'Word document (.docx)',
        'PowerPoint deck (.pptx)',
        'Excel workbook (.xlsx)',
        'PDF export is not available yet',
    );
});

it('offers a PDF option only when the converter is installed', function () {
    $this->app->instance(PdfConverter::class, stubPdfConverter(available: true));
    $available = (string) (new AdminAssistantAgent)->instructions();

    expect($available)->toContain('a PDF (.pdf)', 'accepts format pdf')
        ->not->toContain('PDF export is not available yet');

    $this->app->instance(PdfConverter::class, stubPdfConverter(available: false));
    $unavailable = (string) (new AdminAssistantAgent)->instructions();

    expect($unavailable)->not->toContain('a PDF (.pdf)')
        ->not->toContain('accepts format pdf')
        ->toContain('PDF export is not available yet');
});

it('rejects an output format that does not match the kind', function () {
    $this->actingAs(User::factory()->admin()->create());

    $result = (string) (new CreateDocumentTool)->handle(new Request(['format' => 'xlsx'] + documentDraft()));

    expect($result)->toBe('Error: format must be docx or pdf for document content.');
    expect(PendingAiAction::query()->count())->toBe(0);
});

it('converts a PDF request and keeps the Word source beside it', function () {
    $this->actingAs(User::factory()->admin()->create());
    Storage::fake('local');

    $this->app->instance(PdfConverter::class, stubPdfConverter());

    $export = exportDraft(['format' => 'pdf'] + documentDraft());

    expect($export['format'])->toBe('pdf')
        ->and($export['mime'])->toBe('application/pdf')
        ->and($export['filename'])->toEndWith('.pdf')
        ->and($export['source_filename'])->toEndWith('.docx')
        ->and($export['source_format'])->toBe('docx')
        ->and($export['source_url'])->toContain('signature=');

    Storage::disk('local')->assertExists($export['path']);

    $files = Storage::disk('local')->allFiles('ai-reports');

    expect($files)->toHaveCount(2)
        ->and(implode(' ', $files))->toContain('.pdf')->toContain('.docx')
        ->and(Storage::disk('local')->get($export['path']))->toBe("%PDF-1.7\n%%EOF\n");

    $this->get($export['url'])->assertOk();
    $this->get($export['source_url'])->assertOk();
});

it('links the source download after a PDF action is approved', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->app->instance(PdfConverter::class, stubPdfConverter());

    (new CreateDocumentTool)->handle(new Request(['format' => 'pdf'] + documentDraft()));

    $action = PendingAiAction::query()->where('action_type', 'create_document')->firstOrFail();
    $nonce = app(PendingAiActionService::class)->present($action)['nonce'];

    $this->postJson("/api/ai-actions/{$action->public_id}/approve", ['nonce' => $nonce])
        ->assertOk();

    $action->refresh();
    $presented = ArtifactDraftPresenter::present($action);

    expect($action->status)->toBe(PendingAiAction::STATUS_EXECUTED)
        ->and((string) $action->result)->toContain('Also available as DOCX')
        ->and($presented['format'])->toBe('pdf')
        ->and($presented['formatLabel'])->toBe('Download .PDF')
        ->and($presented['sourceUrl'])->toStartWith('http')
        ->and($presented['sourceLabel'])->toBe('Also download .DOCX');
});

it('marks the action failed when the PDF conversion fails', function () {
    $this->actingAs(User::factory()->admin()->create());
    Storage::fake('local');

    $this->app->instance(PdfConverter::class, stubPdfConverter(
        failure: new PdfConversionException('The PDF converter is not installed on this server.'),
    ));

    (new CreateDocumentTool)->handle(new Request(['format' => 'pdf'] + documentDraft()));

    $action = PendingAiAction::query()->where('action_type', 'create_document')->firstOrFail();
    $nonce = app(PendingAiActionService::class)->present($action)['nonce'];

    $this->postJson("/api/ai-actions/{$action->public_id}/approve", ['nonce' => $nonce])
        ->assertStatus(422);

    $action->refresh();

    expect($action->status)->toBe(PendingAiAction::STATUS_FAILED)
        ->and((string) $action->error)->toContain('not installed')
        ->and(Storage::disk('local')->allFiles('ai-reports'))->toBe([]);
});
