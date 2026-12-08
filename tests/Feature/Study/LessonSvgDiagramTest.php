<?php

use App\Ai\Tools\CreateStudyDeckTool;
use App\Ai\Tools\ManageLessonTool;
use App\Enums\LessonItemType;
use App\Filament\Resources\Lessons\Pages\EditLesson;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\PendingAiAction;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AiActionExecutor;
use App\Services\SvgDiagramService;
use App\Support\WorkspaceContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request as AiToolRequest;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('sanitizes SVG diagrams by stripping scripts, event handlers, foreignObject, and external references', function (): void {
    $service = app(SvgDiagramService::class);

    $dirty = <<<'SVG'
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 200" onload="alert(1)">
            <defs>
                <style>
                    @import url("https://evil.test/x.css");
                    .box { fill: #eef2ff; background: url(https://evil.test/bg.png); }
                </style>
            </defs>
            <script>alert('xss')</script>
            <foreignObject width="100" height="100"><body xmlns="http://www.w3.org/1999/xhtml"><script>bad()</script></body></foreignObject>
            <rect x="10" y="10" width="120" height="60" class="box" onclick="steal()" />
            <use href="https://evil.test/sprite.svg#x" />
            <text x="20" y="45">Safe Label</text>
        </svg>
        SVG;

    $clean = $service->sanitize($dirty);

    expect($clean)->not->toBeNull()
        ->and($clean)->toContain('<rect')
        ->and($clean)->toContain('Safe Label')
        ->and($clean)->not->toContain('<script')
        ->and($clean)->not->toContain('foreignObject')
        ->and($clean)->not->toContain('onload')
        ->and($clean)->not->toContain('onclick')
        ->and($clean)->not->toContain('evil.test');

    // Reject DOCTYPE / ENTITY (XXE defense) and non-SVG roots.
    expect($service->sanitize('<!DOCTYPE svg [<!ENTITY xxe "bad">]><svg></svg>'))->toBeNull()
        ->and($service->sanitize('<div>not an svg</div>'))->toBeNull();
});

it('lets Echo stage and approve a lesson with sanitized SVG diagrams via ManageLessonTool', function (): void {
    Storage::fake('public');

    $workspace = Workspace::factory()->create();
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $course = Course::factory()->forWorkspace($workspace)->create();
    $module = CourseModule::factory()->forCourse($course)->create(['workspace_id' => $workspace->id]);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);

    $tool = new ManageLessonTool;
    $svg = '<svg viewBox="0 0 400 160" onload="alert(1)"><rect x="10" y="10" width="380" height="140" fill="#eef2ff"/><text x="200" y="85" text-anchor="middle">Recursion Stack</text></svg>';

    $result = (string) $tool->handle(new AiToolRequest([
        'operation' => 'create',
        'module_id' => $module->id,
        'title' => 'Recursion and the Call Stack',
        'content' => "# How recursion works\n\nA recursive function solves a problem by calling itself on a smaller input.\n\n# Key takeaways\n\n- Always define a base case.",
        'objectives' => ['Trace a recursive call stack'],
        'key_takeaways' => ['Every recursive function needs a base case'],
        'estimated_minutes' => 15,
        'diagrams' => [
            [
                'svg' => $svg,
                'alt' => 'Diagram of recursive stack frames',
                'caption' => 'Each recursive call pushes a new frame onto the stack.',
                'after_heading' => 'How recursion works',
            ],
        ],
    ]));

    expect($result)->toContain('PENDING HUMAN APPROVAL');

    // File must NOT be written until the admin approves the staged action.
    expect(Storage::disk('public')->allFiles('lesson-diagrams'))->toBe([]);

    $action = PendingAiAction::query()->where('action_type', 'manage_lesson')->latest('id')->firstOrFail();

    app(AiActionExecutor::class)->prepare($action)();

    $lesson = Lesson::withoutGlobalScopes()->where('title', 'Recursion and the Call Stack')->firstOrFail();
    $storedFiles = Storage::disk('public')->allFiles('lesson-diagrams');

    expect($storedFiles)->toHaveCount(1)
        ->and($lesson->content)->toContain('<figure>')
        ->and($lesson->content)->toContain('/storage/'.$storedFiles[0])
        ->and($lesson->content)->toContain('Each recursive call pushes a new frame onto the stack.')
        ->and(Storage::disk('public')->get($storedFiles[0]))->not->toContain('onload');

    $readingItem = LessonItem::withoutGlobalScopes()
        ->where('lesson_id', $lesson->id)
        ->where('type', LessonItemType::Reading)
        ->first();

    expect($readingItem?->body)->toContain('/storage/'.$storedFiles[0]);

    // Updating an existing lesson with ONLY a diagram also works.
    $updateResult = (string) $tool->handle(new AiToolRequest([
        'operation' => 'update',
        'lesson_id' => $lesson->id,
        'diagrams' => [
            [
                'svg' => '<svg viewBox="0 0 200 100"><circle cx="100" cy="50" r="40"/></svg>',
                'alt' => 'Base case diagram',
                'after_heading' => 'Key takeaways',
            ],
        ],
    ]));

    expect($updateResult)->toContain('PENDING HUMAN APPROVAL');
    $updateAction = PendingAiAction::query()->where('action_type', 'manage_lesson')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($updateAction)();

    expect(Storage::disk('public')->allFiles('lesson-diagrams'))->toHaveCount(2);
    expect($lesson->fresh()->content)->toContain('Base case diagram');
});

