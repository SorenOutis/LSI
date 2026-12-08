<?php

namespace App\Ai\Tools;

use App\Models\Course;
use App\Models\CourseModule;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ManageCourseModuleTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'manage_course_module';
    }

    public function description(): Stringable|string
    {
        return 'Prepare creating, updating, or deleting a CourseModule inside a workspace course for human review. Use this before manage_lesson when building a brand-new course from scratch. Never writes directly; stages an approval card.';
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

        $operation = trim((string) ($request['operation'] ?? ''));
        if (! in_array($operation, ['create', 'update', 'delete'], true)) {
            return 'Error: operation must be "create", "update", or "delete".';
        }

        return match ($operation) {
            'create' => $this->prepareCreate($request, $workspaceId),
            'update' => $this->prepareUpdate($request, $workspaceId),
            'delete' => $this->prepareDelete($request, $workspaceId),
        };
    }

    private function prepareCreate(Request $request, int $workspaceId): Stringable|string
    {
        $course = $this->resolveCourse($request, $workspaceId);
        if (is_string($course)) {
            return $course;
        }

        $title = Str::limit(trim((string) ($request['title'] ?? '')), 255, '');
        if ($title === '') {
            return 'Error: module title is required.';
        }

        $description = trim((string) ($request['description'] ?? '')) ?: null;
        $sortOrder = (int) ($request['sort_order'] ?? 0);
        if ($sortOrder <= 0) {
            $sortOrder = ((int) CourseModule::query()
                ->withoutGlobalScope('workspace')
                ->where('course_id', $course->id)
                ->max('sort_order')) + 1;
        }

        $preview = [
            ['field' => 'Course', 'before' => null, 'after' => "{$course->name} (#{$course->id})"],
            ['field' => 'Module Title', 'before' => null, 'after' => $title],
            ['field' => 'Description', 'before' => null, 'after' => $description ?? 'None'],
            ['field' => 'Sort Order', 'before' => null, 'after' => (string) $sortOrder],
        ];

        return $this->stageAction(
            'manage_course_module',
            'Create course module',
            "Create module \"{$title}\" in course \"{$course->name}\" (#{$course->id}).",
            [
                'operation' => 'create',
                'attributes' => [
                    'course_id' => $course->id,
                    'title' => $title,
                    'description' => $description,
                    'sort_order' => $sortOrder,
                ],
            ],
            $preview,
        );
    }

    private function prepareUpdate(Request $request, int $workspaceId): Stringable|string
    {
        $moduleId = (int) ($request['module_id'] ?? 0);
        $module = CourseModule::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->whereKey($moduleId)
            ->first();

        if (! $module) {
            return "Error: course module #{$moduleId} not found in this workspace.";
        }

        $changes = [];
        $preview = [
            ['field' => 'Module', 'before' => "{$module->title} (#{$module->id})", 'after' => null],
        ];

        if (isset($request['title']) && trim((string) $request['title']) !== '') {
            $newTitle = Str::limit(trim((string) $request['title']), 255, '');
            if ($newTitle !== $module->title) {
                $changes['title'] = $newTitle;
                $preview[] = ['field' => 'Title', 'before' => $module->title, 'after' => $newTitle];
            }
        }

        if (array_key_exists('description', $request->all())) {
            $newDesc = trim((string) $request['description']) ?: null;
            if ($newDesc !== $module->description) {
                $changes['description'] = $newDesc;
                $preview[] = ['field' => 'Description', 'before' => $module->description ?? 'None', 'after' => $newDesc ?? 'None'];
            }
        }

        if (array_key_exists('sort_order', $request->all())) {
            $newOrder = max(0, (int) $request['sort_order']);
            if ($newOrder !== (int) $module->sort_order) {
                $changes['sort_order'] = $newOrder;
                $preview[] = ['field' => 'Sort Order', 'before' => (string) $module->sort_order, 'after' => (string) $newOrder];
            }
        }

        if ($changes === []) {
            return "No changes were specified for module \"{$module->title}\" (#{$module->id}).";
        }

        return $this->stageAction(
            'manage_course_module',
            'Update course module',
            "Update module \"{$module->title}\" (#{$module->id}).",
            [
                'operation' => 'update',
                'module_id' => $module->id,
                'changes' => $changes,
                'expected_updated_at' => $module->updated_at?->toJSON(),
            ],
            $preview,
        );
    }

    private function prepareDelete(Request $request, int $workspaceId): Stringable|string
    {
        $moduleId = (int) ($request['module_id'] ?? 0);
        $module = CourseModule::query()
            ->withoutGlobalScope('workspace')
            ->withCount('lessons')
            ->where('workspace_id', $workspaceId)
            ->whereKey($moduleId)
            ->first();

        if (! $module) {
            return "Error: course module #{$moduleId} not found in this workspace.";
        }

        $preview = [
            ['field' => 'Module', 'before' => "{$module->title} (#{$module->id})", 'after' => 'Deleted'],
            ['field' => 'Lessons Affected', 'before' => (string) $module->lessons_count, 'after' => '0'],
        ];

        return $this->stageAction(
            'manage_course_module',
            'Delete course module',
            "Delete module \"{$module->title}\" (#{$module->id}) and its {$module->lessons_count} lesson(s).",
            [
                'operation' => 'delete',
                'module_id' => $module->id,
                'expected_updated_at' => $module->updated_at?->toJSON(),
            ],
            $preview,
        );
    }

    private function resolveCourse(Request $request, int $workspaceId): Course|string
    {
        $courseId = (int) ($request['course_id'] ?? 0);
        $courseTitle = trim((string) ($request['course_title'] ?? ''));

        if ($courseId > 0) {
            $course = Course::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->whereKey($courseId)
                ->first();

            return $course ?: "Error: course #{$courseId} not found in this workspace.";
        }

        if ($courseTitle === '') {
            return 'Error: provide course_id or course_title.';
        }

        $matches = Course::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->where('name', 'like', "%{$courseTitle}%")
            ->limit(5)
            ->get();

        if ($matches->isEmpty()) {
            return "Error: no course matches \"{$courseTitle}\" in this workspace.";
        }

        if ($matches->count() > 1) {
            $options = $matches->map(fn (Course $course): string => "{$course->name} (#{$course->id})")->implode(', ');

            return "Error: multiple courses match \"{$courseTitle}\": {$options}. Use course_id instead.";
        }

        return $matches->first();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'operation' => $schema->string()->description('"create", "update", or "delete".')->required(),
            'course_id' => $schema->integer()->description('Target course ID (required for create unless course_title is provided).'),
            'course_title' => $schema->string()->description('Target course name (or partial), alternative to course_id.'),
            'module_id' => $schema->integer()->description('Course module ID (required for update and delete).'),
            'title' => $schema->string()->description('Module title (required for create; optional rename for update).'),
            'description' => $schema->string()->description('Optional short module description.'),
            'sort_order' => $schema->integer()->description('Display order within the course (defaults to end on create).'),
        ];
    }
}
