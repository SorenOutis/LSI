<?php

use App\Ai\Agents\AdminAssistantAgent;
use App\Ai\Support\AdminAssistantIntent;
use App\Ai\Support\ExamDraftPresenter;
use App\Ai\Tools\CreateExamTool;
use App\Ai\Tools\PostAnnouncementTool;
use App\Ai\Tools\UpdateExamTool;
use App\Filament\Pages\AdminAiChat;
use App\Models\ChatSession;
use App\Models\Exam;
use App\Models\ExamSubmission;
use App\Models\PendingAiAction;
use App\Models\Section;
use App\Models\Setting;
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

it('updates full ExamForm fields including ends_at, section, grading component, sets, XP rewards, and blocked students', function () {
    $admin = User::factory()->admin()->create();
    $student = User::factory()->create(['name' => 'Blocked Student']);
    $this->actingAs($admin);

    $workspaceId = app(WorkspaceContext::class)->id();
    $sectionA = Section::factory()->create([
        'workspace_id' => $workspaceId,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'name' => 'BSCS-3A',
    ]);
    $sectionB = Section::factory()->create([
        'workspace_id' => $workspaceId,
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'name' => 'STEM-12A',
    ]);
    $sectionB->users()->attach($student->id);

    (new CreateExamTool)->handle(new Request([
        'title' => 'Full Parity Draft Exam',
        'section_id' => $sectionA->id,
        'exam_date' => '2026-12-15 09:00',
        'ends_at' => '2026-12-15 11:00',
    ]));

    $action = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();
    $nonce1 = app(PendingAiActionService::class)->present($action)['nonce'];

    // Update all advanced fields + change section + update ends_at
    $res1 = $this->patchJson("/api/ai-actions/{$action->public_id}/draft", [
        'nonce' => $nonce1,
        'title' => 'Full Parity Draft Exam',
        'description' => 'Updated directions',
        'term' => 'Second Semester - 1st Quarter',
        'section_id' => $sectionB->id,
        'grading_component' => 'quarterly_assessment',
        'status' => 'published',
        'url' => 'https://example.edu/exam-guide',
        'xp_rewards_enabled' => false,
        'completion_xp' => 20,
        'on_time_xp' => 10,
        'accuracy_xp_enabled' => false,
        'sets_count' => 2,
        'set_title' => 'Version Alpha',
        'blocked_user_ids' => [$student->id],
        'duration_minutes' => 90,
        'exam_date' => '2026-12-16T08:00',
        'ends_at' => '2026-12-16T10:30',
        'questions' => [
            [
                'text' => 'What is encapsulation?',
                'type' => 'essay',
                'points' => 10,
                'grading_method' => 'manual',
            ],
        ],
    ])->assertOk();

    $draft1 = $res1->json('data.examDraft');
    expect($draft1['sectionId'])->toBe($sectionB->id)
        ->and($draft1['gradingComponent'])->toBe('quarterly_assessment')
        ->and($draft1['examStatus'])->toBe('published')
        ->and($draft1['url'])->toBe('https://example.edu/exam-guide')
        ->and($draft1['xpRewardsEnabled'])->toBeFalse()
        ->and($draft1['completionXp'])->toBe(20)
        ->and($draft1['onTimeXp'])->toBe(10)
        ->and($draft1['accuracyXpEnabled'])->toBeFalse()
        ->and($draft1['setsCount'])->toBe(2)
        ->and($draft1['setTitle'])->toBe('Version Alpha')
        ->and($draft1['blockedUserIds'])->toBe([$student->id])
        ->and($draft1['endsAtInput'])->toBe('2026-12-16T10:30');

    // Approve and confirm persisted Exam + Sets + Blocked Users
    $nonce2 = $res1->json('data.nonce');
    $this->postJson("/api/ai-actions/{$action->public_id}/approve", [
        'nonce' => $nonce2,
    ])->assertOk();

    $created = Exam::query()
        ->with(['sets', 'blockedUsers'])
        ->where('title', 'Full Parity Draft Exam')
        ->firstOrFail();

    expect($created->section_id)->toBe($sectionB->id)
        ->and($created->grading_component)->toBe('quarterly_assessment')
        ->and($created->status)->toBe('published')
        ->and($created->url)->toBe('https://example.edu/exam-guide')
        ->and($created->xp_rewards_enabled)->toBeFalse()
        ->and((int) $created->completion_xp)->toBe(20)
        ->and((int) $created->on_time_xp)->toBe(10)
        ->and($created->accuracy_xp_enabled)->toBeFalse()
        ->and($created->ends_at?->format('Y-m-d H:i'))->toBe('2026-12-16 10:30')
        ->and($created->sets)->toHaveCount(2)
        ->and($created->sets->first()->title)->toBe('Version Alpha')
        ->and($created->blockedUsers->pluck('id')->all())->toBe([$student->id]);
});

