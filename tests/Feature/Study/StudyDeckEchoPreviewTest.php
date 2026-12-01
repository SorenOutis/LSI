<?php

use App\Ai\Support\AdminAssistantIntent;
use App\Ai\Support\StudyDeckDraftPresenter;
use App\Ai\Tools\CreateStudyDeckTool;
use App\Ai\Tools\DeleteStudyDeckTool;
use App\Ai\Tools\StudyDecksAdminTool;
use App\Ai\Tools\UpdateStudyDeckTool;
use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Models\ChatSession;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\PendingAiAction;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ChatService;
use App\Services\PendingAiActionService;
use App\Support\WorkspaceContext;
use Laravel\Ai\Tools\Request;

beforeEach(function () {
    $this->workspace = Workspace::factory()->create();
    $this->admin = User::factory()->admin()->create([
        'current_workspace_id' => $this->workspace->id,
    ]);
    $this->workspace->users()->attach($this->admin->id, ['role' => Workspace::ROLE_OWNER]);
    $this->section = Section::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'BSCS-3A']);

    $this->actingAs($this->admin);
    app(WorkspaceContext::class)->set($this->workspace->id);
});

it('routes study deck and flashcard prompts to STUDY intent without misrouting to conversational or export', function () {
    expect(AdminAssistantIntent::detect('Create a study deck with 5 flashcards about TCP/IP'))
        ->toContain(AdminAssistantIntent::STUDY)
        ->not->toContain(AdminAssistantIntent::EXPORT);

    expect(AdminAssistantIntent::detect('flashcards'))
        ->toBe([AdminAssistantIntent::STUDY]);

    expect(AdminAssistantIntent::isConversational('study deck'))->toBeFalse();
});

it('lists workspace study decks and returns single-deck analytics via study_decks_admin', function () {
    $deck = StudyDeck::factory()->create([
        'workspace_id' => $this->workspace->id,
        'admin_id' => $this->admin->id,
        'title' => 'Networking Fundamentals',
        'subject' => 'Networking',
        'status' => StudyDeckStatus::Published,
    ]);
    $deck->sections()->sync([$this->section->id]);
    StudyCard::factory()->create([
        'study_deck_id' => $deck->id,
        'type' => StudyCardType::MultipleChoice,
        'front' => 'Which layer routes packets?',
        'back' => 'Network Layer',
        'options' => [
            ['label' => 'A', 'text' => 'Network Layer', 'is_correct' => true],
            ['label' => 'B', 'text' => 'Physical Layer', 'is_correct' => false],
        ],
        'answer_text' => 'A',
    ]);

    $otherWorkspace = Workspace::factory()->create();
    StudyDeck::factory()->create([
        'workspace_id' => $otherWorkspace->id,
        'title' => 'Hidden Other Workspace Deck',
    ]);

    $tool = new StudyDecksAdminTool;
    $listJson = json_decode((string) $tool->handle(new Request([])), true);

    expect($listJson['total'])->toBe(1)
        ->and($listJson['decks'][0]['title'])->toBe('Networking Fundamentals')
        ->and($listJson['decks'][0]['cards_count'])->toBe(1)
        ->and($listJson['decks'][0]['practice_cards_count'])->toBe(1);

    $detailJson = json_decode((string) $tool->handle(new Request(['deck_id' => $deck->id])), true);
    expect($detailJson['deck']['id'])->toBe($deck->id)
        ->and($detailJson['cards'])->toHaveCount(1)
        ->and($detailJson['analytics'])->toHaveKeys(['learners', 'reviews', 'again_rate_percent', 'completion_rate_percent']);
});

