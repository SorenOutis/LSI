<?php

namespace App\Ai\Tools;

use App\Models\Course;
use App\Models\Section;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class AssignCoursesToSectionsTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'assign_courses_to_sections';
    }

    public function description(): Stringable|string
    {
        return 'Bulk-assign or remove workspace sections (and optionally set is_published) across multiple courses in a single approval card. Assigning sections to a course automatically scopes its linked study decks too. Never writes directly; stages one approval card.';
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

        $courseIds = collect(is_array($request['course_ids'] ?? null) ? $request['course_ids'] : [])
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($courseIds === []) {
            return 'Error: provide at least one course_id in course_ids. Check courses_admin for valid course IDs.';
        }

        $courses = Course::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->whereIn('id', $courseIds)
            ->orderBy('name')
            ->get(['id', 'name', 'is_published']);

        if ($courses->count() !== count($courseIds)) {
            return 'Error: one or more course_ids do not belong to the active workspace. Check courses_admin for valid course IDs.';
        }

        $mode = trim((string) ($request['mode'] ?? 'replace'));
        if (! in_array($mode, ['replace', 'add', 'remove'], true)) {
            return 'Error: mode must be "replace", "add", or "remove".';
        }

        $all = $request->all();
        $hasSectionIds = array_key_exists('section_ids', $all);
        $hasPublished = array_key_exists('is_published', $all);
        $hasCertificateStatus = array_key_exists('certificate_status', $all);

        if (! $hasSectionIds && ! $hasPublished && ! $hasCertificateStatus) {
            return 'Error: provide section_ids, is_published, and/or certificate_status to apply across the selected courses.';
        }

        $certificateStatus = null;
        if ($hasCertificateStatus) {
            $certificateStatus = trim((string) $all['certificate_status']);
            if (! in_array($certificateStatus, [Course::CERTIFICATE_ENABLED, Course::CERTIFICATE_COMING_SOON, Course::CERTIFICATE_DISABLED], true)) {
                return 'Error: certificate_status must be "enabled", "coming_soon", or "disabled".';
            }
        }

        $sectionIds = null;
        $sectionNames = [];
        if ($hasSectionIds) {
            $requestedSectionIds = collect(is_array($all['section_ids']) ? $all['section_ids'] : [])
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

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
            } else {
                $sectionIds = [];
            }
        }

        $isPublished = $hasPublished ? (bool) $all['is_published'] : null;

        $courseList = Str::limit($courses->map(fn (Course $c): string => "{$c->name} (#{$c->id})")->implode(', '), 320);

        $preview = [
            ['field' => 'Courses ('.$courses->count().')', 'before' => null, 'after' => $courseList],
        ];

        if ($sectionIds !== null) {
            $sectionSummary = $sectionNames !== [] ? implode(', ', $sectionNames) : 'Everyone in workspace (clear restrictions)';
            $modeLabel = match ($mode) {
                'add' => 'Add sections',
                'remove' => 'Remove sections',
                default => 'Set visible sections',
            };
            $preview[] = ['field' => $modeLabel, 'before' => null, 'after' => $sectionSummary];
        }

        if ($isPublished !== null) {
            $preview[] = ['field' => 'Published', 'before' => null, 'after' => $isPublished ? 'Yes' : 'No (hidden)'];
        }

        if ($certificateStatus !== null) {
            $preview[] = ['field' => 'Certificate', 'before' => null, 'after' => $certificateStatus];
        }

        return $this->stageAction(
            'assign_courses_to_sections',
            'Bulk update course visibility',
            'Update visibility for '.$courses->count().' course'.($courses->count() === 1 ? '' : 's').'.',
            [
                'course_ids' => $courses->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
                'section_ids' => $sectionIds,
                'mode' => $mode,
                'is_published' => $isPublished,
                'certificate_status' => $certificateStatus,
            ],
            $preview,
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'course_ids' => $schema->array()->items($schema->integer())->description('List of workspace course IDs to update in one batch.')->required(),
            'section_ids' => $schema->array()->items($schema->integer())->description('Target workspace section IDs. With mode="replace", an empty array opens the courses to everyone in the workspace.'),
            'mode' => $schema->string()->description('"replace" (default — set exact sections), "add" (append sections without removing existing), or "remove" (detach specified sections).'),
            'is_published' => $schema->boolean()->description('Optional published flag applied to every selected course (false hides courses and their linked study decks from students).'),
            'certificate_status' => $schema->string()->description('Optional certificate availability applied to every selected course: "enabled", "coming_soon", or "disabled".'),
        ];
    }
}