it('allows clearing ends_at back to open-ended via inline draft update', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    (new CreateExamTool)->handle(new Request([
        'title' => 'Clearable End Time Quiz',
        'exam_date' => '2026-12-20 09:00',
        'ends_at' => '2026-12-20 11:00',
    ]));

    $action = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();
    $nonce = app(PendingAiActionService::class)->present($action)['nonce'];

    $res = $this->patchJson("/api/ai-actions/{$action->public_id}/draft", [
        'nonce' => $nonce,
        'title' => 'Clearable End Time Quiz',
        'duration_minutes' => 60,
        'exam_date' => '2026-12-20T09:00',
        'ends_at' => '',
        'questions' => [],
    ])->assertOk();

    expect($res->json('data.examDraft.endsAt'))->toBeNull()
        ->and($res->json('data.examDraft.endsAtFormatted'))->toBe('Open until manually closed');
});

it('renders auto-approve toggle and ends_at preview controls on AdminAiChat', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(AdminAiChat::class)
        ->assertOk()
        ->assertSee('data-ai-auto-approve-toggle', escape: false)
        ->assertSee('Ends At')
        ->assertSee('More Exam Settings');
});

it('allows inline editing of status, grading sheet, schedule, settings, and questions after exam approval', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $workspaceId = app(WorkspaceContext::class)->id();
    $section = Section::factory()->create([
        'workspace_id' => $workspaceId,
        'name' => 'BSIT-3A',
    ]);
    $student = User::factory()->create([
        'is_admin' => false,
        'current_workspace_id' => $workspaceId,
    ]);
    $student->workspaces()->attach($workspaceId, ['role' => 'student']);
    $student->sections()->attach($section->id);

    (new CreateExamTool)->handle(new Request([
        'title' => 'Quiz: Queues',
        'exam_date' => '2026-12-10 09:00',
        'ends_at' => '2026-12-10 18:00',
        'duration_minutes' => 15,
        'status' => 'draft',
        'questions' => [
            [
                'text' => 'A queue operates on FIFO.',
                'type' => 'true_false',
                'points' => 1,
                'correct_answer' => 'True',
            ],
        ],
    ]));

    $action = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();
    $nonce = app(PendingAiActionService::class)->present($action)['nonce'];

    // Approve first (creates the draft exam in workspace, simulating Auto-approve or manual approve)
    $this->postJson("/api/ai-actions/{$action->public_id}/approve", [
        'nonce' => $nonce,
    ])->assertOk();

    $exam = Exam::query()->where('title', 'Quiz: Queues')->firstOrFail();
    expect($exam->status)->toBe('draft')
        ->and($exam->parts)->toHaveCount(1);

    // Edit EVERY field post-creation without requiring a nonce
    $patchRes = $this->patchJson("/api/ai-actions/{$action->public_id}/draft", [
        'title' => 'Quiz: Queues (Updated)',
        'description' => 'Updated directions for students.',
        'term' => 'Finals',
        'section_id' => $section->id,
        'grading_component' => 'written_work',
        'status' => 'published',
        'url' => 'https://example.edu/queues-notes',
        'xp_rewards_enabled' => true,
        'completion_xp' => 15,
        'on_time_xp' => 8,
        'accuracy_xp_enabled' => false,
        'sets_count' => 2,
        'set_title' => 'Morning Batch',
        'blocked_user_ids' => [$student->id],
        'duration_minutes' => 30,
        'exam_date' => '2026-12-12T10:00',
        'ends_at' => '2026-12-12T20:00',
        'questions' => [
            [
                'text' => 'Which method removes from the front of a queue?',
                'type' => 'identification',
                'points' => 2,
                'correct_answer' => 'dequeue',
            ],
        ],
    ])->assertOk();

    $draft = $patchRes->json('data.examDraft');
    expect($draft['status'])->toBe('executed')
        ->and($draft['hasSubmissions'])->toBeFalse()
        ->and($draft['examStatus'])->toBe('published')
        ->and($draft['gradingComponent'])->toBe('written_work')
        ->and($draft['term'])->toBe('Finals')
        ->and($draft['sectionId'])->toBe($section->id)
        ->and($draft['url'])->toBe('https://example.edu/queues-notes')
        ->and($draft['completionXp'])->toBe(15)
        ->and($draft['onTimeXp'])->toBe(8)
        ->and($draft['accuracyXpEnabled'])->toBeFalse()
        ->and($draft['setsCount'])->toBe(2)
        ->and($draft['setTitle'])->toBe('Morning Batch')
        ->and($draft['blockedUserIds'])->toBe([$student->id])
        ->and($draft['totalPoints'])->toBe(2)
        ->and($draft['questions'][0]['text'])->toBe('Which method removes from the front of a queue?');

    $exam->refresh()->load(['sets', 'parts', 'blockedUsers']);
    expect($exam->title)->toBe('Quiz: Queues (Updated)')
        ->and($exam->status)->toBe('published')
        ->and($exam->grading_component)->toBe('written_work')
        ->and($exam->term)->toBe('Finals')
        ->and($exam->section_id)->toBe($section->id)
        ->and($exam->url)->toBe('https://example.edu/queues-notes')
        ->and((int) $exam->completion_xp)->toBe(15)
        ->and((int) $exam->on_time_xp)->toBe(8)
        ->and($exam->accuracy_xp_enabled)->toBeFalse()
        ->and($exam->sets)->toHaveCount(2)
        ->and($exam->sets->first()->title)->toBe('Morning Batch')
        ->and($exam->blockedUsers->pluck('id')->all())->toBe([$student->id])
        ->and($exam->parts)->toHaveCount(1)
        ->and($exam->parts->first()->type)->toBe('identification');

    // Hydrate from live Exam on GET /api/ai-actions even if edited outside Echo
    $exam->update(['status' => 'closed']);
    $listRes = $this->getJson('/api/ai-actions')->assertOk();
    $listed = collect($listRes->json('data'))->firstWhere('id', $action->public_id);
    expect($listed['examDraft']['examStatus'])->toBe('closed');
});

