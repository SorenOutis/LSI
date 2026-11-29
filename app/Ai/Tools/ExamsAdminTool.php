<?php

namespace App\Ai\Tools;

use App\Ai\Support\ToolList;
use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ExamsAdminTool implements Tool
{
    public function name(): string
    {
        return 'exams_admin';
    }

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): Stringable|string
    {
        return 'List exams in the active workspace with their IDs, dates, status, submission counts, and average scores. Supports title search, section, status, and limit filters; the response always states the true total and whether the list is complete.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): Stringable|string
    {
        $admin = auth()->user();

        if (! $admin?->is_admin) {
            return 'Only admins can use this tool.';
        }

        $workspaceId = app(WorkspaceContext::class)->id();
        if (! $workspaceId) {
            return 'Error: no active workspace selected.';
        }

        $search = trim((string) ($request['search'] ?? ''));
        $sectionId = (int) ($request['section_id'] ?? 0);
        $status = trim((string) ($request['status'] ?? ''));
        $limit = min(max((int) ($request['limit'] ?? 10), 1), 50);

        if ($status !== '' && ExamStatus::tryFrom($status) === null) {
            $allowed = array_map(fn (ExamStatus $case): string => $case->value, ExamStatus::cases());

            return 'Error: status must be one of: '.implode(', ', $allowed).'.';
        }

        $query = Exam::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with('section:id,name')
            ->withCount('submissions')
            ->withAvg('submissions', 'score')
            ->when($search !== '', fn ($builder) => $builder->where('title', 'like', "%{$search}%"))
            ->when($sectionId > 0, fn ($builder) => $builder->where('section_id', $sectionId))
            ->when($status !== '', fn ($builder) => $builder->where('status', $status));

        $total = (clone $query)->count();

        $exams = $query
            ->latest('exam_date')
            ->limit($limit)
            ->get()
            ->map(fn (Exam $exam) => [
                'id' => $exam->id,
                'title' => $exam->title,
                'exam_date' => $exam->exam_date?->format('M d, Y g:i A'),
                'starts_at' => $exam->starts_at?->format('M d, Y g:i A'),
                'ends_at' => $exam->ends_at?->format('M d, Y g:i A'),
                'status' => $exam->status,
                'section' => $exam->section?->name ?? 'All sections',
                'submissions' => $exam->submissions_count,
                'average_score' => $exam->submissions_avg_score !== null
                    ? round((float) $exam->submissions_avg_score, 1)
                    : null,
            ])
            ->values()
            ->all();

        return ToolList::json('exams', $exams, $total, [
            'filters' => array_filter([
                'search' => $search !== '' ? $search : null,
                'section_id' => $sectionId > 0 ? $sectionId : null,
                'status' => $status !== '' ? $status : null,
            ], fn ($value): bool => $value !== null),
            'message' => $total === 0
                ? 'There are no exams matching in this workspace yet.'
                : null,
        ]);
    }

    /**
     * Get the tool's schema definition.
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Optional exam title search term.'),
            'section_id' => $schema->integer()->description('Optional class section ID to list only that section\'s exams.'),
            'status' => $schema->string()->description('Optional status filter: draft, published, or closed.'),
            'limit' => $schema->integer()->description('Maximum exams to return (1-50, default 10). The response reports the full total.'),
        ];
    }
}
