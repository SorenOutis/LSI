<?php

use App\Enums\StudyCardType;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\StudySessionItem;
use App\Models\User;
use App\Models\Workspace;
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

function practiceDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create($attributes);
}

function practiceCard(StudyDeck $deck, StudyCardType $type, array $attributes = []): StudyCard
{
    return StudyCard::factory()->create(array_merge([
        'study_deck_id' => $deck->id,
        'type' => $type,
    ], $attributes));
}

it('starts practice over gradable cards and withholds the answer key', function () {
    $deck = practiceDeck();

    practiceCard($deck, StudyCardType::MultipleChoice, [
        'front' => 'Which molecule stores energy?',
        'options' => [
            ['text' => 'ATP', 'is_correct' => true],
            ['text' => 'DNA', 'is_correct' => false],
        ],
        'explanation' => 'ATP is the energy currency.',
    ]);
    practiceCard($deck, StudyCardType::Identification, [
        'front' => 'Name the energy currency of the cell.',
        'answer_text' => 'ATP|adenosine triphosphate',
    ]);
    practiceCard($deck, StudyCardType::Basic, [
        'front' => 'Basic card turned into MCQ',
        'back' => 'Mitochondrion',
    ]);

    $this->post(route('study.practice.start', $deck))->assertRedirect();

    $session = StudySession::query()->firstOrFail();
    expect($session->mode)->toBe(StudySession::MODE_PRACTICE)
        ->and($session->cards_total)->toBe(3);

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Practice')
            ->has('questions', 3)
            ->where('questions.0.type', 'multiple_choice')
            ->where('questions.0.options.0.text', 'ATP')
            ->where('questions.2.type', 'multiple_choice')
            ->missing('questions.0.back')
            ->missing('questions.0.explanation')
            ->missing('questions.0.options.0.is_correct')
            ->missing('questions.1.answer_text')
            ->missing('questions.2.back')
            ->missing('questions.2.options.0.is_correct')
            ->where('results', null));
});

it('grades a submitted attempt and persists the score', function () {
    $deck = practiceDeck();

    practiceCard($deck, StudyCardType::MultipleChoice, [
        'front' => 'Which molecule stores energy?',
        'options' => [
            ['text' => 'ATP', 'is_correct' => true],
            ['text' => 'DNA', 'is_correct' => false],
        ],
        'explanation' => 'ATP is the energy currency.',
    ]);
    practiceCard($deck, StudyCardType::Identification, [
        'front' => 'Name the energy currency of the cell.',
        'answer_text' => 'ATP|adenosine triphosphate',
    ]);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $items = StudySessionItem::query()->orderBy('position')->get();

    $this->post(route('study.practice.submit', $session), [
        'answers' => [
            $items[0]->id => 0,
            $items[1]->id => '  atp! ',
        ],
    ])->assertRedirect(route('study.practice.show', $session));

    $session->refresh();

    expect($session->status)->toBe(StudySession::STATUS_COMPLETED)
        ->and($session->cards_completed)->toBe(2)
        ->and($session->cards_correct)->toBe(2)
        ->and(StudyCardState::count())->toBe(0);

    $this->get(route('study.practice.show', $session))
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.correct', 2)
            ->where('results.accuracy', 100)
            ->where('results.items.0.is_correct', true)
            ->where('results.items.0.your_answer', 'ATP')
            ->where('results.items.0.correct_answer', 'ATP')
            ->where('results.items.0.explanation', 'ATP is the energy currency.')
            ->where('results.items.1.is_correct', true)
            ->has('questions', 0));
});

it('counts wrong and missing answers as incorrect', function () {
    $deck = practiceDeck();

    practiceCard($deck, StudyCardType::MultipleChoice, [
        'options' => [
            ['text' => 'ATP', 'is_correct' => true],
            ['text' => 'DNA', 'is_correct' => false],
        ],
    ]);
    practiceCard($deck, StudyCardType::Identification, ['answer_text' => 'mitochondrion']);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $items = StudySessionItem::query()->orderBy('position')->get();

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$items[0]->id => 1],
    ]);

    $session->refresh();

    expect($session->cards_correct)->toBe(0)
        ->and($session->cards_completed)->toBe(2);

    $this->get(route('study.practice.show', $session))
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.items.0.is_correct', false)
            ->where('results.items.0.your_answer', 'DNA')
            ->where('results.items.0.correct_answer', 'ATP')
            ->where('results.items.1.is_correct', false)
            ->where('results.items.1.your_answer', 'No answer'));
});

it('returns to the deck when a deck has no gradable cards', function () {
    $deck = practiceDeck();
    practiceCard($deck, StudyCardType::Basic);

    $this->post(route('study.practice.start', $deck))
        ->assertRedirect(route('study.show', ['deck' => $deck, 'practice' => 'empty']));

    expect(StudySession::count())->toBe(0);
});

it('keeps practice sessions private and separate from review', function () {
    $deck = practiceDeck();
    practiceCard($deck, StudyCardType::Identification, ['answer_text' => 'ATP']);

    $other = User::factory()->create();
    $other->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $practice = StudySession::factory()->create([
        'user_id' => $other->id,
        'study_deck_id' => $deck->id,
        'mode' => StudySession::MODE_PRACTICE,
    ]);

    $review = StudySession::factory()->create([
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'mode' => StudySession::MODE_REVIEW,
    ]);

    $this->get(route('study.practice.show', $practice))->assertForbidden();
    $this->post(route('study.practice.submit', $practice), ['answers' => []])->assertForbidden();

    $this->get(route('study.practice.show', $review))->assertNotFound();
    $this->post(route('study.practice.submit', $review), ['answers' => []])->assertNotFound();
});

