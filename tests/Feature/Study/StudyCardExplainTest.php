<?php

use App\Enums\StudyCardType;
use App\Filament\Resources\StudyDecks\Pages\EditStudyDeck;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AiQuestionGeneratorService;
use App\Support\StudentPageRegistry;
use Filament\Facades\Filament;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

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

function explainDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create($attributes);
}

function explainCard(StudyDeck $deck, array $attributes = []): StudyCard
{
    return StudyCard::factory()->create(array_merge([
        'study_deck_id' => $deck->id,
    ], $attributes));
}

it('explains a card inline instead of redirecting to chats', function () {
    $deck = explainDeck(['title' => 'Inline deck']);
    $card = explainCard($deck, [
        'front' => 'What is ATP?',
        'back' => 'The energy currency of the cell.',
    ]);

    $this->mock(AiQuestionGeneratorService::class, function ($mock): void {
        $mock->shouldReceive('explainStudyCard')
            ->once()
            ->andReturn('ATP releases energy when its phosphate bonds break.');
    });

    $this->postJson(route('study.explain', ['card' => $card->id]))
        ->assertOk()
        ->assertJson(['explanation' => 'ATP releases energy when its phosphate bonds break.']);
});

it('reuses the cached explanation until the card is edited', function () {
    $deck = explainDeck();
    $card = explainCard($deck);

    $this->mock(AiQuestionGeneratorService::class, function ($mock): void {
        $mock->shouldReceive('explainStudyCard')
            ->once()
            ->andReturn('One generation serves every student.');
    });

    $this->postJson(route('study.explain', ['card' => $card->id]))->assertOk();
    $this->postJson(route('study.explain', ['card' => $card->id]))->assertOk();
});

it('blocks explanations when the deck toggle is off', function () {
    $deck = explainDeck(['explain_with_echo' => false]);
    $card = explainCard($deck);

    $this->mock(AiQuestionGeneratorService::class, function ($mock): void {
        $mock->shouldNotReceive('explainStudyCard');
    });

    $this->postJson(route('study.explain', ['card' => $card->id]))->assertForbidden();

    $this->post(route('study.start', ['deck' => $deck]))->assertRedirect();
    $session = StudySession::query()->firstOrFail();

    $this->get(route('study.session', ['session' => $session->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('session.explain_with_echo', false)
            ->where('card.id', $card->id));
});

it('keeps the explainer available when the deck allows it', function () {
    $deck = explainDeck();
    $card = explainCard($deck);

    $this->post(route('study.start', ['deck' => $deck]))->assertRedirect();
    $session = StudySession::query()->firstOrFail();

    $this->get(route('study.session', ['session' => $session->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('session.explain_with_echo', true)
            ->where('card.id', $card->id));
});

it('blocks explanations while student chats are disabled', function () {
    $deck = explainDeck();
    $card = explainCard($deck);

    StudentPageRegistry::setControls([
        'chats' => ['mode' => StudentPageRegistry::MODE_DISABLED],
    ]);

    $this->postJson(route('study.explain', ['card' => $card->id]))->assertForbidden();
});

it('exposes the explainer and card ids on practice results', function () {
    $deck = explainDeck();
    explainCard($deck, [
        'type' => StudyCardType::Identification,
        'answer_text' => 'ATP',
    ]);

    $this->post(route('study.practice.start', ['deck' => $deck]))->assertRedirect();
    $session = StudySession::query()
        ->where('mode', StudySession::MODE_PRACTICE)
        ->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->post(route('study.practice.submit', ['session' => $session->id]), [
        'answers' => [$item->id => 'ATP'],
    ])->assertRedirect();

    $this->get(route('study.practice.show', ['session' => $session->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('session.explain_with_echo', true)
            ->where('results.items.0.study_card_id', $item->study_card_id));
});

it('persists the explain with echo toggle from the admin deck form', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $deck = StudyDeck::factory()->create(['explain_with_echo' => true]);
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(EditStudyDeck::class, ['record' => $deck->getKey()])
        ->fillForm(['explain_with_echo' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($deck->fresh()->explain_with_echo)->toBeFalse();
});
