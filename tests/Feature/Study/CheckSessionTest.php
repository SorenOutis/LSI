<?php

use App\Enums\StudyCardType;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudySession;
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

function checkDeck(Workspace $workspace, array $deckAttributes = [], bool $courseTest = true): StudyDeck
{
    $attributes = array_merge(['workspace_id' => $workspace->id], $deckAttributes);

    if ($courseTest) {
        $course = Course::factory()->forWorkspace($workspace)->create();
        $module = CourseModule::factory()->forCourse($course)->create();
        $lesson = Lesson::factory()->forModule($module)->create();
        $attributes['source_lesson_id'] = $lesson->id;
    }

    return StudyDeck::factory()->published()->create($attributes);
}

function checkCard(StudyDeck $deck, array $attributes = []): StudyCard
{
    return StudyCard::factory()->create(array_merge([
        'study_deck_id' => $deck->id,
        'type' => StudyCardType::MultipleChoice,
        'front' => 'Which one is right?',
        'options' => [
            ['text' => 'Wrong A', 'is_correct' => false],
            ['text' => 'Right', 'is_correct' => true],
            ['text' => 'Wrong B', 'is_correct' => false],
        ],
        'explanation' => 'Right is correct because reasons.',
    ], $attributes));
}

/**
 * Shown correct index for a card in a started session. Practice now
 * shuffles authored options at session start, so tests must find the
 * correct choice by its shown position, not by the stored order.
 */
function shownCorrectIndex(StudySession $session, int $cardId, string $correctText): int
{
    $page = test()->get(route('study.practice.show', $session))->assertOk();
    $questions = $page->viewData('page')['props']['questions'] ?? [];
    $question = collect($questions)->firstWhere('study_card_id', $cardId);

    if ($question === null) {
        // Completed session: the page no longer carries questions.
        $stored = collect($session->items()->firstWhere('study_card_id', $cardId)?->response['display_options'] ?? []);
        $index = $stored->search(fn (array $opt): bool => ($opt['text'] ?? '') === $correctText);

        return $index === false ? -1 : (int) $index;
    }

    $index = collect($question['options'])->search(fn (array $opt): bool => ($opt['text'] ?? '') === $correctText);

    return $index === false ? -1 : (int) $index;
}

function startCheck(StudyDeck $deck): StudySession
{
    test()->post(route('study.practice.start', $deck))->assertRedirect();

    return StudySession::query()->firstOrFail();
}

it('renders the check session for a course test and withholds answers', function (): void {
    $deck = checkDeck($this->workspace);
    checkCard($deck);
    $session = startCheck($deck);

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/CheckSession')
            ->has('questions', 1)
            ->missing('questions.0.options.0.is_correct')
            ->missing('questions.0.explanation')
            ->missing('questions.0.back')
        );
});

it('renders the check results for a completed course test', function (): void {
    $deck = checkDeck($this->workspace);
    $first = checkCard($deck);
    checkCard($deck, [
        'front' => 'Second question?',
        'options' => [
            ['text' => 'Right too', 'is_correct' => true],
            ['text' => 'Wrong too', 'is_correct' => false],
        ],
    ]);
    $session = startCheck($deck);
    $items = $session->items()->orderBy('position')->get();
    $firstItem = $items->firstWhere('study_card_id', $first->id);

    $this->postJson(route('study.practice.hint', $session), [
        'item_id' => $firstItem->id,
        'excluded' => [],
    ])->assertOk();

    $answers = [];
    foreach ($items as $item) {
        $answers[$item->id] = $item->study_card_id === $first->id
            ? shownCorrectIndex($session, $first->id, 'Right')
            : shownCorrectIndex($session, $item->study_card_id, 'Right too');
    }

    // Second item is intentionally wrong: use the wrong shown index.
    $secondItem = $items->firstWhere('study_card_id', '!=', $first->id);
    if ($secondItem !== null) {
        $secondCorrect = $answers[$secondItem->id];
        $answers[$secondItem->id] = $secondCorrect === 0 ? 1 : 0;
    }

    $this->post(route('study.practice.submit', $session), [
        'answers' => $answers,
    ])->assertRedirect(route('study.practice.show', $session));

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/CheckSession')
            ->where('results.correct', 1)
            ->where('results.total', 2)
            ->where('results.best_streak', 1)
            ->where('results.hints_used', 1)
            ->where('results.duration_seconds', fn ($value) => is_int($value) && $value >= 0)
        );
});

