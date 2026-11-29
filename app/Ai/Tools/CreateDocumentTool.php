<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Services\Documents\DocumentContent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateDocumentTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'create_document';
    }

    public function description(): Stringable|string
    {
        return 'Draft a real, print-ready office file from structured content: a Word document (kind document), '
            .'a widescreen PowerPoint deck (kind slides), or an Excel workbook (kind spreadsheet). '
            .'Set format to pdf to hand back a PDF instead of the native file (the PDF is converted from the same design). '
            .'When the admin has not chosen a format and more than one would fit, ask which one they want before calling this tool. '
            .'Use it when the administrator asks for a handout, lesson plan, worksheet, module, exam paper, report, '
            .'presentation, deck, tracker, or grade sheet. This tool only stages the draft for human approval; '
            .'no file exists and no filename or download link may be mentioned until the administrator approves the card. '
            .'Content shapes (never pass HTML or Markdown): '
            .'document blocks are {"type":"heading","level":1|2,"text":...}, {"type":"paragraph","text":...}, '
            .'{"type":"bullets","items":[...]}, {"type":"table","headers":[...],"rows":[[...]]}, {"type":"callout","text":...}; '
            .'slides are {"layout":"title|section|content|quote","title":...,"subtitle":...,"bullets":[...],"text":...} '
            .'(a cover slide is added automatically from the title); '
            .'sheets are {"name":...,"columns":[{"label":...,"type":"text|number","width":...}],'
            .'"rows":[[...]],"totals":[{"label":...,"aggregate":"sum|average","columns":[column labels]}]}. '
            .'The first spreadsheet column holds row labels and cannot be totalled.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->adminError()) {
            return $error;
        }

        $content = new DocumentContent;
        $kind = strtolower(trim((string) ($request['kind'] ?? '')));

        try {
            $document = $content->normalize([
                'kind' => $kind,
                'template' => (string) ($request['template'] ?? ''),
                'format' => (string) ($request['format'] ?? ''),
                'title' => (string) ($request['title'] ?? ''),
                'subtitle' => (string) ($request['subtitle'] ?? ''),
                'content' => $request['content'] ?? [],
            ]);
        } catch (InvalidArgumentException $exception) {
            return 'Error: '.$exception->getMessage();
        }

        $format = strtoupper((string) $document['format']);
        $formatLabel = $format.' ('.strtolower($format).')';
        $summary = 'Render the approved content as a real '.$format.' file ('.$content->describe($document).').';

        $title = mb_substr('Create '.$document['template_label'].': '.$document['title'], 0, 200);

        $changes = [
            ['field' => 'Draft', 'before' => null, 'after' => $document['template_label']],
            ['field' => 'Format', 'before' => null, 'after' => $formatLabel],
            ['field' => 'Content', 'before' => null, 'after' => $content->describe($document)],
            ['field' => 'Download expiry', 'before' => null, 'after' => '24 hours after approval'],
        ];

        $payload = [
            'kind' => $document['kind'],
            'template' => $document['template'],
            'format' => $document['format'],
            'title' => $document['title'],
            'subtitle' => $document['subtitle'],
            'content' => $document['content'],
        ];

        Log::info('echo.create_document.staged', [
            'actor_id' => auth()->id(),
            'workspace_id' => $this->workspaceId(),
            'kind' => $document['kind'],
            'template' => $document['template'],
            'format' => $document['format'],
            'size' => $content->describe($document),
            'status' => 'pending',
        ]);

        $staged = $this->stageAction('create_document', $title, $summary, $payload, $changes);

        return $staged.' format: '.$document['format'].'. status: pending. Do not mention a filename or download URL.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->description('document (Word .docx), slides (PowerPoint .pptx), or spreadsheet (Excel .xlsx).')->required(),
            'template' => $schema->string()->description('Optional layout: lesson_plan, exam_paper, module_pack, rubric, or report for documents; deck for slides; grade_sheet or tracker for spreadsheets.')->required(),
            'title' => $schema->string()->description('Title printed on the file and shown on the approval card.')->required(),
            'subtitle' => $schema->string()->description('Optional one-line subtitle, class or section, or term.'),
            'format' => $schema->string()->description('Optional output format: docx, pptx, xlsx, or pdf. Defaults to the native format for the kind. Use pdf when the administrator wants a PDF to print or share.'),
            'content' => $schema->array()->description('Structured blocks, slides, or sheets exactly as described by this tool. Never pass HTML or Markdown.')->required(),
        ];
    }
}
