<?php

use App\Enums\LessonItemType;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemProgress;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CourseProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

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
    $this->withoutVite();

    $this->course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Networking',
        'enforce_sequence' => false,
    ]);
    $this->student->courses()->attach($this->course->id);

    $module = CourseModule::factory()->forCourse($this->course)->create();
    $this->lesson = Lesson::factory()->forModule($module)->create();

    $this->deck = StudyDeck::factory()->forWorkspace($this->workspace)->published()->create([
        'source_lesson_id' => $this->lesson->id,
    ]);
    $this->deck->sections()->attach($this->section->id);

    StudyCard::factory()->multipleChoice()->count(2)->create(['study_deck_id' => $this->deck->id]);

    $this->practiceItem = LessonItem::factory()->forLesson($this->lesson)->create([
        'type' => LessonItemType::Practice,
        'study_deck_id' => $this->deck->id,
    ]);
});

/** @return array<int, int> */
function practiceAnswers(StudySession $session): array
{
    // Shown correct index now lives on the session item. Tests stay
    // independent of shuffle order by reading it from display_options.
    $answers = [];

    foreach ($session->items()->get() as $item) {
        $display = is_array($item->response) ? ($item->response['display_options'] ?? null) : null;
        $index = is_array($display)
            ? collect($display)->search(static fn (array $opt): bool => (bool) ($opt['is_correct'] ?? false))
            : 0;
        $answers[$item->id] = $index === false ? 0 : (int) $index;
    }

    return $answers;
}

function runPracticeDrill(StudyDeck $deck): void
{
    test()->post(route('study.practice.start', $deck))->assertRedirect();

    $session = StudySession::query()->latest('id')->firstOrFail();

    test()->post(route('study.practice.submit', $session), [
        'answers' => practiceAnswers($session),
    ])->assertRedirect();
}

function courseXp(User $student, Course $course): int
{
    return (int) $student->fresh()->courses()->whereKey($course->id)->first()->pivot->xp_earned;
}

it('completes the practice item and the lesson from the graded test alone', function (): void {
    runPracticeDrill($this->deck);

    expect(LessonItemProgress::query()
        ->where('lesson_item_id', $this->practiceItem->id)
        ->where('user_id', $this->student->id)
        ->where('status', LessonItemProgress::STATUS_COMPLETED)
        ->exists())->toBeTrue()
        ->and(LessonUserProgress::query()
            ->where('lesson_id', $this->lesson->id)
            ->where('user_id', $this->student->id)
            ->where('completed', true)
            ->exists())->toBeTrue()
        ->and(courseXp($this->student, $this->course))->toBeGreaterThan(0);
});

it('keeps the lesson complete when review is finished after the test', function (): void {
    runPracticeDrill($this->deck);

    app(CourseProgressService::class)->completeDeckItem(
        $this->student,
        $this->deck->refresh(),
        now()->toImmutable(),
    );

    expect(LessonUserProgress::query()
        ->where('lesson_id', $this->lesson->id)
        ->where('user_id', $this->student->id)
        ->where('completed', true)
        ->exists())->toBeTrue();
});