it('stages create_study_deck with studyDeckDraft preview, supports inline PATCH edits, executes, and preserves card IDs on post-approval edits', function () {
    $session = ChatSession::create(['user_id' => $this->admin->id, 'title' => 'Study deck test']);
    $tool = new CreateStudyDeckTool(chatSessionId: $session->id);

    $reply = (string) $tool->handle(new Request([
        'title' => 'HTTP & DNS Essentials',
        'subject' => 'Web Systems',
        'status' => 'draft',
        'section_ids' => [$this->section->id],
        'cards' => [
            [
                'type' => 'cloze',
                'front' => 'HTTP runs on port {{80}} by default.',
                'explanation' => 'HTTPS uses port 443.',
            ],
            [
                'type' => 'multiple_choice',
                'front' => 'Which protocol resolves hostnames to IP addresses?',
                'options' => [
                    ['text' => 'DNS', 'is_correct' => true],
                    ['text' => 'SMTP', 'is_correct' => false],
                ],
            ],
            [
                'type' => 'identification',
                'front' => 'What does HTTP stand for?',
                'answer_text' => 'Hypertext Transfer Protocol',
            ],
        ],
    ]));

    expect($reply)->toContain('PENDING HUMAN APPROVAL')
        ->toContain('Study Deck Preview');

    $action = PendingAiAction::query()->latest('id')->firstOrFail();
    $dto = app(PendingAiActionService::class)->present($action);

    expect($dto['studyDeckDraft'])->not->toBeNull()
        ->and($dto['studyDeckDraft']['cardCount'])->toBe(3)
        ->and($dto['studyDeckDraft']['practiceCardCount'])->toBe(2)
        ->and($dto['studyDeckDraft']['cards'][0]['front'])->toBe('HTTP runs on port {{c1::80}} by default.')
        ->and($dto['studyDeckDraft']['cards'][0]['promptPreview'])->toBe('HTTP runs on port [...] by default.');

    // Inline PATCH while pending
    $patchRes = $this->patchJson("/api/ai-actions/{$action->public_id}/study-deck-draft", [
        'nonce' => $dto['nonce'],
        'title' => 'HTTP & DNS Essentials (Revised)',
        'subject' => 'Web Systems',
        'status' => 'published',
        'section_ids' => [$this->section->id],
        'new_cards_per_day' => 15,
        'reviews_per_day' => 80,
        'cards' => [
            [
                'type' => 'cloze',
                'front' => 'HTTPS runs on port {{c1::443}} by default.',
                'explanation' => 'TLS-encrypted HTTP.',
            ],
            [
                'type' => 'true_false',
                'front' => 'DNS translates domain names to IP addresses.',
                'answer_text' => 'True',
            ],
        ],
    ])->assertOk();

    $patched = $patchRes->json('data');
    expect($patched['studyDeckDraft']['revision'])->toBe(2)
        ->and($patched['studyDeckDraft']['title'])->toBe('HTTP & DNS Essentials (Revised)')
        ->and($patched['studyDeckDraft']['deckStatus'])->toBe('published')
        ->and($patched['studyDeckDraft']['cardCount'])->toBe(2);

    // Approve & Execute using rotated nonce
    $approveRes = $this->postJson("/api/ai-actions/{$action->public_id}/approve", [
        'nonce' => $patched['nonce'],
    ])->assertOk();

    $executed = $approveRes->json('data');
    $createdDeckId = $executed['studyDeckDraft']['createdDeckId'];
    expect($executed['status'])->toBe('executed')
        ->and($createdDeckId)->toBeGreaterThan(0)
        ->and($executed['studyDeckDraft']['editorUrl'])->toContain("/admin/study-decks/{$createdDeckId}/edit");

    $deck = StudyDeck::query()->withoutGlobalScope('workspace')->with(['cards', 'sections'])->findOrFail($createdDeckId);
    expect($deck->title)->toBe('HTTP & DNS Essentials (Revised)')
        ->and($deck->status)->toBe(StudyDeckStatus::Published)
        ->and($deck->cards)->toHaveCount(2)
        ->and($deck->sections->pluck('id')->all())->toBe([$this->section->id]);

    $firstCardId = $deck->cards->first()->id;

    // Post-approval inline edit preserves existing StudyCard ID
    $postPatch = $this->patchJson("/api/ai-actions/{$action->public_id}/study-deck-draft", [
        'title' => 'HTTP & DNS Essentials (Live Edited)',
        'subject' => 'Networking',
        'status' => 'published',
        'section_ids' => [$this->section->id],
        'cards' => [
            [
                'id' => $firstCardId,
                'type' => 'cloze',
                'front' => 'HTTPS runs on TCP port {{c1::443}}.',
            ],
        ],
    ])->assertOk();

    expect($postPatch->json('data.studyDeckDraft.title'))->toBe('HTTP & DNS Essentials (Live Edited)');
    $deck->refresh();
    $deck->load('cards');
    expect($deck->cards)->toHaveCount(1)
        ->and($deck->cards->first()->id)->toBe($firstCardId)
        ->and($deck->cards->first()->front)->toBe('HTTPS runs on TCP port {{c1::443}}.');
});

