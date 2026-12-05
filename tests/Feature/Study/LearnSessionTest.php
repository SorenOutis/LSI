<?php

use App\Enums\StudyRating;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemProgress;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CourseProgressService;
use App\Services\CourseResumeService;
use App\Study\StudySessionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
    ]);

    $this->student = User::factory()->create();
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);
    $this->actingAs($this->student);

    $this->admin = User::factory()->create();
    $this->deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create();

    $this->service = app(StudySessionService::class);
});

function learnCard(StudyDeck $deck, array $attributes = []): StudyCard
{
    return StudyCard::factory()->create(array_merge([
        'study_deck_id' => $deck->id,
    ], $attributes));
}

function learnDeck(int $cardCount = 3): StudyDeck
{
    $deck = test()->deck;

    foreach (range(1, $cardCount) as $i) {
        learnCard($deck);
    }

    return $deck;
}

it('queues only unseen cards for a learn session', function () {
    $deck = learnDeck(3);

    // One card already has state — it must not reappear in Learn.
    $seen = learnCard($deck);
    StudyCardState::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $seen->id,
    ]);

    $session = $this->service->openLearn($deck, $this->student, CarbonImmutable::now());

    expect($session)->not->toBeNull()
        ->and($session->mode)->toBe(StudySession::MODE_LEARN)
        ->and($session->cards_total)->toBe(3)
        ->and($session->items()->pluck('study_card_id'))->not->toContain($seen->id);
});

it('respects the daily new-card limit in learn mode', function () {
    $deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'new_cards_per_day' => 2,
    ]);

    foreach (range(1, 5) as $i) {
        learnCard($deck);
    }

    $session = $this->service->openLearn($deck, $this->student, CarbonImmutable::now());

    expect($session->cards_total)->toBe(2);
});

it('still-learning requeues the card without any SRS state, log or XP', function () {
    $deck = learnDeck(2);
    $session = $this->service->openLearn($deck, $this->student, CarbonImmutable::now());
    $item = $this->service->nextItem($session);

    $this->service->answer($session, $item, StudyRating::Again, null, CarbonImmutable::now());

    $session->refresh();

    expect($session->cards_completed)->toBe(0)
        ->and($session->xp_awarded)->toBe(0)
        ->and(StudyCardState::where('user_id', $this->student->id)->count())->toBe(0)
        ->and(StudyReviewLog::count())->toBe(0)
        // The card moves to the end of the queue, still unanswered.
        ->and($item->refresh()->answered_at)->toBeNull()
        ->and($this->service->nextItem($session))->not->toBeNull();
});

it('got-it creates the first SRS state, review log and XP', function () {
    $deck = learnDeck(1);
    $session = $this->service->openLearn($deck, $this->student, CarbonImmutable::now());
    $item = $this->service->nextItem($session);

    $this->service->answer($session, $item, StudyRating::Good, null, CarbonImmutable::now());

    $state = StudyCardState::query()
        ->where('user_id', $this->student->id)
        ->where('study_card_id', $item->study_card_id)
        ->first();

    expect($state)->not->toBeNull()
        ->and($state->due_at)->not->toBeNull()
        ->and(StudyReviewLog::where('study_card_id', $item->study_card_id)->where('was_new_card', true)->count())->toBe(1)
        ->and($session->refresh()->cards_completed)->toBe(1)
        ->and($session->xp_awarded)->toBeGreaterThan(0);
});

it('completes a learn session once every card is learned', function () {
    $deck = learnDeck(2);
    $session = $this->service->openLearn($deck, $this->student, CarbonImmutable::now());

    foreach ($session->items()->orderBy('position')->get() as $item) {
        $current = $this->service->nextItem($session->refresh());
        $this->service->answer($session, $current, StudyRating::Good, null, CarbonImmutable::now());
    }

    expect($session->refresh()->status)->toBe(StudySession::STATUS_COMPLETED);
});

it('finishing a session completes the deck lesson item and can complete the lesson', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create(['admin_id' => $this->admin->id]);
    $this->student->courses()->attach($course->id);
    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create();
    $deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $lesson->id,
    ]);
    learnCard($deck);
    learnCard($deck);

    $item = LessonItem::factory()->create([
        'lesson_id' => $lesson->id,
        'workspace_id' => $lesson->workspace_id,
        'type' => 'study_deck',
        'study_deck_id' => $deck->id,
    ]);

    $session = $this->service->openLearn($deck, $this->student, CarbonImmutable::now());

    while ($current = $this->service->nextItem($session->refresh())) {
        $this->service->answer($session, $current, StudyRating::Good, null, CarbonImmutable::now());
    }

    expect($item->progress()->where('user_id', $this->student->id)->value('status'))->toBe('completed')
        ->and($session->refresh()->status)->toBe(StudySession::STATUS_COMPLETED);
});

