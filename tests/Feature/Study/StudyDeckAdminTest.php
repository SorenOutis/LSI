<?php

use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Enums\StudyRating;
use App\Filament\Resources\StudyDecks\Pages\CreateStudyDeck;
use App\Filament\Resources\StudyDecks\Pages\EditStudyDeck;
use App\Filament\Resources\StudyDecks\Pages\ListStudyDecks;
use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudyDeckCategory;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudyDeckAnalytics;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('lists study decks for an administrator', function () {
    $deck = StudyDeck::factory()->published()->create();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('index'))
        ->assertOk()
        ->assertSee($deck->title);
});

it('renders the deck creation form', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('create'))
        ->assertOk()
        ->assertSee('Deck details')
        ->assertSee('Study settings');
});

it('renders the admin preview of the deck as a student would see it', function () {
    $deck = StudyDeck::factory()->create(['title' => 'Preview deck']);
    StudyCard::factory()->for($deck, 'deck')->create(['front' => 'What is osmosis?']);
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('preview', ['record' => $deck]))
        ->assertOk()
        ->assertSee('Preview: Preview deck')
        ->assertSee('What is osmosis?');
});

it('masks cloze blanks in the admin preview', function () {
    $deck = StudyDeck::factory()->create();
    StudyCard::factory()->for($deck, 'deck')->create([
        'type' => StudyCardType::Cloze,
        'front' => 'The {{c1::mitochondria::powerhouse}} makes ATP.',
    ]);
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('preview', ['record' => $deck]))
        ->assertOk()
        ->assertSee('[powerhouse]')
        ->assertSee('The mitochondria makes ATP.')
        ->assertDontSee('{{c1::');
});

it('builds a deck from a closed exam through the admin action', function () {
    $admin = User::factory()->superAdmin()->create();
    $exam = Exam::factory()->closed()->create(['title' => 'Closed midterm']);
    ExamPart::factory()->forExam($exam)->multipleChoice(1)->create();

    $this->actingAs($admin);

    Livewire::test(ListStudyDecks::class)
        ->callAction('buildFromExam', data: [
            'exam_id' => $exam->id,
            'exam_part_id' => null,
            'title' => 'From the midterm',
        ])
        ->assertNotified();

    expect(StudyDeck::query()->where('title', 'From the midterm')->where('source_exam_id', $exam->id)->exists())->toBeTrue();
});

it('duplicates a deck with its settings, audience and cards into a draft', function () {
    $admin = User::factory()->superAdmin()->create();
    $workspace = Workspace::factory()->create();
    $category = StudyDeckCategory::factory()->forWorkspace($workspace)->create();
    $source = StudyDeck::factory()->published()->create([
        'workspace_id' => $workspace->id,
        'title' => 'Anatomy',
        'description' => 'Term one review deck',
        'subject' => 'Biology',
        'study_deck_category_id' => $category->id,
        'estimated_minutes' => 55,
        'new_cards_per_day' => 7,
        'reviews_per_day' => 42,
        'practice_mode' => 'multiple_choice',
    ]);
    $section = Section::factory()->create(['workspace_id' => $source->workspace_id]);
    $source->sections()->sync([$section->id]);

    $firstCard = StudyCard::factory()->for($source, 'deck')->create([
        'front' => 'First prompt',
        'position' => 1,
    ]);
    $choiceCard = StudyCard::factory()->multipleChoice()->for($source, 'deck')->create([
        'front' => 'Which one?',
        'back' => 'A',
        'tags' => ['week-one', 'exam'],
        'explanation' => 'Because A is correct.',
        'position' => 2,
    ]);

    $this->actingAs($admin);

    Livewire::test(ListStudyDecks::class)
        ->callAction(TestAction::make('duplicate')->table($source))
        ->assertNotified();

    Livewire::test(ListStudyDecks::class)
        ->callAction(TestAction::make('duplicate')->table($source))
        ->assertNotified();

    $copies = StudyDeck::query()
        ->where('source_type', 'duplicate')
        ->orderBy('id')
        ->get();

    expect($copies)->toHaveCount(2);

    $copy = $copies->first();

    expect($copy->title)->toBe('Anatomy (copy)')
        ->and($copy->slug)->not->toBe($source->slug)
        ->and($copies[0]->slug)->not->toBe($copies[1]->slug)
        ->and($copy->workspace_id)->toBe($source->workspace_id)
        ->and($copy->admin_id)->toBe($admin->id)
        ->and($copy->description)->toBe('Term one review deck')
        ->and($copy->subject)->toBe('Biology')
        ->and($copy->study_deck_category_id)->toBe($category->id)
        ->and($copy->estimated_minutes)->toBe(55)
        ->and($copy->status)->toBe(StudyDeckStatus::Draft)
        ->and($copy->published_at)->toBeNull()
        ->and($copy->new_cards_per_day)->toBe(7)
        ->and($copy->reviews_per_day)->toBe(42)
        ->and($copy->practice_mode)->toBe('multiple_choice')
        ->and($copy->sections()->pluck('sections.id')->all())->toBe([$section->id])
        ->and($copy->cards()->pluck('front')->all())->toBe(['First prompt', 'Which one?'])
        ->and($copy->cards()->pluck('id')->intersect([$firstCard->id, $choiceCard->id]))->toBeEmpty()
        ->and(StudyCardState::query()->whereIn('study_card_id', $copy->cards()->pluck('id'))->count())->toBe(0);

    $copiedChoice = $copy->cards()->where('front', 'Which one?')->firstOrFail();

    expect($copiedChoice->options)->toBe($choiceCard->options)
        ->and($copiedChoice->tags)->toBe(['week-one', 'exam'])
        ->and($copiedChoice->explanation)->toBe('Because A is correct.')
        ->and($copiedChoice->position)->toBe(2);
});

