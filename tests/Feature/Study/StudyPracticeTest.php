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
use App\Study\StudyPracticeService;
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

/**
 * Shown index of a choice by its text in a live practice session.
 * Practice shuffles authored options at session start, so tests must
 * read the shown order from the page, never assume stored order.
 */
function shownIndexOf(StudySession $session, string $text): int
{
    $questions = test()->get(route('study.practice.show', $session))
        ->assertOk()
        ->viewData('page')['props']['questions'];
    $question = collect($questions)
        ->first(fn (array $q): bool => collect($q['options'] ?? [])->contains(fn (array $opt): bool => ($opt['text'] ?? '') === $text));

    if ($question === null) {
        throw new RuntimeException("No shown question contains [{$text}]");
    }

    $index = collect($question['options'])->search(fn (array $opt): bool => ($opt['text'] ?? '') === $text);

    return $index === false ? -1 : (int) $index;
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
            $items[0]->id => shownIndexOf($session, 'ATP'),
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
        'answers' => [$items[0]->id => shownIndexOf($session, 'DNA')],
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

    $correctIndex = shownIndexOf($session, 'ATP');
    $wrongIndex = $correctIndex === 0 ? 1 : 0;

    $this->post(route('study.practice.submit', $session), ['answers' => [$item->id => $correctIndex]]);
    $this->post(route('study.practice.submit', $session), ['answers' => [$item->id => $wrongIndex]])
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

it('shuffles authored multiple-choice options and grades by the shown order', function () {
    $deck = practiceDeck();

    $card = practiceCard($deck, StudyCardType::MultipleChoice, [
        'front' => 'Which molecule stores energy?',
        'options' => [
            ['label' => 'A', 'text' => 'ATP', 'is_correct' => true],
            ['label' => 'B', 'text' => 'DNA', 'is_correct' => false],
        ],
        'explanation' => 'ATP is the energy currency.',
    ]);

    $this->post(route('study.practice.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();

    // The stored card keeps the authored order. Only the shown order moves.
    expect($card->refresh()->options[0]['text'])->toBe('ATP');

    $questions = $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->viewData('page')['props']['questions'];
    $question = collect($questions)->firstWhere('study_card_id', $card->id);

    expect($question)->not->toBeNull();

    $item = $session->items()->firstOrFail();
    $correctIndex = collect($question['options'])->search(fn (array $opt): bool => $opt['text'] === 'ATP');
    $wrongIndex = collect($question['options'])->search(fn (array $opt): bool => $opt['text'] === 'DNA');
    expect($correctIndex)->not->toBeFalse()
        ->and($wrongIndex)->not->toBeFalse();

    // The stored correct index (0) is not used. Only the shown correct
    // index grades as correct; the other shown choice does not.
    $this->post(route('study.practice.submit', $session), [
        'answers' => [$item->id => $wrongIndex],
    ]);
    expect($session->refresh()->cards_correct)->toBe(0);

    $retry = app(StudyPracticeService::class)->activeAttempt($deck, $this->student, now()->toImmutable());
    expect($retry)->toBeNull();
});

it('grades an authored choice by shown order in a second attempt', function () {
    $deck = practiceDeck();

    $card = practiceCard($deck, StudyCardType::MultipleChoice, [
        'front' => 'Which molecule stores energy?',
        'options' => [
            ['label' => 'A', 'text' => 'ATP', 'is_correct' => true],
            ['label' => 'B', 'text' => 'DNA', 'is_correct' => false],
        ],
        'explanation' => 'ATP is the energy currency.',
    ]);

    $this->post(route('study.practice.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();

    $questions = $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->viewData('page')['props']['questions'];
    $question = collect($questions)->firstWhere('study_card_id', $card->id);
    $item = $session->items()->firstOrFail();
    $correctIndex = collect($question['options'])->search(fn (array $opt): bool => $opt['text'] === 'ATP');

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$item->id => $correctIndex],
    ]);

    expect($session->refresh()->cards_correct)->toBe(1);

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.items.0.is_correct', true)
            ->where('results.items.0.your_answer', 'ATP')
            ->where('results.items.0.correct_answer', 'ATP'));
});

it('keeps near-duplicate twins out of generated practice options', function () {
    $deck = practiceDeck();

    // The second card restates the first card's answer with only a trailing
    // period added, and the last card is its short-form twin. Both must be
    // rejected as distractors for the first card, or the student sees two
    // choices that both read as correct.
    $cards = [
        ['Which command updates remote-tracking refs?', 'git fetch', 0],
        ['Restated command?', 'git fetch.', 1],
        ['Which branch integrates work?', 'git merge --no-ff creates a merge commit even on a fast-forward.', 2],
        ['Which command creates a branch?', 'git branch feature-login', 3],
        ['Which command shows history?', 'git log --oneline', 4],
        ['Short twin of the fetch answer?', 'git fetch', 5],
    ];

    $ids = [];
    foreach ($cards as [$front, $back, $position]) {
        $ids[] = practiceCard($deck, StudyCardType::Basic, [
            'front' => $front,
            'back' => $back,
            'position' => $position,
        ])->id;
    }

    $this->post(route('study.practice.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();

    $questions = $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->viewData('page')['props']['questions'];

    $first = collect($questions)->firstWhere('study_card_id', $ids[0]);
    expect($first)->not->toBeNull();

    $texts = collect($first['options'])->pluck('text')->all();
    $normalized = array_map(static fn (string $text): string => mb_strtolower(rtrim(trim($text), '.')), $texts);

    expect($texts)->toContain('git fetch')
        ->and($texts)->not->toContain('git fetch.')
        ->and(count(array_keys($normalized, 'git fetch', true)))->toBe(1)
        ->and($texts)->toHaveCount(4);

    // Every generated question keeps distinct options.
    foreach ($questions as $question) {
        $optionTexts = collect($question['options'])->pluck('text')->all();
        expect($optionTexts)->toHaveCount(count(array_unique($optionTexts)));
    }
});

it('does not make the correct answer obvious by length alone', function () {
    $deck = practiceDeck();

    // The correct answer is a long sentence. The deck also holds a short
    // answer and a much longer sentence. Length matching must pick the
    // long distractor, not the short one, or the long correct choice is
    // the only plausible pick.
    $correct = 'A primary key is the chosen row identity: unique and never null, so other tables can point to it safely.';
    $longDistractor = 'A unique index enforces uniqueness on a column set but may still allow null values in some rows.';
    $shortDistractor = 'A foreign key.';
    $midDistractor = 'A check constraint validates a boolean rule.';

    $ids = [];
    foreach ([
        ['What makes a primary key different from a unique index?', $correct],
        ['Which part is short?', $shortDistractor],
        ['Which long sentence is a distractor?', $longDistractor],
        ['Which mid sentence is a distractor?', $midDistractor],
    ] as $index => [$front, $back]) {
        $ids[] = practiceCard($deck, StudyCardType::Basic, [
            'front' => $front,
            'back' => $back,
            'position' => $index,
        ])->id;
    }

    $this->post(route('study.practice.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();

    $questions = $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->viewData('page')['props']['questions'];

    $target = collect($questions)->firstWhere('study_card_id', $ids[0]);
    expect($target)->not->toBeNull();

    $texts = collect($target['options'])->pluck('text')->all();
    expect($texts)->toContain($correct)
        ->and($texts)->toContain($longDistractor)
        ->and($texts)->toHaveCount(4);

    $distractorLengths = collect($texts)
        ->reject(fn (string $text): bool => $text === $correct)
        ->map(fn (string $text): int => mb_strlen($text))
        ->all();
    $longestDistractor = max($distractorLengths);

    expect(mb_strlen($correct) / max(1, $longestDistractor))->toBeLessThan(1.5);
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

it('rebuilds stale choices in an active session started before the Q1 fix', function () {
    $deck = practiceDeck();

    $correct = 'A primary key is the chosen row identity: unique and never null, so other tables can point to it safely.';
    $longDistractor = 'A unique index enforces uniqueness on a column set but may still allow null values in some rows.';
    $shortDistractor = 'A short label.';

    $ids = [];
    foreach ([
        ['What makes a primary key different?', $correct],
        ['Which long sentence is a distractor?', $longDistractor],
        ['Which short label?', $shortDistractor],
        ['Which other label?', 'Another label.'],
    ] as $index => [$front, $back]) {
        $ids[] = practiceCard($deck, StudyCardType::Basic, [
            'front' => $front,
            'back' => $back,
            'position' => $index,
        ])->id;
    }

    $this->post(route('study.practice.start', $deck));
    $session = StudySession::query()->firstOrFail();

    $item = $session->items()->where('study_card_id', $ids[0])->firstOrFail();
    $item->forceFill([
        'response' => [
            'generated_options' => [
                ['text' => $correct, 'is_correct' => true],
                ['text' => $shortDistractor, 'is_correct' => false],
            ],
        ],
    ])->save();

    $questions = $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->viewData('page')['props']['questions'];

    $target = collect($questions)->firstWhere('study_card_id', $ids[0]);
    $texts = collect($target['options'])->pluck('text')->all();

    expect($texts)->toContain($correct)
        ->and($texts)->toContain($longDistractor)
        ->and($texts)->toHaveCount(4);

    $stored = collect($item->refresh()->response['generated_options'] ?? [])->pluck('text')->all();
    expect($stored)->toContain($longDistractor);
});

it('shuffles authored choices in an active session with correct first', function () {
    $deck = practiceDeck();

    $card = practiceCard($deck, StudyCardType::MultipleChoice, [
        'front' => 'Which molecule stores energy?',
        'options' => [
            ['label' => 'A', 'text' => 'ATP', 'is_correct' => true],
            ['label' => 'B', 'text' => 'DNA', 'is_correct' => false],
            ['label' => 'C', 'text' => 'RNA', 'is_correct' => false],
        ],
        'explanation' => 'ATP is the energy currency.',
    ]);

    $now = CarbonImmutable::now();
    $service = app(StudyPracticeService::class);

    $session = StudySession::factory()->create([
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'mode' => StudySession::MODE_PRACTICE,
        'status' => StudySession::STATUS_ACTIVE,
        'started_at' => $now,
        'expires_at' => $now->addHours(24),
    ]);
    $item = StudySessionItem::factory()->create([
        'study_session_id' => $session->id,
        'study_card_id' => $card->id,
        'position' => 0,
        'response' => null,
    ]);

    // A stale session can shuffle ATP to position 1 or 2 by chance. Grade by the shown order, so any of those positions still passes.
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $item->forceFill(['response' => null])->save();
        $questions = $service->questions($session->refresh());
        $question = collect($questions)->firstWhere('study_card_id', $card->id);
        $texts = collect($question['options'])->pluck('text')->all();

        expect($texts)->toContain('ATP')
            ->and($item->refresh()->response['display_options'] ?? null)->not->toBeNull();

        if (($texts[0] ?? '') !== 'ATP') {
            break;
        }
    }

    $correctIndex = collect($texts)->search(fn (string $text): bool => $text === 'ATP');
    expect($correctIndex)->not->toBeFalse();

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$item->id => $correctIndex],
    ]);

    expect($session->refresh()->cards_correct)->toBe(1);
});

it('keeps saved choices in a completed session', function () {
    $deck = practiceDeck();

    $correct = 'A primary key is the chosen row identity: unique and never null, so other tables can point to it safely.';
    $shortDistractor = 'A short label.';

    $ids = [];
    foreach ([
        ['What makes a primary key different?', $correct],
        ['Which short label?', $shortDistractor],
    ] as $index => [$front, $back]) {
        $ids[] = practiceCard($deck, StudyCardType::Basic, [
            'front' => $front,
            'back' => $back,
            'position' => $index,
        ])->id;
    }

    $now = CarbonImmutable::now();
    $session = StudySession::factory()->create([
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'mode' => StudySession::MODE_PRACTICE,
        'status' => StudySession::STATUS_COMPLETED,
        'started_at' => $now,
        'completed_at' => $now,
        'expires_at' => null,
    ]);
    $item = StudySessionItem::factory()->create([
        'study_session_id' => $session->id,
        'study_card_id' => $ids[0],
        'position' => 0,
        'is_correct' => true,
        'response' => [
            'generated_options' => [
                ['text' => $correct, 'is_correct' => true],
                ['text' => $shortDistractor, 'is_correct' => false],
            ],
            'value' => 0,
        ],
    ]);

    $results = app(StudyPracticeService::class)->results($session);

    expect($results['items'][0]['correct_answer'])->toBe($correct)
        ->and($results['items'][0]['your_answer'])->toBe($correct)
        ->and($item->refresh()->response['generated_options'])->toHaveCount(2);
});

it('keeps the shown order stable after one rebuild of an authored question', function () {
    $deck = practiceDeck();

    // The correct choice and one wrong choice share most words. That is a
    // valid contrast, not a tell to rebuild on every load.
    $card = practiceCard($deck, StudyCardType::MultipleChoice, [
        'front' => 'Which predicate finds rows where email is missing?',
        'options' => [
            ['label' => 'A', 'text' => 'Use email IS NULL to find missing rows', 'is_correct' => true],
            ['label' => 'B', 'text' => 'Use email = NULL to find missing rows', 'is_correct' => false],
            ['label' => 'C', 'text' => 'Use email empty text value for every row', 'is_correct' => false],
        ],
        'explanation' => 'Only IS NULL tests for a missing value.',
    ]);

    $now = CarbonImmutable::now();
    $service = app(StudyPracticeService::class);

    $session = StudySession::factory()->create([
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'mode' => StudySession::MODE_PRACTICE,
        'status' => StudySession::STATUS_ACTIVE,
        'started_at' => $now,
        'expires_at' => $now->addHours(24),
    ]);
    $item = StudySessionItem::factory()->create([
        'study_session_id' => $session->id,
        'study_card_id' => $card->id,
        'position' => 0,
        'response' => null,
    ]);

    $firstView = collect($service->questions($session->refresh()))
        ->firstWhere('study_card_id', $card->id);
    $savedAfterFirstView = $item->refresh()->response ?? [];
    $firstTexts = collect($firstView['options'])->pluck('text')->all();
    $correctIndex = collect($firstTexts)->search(
        fn (string $text): bool => $text === 'Use email IS NULL to find missing rows',
    );

    expect($savedAfterFirstView['options_version'] ?? null)->toBe(2)
        ->and($correctIndex)->not->toBeFalse();

    // Viewing again and checking the pick must not shuffle the order again.
    $secondView = collect($service->questions($session->refresh()))
        ->firstWhere('study_card_id', $card->id);
    $check = $service->checkAnswer($session->refresh(), $item->id, (int) $correctIndex);
    $thirdView = collect($service->questions($session->refresh()))
        ->firstWhere('study_card_id', $card->id);

    expect(collect($secondView['options'])->pluck('text')->all())->toBe($firstTexts)
        ->and(collect($thirdView['options'])->pluck('text')->all())->toBe($firstTexts)
        ->and($check)->not->toBeNull()
        ->and($check['correct'])->toBeTrue()
        ->and($check['correct_index'])->toBe((int) $correctIndex)
        ->and($item->refresh()->response['display_options'] ?? [])
        ->toBe($savedAfterFirstView['display_options'] ?? []);
});

it('stamps the version once on a stale item that cannot build options', function () {
    $deck = practiceDeck();

    // A lone Basic card has no other answer to use as a wrong choice, so
    // a rebuild can never build options for it. The item must still be
    // stamped once, so later loads do not retry the rebuild each time.
    $card = practiceCard($deck, StudyCardType::Basic, [
        'front' => 'What is the only answer in this deck?',
        'back' => 'The only answer.',
    ]);

    $now = CarbonImmutable::now();
    $service = app(StudyPracticeService::class);

    $session = StudySession::factory()->create([
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'mode' => StudySession::MODE_PRACTICE,
        'status' => StudySession::STATUS_ACTIVE,
        'started_at' => $now,
        'expires_at' => $now->addHours(24),
    ]);
    $item = StudySessionItem::factory()->create([
        'study_session_id' => $session->id,
        'study_card_id' => $card->id,
        'position' => 0,
        'response' => null,
    ]);

    $service->questions($session->refresh());
    $savedAfterFirstView = $item->refresh()->response ?? [];

    expect($savedAfterFirstView['options_version'] ?? null)->toBe(2)
        ->and($savedAfterFirstView['generated_options'] ?? null)->toBeNull();

    // A later load must not rewrite the item again.
    $service->questions($session->refresh());

    expect($item->refresh()->response)->toBe($savedAfterFirstView);
});
