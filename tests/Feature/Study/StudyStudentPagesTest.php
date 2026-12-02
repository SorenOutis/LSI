<?php

use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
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

function studyPageDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create($attributes);
}

function studyPageCard(StudyDeck $deck, array $attributes = []): StudyCard
{
    return StudyCard::factory()->create(array_merge([
        'study_deck_id' => $deck->id,
    ], $attributes));
}

it('lists only published decks the student can see', function () {
    studyPageDeck(['title' => 'Alpha open']);

    $targeted = studyPageDeck(['title' => 'Beta targeted']);
    $targeted->sections()->sync([$this->section->id]);

    $otherSection = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Beta',
    ]);
    $other = studyPageDeck(['title' => 'Gamma other']);
    $other->sections()->sync([$otherSection->id]);

    StudyDeck::factory()->forWorkspace($this->workspace)->create(['title' => 'Delta draft']);

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->has('decks', 2)
            ->where('decks.0.title', 'Alpha open')
            ->where('decks.1.title', 'Beta targeted')
            ->where('totals.decks', 2));
});

it('opens a visible deck and refuses decks for other sections or drafts', function () {
    $deck = studyPageDeck(['title' => 'Visible deck']);
    studyPageCard($deck, ['front' => 'What is ATP?', 'back' => 'Energy currency.']);

    $otherSection = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Beta',
    ]);
    $targeted = studyPageDeck(['title' => 'Other section']);
    $targeted->sections()->sync([$otherSection->id]);

    $draft = StudyDeck::factory()->forWorkspace($this->workspace)->create(['title' => 'Draft']);

    $this->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('deck.id', $deck->id)
            ->where('counts.new', 1)
            ->where('counts.due', 0));

    $this->get(route('study.show', $targeted))->assertForbidden();
    $this->get(route('study.show', $draft))->assertForbidden();
    $this->post(route('study.start', $draft))->assertForbidden();
});

it('starts a review session, plays the card and shows the summary', function () {
    $deck = studyPageDeck(['title' => 'Cell biology']);
    studyPageCard($deck, ['front' => 'What is ATP?', 'back' => 'Energy currency.']);

    $this->post(route('study.start', $deck))->assertRedirect();

    $session = StudySession::query()->firstOrFail();

    $this->get(route('study.session', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Session')
            ->where('card.front', 'What is ATP?')
            ->where('card.back', 'Energy currency.')
            ->where('summary', null)
            ->where('session.progress.total', 1)
            ->where('session.progress.completed', 0));

    $item = $session->items()->firstOrFail();

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'good',
        'elapsed_ms' => 3000,
    ])->assertRedirect(route('study.session', $session));

    $this->get(route('study.session', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Session')
            ->where('card', null)
            ->where('summary.completed', 1)
            ->where('summary.reviewed', 1)
            ->where('summary.accuracy', 100)
            ->where('summary.xp_earned', 1)
            ->where('summary.xp_cap_reached', false)
            ->where('summary.ratings.good', 1));

    expect($this->student->fresh()->last_login_at)->not->toBeNull()
        ->and($this->student->fresh()->current_streak)->toBeGreaterThanOrEqual(1);
});

it('shows the correct option when a choice card has no back text', function () {
    $deck = studyPageDeck();
    studyPageCard($deck, [
        'type' => 'multiple_choice',
        'front' => 'What is the energy currency of the cell?',
        'back' => null,
        'options' => [
            ['label' => 'A', 'text' => 'ATP', 'is_correct' => true],
            ['label' => 'B', 'text' => 'DNA', 'is_correct' => false],
        ],
    ]);

    $this->post(route('study.start', $deck))->assertRedirect();

    $session = StudySession::query()->firstOrFail();

    $this->get(route('study.session', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Session')
            ->where('card.front', 'What is the energy currency of the cell?')
            ->where('card.back', 'ATP')
            ->has('card.options', 2)
            ->where('card.options.0', ['label' => 'A', 'text' => 'ATP'])
            ->where('card.options.1', ['label' => 'B', 'text' => 'DNA'])
            ->missing('card.options.0.is_correct'));
});

it('redirects back to the deck when nothing is due', function () {
    $deck = studyPageDeck();
    $card = studyPageCard($deck);

    StudyCardState::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $card->id,
        'state' => StudyCardState::STATE_REVIEW,
        'interval_days' => 3,
        'due_at' => CarbonImmutable::now()->addDay(),
    ]);

    $this->post(route('study.start', $deck))
        ->assertRedirect(route('study.show', ['deck' => $deck, 'empty' => 1]));

    expect(StudySession::count())->toBe(0);
});

it('keeps one student out of another student session', function () {
    $deck = studyPageDeck();
    studyPageCard($deck);

    $other = User::factory()->create();
    $other->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $session = StudySession::factory()->create([
        'user_id' => $other->id,
        'study_deck_id' => $deck->id,
    ]);

    $this->get(route('study.session', $session))->assertForbidden();
    $this->post(route('study.answer', $session), ['rating' => 'good'])->assertForbidden();
});

it('rejects an unknown rating', function () {
    $deck = studyPageDeck();
    studyPageCard($deck);

    $this->post(route('study.start', $deck));
    $session = StudySession::query()->firstOrFail();

    $this->post(route('study.answer', $session), ['rating' => 'perfect'])
        ->assertSessionHasErrors('rating');
});
