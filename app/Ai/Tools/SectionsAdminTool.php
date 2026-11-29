<?php

namespace App\Ai\Tools;

use App\Ai\Support\ToolList;
use App\Models\Section;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SectionsAdminTool implements Tool
{
    public function name(): string
    {
        return 'sections_admin';
    }

    public function description(): Stringable|string
    {
        return 'List class sections in the active workspace with section ID, name, join code, school level, enrolled student count, and exam count. Supports text search, school level, and limit filters; the response always states the true total and whether the list is complete.';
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
        $schoolLevel = trim((string) ($request['school_level'] ?? ''));
        $limit = min(max((int) ($request['limit'] ?? 20), 1), 50);

        $allowedLevels = [Section::SCHOOL_LEVEL_COLLEGE, Section::SCHOOL_LEVEL_SENIOR_HIGH];

        if ($schoolLevel !== '' && ! in_array($schoolLevel, $allowedLevels, true)) {
            return 'Error: school_level must be one of: '.implode(', ', $allowedLevels).'.';
        }

        $query = Section::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->withCount(['users', 'exams'])
            ->when($search !== '', fn ($builder) => $builder->where('name', 'like', "%{$search}%"))
            ->when($schoolLevel !== '', fn ($builder) => $builder->where('school_level', $schoolLevel));

        $total = (clone $query)->count();

        $sections = $query
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Section $section) => [
                'id' => $section->id,
                'name' => $section->name,
                'join_code' => $section->join_code,
                'school_level' => $section->school_level,
                'leaderboard_enabled' => (bool) $section->leaderboard_enabled,
                'enrolled_students' => $section->users_count,
                'exams_count' => $section->exams_count,
            ])
            ->values()
            ->all();

        return ToolList::json('sections', $sections, $total, [
            'filters' => array_filter([
                'search' => $search !== '' ? $search : null,
                'school_level' => $schoolLevel !== '' ? $schoolLevel : null,
            ], fn ($value): bool => $value !== null),
            'message' => $total === 0
                ? 'There are no class sections matching in this workspace yet. You can create one using create_section.'
                : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Optional section name search term.'),
            'school_level' => $schema->string()->description('Optional school level filter: college or senior_high.'),
            'limit' => $schema->integer()->description('Maximum sections to return (1-50, default 20). The response reports the full total.'),
        ];
    }
}