it('lets admins insert a sanitized SVG diagram from the Filament EditLesson header action', function (): void {
    Storage::fake('public');

    $workspace = Workspace::factory()->create();
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $course = Course::factory()->forWorkspace($workspace)->create();
    $module = CourseModule::factory()->forCourse($course)->create(['workspace_id' => $workspace->id]);
    $lesson = Lesson::factory()->forModule($module)->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $admin->id,
        'title' => 'Graph Traversal Basics',
        'content' => '<h2 id="bfs">Breadth-First Search</h2><p>BFS explores neighbours level by level using a queue.</p>',
    ]);
    LessonItem::syncReadingItem($lesson);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(EditLesson::class, ['record' => $lesson->getRouteKey()])
        ->callAction('insertDiagram', [
            'svg_markup' => '<svg viewBox="0 0 300 120"><script>alert(1)</script><rect width="300" height="120" fill="#f8fafc"/><text x="150" y="65" text-anchor="middle">BFS Queue</text></svg>',
            'alt' => 'BFS level order queue diagram',
            'caption' => 'Nodes are visited in FIFO queue order.',
            'after_heading' => 'Breadth-First Search',
        ])
        ->assertNotified('Diagram inserted');

    $storedFiles = Storage::disk('public')->allFiles('lesson-diagrams');

    expect($storedFiles)->toHaveCount(1)
        ->and(Storage::disk('public')->get($storedFiles[0]))->not->toContain('<script')
        ->and($lesson->fresh()->content)->toContain('/storage/'.$storedFiles[0])
        ->and($lesson->fresh()->content)->toContain('Nodes are visited in FIFO queue order.');

    $readingItem = LessonItem::withoutGlobalScopes()
        ->where('lesson_id', $lesson->id)
        ->where('type', LessonItemType::Reading)
        ->first();

    expect($readingItem?->body)->toContain('/storage/'.$storedFiles[0]);
});

it('lets Echo create a study deck with sanitized SVG diagrams on individual cards', function (): void {
    Storage::fake('public');

    $workspace = Workspace::factory()->create();
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);

    $tool = new CreateStudyDeckTool;
    $result = (string) $tool->handle(new AiToolRequest([
        'title' => 'Visual Data Structures',
        'subject' => 'Computer Science',
        'status' => 'published',
        'cards' => [
            [
                'type' => 'basic',
                'front' => 'Which data structure is illustrated below?',
                'back' => 'A singly linked list.',
                'diagram_svg' => '<svg viewBox="0 0 320 90" onload="alert(1)"><script>evil()</script><rect x="10" y="20" width="60" height="40"/><text x="40" y="45">A</text></svg>',
                'image_alt' => 'Node A pointing to Node B',
            ],
        ],
    ]));

    expect($result)->toContain('PENDING HUMAN APPROVAL');
    expect(Storage::disk('public')->allFiles('study-card-diagrams'))->toBe([]);

    $action = PendingAiAction::query()->where('action_type', 'create_study_deck')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($action)();

    $deck = StudyDeck::withoutGlobalScopes()->where('title', 'Visual Data Structures')->firstOrFail();
    /** @var StudyCard $card */
    $card = $deck->cards()->firstOrFail();
    $storedFiles = Storage::disk('public')->allFiles('study-card-diagrams');

    expect($storedFiles)->toHaveCount(1)
        ->and($card->image_path)->toBe($storedFiles[0])
        ->and($card->imageUrl())->toBe('/storage/'.$storedFiles[0])
        ->and($card->image_alt)->toBe('Node A pointing to Node B')
        ->and(Storage::disk('public')->get($storedFiles[0]))->not->toContain('<script')
        ->and(Storage::disk('public')->get($storedFiles[0]))->not->toContain('onload');
});
