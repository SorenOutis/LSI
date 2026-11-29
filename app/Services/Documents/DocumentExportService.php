<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\Workspace;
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
    ];

    public function __construct(private readonly DocumentContent $content) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{path: string, filename: string, mime: string, url: string, expires_at: string, size: int, kind: string, format: string, title: string}
     */
    public function export(array $payload, int $actorId, int $workspaceId): array
    {
        $document = $this->content->normalize($payload);
        $format = (string) $document['format'];

        $workspace = Workspace::query()->find($workspaceId);
        $bytes = $this->rendererFor($format)->render($document, $workspace?->name ?: 'Learning Platform');

        $id = (string) Str::uuid7();
        $filename = $this->filename((string) $document['title'], $format);
        $path = 'ai-reports/'.$workspaceId.'/'.$id.'/'.$filename;

        Storage::disk('local')->put($path, $bytes);

        $expires = now()->addHours(24);
        $url = URL::temporarySignedRoute('ai-reports.download', $expires, [
            'workspace' => $workspaceId,
            'filename' => $filename,
            'actor' => $actorId,
            'report' => $id,
        ]);

        return [
            'path' => $path,
            'filename' => $filename,
            'mime' => self::MIME[$format],
            'url' => $url,
            'expires_at' => $expires->toIso8601String(),
            'size' => strlen($bytes),
            'kind' => (string) $document['kind'],
            'format' => $format,
            'title' => (string) $document['title'],
        ];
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