it('ignores a repeated submit after the attempt is graded', function () {
    $deck = practiceDeck();
    practiceCard($deck, StudyCardType::MultipleChoice, [
        'options' => [
            ['text' => 'ATP', 'is_correct' => true],
            ['text' => 'DNA', 'is_correct' => false],
        ],
    ]);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $item = StudySessionItem::query()->firstOrFail();

    $this->post(route('study.practice.submit', $session), ['answers' => [$item->id => 0]]);
    $this->post(route('study.practice.submit', $session), ['answers' => [$item->id => 1]])
        ->assertRedirect(route('study.practice.show', $session));

    expect($session->refresh()->cards_correct)->toBe(1);
});

it('falls back to a true / false pair when a card has no options', function () {
    $deck = practiceDeck();
    practiceCard($deck, StudyCardType::TrueFalse, [
        'front' => 'Mitochondria contain their own DNA.',
        'options' => null,
        'answer_text' => 'true',
    ]);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();

    $this->get(route('study.practice.show', $session))
        ->assertInertia(fn (Assert $page) => $page
            ->where('questions.0.options.0.text', 'True')
            ->where('questions.0.options.1.text', 'False'));

    $item = StudySessionItem::query()->firstOrFail();

    $this->post(route('study.practice.submit', $session), ['answers' => [$item->id => 0]]);

    $this->get(route('study.practice.show', $session))
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.correct', 1)
            ->where('results.items.0.your_answer', 'True')
            ->where('results.items.0.correct_answer', 'True'));
});

it('marks a fallback true / false answer as wrong when it contradicts the key', function () {
    $deck = practiceDeck();
    practiceCard($deck, StudyCardType::TrueFalse, [
        'options' => null,
        'answer_text' => 'false',
    ]);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();
    $item = StudySessionItem::query()->firstOrFail();

    $this->post(route('study.practice.submit', $session), ['answers' => [$item->id => 0]]);

    $this->get(route('study.practice.show', $session))
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.correct', 0)
            ->where('results.items.0.correct_answer', 'False'));
});

it('cannot be played through the review player', function () {
    $deck = practiceDeck();
    practiceCard($deck, StudyCardType::MultipleChoice, [
        'options' => [
            ['text' => 'ATP', 'is_correct' => true],
            ['text' => 'DNA', 'is_correct' => false],
        ],
    ]);

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();

    $this->get(route('study.session', $session))->assertNotFound();
    $this->post(route('study.answer', $session), ['rating' => 'good'])->assertNotFound();

    expect(StudyReviewLog::count())->toBe(0)
        ->and(StudyCardState::count())->toBe(0);
});

it('does not offer an active practice attempt as a session to continue', function () {
    $deck = practiceDeck();
    practiceCard($deck, StudyCardType::Identification, ['answer_text' => 'ATP']);

    $this->post(route('study.practice.start', $deck));

    $this->get(route('study.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('decks.0.active_session_id', null));

    $this->get(route('study.show', $deck))
        ->assertInertia(fn (Assert $page) => $page
            ->where('active_session_id', null));
});

it('exposes the practice count on the deck page', function () {
    $deck = practiceDeck();
    practiceCard($deck, StudyCardType::MultipleChoice);
    practiceCard($deck, StudyCardType::Basic);

    $this->get(route('study.show', $deck))
        ->assertInertia(fn (Assert $page) => $page
            ->where('practice_count', 2));
});

it('auto-generates multiple-choice distractors for a pure Basic deck and grades it accurately', function () {
    $deck = practiceDeck();

    $pairs = [
        ['Which digits can a binary number use?', 'Only 0 and 1.'],
        ['How many bits are in a byte?', 'Eight bits.'],
        ['How many bits are in a nibble?', 'Four bits.'],
        ['What base is hexadecimal?', 'Base 16.'],
    ];

    foreach ($pairs as $index => [$front, $back]) {
        practiceCard($deck, StudyCardType::Basic, [
            'front' => $front,
            'back' => $back,
            'position' => $index,
        ]);
    }

    $this->post(route('study.practice.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();

    expect($session->cards_total)->toBe(4);

    $response = $this->get(route('study.practice.show', $session))->assertOk();
    $questions = $response->viewData('page')['props']['questions'];

    expect($questions)->toHaveCount(4);

    $answers = [];
    foreach ($questions as $qIndex => $question) {
        expect($question['type'])->toBe('multiple_choice')
            ->and($question['options'])->toHaveCount(4)
            ->and(array_key_exists('is_correct', $question['options'][0]))->toBeFalse();

        $expectedBack = $pairs[$qIndex][1];
        $correctIdx = collect($question['options'])->search(fn (array $opt): bool => $opt['text'] === $expectedBack);
        expect($correctIdx)->not->toBeFalse();
        $answers[$question['id']] = $correctIdx;
    }

    $this->post(route('study.practice.submit', $session), ['answers' => $answers])
        ->assertRedirect(route('study.practice.show', $session));

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.correct', 4)
            ->where('results.accuracy', 100)
            ->where('results.items.0.correct_answer', 'Only 0 and 1.'));
});

it('includes Cloze cards in practice with masked prompts and grades normalized blank answers', function () {
    $deck = practiceDeck();

    practiceCard($deck, StudyCardType::Cloze, [
        'front' => 'A byte has {{c1::eight::count}} bits.',
        'back' => 'One byte equals 8 bits.',
    ]);

    $this->post(route('study.practice.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('questions.0.type', 'cloze')
            ->where('questions.0.front', 'A byte has [count] bits.')
            ->where('questions.0.options', null));

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$item->id => '  EIGHT '],
    ])->assertRedirect(route('study.practice.show', $session));

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.correct', 1)
            ->where('results.items.0.correct_answer', 'eight'));
});
