<?php

namespace App\Ai\Tools;

use App\Models\Course;
use App\Models\Section;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateCourseTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'create_course';
    }

    public function description(): Stringable|string
    {
        return 'Prepare creation of a new course in the active workspace (including optional published state and assigned section_ids) for human review. This tool never creates the course directly; only the administrator approving in the UI can execute it.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->adminError()) {
            return $error;
        }

        $workspaceId = $this->workspaceId();
        if (! $workspaceId) {
            return 'Error: no active workspace selected.';
        }

        $name = trim((string) ($request['name'] ?? ''));
        if ($name === '') {
            return 'Error: course name is required (e.g. "Biology 101" or "Advanced Web Development").';
        }

        $description = trim((string) ($request['description'] ?? '')) ?: null;
        $totalLessons = max(1, (int) ($request['total_lessons'] ?? 1));
        $isPublished = array_key_exists('is_published', $request->all())
            ? (bool) $request['is_published']
            : true;
        $certificateStatus = trim((string) ($request['certificate_status'] ?? Course::CERTIFICATE_ENABLED));
        if (! in_array($certificateStatus, [Course::CERTIFICATE_ENABLED, Course::CERTIFICATE_COMING_SOON, Course::CERTIFICATE_DISABLED], true)) {
            return 'Error: certificate_status must be "enabled", "coming_soon", or "disabled".';
        }

        $requestedSectionIds = collect(is_array($request['section_ids'] ?? null) ? $request['section_ids'] : [])
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $sectionIds = [];
        $sectionNames = [];
        if ($requestedSectionIds !== []) {
            $validSections = Section::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->whereIn('id', $requestedSectionIds)
                ->get(['id', 'name']);

            if ($validSections->count() !== count($requestedSectionIds)) {
                return 'Error: one or more section_ids do not belong to the active workspace. Check sections_admin for valid section IDs.';
            }

            $sectionIds = $validSections->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
            $sectionNames = $validSections->pluck('name')->values()->all();
        }

        $payload = [
            'name' => $name,
            'description' => $description,
            'total_lessons' => $totalLessons,
            'is_published' => $isPublished,
            'certificate_status' => $certificateStatus,
            'section_ids' => $sectionIds,
        ];

        $preview = [
            ['field' => 'Course Name', 'before' => null, 'after' => $name],
            ['field' => 'Description', 'before' => null, 'after' => $description ?? 'None'],
            ['field' => 'Estimated Lessons', 'before' => null, 'after' => (string) $totalLessons],
            ['field' => 'Published', 'before' => null, 'after' => $isPublished ? 'Yes' : 'No (hidden)'],
            ['field' => 'Certificate', 'before' => null, 'after' => $certificateStatus],
            ['field' => 'Visible to sections', 'before' => null, 'after' => $sectionNames !== [] ? implode(', ', $sectionNames) : 'Everyone in workspace'],
        ];

        return $this->stageAction(
            'create_course',
            'Create course',
            "Create course \"{$name}\" with {$totalLessons} lessons.",
            $payload,
            $preview,
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The title or name of the course.')->required(),
            'description' => $schema->string()->description('Optional course overview and description.'),
            'total_lessons' => $schema->integer()->description('Estimated total lessons (defaults to 1).'),
            'is_published' => $schema->boolean()->description('Whether students can see this course (defaults to true).'),
            'certificate_status' => $schema->string()->description('Certificate availability: "enabled" (default), "coming_soon", or "disabled".'),
            'section_ids' => $schema->array()->items($schema->integer())->description('Optional list of workspace section IDs allowed to access this course (and its linked study decks). Leave empty for everyone in the workspace.'),
        ];
    }
}