it('locks executed exam questions when submissions exist while keeping status and settings editable', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $student = User::factory()->create(['is_admin' => false]);

    (new CreateExamTool)->handle(new Request([
        'title' => 'Submitted Exam',
        'exam_date' => '2026-12-10 09:00',
        'duration_minutes' => 20,
        'status' => 'published',
        'questions' => [
            [
                'text' => 'Original live question stem',
                'type' => 'true_false',
                'points' => 1,
                'correct_answer' => 'True',
            ],
        ],
    ]));

    $action = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();
    $nonce = app(PendingAiActionService::class)->present($action)['nonce'];
    $this->postJson("/api/ai-actions/{$action->public_id}/approve", ['nonce' => $nonce])->assertOk();

    $exam = Exam::query()->where('title', 'Submitted Exam')->with('parts')->firstOrFail();
    $part = $exam->parts->firstOrFail();

    ExamSubmission::query()->create([
        'user_id' => $student->id,
        'exam_id' => $exam->id,
        'exam_part_id' => $part->id,
        'answers' => [0 => 'True'],
        'status' => 'submitted',
    ]);

    $res = $this->patchJson("/api/ai-actions/{$action->public_id}/draft", [
        'title' => 'Submitted Exam',
        'status' => 'closed',
        'grading_component' => 'performance_task',
        'duration_minutes' => 25,
        'exam_date' => '2026-12-10T09:00',
        'ends_at' => '2026-12-11T09:00',
        'questions' => [
            [
                'text' => 'Should NOT overwrite live submitted question',
                'type' => 'essay',
                'points' => 10,
            ],
        ],
    ])->assertOk();

    expect($res->json('data.examDraft.hasSubmissions'))->toBeTrue()
        ->and($res->json('data.examDraft.examStatus'))->toBe('closed')
        ->and($res->json('data.examDraft.gradingComponent'))->toBe('performance_task')
        ->and($res->json('data.examDraft.questions.0.text'))->toBe('Original live question stem');
});

