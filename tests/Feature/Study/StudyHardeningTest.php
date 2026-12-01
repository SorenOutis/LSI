<?php

use App\Enums\StudyCardType;
use App\Enums\StudyRating;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDailyAward;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\StudySessionItem;
use App\Models\User;
use App\Models\Workspace;
use App\Study\ClozeText;
use App\Study\StudyDailyLimits;
use App\Study\StudySessionService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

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
    $this->withoutVite();
});

function hardeningDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create($attributes);
}

function hardeningCard(StudyDeck $deck, array $attributes = []): StudyCard
{
    return StudyCard::factory()->create(array_merge([
        'study_deck_id' => $deck->id,
    ], $attributes));
}

it('spends daily allowances on distinct cards instead of every rating', function () {
    $now = CarbonImmutable::now();
    $deck = hardeningDeck(['new_cards_per_day' => 2, 'reviews_per_day' => 2]);
    $first = hardeningCard($deck);
    $second = hardeningCard($deck);
    hardeningCard($deck);

    StudyReviewLog::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $first->id,
        'was_new_card' => true,
        'reviewed_at' => $now,
    ]);
    StudyReviewLog::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $first->id,
        'was_new_card' => false,
        'reviewed_at' => $now,
    ]);
    StudyReviewLog::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $second->id,
        'was_new_card' => false,
        'reviewed_at' => $now,
    ]);

    $limits = app(StudyDailyLimits::class)->forDeck($deck, $this->student, $now);

    expect($limits['introduced'])->toBe(1)
        ->and($limits['reviewed'])->toBe(1)
        ->and($limits['new'])->toBe(1)
        ->and($limits['reviews'])->toBe(1);
});

it('does not hand out a second new-card allowance after the first card is answered', function () {
    $deck = hardeningDeck(['new_cards_per_day' => 1, 'reviews_per_day' => 0]);
    hardeningCard($deck);
    hardeningCard($deck);

    $sessions = app(StudySessionService::class);
    $now = CarbonImmutable::now();
    $session = $sessions->open($deck, $this->student, $now);
    $item = $sessions->nextItem($session);

    $sessions->answer($session, $item, StudyRating::Good, 1000);

    expect($sessions->open($deck, $this->student, $now->addMinutes(5)))->toBeNull()
        ->and(StudyDailyAward::query()->firstOrFail()->cards_reviewed)->toBe(1);
});

it('expires a stale active session and lets a fresh queue start', function () {
    $deck = hardeningDeck();
    hardeningCard($deck);
    hardeningCard($deck);

    $stale = StudySession::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'status' => StudySession::STATUS_ACTIVE,
        'expires_at' => CarbonImmutable::now()->subHour(),
    ]);

    $fresh = app(StudySessionService::class)->open(
        $deck,
        $this->student,
        CarbonImmutable::now(),
    );

    expect($fresh)->not->toBeNull()
        ->and($fresh->id)->not->toBe($stale->id)
        ->and($stale->refresh()->status)->toBe(StudySession::STATUS_EXPIRED);
});

it('rejects a repeated answer for the same item without double logging', function () {
    $deck = hardeningDeck();
    hardeningCard($deck);

    $this->post(route('study.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'good',
        'elapsed_ms' => 1200,
    ])->assertRedirect(route('study.session', $session));

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'good',
        'elapsed_ms' => 1200,
    ])->assertSessionHasErrors('study');

    expect(StudyReviewLog::query()->count())->toBe(1)
        ->and(StudyDailyAward::query()->firstOrFail()->cards_reviewed)->toBe(1);
});

it('rejects an item that belongs to another session', function () {
    $deck = hardeningDeck();
    hardeningCard($deck);
    hardeningCard($deck);

    $this->post(route('study.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $other = StudySession::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
    ]);
    $foreign = StudySessionItem::factory()->create([
        'study_session_id' => $other->id,
        'study_card_id' => hardeningCard($deck)->id,
    ]);

    $this->post(route('study.answer', $session), [
        'item_id' => $foreign->id,
        'rating' => 'good',
    ])->assertNotFound();
});

it('counts Again in the summary recall rate while keeping cards reviewed distinct', function () {
    $deck = hardeningDeck();
    hardeningCard($deck);

    $this->post(route('study.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'again',
    ]);

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'good',
        'elapsed_ms' => 90_000,
    ]);

    $this->get(route('study.session', $session))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.reviewed', 1)
            ->where('summary.accuracy', 50)
            ->where('summary.minutes', 2)
            ->where('summary.ratings.again', 1)
            ->where('summary.ratings.good', 1));
});

it('masks and reveals cloze prompts', function () {
    expect(ClozeText::hasBlanks('The {{c1::mitochondria::powerhouse}} makes ATP.'))->toBeTrue()
        ->and(ClozeText::mask('The {{c1::mitochondria::powerhouse}} makes ATP.'))
        ->toBe('The [powerhouse] makes ATP.')
        ->and(ClozeText::mask('The {{c1::mitochondria}} makes ATP.'))
        ->toBe('The [...] makes ATP.')
        ->and(ClozeText::reveal('The {{c1::mitochondria::powerhouse}} makes ATP.'))
        ->toBe('The mitochondria makes ATP.');

    $card = new StudyCard([
        'type' => StudyCardType::Cloze,
        'front' => 'The {{c1::mitochondria}} produces {{c2::ATP}}.',
        'back' => null,
    ]);

    expect($card->promptText())->toBe('The [...] produces [...].')
        ->and($card->answerText())->toBe('The mitochondria produces ATP.');
});

