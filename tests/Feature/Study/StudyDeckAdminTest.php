<?php

use App\Filament\Resources\StudyDecks\Pages\EditStudyDeck;
use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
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

it('builds a deck from a closed exam through the admin action', function () {
    $admin = User::factory()->superAdmin()->create();
    $deck = StudyDeck::factory()->create();
    $exam = Exam::factory()->closed()->create(['title' => 'Closed midterm']);
    ExamPart::factory()->forExam($exam)->multipleChoice(1)->create();

    $this->actingAs($admin);

    Livewire::test(EditStudyDeck::class, ['record' => $deck->id])
        ->callAction('buildFromExam', data: [
            'exam_id' => $exam->id,
            'exam_part_id' => null,
            'title' => 'From the midterm',
        ])
        ->assertNotified();

    expect(StudyDeck::query()->where('title', 'From the midterm')->where('source_exam_id', $exam->id)->exists())->toBeTrue();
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