it('publishes a draft deck from the table once it has cards', function () {
    $admin = User::factory()->superAdmin()->create();
    $deck = StudyDeck::factory()->create();
    StudyCard::factory()->for($deck, 'deck')->create();

    $this->actingAs($admin);

    Livewire::test(ListStudyDecks::class)
        ->callAction(TestAction::make('publish')->table($deck))
        ->assertNotified();

    expect($deck->refresh()->status)->toBe(StudyDeckStatus::Published)
        ->and($deck->published_at)->not->toBeNull();
});

it('disables publishing an empty deck', function () {
    $admin = User::factory()->superAdmin()->create();
    $deck = StudyDeck::factory()->create();

    $this->actingAs($admin);

    Livewire::test(ListStudyDecks::class)
        ->assertActionDisabled(TestAction::make('publish')->table($deck));
});

it('shows deck insights for the teacher', function () {
    $admin = User::factory()->superAdmin()->create();
    $deck = StudyDeck::factory()->published()->create(['title' => 'Weekly quiz deck']);
    $cards = StudyCard::factory()->count(2)->for($deck, 'deck')->create();
    $learners = User::factory()->count(2)->create();

    foreach ($learners as $learner) {
        StudyCardState::factory()->create([
            'user_id' => $learner->id,
            'study_card_id' => $cards[0]->id,
            'state' => StudyCardState::STATE_REVIEW,
            'interval_days' => 3,
            'lapses' => 2,
        ]);
    }

    StudyReviewLog::factory()->count(2)->create([
        'user_id' => $learners[0]->id,
        'study_card_id' => $cards[0]->id,
        'rating' => StudyRating::Again,
    ]);
    StudyReviewLog::factory()->create([
        'user_id' => $learners[1]->id,
        'study_card_id' => $cards[1]->id,
        'rating' => StudyRating::Good,
    ]);

    StudySession::factory()->create([
        'user_id' => $learners[0]->id,
        'study_deck_id' => $deck->id,
        'status' => StudySession::STATUS_COMPLETED,
    ]);
    StudySession::factory()->create([
        'user_id' => $learners[1]->id,
        'study_deck_id' => $deck->id,
        'status' => StudySession::STATUS_ABANDONED,
    ]);

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('insights', ['record' => $deck]))
        ->assertOk()
        ->assertSee('Insights: Weekly quiz deck')
        ->assertSee('Learners')
        ->assertSee('67%')
        ->assertSee('50%')
        ->assertSee('Cards students miss most');
});

it('ranks cards with Again ratings and lapses ahead of zero-miss cards in deck insights', function () {
    $deck = StudyDeck::factory()->published()->create(['title' => 'Ranking deck']);
    $easyCard = StudyCard::factory()->for($deck, 'deck')->create(['front' => 'Easy card', 'position' => 0]);
    $hardCard = StudyCard::factory()->for($deck, 'deck')->create(['front' => 'Hard card', 'position' => 1]);
    $learner = User::factory()->create();

    StudyReviewLog::factory()->count(5)->create([
        'user_id' => $learner->id,
        'study_card_id' => $easyCard->id,
        'rating' => StudyRating::Good,
    ]);
    StudyReviewLog::factory()->count(2)->create([
        'user_id' => $learner->id,
        'study_card_id' => $hardCard->id,
        'rating' => StudyRating::Again,
    ]);
    StudyCardState::factory()->create([
        'user_id' => $learner->id,
        'study_card_id' => $hardCard->id,
        'lapses' => 2,
    ]);

    $analytics = app(StudyDeckAnalytics::class)->forDeck($deck);

    expect($analytics['cards'][0]['id'])->toBe($hardCard->id)
        ->and($analytics['cards'][0]['again'])->toBe(2)
        ->and($analytics['cards'][1]['id'])->toBe($easyCard->id);
});

it('refuses to publish a deck before it has cards', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin);

    Livewire::test(CreateStudyDeck::class)
        ->fillForm([
            'title' => 'Empty deck',
            'status' => StudyDeckStatus::Published->value,
        ])
        ->call('create')
        ->assertHasFormErrors(['status']);

    expect(StudyDeck::query()->where('title', 'Empty deck')->exists())->toBeFalse();
});

it('keeps a published deck with cards editable', function () {
    $admin = User::factory()->superAdmin()->create();
    $deck = StudyDeck::factory()->published()->create(['title' => 'Published deck']);
    StudyCard::factory()->for($deck, 'deck')->create();

    $this->actingAs($admin);

    Livewire::test(EditStudyDeck::class, ['record' => $deck->id])
        ->fillForm(['title' => 'Published deck renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($deck->refresh()->title)->toBe('Published deck renamed');
});

it('renders the deck edit page with its cards', function () {
    $deck = StudyDeck::factory()->create();
    StudyCard::factory()->for($deck, 'deck')->create(['front' => 'What is osmosis?']);
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('edit', ['record' => $deck]))
        ->assertOk()
        ->assertSee($deck->title);
});