it('lists the course practice decks on the course page', function (): void {
    $this->get(route('courses.show', ['course' => $this->course]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Show')
            ->where('decks.0.id', $this->deck->id)
            ->where('decks.0.cards_count', 2)
            ->where('decks.0.practice_count', 2)
            ->where('decks.0.lesson_title', $this->lesson->title));
});

it('saves a course test and refuses to start it again', function (): void {
    runPracticeDrill($this->deck);

    $session = StudySession::query()
        ->where('study_deck_id', $this->deck->id)
        ->where('user_id', $this->student->id)
        ->sole();

    expect($session->status)->toBe(StudySession::STATUS_COMPLETED)
        ->and($session->cards_completed)->toBe($session->cards_total);

    $this->post(route('study.practice.start', $this->deck))
        ->assertRedirect(route('study.practice.show', $session));

    $this->post(route('study.practice.retry', $session))
        ->assertRedirect(route('study.practice.show', $session));

    expect(StudySession::query()
        ->where('study_deck_id', $this->deck->id)
        ->where('user_id', $this->student->id)
        ->count())->toBe(1);

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.retake_locked', true));
});

it('does not pay course xp again when a completed test is opened', function (): void {
    runPracticeDrill($this->deck);
    $xpAfterFirst = courseXp($this->student, $this->course);

    runPracticeDrill($this->deck);

    expect(courseXp($this->student, $this->course))->toBe($xpAfterFirst);
});

it('unlocks the next lesson after the course test', function (): void {
    $this->course->update(['enforce_sequence' => true]);
    $this->lesson->update(['sort_order' => 1]);

    $next = Lesson::factory()->forModule($this->lesson->module)->create([
        'sort_order' => 2,
    ]);

    $this->get(route('courses.lesson', [
        'course' => $this->course,
        'lesson' => $next,
    ]))->assertRedirect(route('courses.show', $this->course));

    runPracticeDrill($this->deck);

    $this->get(route('courses.lesson', [
        'course' => $this->course,
        'lesson' => $next,
    ]))->assertOk();
});

it('refuses to complete a practice item by hand', function (): void {
    $this->post(route('courses.lesson.items.complete', [
        'course' => $this->course,
        'lesson' => $this->lesson,
        'item' => $this->practiceItem,
    ]))->assertSessionHasErrors('lesson');

    expect(LessonItemProgress::query()->where('lesson_item_id', $this->practiceItem->id)->exists())->toBeFalse();
});

it('credits a visible course without a direct enrollment', function (): void {
    $this->course->users()->detach($this->student->id);
    $this->deck->sections()->detach();

    expect($this->course->isVisibleTo($this->student))->toBeTrue();

    runPracticeDrill($this->deck);

    expect(LessonUserProgress::query()
        ->where('lesson_id', $this->lesson->id)
        ->where('user_id', $this->student->id)
        ->where('completed', true)
        ->exists())->toBeTrue();
});

it('credits a lesson when an older completed test result is reopened', function (): void {
    runPracticeDrill($this->deck);

    LessonUserProgress::query()
        ->where('lesson_id', $this->lesson->id)
        ->where('user_id', $this->student->id)
        ->delete();

    $session = StudySession::query()
        ->where('study_deck_id', $this->deck->id)
        ->sole();

    $this->get(route('study.practice.show', $session))->assertOk();

    expect(LessonUserProgress::query()
        ->where('lesson_id', $this->lesson->id)
        ->where('user_id', $this->student->id)
        ->where('completed', true)
        ->exists())->toBeTrue();
});

it('does not credit practice items for a student outside the course', function (): void {
    $outsider = User::factory()->create();

    app(CourseProgressService::class)->completePracticeItem($outsider, $this->deck->refresh(), now()->toImmutable());

    expect(LessonItemProgress::query()->where('lesson_item_id', $this->practiceItem->id)->exists())->toBeFalse();
});

it('requires a passing score on a course test before completing the lesson and allows retaking until passed', function (): void {
    $this->course->update(['enforce_sequence' => true]);
    $this->lesson->update(['sort_order' => 1]);

    $next = Lesson::factory()->forModule($this->lesson->module)->create([
        'sort_order' => 2,
    ]);

    $this->post(route('study.practice.start', $this->deck))->assertRedirect();
    $failedSession = StudySession::query()->latest('id')->firstOrFail();

    // Submit wrong answers for every question (0% accuracy).
    $wrongAnswers = [];
    foreach ($failedSession->items()->get() as $item) {
        $display = is_array($item->response) ? ($item->response['display_options'] ?? null) : null;
        $wrongIndex = is_array($display)
            ? collect($display)->search(static fn (array $opt): bool => ! (bool) ($opt['is_correct'] ?? false))
            : 1;
        $wrongAnswers[$item->id] = $wrongIndex === false ? 1 : (int) $wrongIndex;
    }

    $this->post(route('study.practice.submit', $failedSession), [
        'answers' => $wrongAnswers,
    ])->assertRedirect(route('study.practice.show', $failedSession));

    expect(LessonUserProgress::query()
        ->where('lesson_id', $this->lesson->id)
        ->where('user_id', $this->student->id)
        ->where('completed', true)
        ->exists())->toBeFalse();

    $this->get(route('study.practice.show', $failedSession))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('results.passed', false)
            ->where('results.retake_locked', false)
            ->where('results.next_step', null));

    $this->get(route('courses.lesson', [
        'course' => $this->course,
        'lesson' => $next,
    ]))->assertRedirect(route('courses.show', $this->course));

    // Retaking starts a fresh attempt and passing unlocks the next lesson.
    runPracticeDrill($this->deck);

    expect(LessonUserProgress::query()
        ->where('lesson_id', $this->lesson->id)
        ->where('user_id', $this->student->id)
        ->where('completed', true)
        ->exists())->toBeTrue();

    $this->get(route('courses.lesson', [
        'course' => $this->course,
        'lesson' => $next,
    ]))->assertOk();
});
