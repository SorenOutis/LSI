<?php

namespace App\Ai\Tools;

use App\Ai\Support\ToolList;
use App\Enums\AssignmentStatus;
use App\Models\Assignment;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class AssignmentsAdminTool implements Tool
{
    public function name(): string
    {
        return 'assignments_admin';
    }

    public function description(): Stringable|string
    {
        return 'List assignments in the active workspace with ID, title, due date, status, assigned sections, and submission counts. Supports title search, section, status, and limit filters; the response always states the true total and whether the list is complete.';
    }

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

        $status = trim((string) ($request['status'] ?? ''));
        if ($status !== '' && AssignmentStatus::tryFrom($status) === null) {
            $allowed = array_map(fn (AssignmentStatus $case): string => $case->value, AssignmentStatus::cases());

            return 'Error: status must be one of: '.implode(', ', $allowed).'.';
        }

        $search = trim((string) ($request['search'] ?? ''));
        $sectionId = (int) ($request['section_id'] ?? 0);
        $limit = min(max((int) ($request['limit'] ?? 20), 1), 50);

        $query = Assignment::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with(['sections:id,name', 'course:id,name'])
            ->withCount('submissions')
            ->when($search !== '', fn ($builder) => $builder
                ->where(fn ($inner) => $inner
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")))
            ->when($sectionId > 0, fn ($builder) => $builder
                ->whereHas('sections', fn ($sub) => $sub->whereKey($sectionId)))
            ->when($status !== '', fn ($builder) => $builder->where('status', $status));

        $total = (clone $query)->count();

        $assignments = $query
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Assignment $assignment) => [
                'id' => $assignment->id,
                'title' => $assignment->title,
                'due_date' => $assignment->due_date?->format('M d, Y g:i A'),
                'status' => $assignment->status,
                'course' => $assignment->course?->name,
                'sections' => $assignment->sections->pluck('name')->values()->all(),
                'submissions_count' => $assignment->submissions_count,
            ])
            ->values()
            ->all();

        return ToolList::json('assignments', $assignments, $total, [
            'filters' => array_filter([
                'search' => $search !== '' ? $search : null,
                'section_id' => $sectionId > 0 ? $sectionId : null,
                'status' => $status !== '' ? $status : null,
            ], fn ($value): bool => $value !== null),
            'message' => $total === 0
                ? 'There are no assignments matching in this workspace yet. You can create one using create_assignment.'
                : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Optional title or description search term.'),
            'section_id' => $schema->integer()->description('Optional class section ID to list only assignments assigned to that section.'),
            'status' => $schema->string()->description('Optional status filter: draft, published, or closed.'),
            'limit' => $schema->integer()->description('Maximum assignments to return (1-50, default 20). The response reports the full total.'),
        ];
    }
}
