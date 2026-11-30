<?php

use App\Enums\StudyRating;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudySessionService;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Alpha',
    ]);
    $this->student = User::factory()->create();
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $this->actingAs($this->student);
    $this->sessions = app(StudySessionService::class);
});

function studyServiceDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create($attributes);
}

function studyServiceCard(StudyDeck $deck, array $attributes = []): StudyCard
{
    return StudyCard::factory()->create(array_merge([
        'study_deck_id' => $deck->id,
    ], $attributes));
}

it('queues due reviews before new cards within the deck caps', function () {
    $deck = studyServiceDeck(['new_cards_per_day' => 2, 'reviews_per_day' => 1]);

    $dueCard = studyServiceCard($deck, ['front' => 'Due first']);
    StudyCardState::factory()->due()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $dueCard->id,
    ]);

    studyServiceCard($deck, ['position' => 1]);
    studyServiceCard($deck, ['position' => 2]);
    studyServiceCard($deck, ['position' => 3]);

    $session = $this->sessions->open($deck, $this->student, CarbonImmutable::now());

    expect($session)->not->toBeNull();

    $items = $session->items()->get();

    expect($items)->toHaveCount(3)
        ->and($items->first()->study_card_id)->toBe($dueCard->id)
        ->and($session->cards_total)->toBe(3);
});

it('resumes the active session instead of queueing a new one', function () {
    $deck = studyServiceDeck();
    studyServiceCard($deck);

    $now = CarbonImmutable::now();
    $first = $this->sessions->open($deck, $this->student, $now);
    $second = $this->sessions->open($deck, $this->student, $now);

    expect($second->id)->toBe($first->id)
        ->and(StudySession::count())->toBe(1);
});

it('does not open a session when nothing is due and every card was seen', function () {
    $deck = studyServiceDeck();
    $card = studyServiceCard($deck);

    StudyCardState::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $card->id,
        'state' => StudyCardState::STATE_REVIEW,
        'interval_days' => 5,
        'repetitions' => 1,
        'due_at' => CarbonImmutable::now()->addDay(),
    ]);

    expect($this->sessions->open($deck, $this->student, CarbonImmutable::now()))->toBeNull();
});

it('honours a zero daily new-card cap', function () {
    $deck = studyServiceDeck(['new_cards_per_day' => 0]);
    studyServiceCard($deck);

    expect($this->sessions->open($deck, $this->student, CarbonImmutable::now()))->toBeNull();
});

it('records a passing rating, schedules the card and completes the session', function () {
    $deck = studyServiceDeck();
    $card = studyServiceCard($deck);

    $session = $this->sessions->open($deck, $this->student, CarbonImmutable::now());
    $item = $this->sessions->nextItem($session);

    expect($item)->not->toBeNull();

    $this->sessions->answer($session, $item, StudyRating::Good, 4200);

    $state = StudyCardState::query()
        ->where('user_id', $this->student->id)
        ->where('study_card_id', $card->id)
        ->first();

    expect($state)->not->toBeNull()
        ->and($state->state)->toBe(StudyCardState::STATE_REVIEW)
        ->and($state->interval_days)->toBe(1)
        ->and($state->repetitions)->toBe(1)
        ->and($state->due_at->isSameDay(CarbonImmutable::now()->addDay()))->toBeTrue();

    $fresh = $session->fresh();

    expect($fresh->status)->toBe(StudySession::STATUS_COMPLETED)
        ->and($fresh->cards_completed)->toBe(1)
        ->and($fresh->cards_correct)->toBe(1)
        ->and($fresh->completed_at)->not->toBeNull();

    $log = StudyReviewLog::query()->first();

    expect($log)->not->toBeNull()
        ->and($log->rating)->toBe(StudyRating::Good)
        ->and($log->was_new_card)->toBeTrue()
        ->and($log->previous_interval_days)->toBe(0)
        ->and($log->next_interval_days)->toBe(1)
        ->and($log->elapsed_ms)->toBe(4200);
});

it('requeues an again card at the back and keeps the session open', function () {
    $deck = studyServiceDeck();
    $first = studyServiceCard($deck, ['position' => 0]);
    $second = studyServiceCard($deck, ['position' => 1]);

    $session = $this->sessions->open($deck, $this->student, CarbonImmutable::now());
    $item = $this->sessions->nextItem($session);

    expect($item->study_card_id)->toBe($first->id);

    $this->sessions->answer($session, $item, StudyRating::Again);

    $requeued = $item->fresh();

    expect($requeued->answered_at)->toBeNull()
        ->and($requeued->position)->toBe(2)
        ->and($session->fresh()->status)->toBe(StudySession::STATUS_ACTIVE)
        ->and($session->fresh()->cards_completed)->toBe(0);

    $state = StudyCardState::query()->where('study_card_id', $first->id)->first();

    expect($state->state)->toBe(StudyCardState::STATE_LEARNING)
        ->and($state->interval_days)->toBe(0)
        ->and($state->lapses)->toBe(0);

    $next = $this->sessions->nextItem($session->fresh());
    expect($next->study_card_id)->toBe($second->id);

    $this->sessions->answer($session->fresh(), $next, StudyRating::Good);

    $again = $this->sessions->nextItem($session->fresh());
    expect($again->study_card_id)->toBe($first->id);

    $this->sessions->answer($session->fresh(), $again, StudyRating::Good);

    expect($session->fresh()->status)->toBe(StudySession::STATUS_COMPLETED)
        ->and($session->fresh()->cards_completed)->toBe(2);
});
