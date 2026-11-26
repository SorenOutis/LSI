<?php

use App\Ai\Tools\CreateExamTool;
use App\Ai\Tools\PostAnnouncementTool;
use App\Filament\Pages\AdminAiChat;
use App\Models\Exam;
use App\Models\PendingAiAction;
use App\Models\Section;
use App\Models\User;
use App\Services\PendingAiActionService;
use App\Support\WorkspaceContext;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;

it('presents structured examDraft metadata including normalized true_false choices and partGroups', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $workspaceId = app(WorkspaceContext::class)->id();
    $section = Section::factory()->create([
        'workspace_id' => $workspaceId,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'name' => 'BSCS-2A',
    ]);

    $tool = new CreateExamTool;
    $result = (string) $tool->handle(new Request([
        'title' => 'Midterm Data Structures Quiz',
        'description' => 'Answer carefully.',
        'duration_minutes' => 45,
        'section_id' => $section->id,
        'questions' => [
            [
                'text' => 'Which structure operates in FIFO order?',
                'type' => 'multiple_choice',
                'points' => 2,
                'options' => [
                    ['text' => 'Stack', 'is_correct' => false],
                    ['text' => 'Queue', 'is_correct' => true],
                ],
            ],
            [
                'text' => 'Binary search requires a sorted array.',
                'type' => 'true_false',
                'points' => 1,
                'correct_answer' => 'True',
            ],
            [
                'text' => 'Compare BFS and DFS traversal strategies.',
                'type' => 'essay',
                'points' => 5,
            ],
        ],
    ]));

    expect($result)->toContain('PENDING HUMAN APPROVAL');

    $action = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();
    $presented = app(PendingAiActionService::class)->present($action);

    expect($presented['examDraft'])->toBeArray()
        ->and($presented['examDraft']['revision'])->toBe(1)
        ->and($presented['examDraft']['title'])->toBe('Midterm Data Structures Quiz')
        ->and($presented['examDraft']['term'])->toBe('Midterm')
        ->and($presented['examDraft']['durationMinutes'])->toBe(45)
        ->and($presented['examDraft']['questionCount'])->toBe(3)
        ->and($presented['examDraft']['totalPoints'])->toBe(8)
        ->and($presented['examDraft']['questions'][1]['options'])->toBe([
            ['text' => 'True', 'is_correct' => true],
            ['text' => 'False', 'is_correct' => false],
        ])
        ->and($presented['examDraft']['questions'][2]['grading_method'])->toBe('ai')
        ->and(collect($presented['examDraft']['partGroups'])->pluck('title')->all())->toBe([
            'Part 1: Multiple Choice',
            'Part 2: True/False',
            'Part 3: Essay',
        ]);
});

it('returns null examDraft for non-exam staged actions', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $tool = new PostAnnouncementTool;
    $tool->handle(new Request([
        'title' => 'Holiday Notice',
        'description' => 'No classes tomorrow.',
    ]));

    $action = PendingAiAction::query()->where('action_type', 'post_announcement')->firstOrFail();
    $presented = app(PendingAiActionService::class)->present($action);

    expect($presented['examDraft'])->toBeNull();
});

it('updates staged exam draft inline, rotates nonce and payload hash, and saves edited questions on approval', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $workspaceId = app(WorkspaceContext::class)->id();
    $section = Section::factory()->create([
        'workspace_id' => $workspaceId,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'name' => 'BSIT-1B',
    ]);

    $tool = new CreateExamTool;
    $tool->handle(new Request([
        'title' => 'Prelim Operating Systems',
        'duration_minutes' => 30,
        'section_id' => $section->id,
        'questions' => [
            [
                'text' => 'Initial MC question?',
                'type' => 'multiple_choice',
                'points' => 1,
                'options' => [
                    ['text' => 'Choice A', 'is_correct' => true],
                    ['text' => 'Choice B', 'is_correct' => false],
                ],
            ],
        ],
    ]));

    $action = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();
    $originalNonce = app(PendingAiActionService::class)->present($action)['nonce'];

    $updateResponse = $this->patchJson("/api/ai-actions/{$action->public_id}/draft", [
        'nonce' => $originalNonce,
        'title' => 'Prelim Operating Systems (Revised)',
        'description' => 'Updated directions for Section BSIT-1B.',
        'term' => 'Prelim',
        'duration_minutes' => 50,
        'exam_date' => '2026-12-10T09:00',
        'ends_at' => '2026-12-10T10:30',
        'questions' => [
            [
                'text' => 'What manages CPU scheduling in an OS?',
                'type' => 'multiple_choice',
                'points' => 2,
                'options' => [
                    ['text' => 'Spreadsheet', 'is_correct' => false],
                    ['text' => 'Kernel Scheduler', 'is_correct' => true],
                ],
            ],
            [
                'text' => 'A process owns its own virtual address space.',
                'type' => 'true_false',
                'points' => 2,
                'options' => [
                    ['text' => 'True', 'is_correct' => true],
                    ['text' => 'False', 'is_correct' => false],
                ],
            ],
            [
                'text' => 'Name the memory region where dynamic allocations live.',
                'type' => 'identification',
                'points' => 3,
                'correct_answer' => 'Heap',
            ],
        ],
    ])->assertOk();

    $updatedData = $updateResponse->json('data');
    $rotatedNonce = $updatedData['nonce'];

    expect($updatedData['examDraft']['revision'])->toBe(2)
        ->and($updatedData['examDraft']['title'])->toBe('Prelim Operating Systems (Revised)')
        ->and($updatedData['examDraft']['questionCount'])->toBe(3)
        ->and($updatedData['examDraft']['totalPoints'])->toBe(7)
        ->and($rotatedNonce)->toBeString()->toHaveLength(64)
        ->and($rotatedNonce)->not->toBe($originalNonce);

    // Stale pre-edit nonce must be rejected cleanly
    $this->postJson("/api/ai-actions/{$action->public_id}/approve", [
        'nonce' => $originalNonce,
    ])->assertStatus(403);

    // Rotated nonce executes and creates the revised Exam + ExamParts + editorUrl
    $approveResponse = $this->postJson("/api/ai-actions/{$action->public_id}/approve", [
        'nonce' => $rotatedNonce,
    ])->assertOk();

    $executedData = $approveResponse->json('data');
    $createdExam = Exam::query()
        ->with('parts')
        ->where('title', 'Prelim Operating Systems (Revised)')
        ->firstOrFail();

    expect($executedData['status'])->toBe(PendingAiAction::STATUS_EXECUTED)
        ->and($executedData['examDraft']['createdExamId'])->toBe($createdExam->id)
        ->and($executedData['examDraft']['editorUrl'])->toContain("/admin/exams/{$createdExam->id}/edit")
        ->and($createdExam->duration_minutes)->toBe(50)
        ->and($createdExam->parts)->toHaveCount(3)
        ->and($createdExam->parts->first()->questions[0]['text'])->toBe('What manages CPU scheduling in an OS?');
});