it('enforces the live-exam guard when staging create_study_deck from an exam and extracts cards from closed exams', function () {
    $liveExam = Exam::factory()->create([
        'workspace_id' => $this->workspace->id,
        'title' => 'Live Midterm',
        'status' => 'published',
        'ends_at' => now()->addHour(),
    ]);

    $tool = new CreateStudyDeckTool;
    $blocked = (string) $tool->handle(new Request([
        'title' => 'Should Fail',
        'from_closed_exam_id' => $liveExam->id,
    ]));

    expect($blocked)->toContain('still open');
    expect(PendingAiAction::query()->count())->toBe(0);

    $closedExam = Exam::factory()->create([
        'workspace_id' => $this->workspace->id,
        'title' => 'Closed Quiz',
        'status' => 'closed',
    ]);
    ExamPart::create([
        'exam_id' => $closedExam->id,
        'title' => 'Part 1',
        'type' => 'multiple_choice',
        'sort_order' => 1,
        'questions' => [
            [
                'text' => 'What is 2 + 2?',
                'type' => 'multiple_choice',
                'options' => [
                    ['text' => '4', 'is_correct' => true],
                    ['text' => '5', 'is_correct' => false],
                ],
            ],
        ],
    ]);

    $staged = (string) $tool->handle(new Request([
        'title' => 'Closed Quiz Review Deck',
        'from_closed_exam_id' => $closedExam->id,
    ]));

    expect($staged)->toContain('PENDING HUMAN APPROVAL');
    $action = PendingAiAction::query()->latest('id')->firstOrFail();
    $draft = StudyDeckDraftPresenter::present($action);
    expect($draft['sourceType'])->toBe('exam')
        ->and($draft['sourceExamId'])->toBe($closedExam->id)
        ->and($draft['cardCount'])->toBe(1);
});

it('stages and executes update_study_deck and delete_study_deck and injects ACTIVE SESSION STUDY DECK context', function () {
    $session = ChatSession::create(['user_id' => $this->admin->id, 'title' => 'Deck updates']);
    $deck = StudyDeck::factory()->create([
        'workspace_id' => $this->workspace->id,
        'admin_id' => $this->admin->id,
        'title' => 'Initial Deck',
        'status' => StudyDeckStatus::Draft,
    ]);
    StudyCard::factory()->create([
        'study_deck_id' => $deck->id,
        'type' => StudyCardType::Basic,
        'front' => 'Old front',
        'back' => 'Old back',
    ]);

    $updateTool = new UpdateStudyDeckTool(chatSessionId: $session->id);
    $updateReply = (string) $updateTool->handle(new Request([
        'deck_id' => $deck->id,
        'title' => 'Updated Deck Title',
        'status' => 'published',
    ]));

    expect($updateReply)->toContain('PENDING HUMAN APPROVAL');
    $updateAction = PendingAiAction::query()->latest('id')->firstOrFail();
    $updateDto = app(PendingAiActionService::class)->present($updateAction);
    expect($updateDto['studyDeckDraft']['title'])->toBe('Updated Deck Title')
        ->and($updateDto['studyDeckDraft']['deckStatus'])->toBe('published');

    // Verify ChatService injects ACTIVE SESSION STUDY DECK
    $chatService = app(ChatService::class);
    $method = new ReflectionMethod(ChatService::class, 'appendActiveSessionStudyDeckContext');
    $method->setAccessible(true);
    $contextWithDeck = $method->invoke($chatService, 'Base context', $this->admin, $session, []);

    expect($contextWithDeck)->toContain('=== ACTIVE SESSION STUDY DECK ===')
        ->toContain("Action Public ID: {$updateAction->public_id}")
        ->toContain("Created Workspace Study Deck ID: {$deck->id}");

    app(PendingAiActionService::class)->approve($updateAction, $this->admin, $updateDto['nonce']);
    $deck->refresh();
    expect($deck->title)->toBe('Updated Deck Title')
        ->and($deck->status)->toBe(StudyDeckStatus::Published);

    // Stage and execute delete_study_deck
    $deleteTool = new DeleteStudyDeckTool(chatSessionId: $session->id);
    $deleteReply = (string) $deleteTool->handle(new Request(['deck_id' => $deck->id]));
    expect($deleteReply)->toContain('PENDING HUMAN APPROVAL');

    $deleteAction = PendingAiAction::query()->latest('id')->firstOrFail();
    $deleteDto = app(PendingAiActionService::class)->present($deleteAction);
    expect($deleteDto['impact']['level'])->toBe('high');

    app(PendingAiActionService::class)->approve($deleteAction, $this->admin, $deleteDto['nonce']);
    expect(StudyDeck::query()->withoutGlobalScope('workspace')->find($deck->id))->toBeNull();
});