it('supports all six question types across draft creation, inline edits, and approval', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $result = (new CreateExamTool)->handle(new Request([
        'title' => 'All Six Question Types Exam',
        'exam_date' => '2026-12-22 09:00',
        'duration_minutes' => 90,
        'questions' => [
            [
                'text' => 'What does FIFO stand for?',
                'type' => 'multiple_choice',
                'points' => 1,
                'options' => [
                    ['text' => 'First In, First Out', 'is_correct' => true],
                    ['text' => 'Fast In, Fast Out', 'is_correct' => false],
                ],
            ],
            [
                'text' => 'A stack uses LIFO order.',
                'type' => 'true_false',
                'points' => 1,
                'correct_answer' => 'True',
            ],
            [
                'text' => 'Which keyword exits a loop early?',
                'type' => 'identification',
                'points' => 2,
                'correct_answer' => 'break',
                'accepted_answers' => [
                    ['answer' => 'break statement'],
                ],
            ],
            [
                'text' => 'Name two linear data structures.',
                'type' => 'enumeration',
                'enumeration_items' => [
                    ['answer' => 'Array', 'points' => 1],
                    ['answer' => 'Linked List', 'points' => 2],
                ],
            ],
            [
                'text' => 'Match each complexity with its algorithm.',
                'type' => 'matching',
                'matching_items' => [
                    ['prompt' => 'Binary Search', 'answer' => 'O(log n)', 'points' => 2],
                    ['prompt' => 'Linear Search', 'answer' => 'O(n)', 'points' => 1],
                ],
            ],
            [
                'text' => 'Compare arrays and linked lists.',
                'type' => 'essay',
                'points' => 5,
                'grading_method' => 'manual',
                'correct_answer' => 'Discuss memory layout and insertion cost.',
            ],
        ],
    ]));

    expect($result)->toContain('PENDING HUMAN APPROVAL');

    $action = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();
    $nonce = app(PendingAiActionService::class)->present($action)['nonce'];

    // Edit enumeration & matching inline before approving
    $patch = $this->patchJson("/api/ai-actions/{$action->public_id}/draft", [
        'nonce' => $nonce,
        'title' => 'All Six Question Types Exam',
        'duration_minutes' => 90,
        'exam_date' => '2026-12-22T09:00',
        'questions' => [
            [
                'text' => 'What does FIFO stand for?',
                'type' => 'multiple_choice',
                'points' => 1,
                'options' => [
                    ['text' => 'First In, First Out', 'is_correct' => true],
                    ['text' => 'Fast In, Fast Out', 'is_correct' => false],
                ],
            ],
            [
                'text' => 'A stack uses LIFO order.',
                'type' => 'true_false',
                'points' => 1,
                'options' => [
                    ['text' => 'True', 'is_correct' => true],
                    ['text' => 'False', 'is_correct' => false],
                ],
            ],
            [
                'text' => 'Which keyword exits a loop early?',
                'type' => 'identification',
                'points' => 2,
                'correct_answer' => 'break',
                'accepted_answers' => [
                    ['answer' => 'break statement'],
                    ['answer' => 'break;'],
                ],
            ],
            [
                'text' => 'Name two linear data structures.',
                'type' => 'enumeration',
                'points' => 3,
                'enumeration_items' => [
                    ['answer' => 'Array', 'points' => 1],
                    ['answer' => 'Queue', 'points' => 2],
                ],
            ],
            [
                'text' => 'Match each complexity with its algorithm.',
                'type' => 'matching',
                'points' => 3,
                'matching_items' => [
                    ['prompt' => 'Binary Search', 'answer' => 'O(log n)', 'points' => 2],
                    ['prompt' => 'Hash Lookup', 'answer' => 'O(1)', 'points' => 1],
                ],
            ],
            [
                'text' => 'Compare arrays and linked lists.',
                'type' => 'essay',
                'points' => 5,
                'grading_method' => 'manual',
                'correct_answer' => 'Discuss memory layout and insertion cost.',
            ],
        ],
    ])->assertOk();

    expect($patch->json('data.examDraft.questionCount'))->toBe(6)
        ->and($patch->json('data.examDraft.totalPoints'))->toBe(15)
        ->and($patch->json('data.examDraft.questions.2.accepted_answers'))->toHaveCount(2)
        ->and($patch->json('data.examDraft.questions.3.enumeration_items.1.answer'))->toBe('Queue')
        ->and($patch->json('data.examDraft.questions.4.matching_items.1.answer'))->toBe('O(1)');

    $this->postJson("/api/ai-actions/{$action->public_id}/approve", [
        'nonce' => $patch->json('data.nonce'),
    ])->assertOk();

    $exam = Exam::query()->where('title', 'All Six Question Types Exam')->with('parts')->firstOrFail();
    expect($exam->parts)->toHaveCount(6)
        ->and((float) $exam->parts->sum(fn ($part) => $part->totalPoints()))->toBe(15.0);
});