it('shows the course finish state after the last lesson test', function (): void {
    $course = Course::factory()->forWorkspace($this->workspace)->create();
    $module = CourseModule::factory()->forCourse($course)->create();
    $first = Lesson::factory()->forModule($module)->create(['estimated_minutes' => 30]);
    $last = Lesson::factory()->forModule($module)->create(['estimated_minutes' => 45]);
    LessonUserProgress::factory()->create([
        'user_id' => $this->student->id,
        'lesson_id' => $first->id,
        'completed' => true,
    ]);

    $deck = StudyDeck::factory()->published()->create([
        'workspace_id' => $this->workspace->id,
        'source_lesson_id' => $last->id,
        'practice_xp' => 10,
    ]);
    checkCard($deck);
    $session = startCheck($deck);
    $itemId = $session->items()->firstOrFail()->id;
    $cardId = $session->items()->firstOrFail()->study_card_id;

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$itemId => shownCorrectIndex($session, $cardId, 'Right')],
    ])->assertRedirect(route('study.practice.show', $session));

    $certificateId = CourseCertificate::query()
        ->where('user_id', $this->student->id)
        ->where('course_id', $course->id)
        ->value('id');

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/CheckSession')
            ->where('results.next_step.kind', 'continue_course')
            ->where('results.next_step.finish.course_complete', true)
            ->where('results.next_step.finish.certificate_url', fn ($value) => is_string($value) && $value !== '')
        );
});

it('shows the old practice page for a non-course drill', function (): void {
    $deck = checkDeck($this->workspace, [], courseTest: false);
    checkCard($deck);
    $session = startCheck($deck);

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Practice')
        );
});

it('checks one pick and returns feedback with the correct index', function (): void {
    $deck = checkDeck($this->workspace);
    $card = checkCard($deck);
    $session = startCheck($deck);
    $itemId = $session->items()->firstOrFail()->id;
    $correctIndex = shownCorrectIndex($session, $card->id, 'Right');
    $wrongIndex = $correctIndex === 0 ? 1 : 0;

    $this->postJson(route('study.practice.check', $session), [
        'item_id' => $itemId,
        'picked' => $correctIndex,
    ])
        ->assertOk()
        ->assertJsonPath('correct', true)
        ->assertJsonPath('correct_index', $correctIndex)
        ->assertJsonPath('explanation', 'Right is correct because reasons.');

    $this->postJson(route('study.practice.check', $session), [
        'item_id' => $itemId,
        'picked' => $wrongIndex,
    ])
        ->assertOk()
        ->assertJsonPath('correct', false)
        ->assertJsonPath('correct_index', $correctIndex);
});

it('strikes one wrong option for a hint and never the correct one', function (): void {
    $deck = checkDeck($this->workspace);
    $card = checkCard($deck);
    $session = startCheck($deck);
    $itemId = $session->items()->firstOrFail()->id;
    $correctIndex = shownCorrectIndex($session, $card->id, 'Right');

    $response = $this->postJson(route('study.practice.hint', $session), [
        'item_id' => $itemId,
        'excluded' => [],
    ])->assertOk();

    expect($response->json('strike_index'))->not->toBe($correctIndex)
        ->and($response->json('strike_index'))->toBeIn([0, 1, 2]);
});

it('limits hints to 2 per check session and exposes remaining counts', function (): void {
    $deck = checkDeck($this->workspace);
    checkCard($deck, [
        'front' => 'Hint limit question?',
        'options' => [
            ['text' => 'Right', 'is_correct' => true],
            ['text' => 'Wrong 1', 'is_correct' => false],
            ['text' => 'Wrong 2', 'is_correct' => false],
            ['text' => 'Wrong 3', 'is_correct' => false],
        ],
    ]);
    $session = startCheck($deck);
    $itemId = $session->items()->firstOrFail()->id;

    $first = $this->postJson(route('study.practice.hint', $session), [
        'item_id' => $itemId,
        'excluded' => [],
    ])->assertOk()
        ->assertJsonPath('hints_used', 1)
        ->assertJsonPath('hints_remaining', 1);

    $second = $this->postJson(route('study.practice.hint', $session), [
        'item_id' => $itemId,
        'excluded' => [$first->json('strike_index')],
    ])->assertOk()
        ->assertJsonPath('hints_used', 2)
        ->assertJsonPath('hints_remaining', 0);

    $this->postJson(route('study.practice.hint', $session), [
        'item_id' => $itemId,
        'excluded' => [$first->json('strike_index'), $second->json('strike_index')],
    ])->assertStatus(422)
        ->assertJsonPath('message', 'No hints remaining for this check.');

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('session.hints_used', 2)
            ->where('session.hints_limit', 2)
        );
});

it('requires a pick to check and rejects checks after finish', function (): void {
    $deck = checkDeck($this->workspace);
    checkCard($deck);
    $session = startCheck($deck);
    $itemId = $session->items()->firstOrFail()->id;

    $this->postJson(route('study.practice.check', $session), [
        'item_id' => $itemId,
    ])->assertUnprocessable();

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$itemId => shownCorrectIndex($session, $session->items()->firstOrFail()->study_card_id, 'Right')],
    ])->assertRedirect(route('study.practice.show', $session));

    $this->postJson(route('study.practice.check', $session), [
        'item_id' => $itemId,
        'picked' => 0,
    ])->assertStatus(422);
});
