<?php

declare(strict_types=1);

namespace App\Ai\Support;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\PendingAiAction;
use Carbon\Carbon;

/**
 * Formats non-exam staged/executed artifact actions (announcements, assignments,
 * export reports) into structured payloads for Echo's right-sidebar Artifact Canvas.
 */
final class ArtifactDraftPresenter
{
    /**
     * @return array<string, mixed>|null
     */
    public static function present(PendingAiAction $action): ?array
    {
        return match ($action->action_type) {
            'post_announcement', 'update_announcement' => self::presentAnnouncement($action),
            'create_assignment', 'update_assignment' => self::presentAssignment($action),
            'export_report' => self::presentReport($action),
            'create_document' => self::presentDocument($action),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function presentAnnouncement(PendingAiAction $action): array
    {
        $payload = is_array($action->payload) ? $action->payload : [];
        $changes = is_array($payload['changes'] ?? null) ? $payload['changes'] : [];

        $title = (string) ($changes['title'] ?? $payload['title'] ?? $action->title ?? 'Untitled Announcement');
        $description = (string) ($changes['description'] ?? $payload['description'] ?? '');
        $link = $changes['link'] ?? $payload['link'] ?? null;

        $recordId = self::resolveRecordId($action, 'announcement_id');

        if ($action->status === PendingAiAction::STATUS_EXECUTED && $recordId) {
            $live = Announcement::query()->find($recordId);
            if ($live) {
                $title = (string) $live->title;
                $description = (string) ($live->description ?? '');
                $link = $live->link;
            }
        }

        return [
            'kind' => 'announcement',
            'title' => $title,
            'description' => $description,
            'link' => is_string($link) && trim($link) !== '' ? trim($link) : null,
            'revision' => max(1, (int) ($action->preview['revision'] ?? 1)),
            'status' => $action->status,
            'recordId' => $recordId,
            'editorUrl' => $recordId ? "/admin/announcements/{$recordId}/edit" : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function presentAssignment(PendingAiAction $action): array
    {
        $payload = is_array($action->payload) ? $action->payload : [];
        $changes = is_array($payload['changes'] ?? null) ? $payload['changes'] : [];

        $title = (string) ($changes['title'] ?? $payload['title'] ?? $action->title ?? 'Untitled Assignment');
        $description = (string) ($changes['description'] ?? $payload['description'] ?? '');
        $maxScore = (int) ($changes['max_score'] ?? $payload['max_score'] ?? 100);
        $rawDueDate = $changes['due_date'] ?? $payload['due_date'] ?? null;
        $allowLate = (bool) ($changes['allow_late'] ?? $payload['allow_late'] ?? false);
        $sectionIds = array_values(array_map('intval', (array) ($changes['section_ids'] ?? $payload['section_ids'] ?? [])));

        $recordId = self::resolveRecordId($action, 'assignment_id');

        if ($action->status === PendingAiAction::STATUS_EXECUTED && $recordId) {
            $live = Assignment::query()->with('sections:id')->find($recordId);
            if ($live) {
                $title = (string) $live->title;
                $description = (string) ($live->description ?? '');
                $maxScore = (int) ($live->max_score ?? 100);
                $rawDueDate = $live->due_date?->toIso8601String();
                $allowLate = (bool) ($live->allow_late ?? false);
                $sectionIds = $live->sections->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
            }
        }

        $dueDateInput = '';
        if (is_string($rawDueDate) && trim($rawDueDate) !== '') {
            try {
                $dueDateInput = Carbon::parse($rawDueDate)->format('Y-m-d\TH:i');
            } catch (\Throwable) {
                $dueDateInput = '';
            }
        }

        return [
            'kind' => 'assignment',
            'title' => $title,
            'description' => $description,
            'maxScore' => max(1, $maxScore),
            'dueDateInput' => $dueDateInput,
            'allowLate' => $allowLate,
            'sectionIds' => $sectionIds,
            'revision' => max(1, (int) ($action->preview['revision'] ?? 1)),
            'status' => $action->status,
            'recordId' => $recordId,
            'editorUrl' => $recordId ? "/admin/assignments/{$recordId}/edit" : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function presentReport(PendingAiAction $action): array
    {
        $payload = is_array($action->payload) ? $action->payload : [];
        $format = self::format($payload);

        return [
            'kind' => 'report',
            'title' => (string) ($action->title ?: 'Export Report'),
            'reportType' => (string) ($payload['report_type'] ?? 'report'),
            'format' => $format,
            'formatLabel' => 'Download .'.strtoupper($format),
            'summary' => (string) ($action->summary ?? ''),
            'downloadUrl' => self::downloadUrl($action),
            'revision' => max(1, (int) ($action->preview['revision'] ?? 1)),
            'status' => $action->status,
            'recordId' => null,
            'editorUrl' => null,
        ];
    }

    /**
     * A generated office file reuses the report card: it renders through the
     * same signed download route once the approval has executed.
     *
     * @return array<string, mixed>
     */
    private static function presentDocument(PendingAiAction $action): array
    {
        $payload = is_array($action->payload) ? $action->payload : [];
        $format = self::format($payload);

        return [
            'kind' => 'report',
            'title' => (string) (($payload['title'] ?? $action->title) ?: 'Generated document'),
            'reportType' => (string) ($payload['template'] ?? 'report'),
            'format' => $format,
            'formatLabel' => 'Download .'.strtoupper($format),
            'summary' => (string) ($action->summary ?? ''),
            'downloadUrl' => self::downloadUrl($action),
            'sourceUrl' => self::sourceUrl($action),
            'sourceLabel' => self::sourceLabel($action, $format),
            'revision' => max(1, (int) ($action->preview['revision'] ?? 1)),
            'status' => $action->status,
            'recordId' => null,
            'editorUrl' => null,
        ];
    }

    /**
     * A PDF export keeps the rendered Word/PowerPoint/Excel file next to it.
     */
    private static function sourceUrl(PendingAiAction $action): ?string
    {
        if (is_string($action->result) && preg_match('/Also available as [A-Za-z0-9]+:\s*(\S+)/', $action->result, $match) === 1) {
            return $match[1];
        }

        return null;
    }

    /**
     * A PDF export also keeps the editable Word/PowerPoint/Excel file.
     */
    private static function sourceLabel(PendingAiAction $action, string $format): ?string
    {
        if ($format !== 'pdf' || self::sourceUrl($action) === null) {
            return null;
        }

        $payload = is_array($action->payload) ? $action->payload : [];

        $source = match ((string) ($payload['kind'] ?? '')) {
            'document' => 'docx',
            'slides' => 'pptx',
            'spreadsheet' => 'xlsx',
            default => null,
        };

        return $source === null ? 'Also download the editable file' : 'Also download .'.strtoupper($source);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function format(array $payload): string
    {
        $format = strtolower((string) ($payload['format'] ?? 'csv'));

        return in_array($format, ['csv', 'xlsx', 'docx', 'pdf', 'pptx'], true) ? $format : 'csv';
    }

    private static function downloadUrl(PendingAiAction $action): ?string
    {
        if (is_string($action->result) && preg_match('/https?:\/\/[^\s)]+|\/ai-reports\/[^\s)]+/i', $action->result, $match)) {
            return $match[0];
        }

        return null;
    }

    private static function resolveRecordId(PendingAiAction $action, string $payloadKey): ?int
    {
        $payload = is_array($action->payload) ? $action->payload : [];
        if (! empty($payload[$payloadKey])) {
            return (int) $payload[$payloadKey];
        }

        if (is_string($action->result) && preg_match('/\(ID\s+(\d+)\)/i', $action->result, $match)) {
            return (int) $match[1];
        }

        return null;
    }
}