it('enforces authorization, action-type, and validation boundaries on draft updates', function () {
    $owner = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $student = User::factory()->create();

    $this->actingAs($owner);

    (new CreateExamTool)->handle(new Request([
        'title' => 'Guard Check Quiz',
    ]));
    (new PostAnnouncementTool)->handle(new Request([
        'title' => 'Guard Announcement',
        'description' => 'Hello',
    ]));

    $examAction = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();
    $announcementAction = PendingAiAction::query()->where('action_type', 'post_announcement')->firstOrFail();

    $examNonce = app(PendingAiActionService::class)->present($examAction)['nonce'];
    $announcementNonce = app(PendingAiActionService::class)->present($announcementAction)['nonce'];

    // Non-exam action cannot use exam draft editor endpoint
    $this->patchJson("/api/ai-actions/{$announcementAction->public_id}/draft", [
        'nonce' => $announcementNonce,
        'title' => 'Should fail',
        'duration_minutes' => 30,
        'questions' => [],
    ])->assertStatus(422);

    // Invalid schedule (ends_at before exam_date) rejected
    $this->patchJson("/api/ai-actions/{$examAction->public_id}/draft", [
        'nonce' => $examNonce,
        'title' => 'Guard Check Quiz',
        'duration_minutes' => 30,
        'exam_date' => '2026-12-10T10:00',
        'ends_at' => '2026-12-10T09:00',
        'questions' => [],
    ])->assertStatus(422);

    // Another admin cannot mutate owner's staged draft
    $this->actingAs($otherAdmin);
    $this->patchJson("/api/ai-actions/{$examAction->public_id}/draft", [
        'nonce' => $examNonce,
        'title' => 'Hijacked',
        'duration_minutes' => 30,
        'questions' => [],
    ])->assertStatus(404);

    // Non-admin student is rejected without leaking action existence
    $this->actingAs($student);
    $this->patchJson("/api/ai-actions/{$examAction->public_id}/draft", [
        'nonce' => $examNonce,
        'title' => 'Unauthorized',
        'duration_minutes' => 30,
        'questions' => [],
    ])->assertStatus(404);
});

it('renders the exam preview canvas markup on AdminAiChat', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(AdminAiChat::class)
        ->assertOk()
        ->assertSee('data-ai-exam-preview')
        ->assertSee('data-ai-exam-artifact-card')
        ->assertSee('data-ai-exam-student-view');
});

it('exposes typed JsonSchema items on CreateExamTool and decodes JSON-stringified questions', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $tool = new CreateExamTool;
    $schema = (new ObjectSchema($tool->schema(new JsonSchemaTypeFactory)))->toSchema();

    expect($schema['properties']['questions']['type'] ?? null)->toBe('array')
        ->and($schema['properties']['questions']['items']['type'] ?? null)->toBe('object')
        ->and($schema['properties']['questions']['items']['properties']['options']['items']['type'] ?? null)->toBe('object');

    $jsonResult = (string) $tool->handle(new Request([
        'title' => 'Stringified Questions Quiz',
        'questions' => json_encode([
            [
                'text' => 'What is 2 + 2?',
                'type' => 'multiple_choice',
                'points' => 1,
                'options' => [
                    ['text' => '3', 'is_correct' => false],
                    ['text' => '4', 'is_correct' => true],
                ],
            ],
        ], JSON_THROW_ON_ERROR),
    ]));

    expect($jsonResult)->toContain('questions_attached: 1.');

    $emptyResult = (string) $tool->handle(new Request([
        'title' => 'Metadata Only Quiz',
    ]));

    expect($emptyResult)->toContain('questions_attached: 0');
});
