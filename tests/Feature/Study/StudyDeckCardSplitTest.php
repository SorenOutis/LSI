<?php

use App\Enums\StudyCardType;
use App\Filament\Resources\StudyDecks\Pages\EditStudyDeck;
use App\Filament\Resources\StudyDecks\RelationManagers\PracticeCardsRelationManager;
use App\Filament\Resources\StudyDecks\RelationManagers\ReviewCardsRelationManager;
use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Networking',
    ]);
    $this->student = User::factory()->create();
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);
});

function cardSplitDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create($attributes);
}

function cardSplitManager(string $manager, StudyDeck $deck)
{
    return Livewire::test($manager, [
        'ownerRecord' => $deck,
        'pageClass' => EditStudyDeck::class,
    ]);
}

function cardSplitChoice(StudyDeck $deck, string $front = 'Which layer routes packets?'): StudyCard
{
    return StudyCard::factory()->for($deck, 'deck')->multipleChoice()->create([
        'front' => $front,
        'options' => [
            ['text' => 'Network', 'is_correct' => true],
            ['text' => 'Transport', 'is_correct' => false],
        ],
    ]);
}

it('registers the review and practice card managers on the deck resource', function (): void {
    expect(StudyDeckResource::getRelations())
        ->toContain(ReviewCardsRelationManager::class)
        ->toContain(PracticeCardsRelationManager::class);
});

it('renders both card tabs on the deck edit page', function (): void {
    $admin = User::factory()->superAdmin()->create();
    $deck = cardSplitDeck();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('edit', ['record' => $deck]))
        ->assertOk()
        ->assertSee('Review cards')
        ->assertSee('Practice cards');
});

it('shows every card under review but only auto-graded cards under practice', function (): void {
    $this->actingAs(User::factory()->superAdmin()->create());

    $deck = cardSplitDeck();
    $basic = StudyCard::factory()->for($deck, 'deck')->create(['front' => 'Basic prompt']);
    $choice = cardSplitChoice($deck);
    $identification = StudyCard::factory()->for($deck, 'deck')->create([
        'type' => StudyCardType::Identification,
        'front' => 'Name the network layer that routes packets.',
        'answer_text' => 'network',
    ]);

    cardSplitManager(ReviewCardsRelationManager::class, $deck)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$basic, $choice, $identification]);

    cardSplitManager(PracticeCardsRelationManager::class, $deck)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$choice, $identification])
        ->assertCanNotSeeTableRecords([$basic]);
});

it('automatically shows a review card in practice when its type is auto-graded', function (): void {
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $this->workspace->id]);
    $deck = cardSplitDeck();

    $this->actingAs($admin);

    cardSplitManager(ReviewCardsRelationManager::class, $deck)
        ->callTableAction('create', data: [
            'type' => StudyCardType::MultipleChoice->value,
            'position' => 0,
            'front' => 'Which layer routes packets?',
            'options' => [
                ['text' => 'Network', 'is_correct' => true],
                ['text' => 'Transport', 'is_correct' => false],
            ],
            'tags' => [],
        ])
        ->assertHasNoTableActionErrors();

    $card = StudyCard::query()->where('front', 'Which layer routes packets?')->firstOrFail();

    expect($card->type)->toBe(StudyCardType::MultipleChoice);

    cardSplitManager(PracticeCardsRelationManager::class, $deck)
        ->assertCanSeeTableRecords([$card]);

    expect(PracticeCardsRelationManager::getBadge($deck->fresh(), EditStudyDeck::class))->toBe('1');
});

it('keeps basic review cards out of practice', function (): void {
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $this->workspace->id]);
    $deck = cardSplitDeck();

    $this->actingAs($admin);

    cardSplitManager(ReviewCardsRelationManager::class, $deck)
        ->callTableAction('create', data: [
            'type' => StudyCardType::Basic->value,
            'position' => 0,
            'front' => 'What does a router do?',
            'back' => 'Forwards packets between networks.',
            'tags' => [],
        ])
        ->assertHasNoTableActionErrors();

    $card = StudyCard::query()->where('front', 'What does a router do?')->firstOrFail();

    cardSplitManager(PracticeCardsRelationManager::class, $deck)
        ->assertCanNotSeeTableRecords([$card]);

    expect(PracticeCardsRelationManager::getBadge($deck->fresh(), EditStudyDeck::class))->toBeNull();
});

it('keeps the practice tab read only so cards have one source of truth', function (): void {
    $source = file_get_contents(base_path(
        'app/Filament/Resources/StudyDecks/RelationManagers/PracticeCardsRelationManager.php'
    ));

    expect($source)
        ->not->toContain('CreateAction')
        ->not->toContain('EditAction')
        ->not->toContain('DeleteAction')
        ->not->toContain('use Filament\\Tables\\Actions\\');
});

it('drills an automatically generated practice card end to end', function (): void {
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $this->workspace->id]);
    $deck = cardSplitDeck(['title' => 'Networking essentials']);

    $this->actingAs($admin);

    cardSplitManager(ReviewCardsRelationManager::class, $deck)
        ->callTableAction('create', data: [
            'type' => StudyCardType::MultipleChoice->value,
            'position' => 0,
            'front' => 'Which layer routes packets?',
            'options' => [
                ['text' => 'Network', 'is_correct' => true],
                ['text' => 'Transport', 'is_correct' => false],
            ],
            'tags' => [],
        ])
        ->assertHasNoTableActionErrors();

    $this->actingAs($this->student);
    $this->withoutVite();

    $this->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('practice_count', 1));

    $this->post(route('study.practice.start', $deck))->assertRedirect();

    $session = StudySession::query()->firstOrFail();

    expect($session->mode)->toBe(StudySession::MODE_PRACTICE)
        ->and($session->cards_total)->toBe(1);

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Practice')
            ->has('questions', 1)
            ->where('questions.0.type', 'multiple_choice'));

    $item = $session->items()->firstOrFail();
    $display = is_array($item->response) ? ($item->response['display_options'] ?? []) : [];
    $correctIndex = collect($display)->search(static fn (array $opt): bool => ($opt['text'] ?? '') === 'Network');
    expect($correctIndex)->not->toBeFalse();

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$item->id => (int) $correctIndex],
    ])->assertRedirect();

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.accuracy', 100)
            ->where('results.correct', 1)
            ->where('results.total', 1));
});