it('retries only the cards missed in a completed practice attempt', function () {
    $deck = hardeningDeck();
    $correct = hardeningCard($deck, [
        'type' => StudyCardType::Identification,
        'front' => 'Energy currency?',
        'answer_text' => 'ATP',
        'position' => 0,
    ]);
    $missed = hardeningCard($deck, [
        'type' => StudyCardType::Identification,
        'front' => 'Powerhouse of the cell?',
        'answer_text' => 'mitochondria',
        'position' => 1,
    ]);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $items = $session->items()->orderBy('position')->get();

    $this->post(route('study.practice.submit', $session), [
        'answers' => [
            $items[0]->id => 'ATP',
            $items[1]->id => 'nucleus',
        ],
    ]);

    $this->post(route('study.practice.retry', $session))
        ->assertRedirect();

    $retry = StudySession::query()
        ->whereKeyNot($session->id)
        ->where('mode', StudySession::MODE_PRACTICE)
        ->firstOrFail();

    expect($retry->cards_total)->toBe(1)
        ->and($retry->items()->firstOrFail()->study_card_id)->toBe($missed->id)
        ->and($session->refresh()->status)->toBe(StudySession::STATUS_COMPLETED)
        ->and(StudyReviewLog::query()->count())->toBe(0)
        ->and($retry->items()->firstOrFail()->study_card_id)->not->toBe($correct->id);

    $this->get(route('study.practice.show', $retry))
        ->assertInertia(fn (Assert $page) => $page
            ->has('questions', 1)
            ->where('questions.0.front', 'Powerhouse of the cell?'));
});

it('orders practice by the student’s lapses before authoring order', function () {
    $deck = hardeningDeck();
    hardeningCard($deck, ['front' => 'First', 'position' => 0, 'type' => StudyCardType::Identification, 'answer_text' => 'one']);
    $weak = hardeningCard($deck, ['front' => 'Weak', 'position' => 1, 'type' => StudyCardType::Identification, 'answer_text' => 'two']);
    hardeningCard($deck, ['front' => 'Last', 'position' => 2, 'type' => StudyCardType::Identification, 'answer_text' => 'three']);

    StudyCardState::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $weak->id,
        'lapses' => 4,
    ]);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();

    $this->get(route('study.practice.show', $session))
        ->assertInertia(fn (Assert $page) => $page
            ->where('questions.0.front', 'Weak'));
});

it('awards practice XP once per completed attempt', function () {
    config()->set('study.daily.practice_xp', 10);
    config()->set('study.daily.practice_daily_cap', 2);

    $deck = hardeningDeck();
    hardeningCard($deck, [
        'type' => StudyCardType::Identification,
        'answer_text' => 'ATP',
    ]);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$item->id => 'ATP'],
    ]);
    $this->post(route('study.practice.submit', $session), [
        'answers' => [$item->id => 'wrong'],
    ]);

    $award = StudyDailyAward::query()->firstOrFail();

    expect($award->practice_completed)->toBe(1)
        ->and($award->practice_xp)->toBe(10);

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.xp_earned', 10)
            ->where('results.xp_cap_reached', false));

    // Exhaust the remaining daily practice cap (cap = 2) and verify the 3rd attempt reports cap reached.
    foreach ([1, 2] as $attempt) {
        $this->post(route('study.practice.start', $deck));
        $nextSession = StudySession::query()->latest('id')->firstOrFail();
        $nextItem = $nextSession->items()->firstOrFail();

        $this->post(route('study.practice.submit', $nextSession), [
            'answers' => [$nextItem->id => 'ATP'],
        ]);

        if ($attempt === 2) {
            $this->get(route('study.practice.show', $nextSession))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('results.xp_earned', 0)
                    ->where('results.xp_cap_reached', true));
        }
    }
});

it('shares the seven-day forecast, mastery and streak with the hub', function () {
    $now = CarbonImmutable::now();
    $deck = hardeningDeck();
    $mastered = hardeningCard($deck);
    $learning = hardeningCard($deck);
    hardeningCard($deck);

    StudyCardState::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $mastered->id,
        'state' => StudyCardState::STATE_REVIEW,
        'interval_days' => 30,
        'repetitions' => 5,
        'due_at' => $now->addDay(),
    ]);
    StudyCardState::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $learning->id,
        'state' => StudyCardState::STATE_REVIEW,
        'interval_days' => 2,
        'repetitions' => 2,
        'due_at' => $now->addDays(2),
    ]);

    foreach ([0, 1, 2] as $offset) {
        StudyReviewLog::factory()->create([
            'user_id' => $this->student->id,
            'study_card_id' => $learning->id,
            'reviewed_at' => $now->subDays($offset),
        ]);
    }

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('streak', 3)
            ->where('mastery.total', 3)
            ->where('mastery.seen', 2)
            ->where('mastery.mastered', 1)
            ->where('mastery.percent', 33)
            ->has('forecast', 7)
            ->where('forecast.1.count', 1)
            ->where('forecast.2.count', 1));
});
