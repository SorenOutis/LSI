<?php

namespace App\Ai\Tools;

use App\Ai\Support\ToolList;
use App\Models\Course;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CoursesAdminTool implements Tool
{
    public function name(): string
    {
        return 'courses_admin';
    }

    public function description(): Stringable|string
    {
        return 'List courses in the active workspace with course ID, title, description, published state, assigned sections, module count, and total lessons. Supports text search and limit; the response always states the true total and whether the list is complete.';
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

        $search = trim((string) ($request['search'] ?? ''));
        $limit = min(max((int) ($request['limit'] ?? 20), 1), 50);

        $query = Course::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with('sections:id,name')
            ->withCount('modules')
            ->when($search !== '', fn ($builder) => $builder
                ->where(fn ($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")));

        $total = (clone $query)->count();

        $courses = $query
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Course $course) => [
                'id' => $course->id,
                'name' => $course->name,
                'description' => $course->description,
                'is_published' => (bool) ($course->is_published ?? true),
                'certificate_status' => $course->certificateStatus(),
                'sections' => $course->sections
                    ->map(fn ($section): array => ['id' => (int) $section->id, 'name' => (string) $section->name])
                    ->values()
                    ->all(),
                'modules_count' => $course->modules_count,
                'total_lessons' => (int) ($course->total_lessons ?? 0),
            ])
            ->values()
            ->all();

        return ToolList::json('courses', $courses, $total, [
            'filters' => array_filter([
                'search' => $search !== '' ? $search : null,
            ], fn ($value): bool => $value !== null),
            'message' => $total === 0
                ? 'There are no courses matching in this workspace yet. You can create one using create_course.'
                : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Optional course name or description search term.'),
            'limit' => $schema->integer()->description('Maximum courses to return (1-50, default 20). The response reports the full total.'),
        ];
    }
}