it('supersedes pending draft when revising in chat and updates live exam via UpdateExamTool', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $workspaceId = app(WorkspaceContext::class)->id();
    $session = ChatSession::query()->create([
        'user_id' => $admin->id,
        'workspace_id' => $workspaceId,
        'title' => 'Follow-up Exam Edit Session',
    ]);

    // 1. Initial pending create_exam draft via chat tool
    $tool1 = new CreateExamTool(chatSessionId: $session->id);
    $tool1->handle(new Request([
        'title' => 'Queues Quiz',
        'exam_date' => '2026-12-23 09:00',
        'questions' => [
            ['text' => 'Original Q1 true/false', 'type' => 'true_false', 'points' => 1, 'correct_answer' => 'True'],
        ],
    ]));

    $firstAction = PendingAiAction::query()->latest('id')->firstOrFail();

    // 2. Follow-up revision on still-pending draft via replaces_action_id
    $tool2 = new CreateExamTool(chatSessionId: $session->id);
    $tool2->handle(new Request([
        'title' => 'Queues Quiz',
        'replaces_action_id' => $firstAction->public_id,
        'exam_date' => '2026-12-23 09:00',
        'questions' => [
            [
                'text' => 'Which end removes an item from a queue?',
                'type' => 'multiple_choice',
                'points' => 2,
                'options' => [
                    ['text' => 'Front', 'is_correct' => true],
                    ['text' => 'Middle', 'is_correct' => false],
                ],
            ],
        ],
    ]));

    $secondAction = PendingAiAction::query()->latest('id')->firstOrFail();
    expect($firstAction->refresh()->status)->toBe(PendingAiAction::STATUS_REJECTED)
        ->and($secondAction->public_id)->not->toBe($firstAction->public_id)
        ->and($secondAction->preview['revision'])->toBe(2);

    // Approve the revised draft so a workspace Exam exists
    $nonce2 = app(PendingAiActionService::class)->present($secondAction)['nonce'];
    $this->postJson("/api/ai-actions/{$secondAction->public_id}/approve", ['nonce' => $nonce2])->assertOk();
    $exam = Exam::query()->where('title', 'Queues Quiz')->firstOrFail();

    // 3. Follow-up chat edit via UpdateExamTool changing Q1 and adding another type
    $updateRes = (new UpdateExamTool(chatSessionId: $session->id))->handle(new Request([
        'exam_id' => $exam->id,
        'status' => 'published',
        'questions' => [
            [
                'text' => 'Updated Q1: What order does a queue follow?',
                'type' => 'multiple_choice',
                'points' => 2,
                'options' => [
                    ['text' => 'FIFO', 'is_correct' => true],
                    ['text' => 'LIFO', 'is_correct' => false],
                ],
            ],
            [
                'text' => 'List the two core queue operations.',
                'type' => 'enumeration',
                'enumeration_items' => [
                    ['answer' => 'enqueue', 'points' => 1],
                    ['answer' => 'dequeue', 'points' => 1],
                ],
            ],
        ],
    ]));

    expect($updateRes)->toContain('PENDING HUMAN APPROVAL')
        ->and($updateRes)->toContain('questions_attached: 2');

    $updateAction = PendingAiAction::query()->where('action_type', 'update_exam')->latest('id')->firstOrFail();
    $presentedUpdate = ExamDraftPresenter::present($updateAction);
    expect($presentedUpdate['actionType'])->toBe('update_exam')
        ->and($presentedUpdate['targetExamId'])->toBe($exam->id)
        ->and($presentedUpdate['examStatus'])->toBe('published')
        ->and($presentedUpdate['questionCount'])->toBe(2)
        ->and($presentedUpdate['questions'][0]['text'])->toBe('Updated Q1: What order does a queue follow?')
        ->and($presentedUpdate['questions'][1]['type'])->toBe('enumeration');

    $updateNonce = app(PendingAiActionService::class)->present($updateAction)['nonce'];
    $this->postJson("/api/ai-actions/{$updateAction->public_id}/approve", ['nonce' => $updateNonce])->assertOk();

    $exam->refresh()->load('parts');
    expect($exam->status)->toBe('published')
        ->and($exam->parts)->toHaveCount(2)
        ->and((float) $exam->parts->sum(fn ($part) => $part->totalPoints()))->toBe(4.0);
});