it('finishing a review session also completes the deck lesson item', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create(['admin_id' => $this->admin->id]);
    $this->student->courses()->attach($course->id);
    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create();
    $deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $lesson->id,
    ]);

    $card = learnCard($deck);
    StudyCardState::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $card->id,
        'due_at' => CarbonImmutable::now()->subHour(),
    ]);

    LessonItem::factory()->create([
        'lesson_id' => $lesson->id,
        'workspace_id' => $lesson->workspace_id,
        'type' => 'study_deck',
        'study_deck_id' => $deck->id,
    ]);

    $session = $this->service->open($deck, $this->student, CarbonImmutable::now());
    expect($session->mode)->toBe(StudySession::MODE_REVIEW);

    $current = $this->service->nextItem($session);
    $this->service->answer($session, $current, StudyRating::Good, null, CarbonImmutable::now());

    expect(LessonUserProgress::where('lesson_id', $lesson->id)->where('completed', true)->exists())->toBeTrue();
});

it('does not complete deck items for students who are not enrolled in the course', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create(['admin_id' => $this->admin->id]);
    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create();
    $deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $lesson->id,
    ]);
    learnCard($deck);

    LessonItem::factory()->create([
        'lesson_id' => $lesson->id,
        'workspace_id' => $lesson->workspace_id,
        'type' => 'study_deck',
        'study_deck_id' => $deck->id,
    ]);

    $session = $this->service->openLearn($deck, $this->student, CarbonImmutable::now());

    while ($current = $this->service->nextItem($session->refresh())) {
        $this->service->answer($session, $current, StudyRating::Good, null, CarbonImmutable::now());
    }

    expect(LessonItemProgress::count())->toBe(0);
});

it('keeps review and learn sessions separate', function () {
    $deck = learnDeck(3);

    // All cards seen so review mode has work; learn mode has none.
    foreach ($deck->cards as $card) {
        StudyCardState::factory()->create([
            'user_id' => $this->student->id,
            'study_card_id' => $card->id,
            'due_at' => CarbonImmutable::now()->subHour(),
        ]);
    }

    expect($this->service->startLearn($deck, $this->student, CarbonImmutable::now()))->toBeNull()
        ->and($this->service->open($deck, $this->student, CarbonImmutable::now()))->not->toBeNull();
});

it('starts and runs a learn session through the HTTP endpoints', function () {
    $deck = learnDeck(2);

    $this->post(route('study.learn.start', $deck))
        ->assertRedirect();

    $session = StudySession::query()
        ->where('user_id', $this->student->id)
        ->where('mode', StudySession::MODE_LEARN)
        ->firstOrFail();

    $this->get(route('study.session', $session))->assertOk();

    $item = $this->service->nextItem($session);

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'good',
    ])->assertRedirect();

    expect($session->refresh()->cards_completed)->toBe(1);
});

it('exposes the learnable flag on deck lesson items', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create(['admin_id' => $this->admin->id]);
    $this->student->courses()->attach($course->id);
    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create();
    $deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $lesson->id,
    ]);
    $card = learnCard($deck);

    LessonItem::factory()->create([
        'lesson_id' => $lesson->id,
        'workspace_id' => $lesson->workspace_id,
        'type' => 'study_deck',
        'study_deck_id' => $deck->id,
    ]);

    $page = $this->get(route('courses.lesson', [$course, $lesson]));
    $page->assertOk();

    // The Inertia payload is HTML-escaped inside the data-page attribute.
    $json = $page->getContent();

    expect($json)->toContain('learnable&quot;:true');

    // Once the card has been seen, the deck is no longer learnable.
    StudyCardState::factory()->create([
        'user_id' => $this->student->id,
        'study_card_id' => $card->id,
    ]);

    $json = $this->get(route('courses.lesson', [$course, $lesson]))->getContent();

    expect($json)->toContain('learnable&quot;:false');
});

it('finds the resume point across enrolled courses for the dashboard', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create(['admin_id' => $this->admin->id]);
    $this->student->courses()->attach($course->id);
    $module = CourseModule::factory()->forCourse($course)->create();
    $lessonA = Lesson::factory()->forModule($module)->create(['title' => 'First']);
    Lesson::factory()->forModule($module)->create(['title' => 'Second']);

    // Complete the first lesson; the resume point becomes the second.
    app(CourseProgressService::class)->completeLesson(
        $this->student,
        $course,
        $lessonA,
        CarbonImmutable::now(),
    );

    $resume = app(CourseResumeService::class)->forUser($this->student);

    expect($resume)->not->toBeNull()
        ->and($resume['course']['id'])->toBe((int) $course->id)
        ->and($resume['lesson']['title'])->toBe('Second')
        ->and($resume['completed_lessons'])->toBe(1)
        ->and($resume['total_lessons'])->toBe(2);
});

it('names the first unfinished item as the resume step', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create(['admin_id' => $this->admin->id]);
    $this->student->courses()->attach($course->id);
    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create();

    LessonItem::factory()->forLesson($lesson)->create(['type' => 'video', 'title' => 'Watch intro']);
    LessonItem::factory()->forLesson($lesson)->create(['type' => 'reading', 'title' => 'Read chapter']);

    $resume = app(CourseResumeService::class)->forUser($this->student);

    expect($resume['item']['title'])->toBe('Watch intro')
        ->and($resume['item']['type_label'])->toBe('Video');
});
