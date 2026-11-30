<?php

use App\Contracts\StudyScheduler;
use App\Enums\StudyCardType;
use App\Enums\StudyRating;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\User;
use App\Models\Workspace;
use App\Study\SpacedRepetitionScheduler;
use App\Support\WorkspaceContext;
use Illuminate\Database\QueryException;

afterEach(function () {
    app(WorkspaceContext::class)->clear();
});

it('resolves the scheduler from the container', function () {
    expect(app(StudyScheduler::class))->toBeInstanceOf(SpacedRepetitionScheduler::class);
});

it('generates a slug and keeps it unique inside a workspace', function () {
    $workspace = Workspace::factory()->create();

    $first = StudyDeck::factory()->forWorkspace($workspace)->create(['title' => 'Cell Biology']);
    $second = StudyDeck::factory()->forWorkspace($workspace)->create(['title' => 'Cell Biology']);

    expect($first->slug)->toBe('cell-biology')
        ->and($second->slug)->toBe('cell-biology-2');
});

it('stamps the active workspace on create and scopes reads to it', function () {
    $workspaceA = Workspace::factory()->create();
    $workspaceB = Workspace::factory()->create();

    $visible = StudyDeck::factory()->forWorkspace($workspaceA)->create();
    StudyDeck::factory()->forWorkspace($workspaceB)->create();

    app(WorkspaceContext::class)->set($workspaceA);

    $created = StudyDeck::factory()->create();

    expect($created->workspace_id)->toBe($workspaceA->id)
        ->and(StudyDeck::query()->pluck('id')->all())
        ->toEqualCanonicalizing([$visible->id, $created->id]);
});

it('hides every deck when no tenant is active', function () {
    $workspace = Workspace::factory()->create();
    StudyDeck::factory()->forWorkspace($workspace)->create();

    app(WorkspaceContext::class)->clear();

    expect(StudyDeck::query()->count())->toBe(0);
});

it('casts card types and json payloads', function () {
    $deck = StudyDeck::factory()->create();
    $card = StudyCard::factory()->for($deck, 'deck')->create([
        'type' => StudyCardType::MultipleChoice,
        'options' => [['text' => 'Mitochondria', 'is_correct' => true]],
        'tags' => ['cells'],
    ]);

    $card = $card->fresh();

    expect($card->type)->toBe(StudyCardType::MultipleChoice)
        ->and($card->options)->toBe([['text' => 'Mitochondria', 'is_correct' => true]])
        ->and($card->tags)->toBe(['cells'])
        ->and($deck->cards()->count())->toBe(1);
});

it('allows only one state row per user and card', function () {
    $state = StudyCardState::factory()->create();

    expect(fn () => StudyCardState::factory()->create([
        'user_id' => $state->user_id,
        'study_card_id' => $state->study_card_id,
    ]))->toThrow(QueryException::class);
});

it('casts review log ratings to the enum', function () {
    $log = StudyReviewLog::factory()->create(['rating' => StudyRating::Good]);

    expect($log->fresh()->rating)->toBe(StudyRating::Good);
});

it('marks a card state due only once its due date passes', function () {
    $user = User::factory()->create();
    $due = StudyCardState::factory()->due()->create(['user_id' => $user->id]);
    StudyCardState::factory()->create([
        'user_id' => $user->id,
        'due_at' => now()->addDay(),
    ]);

    expect(StudyCardState::query()->due(now())->pluck('id')->all())->toBe([$due->id]);
});