it('mounts EXAMS intent and injects active session exam snapshot for follow-up chat turns', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $workspaceId = app(WorkspaceContext::class)->id();
    $session = ChatSession::query()->create([
        'user_id' => $admin->id,
        'workspace_id' => $workspaceId,
        'title' => 'Queues Session',
    ]);

    (new CreateExamTool(chatSessionId: $session->id))->handle(new Request([
        'title' => 'Session Context Quiz',
        'exam_date' => '2026-12-24 09:00',
        'questions' => [
            ['text' => 'Q1 FIFO check', 'type' => 'true_false', 'points' => 1, 'correct_answer' => 'True'],
        ],
    ]));

    $action = PendingAiAction::query()->latest('id')->firstOrFail();
    $nonce = app(PendingAiActionService::class)->present($action)['nonce'];
    $this->postJson("/api/ai-actions/{$action->public_id}/approve", ['nonce' => $nonce])->assertOk();

    expect(AdminAssistantIntent::detect('change number 1 into multiple choice'))
        ->toContain(AdminAssistantIntent::EXAMS);

    Setting::setGlobal('ai_provider', 'groq');
    Setting::setGlobal('groq_api_key', 'test-groq-key');
    AdminAssistantAgent::fake(['Updated Q1 cleanly.']);

    $this->postJson("/api/chats/{$session->uuid}/messages", [
        'message' => 'change the question in number 1 into multiple choice',
    ])->assertOk();

    AdminAssistantAgent::assertPrompted(function ($prompt): bool {
        $toolNames = collect($prompt->agent->tools())->map->name()->all();

        return str_contains((string) $prompt->agent->instructions(), '=== ACTIVE SESSION EXAM ===')
            && str_contains((string) $prompt->agent->instructions(), 'Session Context Quiz')
            && str_contains((string) $prompt->agent->instructions(), 'Q1 FIFO check')
            && in_array('update_exam', $toolNames, true);
    });
});
