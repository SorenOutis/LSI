<?php

namespace App\Ai\Tools;

use App\Ai\Support\ToolList;
use App\Models\ExamSubmission;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SubmissionsToGradeTool implements Tool
{
    public function name(): string
    {
        return 'submissions_to_grade';
    }

    public function description(): Stringable|string
    {
        return 'List exam submissions waiting for grading (AI review or manual), optionally narrowed to one exam or section. The response always states the true total and whether the list is complete.';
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

        $limit = min(max((int) ($request['limit'] ?? 10), 1), 50);
        $examId = (int) ($request['exam_id'] ?? 0);
        $sectionId = (int) ($request['section_id'] ?? 0);

        $query = ExamSubmission::query()
            ->with(['user:id,name', 'exam:id,title,section_id'])
            ->where(fn ($builder) => $builder
                ->whereIn('status', ['pending_ai', 'pending_review'])
                ->orWhere('grading_failed', true))
            ->whereHas('exam', fn ($builder) => $builder
                ->where('workspace_id', $workspaceId)
                ->when($examId > 0, fn ($sub) => $sub->whereKey($examId))
                ->when($sectionId > 0, fn ($sub) => $sub->where('section_id', $sectionId)));

        $total = (clone $query)->count();

        $submissions = $query
            ->latest('updated_at')
            ->limit($limit)
            ->get()
            ->map(fn (ExamSubmission $submission) => [
                'id' => $submission->id,
                'student' => $submission->user?->name ?? 'Unknown student',
                'exam' => $submission->exam?->title ?? 'Unknown exam',
                'status' => $submission->status,
                'grading_failed' => (bool) $submission->grading_failed,
                'when' => $submission->updated_at?->diffForHumans(),
            ])
            ->values()
            ->all();

        return ToolList::json('submissions', $submissions, $total, [
            'filters' => array_filter([
                'exam_id' => $examId > 0 ? $examId : null,
                'section_id' => $sectionId > 0 ? $sectionId : null,
            ], fn ($value): bool => $value !== null),
            'message' => $total === 0
                ? 'Nothing is waiting for grading — all submissions are up to date.'
                : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'exam_id' => $schema->integer()->description('Optional exam ID to list only that exam\'s pending submissions.'),
            'section_id' => $schema->integer()->description('Optional section ID to list only submissions from one section.'),
            'limit' => $schema->integer()->description('Maximum submissions to return (1-50, default 10). The response reports the full total.'),
        ];
    }
}
