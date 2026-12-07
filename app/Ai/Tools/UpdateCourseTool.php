<?php

namespace App\Ai\Tools;

use App\Models\Course;
use App\Models\Section;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateCourseTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'update_course';
    }

    public function description(): Stringable|string
    {
        return 'Prepare updates to an existing course in the active workspace (name, description, total_lessons, is_published, or assigned section_ids) for human review. Assigning section_ids also scopes the course’s linked study decks to those sections. This tool never updates the course directly; only the administrator approving in the UI can execute it.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->adminError()) {
            return $error;
        }

        $workspaceId = $this->workspaceId();
        $courseId = (int) ($request['course_id'] ?? 0);
        $course = Course::query()
            ->withoutGlobalScope('workspace')
            ->with('sections:id,name')
            ->whereKey($courseId)
            ->where('workspace_id', $workspaceId)
            ->first();

        if (! $course) {
            return "Error: course with ID {$courseId} not found in this workspace. Check courses_admin for valid course IDs.";
        }

        $changes = [];
        $preview = [];

        if (isset($request['name']) && trim((string) $request['name']) !== '') {
            $newName = trim((string) $request['name']);
            if ($newName !== $course->name) {
                $changes['name'] = $newName;
                $preview[] = ['field' => 'Name', 'before' => $course->name, 'after' => $newName];
            }
        }

        if (isset($request['description'])) {
            $newDesc = trim((string) $request['description']) ?: null;
            if ($newDesc !== $course->description) {
                $changes['description'] = $newDesc;
                $preview[] = ['field' => 'Description', 'before' => $course->description ?? 'None', 'after' => $newDesc ?? 'None'];
            }
        }

        if (isset($request['total_lessons'])) {
            $newLessons = max(1, (int) $request['total_lessons']);
            if ($newLessons !== (int) $course->total_lessons) {
                $changes['total_lessons'] = $newLessons;
                $preview[] = ['field' => 'Total Lessons', 'before' => (string) $course->total_lessons, 'after' => (string) $newLessons];
            }
        }

        if (array_key_exists('is_published', $request->all())) {
            $newPublished = (bool) $request['is_published'];
            if ($newPublished !== (bool) ($course->is_published ?? true)) {
                $changes['is_published'] = $newPublished;
                $preview[] = [
                    'field' => 'Published',
                    'before' => ($course->is_published ?? true) ? 'Yes' : 'No (hidden)',
                    'after' => $newPublished ? 'Yes' : 'No (hidden)',
                ];
            }
        }

        if (array_key_exists('certificate_status', $request->all())) {
            $newCertStatus = trim((string) $request['certificate_status']);
            if (! in_array($newCertStatus, [Course::CERTIFICATE_ENABLED, Course::CERTIFICATE_COMING_SOON, Course::CERTIFICATE_DISABLED], true)) {
                return 'Error: certificate_status must be "enabled", "coming_soon", or "disabled".';
            }
            if ($newCertStatus !== $course->certificateStatus()) {
                $changes['certificate_status'] = $newCertStatus;
                $preview[] = [
                    'field' => 'Certificate',
                    'before' => $course->certificateStatus(),
                    'after' => $newCertStatus,
                ];
            }
        }

        if (array_key_exists('section_ids', $request->all())) {
            $requestedSectionIds = collect(is_array($request['section_ids']) ? $request['section_ids'] : [])
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $validSections = $requestedSectionIds !== []
                ? Section::query()
                    ->withoutGlobalScope('workspace')
                    ->where('workspace_id', $workspaceId)
                    ->whereIn('id', $requestedSectionIds)
                    ->get(['id', 'name'])
                : collect();

            if ($validSections->count() !== count($requestedSectionIds)) {
                return 'Error: one or more section_ids do not belong to the active workspace. Check sections_admin for valid section IDs.';
            }

            $currentIds = $course->sections->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
            if ($requestedSectionIds !== $currentIds) {
                $changes['section_ids'] = $requestedSectionIds;
                $beforeNames = $course->sections->pluck('name')->values()->all();
                $afterNames = $validSections->pluck('name')->values()->all();
                $preview[] = [
                    'field' => 'Visible to sections',
                    'before' => $beforeNames !== [] ? implode(', ', $beforeNames) : 'Everyone in workspace',
                    'after' => $afterNames !== [] ? implode(', ', $afterNames) : 'Everyone in workspace',
                ];
            }
        }

        if ($changes === []) {
            return "No changes were specified for course \"{$course->name}\" (#{$course->id}).";
        }

        $payload = [
            'course_id' => $course->id,
            'changes' => $changes,
            'expected_updated_at' => $course->updated_at?->toJSON(),
        ];

        return $this->stageAction(
            'update_course',
            'Update course',
            "Update course \"{$course->name}\" (#{$course->id}).",
            $payload,
            $preview,
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'course_id' => $schema->integer()->description('The ID of the course to update.')->required(),
            'name' => $schema->string()->description('Optional updated course name.'),
            'description' => $schema->string()->description('Optional updated course description.'),
            'total_lessons' => $schema->integer()->description('Optional updated lesson count.'),
            'is_published' => $schema->boolean()->description('Optional published flag (false hides the course and its linked study decks from students).'),
            'certificate_status' => $schema->string()->description('Optional certificate availability: "enabled", "coming_soon", or "disabled".'),
            'section_ids' => $schema->array()->items($schema->integer())->description('Optional complete list of target workspace section IDs allowed to access this course (empty array = open to everyone in the workspace).'),
        ];
    }
}
