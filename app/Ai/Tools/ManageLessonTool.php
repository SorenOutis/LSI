<?php

namespace App\Ai\Tools;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Services\LessonContentFormatter;
use App\Services\SvgDiagramService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ManageLessonTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'manage_lesson';
    }

    public function description(): Stringable|string
    {
        return 'Prepare creating or updating a course lesson (title, content, diagrams, objectives, key takeaways, estimated minutes, video URL, sort order, target module) inside a course module. Lesson content is authored as Markdown and must be structured as 3–7 self-contained topics: give every topic its own "#" heading (it renders as an H2 and becomes one step in the student topic stepper), use "###" only for subsections inside a topic, and finish with a "# Key takeaways" topic. Use lists, GFM tables, fenced code blocks and "> **Tip:**"-style callouts (Tip, Note, Warning, Example); never emit flat paragraphs where a heading, list, or table belongs. Optionally pass 1–3 self-contained SVG items in "diagrams" (each with svg, alt, caption, and optional after_heading) to sanitize, store, and embed as crisp <figure><img> visual diagrams inside the lesson. Set objectives (3–5 outcomes), key_takeaways (3–5 recap points) and estimated_minutes so the lesson page shows the same complete layout as a well-built course lesson. Content is formatted into structured lesson HTML for students. This tool never writes directly; only the administrator approving in the UI can execute it.';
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
        if (! in_array($operation, ['create', 'update'], true)) {
            return 'Error: operation must be "create" or "update".';
        }

        return $operation === 'create'
            ? $this->prepareCreate($request, $workspaceId)
            : $this->prepareUpdate($request, $workspaceId);
    }

    private function prepareCreate(Request $request, int $workspaceId): Stringable|string
    {
        $module = $this->resolveModule($request, $workspaceId);
        if (is_string($module)) {
            return $module;
        }

        $title = trim((string) ($request['title'] ?? ''));
        if ($title === '') {
            return 'Error: lesson title is required.';
        }

        $content = array_key_exists('content', $request->all()) ? trim((string) $request['content']) : '';
        $contentHtml = $content !== '' ? $this->formatter()->toHtml($content) : null;

        if ($contentHtml !== null && ($structureError = $this->contentStructureError($contentHtml)) !== null) {
            return $structureError;
        }

        $videoUrl = trim((string) ($request['video_url'] ?? ''));
        $objectives = $this->stringList($request['objectives'] ?? []);
        $keyTakeaways = $this->stringList($request['key_takeaways'] ?? []);
        $estimatedMinutes = $this->estimatedMinutes($request['estimated_minutes'] ?? null);
        $isPublished = array_key_exists('is_published', $request->all())
            ? (bool) $request['is_published']
            : true;
        $diagrams = $this->parseDiagrams($request['diagrams'] ?? null);

        if (is_string($diagrams)) {
            return $diagrams;
        }

        $sortOrder = (int) ($request['sort_order'] ?? 0);
        if ($sortOrder <= 0) {
            $sortOrder = ((int) Lesson::query()
                ->withoutGlobalScope('workspace')
                ->where('course_module_id', $module->id)
                ->max('sort_order')) + 1;
        }

        $preview = [
            ['field' => 'Lesson title', 'before' => null, 'after' => $title],
            ['field' => 'Module', 'before' => null, 'after' => "{$module->title} (#{$module->id})"],
            ['field' => 'Content', 'before' => null, 'after' => $this->excerpt($contentHtml)],
            ['field' => 'Topics', 'before' => null, 'after' => (string) $this->topicCount($contentHtml)],
            ['field' => 'Objectives', 'before' => null, 'after' => $this->listPreview($objectives)],
            ['field' => 'Key takeaways', 'before' => null, 'after' => $this->listPreview($keyTakeaways)],
            ['field' => 'Estimated minutes', 'before' => null, 'after' => $estimatedMinutes !== null ? (string) $estimatedMinutes : 'None'],
            ['field' => 'Video URL', 'before' => null, 'after' => $videoUrl !== '' ? $videoUrl : 'None'],
            ['field' => 'Published', 'before' => null, 'after' => $isPublished ? 'Yes' : 'No (hidden)'],
            ['field' => 'Sort order', 'before' => null, 'after' => (string) $sortOrder],
        ];

        if ($diagrams !== []) {
            $preview[] = ['field' => 'SVG diagrams', 'before' => null, 'after' => $this->diagramsPreview($diagrams)];
        }

        return $this->stageAction(
            'manage_lesson',
            'Create lesson',
            "Create lesson \"{$title}\" in module \"{$module->title}\" (#{$module->id}).",
            [
                'operation' => 'create',
                'attributes' => [
                    'course_module_id' => $module->id,
                    'title' => $title,
                    'content' => $contentHtml,
                    'objectives' => $objectives,
                    'key_takeaways' => $keyTakeaways,
                    'estimated_minutes' => $estimatedMinutes,
                    'video_url' => $videoUrl !== '' ? $videoUrl : null,
                    'is_published' => $isPublished,
                    'sort_order' => $sortOrder,
                ],
                'diagrams' => $diagrams,
            ],
            $preview,
        );
    }

    private function prepareUpdate(Request $request, int $workspaceId): Stringable|string
    {
        $lesson = $this->resolveLesson($request, $workspaceId);
        if (is_string($lesson)) {
            return $lesson;
        }

        $changes = [];
        $preview = [
            ['field' => 'Lesson', 'before' => "{$lesson->title} (#{$lesson->id})", 'after' => null],
        ];

        $title = trim((string) ($request['title'] ?? ''));
        if ($title !== '' && $title !== $lesson->title) {
            $changes['title'] = $title;
            $preview[] = ['field' => 'Title', 'before' => $lesson->title, 'after' => $title];
        }

        if (array_key_exists('content', $request->all())) {
            $content = trim((string) $request['content']);
            $contentHtml = $content !== '' ? $this->formatter()->toHtml($content) : null;

            if ($contentHtml !== null && ($structureError = $this->contentStructureError($contentHtml)) !== null) {
                return $structureError;
            }

            if ($contentHtml !== $lesson->content) {
                $changes['content'] = $contentHtml;
                $preview[] = ['field' => 'Content', 'before' => $this->excerpt($lesson->content), 'after' => $this->excerpt($contentHtml)];
            }
        }

        if (array_key_exists('video_url', $request->all())) {
            $videoUrl = trim((string) $request['video_url']) ?: null;
            if ($videoUrl !== $lesson->video_url) {
                $changes['video_url'] = $videoUrl;
                $preview[] = ['field' => 'Video URL', 'before' => $lesson->video_url ?? 'None', 'after' => $videoUrl ?? 'None'];
            }
        }

        if (array_key_exists('sort_order', $request->all())) {
            $sortOrder = (int) $request['sort_order'];
            if ($sortOrder !== (int) $lesson->sort_order) {
                $changes['sort_order'] = $sortOrder;
                $preview[] = ['field' => 'Sort order', 'before' => (string) $lesson->sort_order, 'after' => (string) $sortOrder];
            }
        }

        if (array_key_exists('objectives', $request->all())) {
            $objectives = $this->stringList($request['objectives']);
            if ($objectives !== ($lesson->objectives ?? [])) {
                $changes['objectives'] = $objectives;
                $preview[] = ['field' => 'Objectives', 'before' => $this->listPreview($lesson->objectives), 'after' => $this->listPreview($objectives)];
            }
        }

        if (array_key_exists('key_takeaways', $request->all())) {
            $keyTakeaways = $this->stringList($request['key_takeaways']);
            if ($keyTakeaways !== ($lesson->key_takeaways ?? [])) {
                $changes['key_takeaways'] = $keyTakeaways;
                $preview[] = ['field' => 'Key takeaways', 'before' => $this->listPreview($lesson->key_takeaways), 'after' => $this->listPreview($keyTakeaways)];
            }
        }

        if (array_key_exists('estimated_minutes', $request->all())) {
            $estimatedMinutes = $this->estimatedMinutes($request['estimated_minutes']);
            if ($estimatedMinutes !== $lesson->estimated_minutes) {
                $changes['estimated_minutes'] = $estimatedMinutes;
                $preview[] = ['field' => 'Estimated minutes', 'before' => $lesson->estimated_minutes !== null ? (string) $lesson->estimated_minutes : 'None', 'after' => $estimatedMinutes !== null ? (string) $estimatedMinutes : 'None'];
            }
        }

        if (array_key_exists('is_published', $request->all())) {
            $newPublished = (bool) $request['is_published'];
            if ($newPublished !== (bool) ($lesson->is_published ?? true)) {
                $changes['is_published'] = $newPublished;
                $preview[] = [
                    'field' => 'Published',
                    'before' => ($lesson->is_published ?? true) ? 'Yes' : 'No (hidden)',
                    'after' => $newPublished ? 'Yes' : 'No (hidden)',
                ];
            }
        }

        if (! empty($request['module_id']) || ! empty($request['module_title'])) {
            $module = $this->resolveModule($request, $workspaceId);
            if (is_string($module)) {
                return $module;
            }

            if ($module->id !== $lesson->course_module_id) {
                $changes['course_module_id'] = $module->id;
                $preview[] = ['field' => 'Module', 'before' => $lesson->module?->title ?? 'Unknown', 'after' => "{$module->title} (#{$module->id})"];
            }
        }

        $diagrams = [];
        if (array_key_exists('diagrams', $request->all())) {
            $parsedDiagrams = $this->parseDiagrams($request['diagrams']);
            if (is_string($parsedDiagrams)) {
                return $parsedDiagrams;
            }
            $diagrams = $parsedDiagrams;
            if ($diagrams !== []) {
                $preview[] = ['field' => 'SVG diagrams', 'before' => null, 'after' => $this->diagramsPreview($diagrams)];
            }
        }

        if ($changes === [] && $diagrams === []) {
            return "No changes were specified for lesson \"{$lesson->title}\" (#{$lesson->id}).";
        }

        return $this->stageAction(
            'manage_lesson',
            'Update lesson',
            "Update lesson \"{$lesson->title}\" (#{$lesson->id}).",
            [
                'operation' => 'update',
                'lesson_id' => $lesson->id,
                'changes' => $changes,
                'diagrams' => $diagrams,
                'expected_updated_at' => $lesson->updated_at?->toJSON(),
            ],
            $preview,
        );
    }

    private function formatter(): LessonContentFormatter
    {
        return app(LessonContentFormatter::class);
    }

    private function svgDiagrams(): SvgDiagramService
    {
        return app(SvgDiagramService::class);
    }

    /**
     * Validate and sanitize up to 3 SVG diagrams before staging the action.
     *
     * @return list<array{svg: string, alt: string, caption: ?string, after_heading: ?string}>|string
     */
    private function parseDiagrams(mixed $raw): array|string
    {
        if ($raw === null || $raw === []) {
            return [];
        }

        if (! is_array($raw)) {
            return 'Error: diagrams must be an array of objects with svg, alt, caption, and optional after_heading.';
        }

        if (count($raw) > 3) {
            return 'Error: attach at most 3 SVG diagrams per lesson.';
        }

        $sanitized = [];

        foreach ($raw as $index => $item) {
            if (! is_array($item)) {
                return 'Error: diagram #'.($index + 1).' must be an object containing svg and alt.';
            }

            $svg = trim((string) ($item['svg'] ?? ''));
            $alt = trim((string) ($item['alt'] ?? ''));
            $caption = trim((string) ($item['caption'] ?? ''));
            $afterHeading = trim((string) ($item['after_heading'] ?? ''));

            if ($svg === '') {
                return 'Error: diagram #'.($index + 1).' is missing svg markup.';
            }

            $cleanSvg = $this->svgDiagrams()->sanitize($svg);

            if ($cleanSvg === null) {
                return 'Error: diagram #'.($index + 1).' could not be parsed as a safe self-contained <svg> document (max 64 KB, no DOCTYPE/scripts/external links).';
            }

            $sanitized[] = [
                'svg' => $cleanSvg,
                'alt' => $alt !== '' ? Str::limit($alt, 300, '') : 'Lesson diagram',
                'caption' => $caption !== '' ? Str::limit($caption, 300, '') : null,
                'after_heading' => $afterHeading !== '' ? Str::limit($afterHeading, 160, '') : null,
            ];
        }

        return $sanitized;
    }

    /**
     * @param  list<array{svg: string, alt: string, caption: ?string, after_heading: ?string}>  $diagrams
     */
    private function diagramsPreview(array $diagrams): string
    {
        $labels = array_map(
            static fn (array $diagram): string => $diagram['caption'] ?? $diagram['alt'],
            $diagrams,
        );

        return count($diagrams).' SVG diagram'.(count($diagrams) === 1 ? '' : 's').': '.Str::limit(implode(' • ', $labels), 240);
    }

    /**
     * Plain-text excerpt of the formatted content for the approval preview.
     */
    private function excerpt(?string $html): string
    {
        $text = trim(strip_tags((string) $html));

        return $text !== '' ? Str::limit($text, 400) : 'None';
    }

    /**
     * Long lessons need real topics; a single section silently disables the
     * student topic stepper. Short notes stay allowed.
     */
    private function contentStructureError(string $html): ?string
    {
        if (mb_strlen(trim(strip_tags($html))) < 600 || $this->topicCount($html) >= 2) {
            return null;
        }

        return 'Error: lesson content is one long section. Organize it into 3–7 topics, each starting with a "#" heading ("###" is only for subsections), and end with a "# Key takeaways" topic. At least 2 top-level topics are required so the reading step gets a topic stepper.';
    }

    private function topicCount(?string $html): int
    {
        return (int) preg_match_all('/<h2[\s>]/i', (string) $html);
    }

    /** @return array<int, string> */
    private function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/\r\n|\r|\n/', $value) ?: [];
        }

        if (! is_array($value)) {
            return [];
        }

        $items = array_map(
            static fn (mixed $item): string => trim((string) $item),
            $value,
        );

        return array_values(array_filter($items, static fn (string $item): bool => $item !== ''));
    }

    private function estimatedMinutes(mixed $value): ?int
    {
        $minutes = (int) $value;

        return $minutes > 0 ? min($minutes, 600) : null;
    }

    private function listPreview(?array $items): string
    {
        return $items === [] || $items === null
            ? 'None'
            : Str::limit(implode(' • ', $items), 300);
    }

    private function resolveModule(Request $request, int $workspaceId): CourseModule|string
    {
        $moduleId = (int) ($request['module_id'] ?? 0);
        $moduleTitle = trim((string) ($request['module_title'] ?? ''));
        $courseId = (int) ($request['course_id'] ?? 0);
        $courseTitle = trim((string) ($request['course_title'] ?? ''));

        if ($moduleId > 0) {
            $module = CourseModule::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->whereKey($moduleId)
                ->first();

            return $module ?: 'Error: course module not found in this workspace.';
        }

        if ($moduleTitle === '') {
            return 'Error: provide module_id or module_title (with course_id/course_title if the module name is not unique).';
        }

        $query = CourseModule::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->where('title', 'like', "%{$moduleTitle}%");

        if ($courseId > 0) {
            $query->where('course_id', $courseId);
        } elseif ($courseTitle !== '') {
            $courseIds = Course::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->where('name', 'like', "%{$courseTitle}%")
                ->pluck('id');
            $query->whereIn('course_id', $courseIds);
        }

        $matches = $query->limit(5)->get();

        if ($matches->isEmpty()) {
            return "Error: no course module matches \"{$moduleTitle}\" in this workspace.";
        }

        if ($matches->count() > 1) {
            $options = $matches->map(fn (CourseModule $module) => "{$module->title} (#{$module->id})")->implode(', ');

            return "Error: multiple modules match \"{$moduleTitle}\": {$options}. Use module_id instead.";
        }

        return $matches->first();
    }

    private function resolveLesson(Request $request, int $workspaceId): Lesson|string
    {
        $lessonId = (int) ($request['lesson_id'] ?? 0);
        $lessonTitle = trim((string) ($request['lesson_title'] ?? ''));

        if ($lessonId <= 0 && $lessonTitle === '') {
            return 'Error: provide lesson_id or lesson_title.';
        }

        $query = Lesson::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->when($lessonId > 0, fn ($q) => $q->whereKey($lessonId))
            ->when($lessonId <= 0, fn ($q) => $q->where('title', 'like', "%{$lessonTitle}%"));

        $matches = $query->limit(5)->get();

        if ($matches->isEmpty()) {
            return 'Error: lesson not found in this workspace.';
        }

        if ($lessonId <= 0 && $matches->count() > 1) {
            $options = $matches->map(fn (Lesson $lesson) => "{$lesson->title} (#{$lesson->id})")->implode(', ');

            return "Error: multiple lessons match \"{$lessonTitle}\": {$options}. Use lesson_id instead.";
        }

        return $matches->first();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'operation' => $schema->string()->description('"create" or "update".')->required(),
            'module_id' => $schema->integer()->description('Target course module ID (required for create unless module_title is given).'),
            'module_title' => $schema->string()->description('Target module title (or partial), alternative to module_id.'),
            'course_id' => $schema->integer()->description('Optional course ID to disambiguate the module by title.'),
            'course_title' => $schema->string()->description('Optional course title to disambiguate the module by title.'),
            'lesson_id' => $schema->integer()->description('Lesson ID for update.'),
            'lesson_title' => $schema->string()->description('Lesson title (or partial) for update, alternative to lesson_id.'),
            'title' => $schema->string()->description('Lesson title (required for create; optional rename for update).'),
            'content' => $schema->string()->description('Lesson body content as Markdown, structured as 3–7 topics. Start every topic with "#" (it renders as an H2 and becomes one step in the student topic stepper); use "###" only for subsections inside a topic; finish with a "# Key takeaways" topic. Include at least 2 top-level topics for any lesson longer than a short note. Use bullet/numbered lists, GFM tables, fenced code blocks with a language, and "> **Tip:**" (or ":::tip … :::") callouts for tips, notes, warnings and worked examples. Never fake tables or diagrams with spaced text lines; use a table or a fenced code block.'),
            'objectives' => $schema->array()->items($schema->string())->description('3–5 short learning outcomes shown under "What You Will Learn" (e.g. "Explain how binary place value works"). Optional but expected on new lessons.'),
            'key_takeaways' => $schema->array()->items($schema->string())->description('3–5 recap points shown at the end of the lesson. Optional but expected on new lessons.'),
            'estimated_minutes' => $schema->integer()->description('Estimated minutes for the whole lesson (usually 10–20). Optional but expected on new lessons.'),
            'video_url' => $schema->string()->description('Optional video URL. Pass an empty string to clear it on update.'),
            'is_published' => $schema->boolean()->description('Whether students can see this lesson (defaults to true; set false to disable/hide the lesson).'),
            'sort_order' => $schema->integer()->description('Position within the module (defaults to the end on create).'),
            'diagrams' => $schema->array()->items(
                $schema->object([
                    'svg' => $schema->string()->description('Self-contained SVG markup (<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 380">...</svg>). No scripts, external URLs, or foreignObject.')->required(),
                    'alt' => $schema->string()->description('Accessible alt text describing the diagram.')->required(),
                    'caption' => $schema->string()->description('Optional short caption rendered below the diagram.'),
                    'after_heading' => $schema->string()->description('Optional heading text inside the lesson after which to place the diagram.'),
                ])
            )->description('Optional 1–3 visual SVG diagrams to sanitize, store on approval, and embed as <figure><img> blocks inside the lesson.'),
        ];
    }
}
