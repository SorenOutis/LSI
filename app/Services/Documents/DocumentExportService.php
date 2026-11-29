<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Turns a staged document payload into a real file on the private disk and
 * returns a short-lived signed download URL, mirroring the report export
 * contract so the existing download route can serve it.
 */
final class DocumentExportService
{
    private const MIME = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'pdf' => 'application/pdf',
    ];

    public function __construct(
        private readonly DocumentContent $content,
        private readonly PdfConverter $pdf,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{path: string, filename: string, mime: string, url: string, expires_at: string, size: int, kind: string, format: string, title: string, source_filename: string|null, source_url: string|null, source_format: string|null}
     */
    public function export(array $payload, int $actorId, int $workspaceId): array
    {
        $document = $this->content->normalize($payload);
        $format = (string) $document['format'];
        $renderFormat = (string) ($document['render_format'] ?? $format);

        $workspace = Workspace::query()->find($workspaceId);
        $bytes = $this->rendererFor($renderFormat)->render($document, $workspace?->name ?: 'Learning Platform');

        $id = (string) Str::uuid7();
        $title = (string) $document['title'];
        $filename = $this->filename($title, $format);
        $directory = 'ai-reports/'.$workspaceId.'/'.$id.'/';
        $expires = now()->addHours(24);

        $sourceFilename = null;
        $sourceUrl = null;
        $sourceBytes = null;

        if ($format === DocumentContent::FORMAT_PDF) {
            $sourceFilename = $this->filename($title, $renderFormat);
            $sourceBytes = $bytes;
            $bytes = $this->pdf->convert($bytes, $renderFormat, $title);
            $sourceUrl = $this->signedUrl($workspaceId, $id, $sourceFilename, $actorId, $expires);
        }

        Storage::disk('local')->put($directory.$filename, $bytes);

        if ($sourceFilename !== null && $sourceBytes !== null) {
            Storage::disk('local')->put($directory.$sourceFilename, $sourceBytes);
        }

        return [
            'path' => $directory.$filename,
            'filename' => $filename,
            'mime' => self::MIME[$format],
            'url' => $this->signedUrl($workspaceId, $id, $filename, $actorId, $expires),
            'expires_at' => $expires->toIso8601String(),
            'size' => strlen($bytes),
            'kind' => (string) $document['kind'],
            'format' => $format,
            'title' => $title,
            'source_filename' => $sourceFilename,
            'source_url' => $sourceUrl,
            'source_format' => $sourceFilename !== null ? $renderFormat : null,
        ];
    }

    private function signedUrl(int $workspaceId, string $id, string $filename, int $actorId, CarbonInterface $expires): string
    {
        return URL::temporarySignedRoute('ai-reports.download', $expires, [
            'workspace' => $workspaceId,
            'filename' => $filename,
            'actor' => $actorId,
            'report' => $id,
        ]);
    }

    private function filename(string $title, string $format): string
    {
        $slug = Str::slug($title);
        $slug = $slug !== '' ? mb_substr($slug, 0, 80) : 'echo-document';

        return $slug.'-'.now()->format('Y-m-d-His').'.'.$format;
    }

    private function rendererFor(string $format): DocumentRenderer
    {
        return match ($format) {
            'docx' => new DocxRenderer,
            'xlsx' => new XlsxRenderer,
            'pptx' => new PptxRenderer,
            default => throw new InvalidArgumentException('Unsupported document format.'),
        };
    }
}
