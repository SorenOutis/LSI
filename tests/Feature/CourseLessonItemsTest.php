<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemProgress;
use App\Models\LessonQuiz;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CourseProgressService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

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

    $this->admin = User::factory()->create();

    $this->course = Course::factory()->forWorkspace($this->workspace)->create([
        'admin_id' => $this->admin->id,
    ]);
    $this->student->courses()->attach($this->course->id);

    $this->module = CourseModule::factory()->forCourse($this->course)->create();
    $this->lesson = Lesson::factory()->forModule($this->module)->create();
});

function lessonItemsCourseFixture(): array
{
    return [
        'course' => test()->course,
        'module' => test()->module,
        'lesson' => test()->lesson,
        'student' => test()->student,
    ];
}

function itemsLesson(Course $course): Lesson
{
    $module = CourseModule::factory()->forCourse($course)->create();

    return Lesson::factory()->forModule($module)->create();
}

function itemsCourse(): Course
{
    return Course::factory()->forWorkspace(test()->workspace)->create([
        'admin_id' => test()->admin->id,
    ]);
}

it('backfills legacy lesson content, video and quiz into items once', function () {
    $course = itemsCourse();
    $module = CourseModule::factory()->create([
        'course_id' => $course->id,
        'workspace_id' => $course->workspace_id,
        'admin_id' => $course->admin_id,
    ]);
    $lesson = Lesson::factory()->create([
        'course_module_id' => $module->id,
        'workspace_id' => $course->workspace_id,
        'admin_id' => $course->admin_id,
        'content' => '<p>Legacy reading body</p>',
        'video_url' => 'https://www.youtube.com/watch?v=abc123',
    ]);
    LessonQuiz::factory()->create(['lesson_id' => $lesson->id]);
    $deck = StudyDeck::factory()->create([
        'workspace_id' => $course->workspace_id,
        'source_lesson_id' => $lesson->id,
    ]);

    LessonItem::backfillFromLegacy($lesson->fresh());
    // Idempotent: running it again must not duplicate items.
    LessonItem::backfillFromLegacy($lesson->fresh());

    $items = $lesson->items()->orderBy('sort_order')->get();

    expect($items)->toHaveCount(4)
        ->and($items->pluck('type')->map(fn ($type) => $type->value)->all())->toBe(['video', 'reading', 'quiz', 'study_deck'])
        ->and($items->firstWhere('type', 'reading')->body)->toContain('Legacy reading body')
        ->and($items->firstWhere('type', 'video')->video_url)->toBe('https://www.youtube.com/watch?v=abc123')
        ->and($items->firstWhere('type', 'study_deck')->study_deck_id)->toBe($deck->id)
        // Legacy columns stay populated for the fallback read.
        ->and($lesson->content)->toContain('Legacy reading body');
});

it('creates a quiz item automatically when a quiz is added', function () {
    $course = itemsCourse();
    $lesson = itemsLesson($course);

    expect($lesson->items()->count())->toBe(0);

    LessonQuiz::factory()->create(['lesson_id' => $lesson->id]);

    expect($lesson->items()->where('type', 'quiz')->count())->toBe(1);
});

it('removes the quiz item when the quiz is deleted', function () {
    $course = itemsCourse();
    $lesson = itemsLesson($course);
    $quiz = LessonQuiz::factory()->create(['lesson_id' => $lesson->id]);

    $quiz->delete();

    expect($lesson->items()->where('type', 'quiz')->count())->toBe(0);
});

it('marks a required item complete and derives lesson completion only when all required items are done', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];
    $student = $fixture['student'];

    $reading = LessonItem::factory()->forLesson($lesson)->create(['type' => 'reading']);
    $video = LessonItem::factory()->forLesson($lesson)->create(['type' => 'video']);
    $optional = LessonItem::factory()->forLesson($lesson)->optional()->create(['type' => 'resource']);

    $service = app(CourseProgressService::class);

    $result = $service->completeItem($student, $lesson, $reading, CarbonImmutable::now());

    expect($result['newly_completed'])->toBeTrue()
        ->and($result['lesson_newly_completed'])->toBeFalse()
        // The lesson-level row only appears on the false→true transition.
        ->and(LessonUserProgress::where('lesson_id', $lesson->id)->exists())->toBeFalse();

    $result = $service->completeItem($student, $lesson, $video, CarbonImmutable::now());

    expect($result['lesson_newly_completed'])->toBeTrue();

    $progress = LessonUserProgress::where('lesson_id', $lesson->id)->first();
    expect($progress->completed)->toBeTrue();

    // The optional item is still open — completing it pays no new XP.
    $optionalResult = $service->completeItem($student, $lesson, $optional, CarbonImmutable::now());
    expect($optionalResult['xp_awarded'])->toBe(0);
});

it('never auto-completes a lesson whose items are all optional', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];
    $student = $fixture['student'];

    $optional = LessonItem::factory()->forLesson($lesson)->optional()->create();

    $result = app(CourseProgressService::class)->completeItem($student, $lesson, $optional, CarbonImmutable::now());

    expect($result['lesson_newly_completed'])->toBeFalse()
        ->and(LessonUserProgress::where('lesson_id', $lesson->id)->where('completed', true)->exists())->toBeFalse();
});

it('refuses mark-complete for lessons that have items', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];

    LessonItem::factory()->forLesson($lesson)->create();

    $this->post(route('courses.lesson.complete', [$fixture['course'], $lesson]))
        ->assertRedirect()
        ->assertSessionHasErrors(['lesson']);
});

it('marks a video item complete through the item endpoint', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];
    $item = LessonItem::factory()->forLesson($lesson)->create(['type' => 'video']);

    $this->actingAs($fixture['student'])
        ->post(route('courses.lesson.items.complete', [$fixture['course'], $lesson, $item]))
        ->assertRedirect();

    expect($item->progress()->where('user_id', $fixture['student']->id)->value('status'))->toBe('completed')
        ->and(LessonUserProgress::where('lesson_id', $lesson->id)->where('completed', true)->exists())->toBeTrue();
});

it('flashes the lesson celebration when the last required item completes the lesson', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];

    $first = LessonItem::factory()->forLesson($lesson)->create(['type' => 'video']);
    $last = LessonItem::factory()->forLesson($lesson)->create(['type' => 'reading']);

    $this->actingAs($fixture['student'])
        ->post(route('courses.lesson.items.complete', [$fixture['course'], $lesson, $first]))
        ->assertRedirect()
        ->assertSessionHas('itemCompleted.itemId', $first->id);

    $this->actingAs($fixture['student'])
        ->post(route('courses.lesson.items.complete', [$fixture['course'], $lesson, $last]))
        ->assertRedirect()
        ->assertSessionHas('lessonCompleted.newlyCompleted', true);
});

it('rejects mark-complete on quiz items through the item endpoint', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];
    $item = LessonItem::factory()->forLesson($lesson)->quiz()->create();

    $this->actingAs($fixture['student'])
        ->post(route('courses.lesson.items.complete', [$fixture['course'], $lesson, $item]))
        ->assertRedirect()
        ->assertSessionHasErrors(['lesson']);

    expect($item->progress()->exists())->toBeFalse();
});

it('saves a best-effort playback position for an item', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];
    $item = LessonItem::factory()->forLesson($lesson)->create(['type' => 'video']);

    $this->actingAs($fixture['student'])
        ->patch(route('courses.lesson.items.progress', [$fixture['course'], $lesson, $item]), ['position' => 42])
        ->assertRedirect();

    $progress = LessonItemProgress::where('lesson_item_id', $item->id)->first();
    expect($progress->last_position)->toBe(42)
        ->and($progress->status)->toBe('started');

    // Idempotent update, not a duplicate row.
    $this->actingAs($fixture['student'])
        ->patch(route('courses.lesson.items.progress', [$fixture['course'], $lesson, $item]), ['position' => 99]);

    expect(LessonItemProgress::where('lesson_item_id', $item->id)->count())->toBe(1)
        ->and($progress->refresh()->last_position)->toBe(99);
});

it('refuses unenrolled students on item endpoints', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];
    $item = LessonItem::factory()->forLesson($lesson)->create();
    $outsider = User::factory()->create();

    // The workspace-scoped item binding 404s for users with no tenant.
    $this->actingAs($outsider)
        ->post(route('courses.lesson.items.complete', [$fixture['course'], $lesson, $item]))
        ->assertNotFound();

    $this->actingAs($outsider)
        ->patch(route('courses.lesson.items.progress', [$fixture['course'], $lesson, $item]), ['position' => 1])
        ->assertNotFound();
});

it('refuses an item that belongs to another lesson', function () {
    $fixture = lessonItemsCourseFixture();
    $otherLesson = itemsLesson($fixture['course']);
    $item = LessonItem::factory()->forLesson($otherLesson)->create();

    $this->actingAs($fixture['student'])
        ->post(route('courses.lesson.items.complete', [$fixture['course'], $fixture['lesson'], $item]))
        ->assertNotFound();
});

it('serializes the items payload safely for the student player', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];
    LessonQuiz::factory()->create([
        'lesson_id' => $lesson->id,
        'questions' => [
            [
                'question' => 'What is 2 + 2?',
                'options' => [
                    ['text' => '3', 'is_correct' => false],
                    ['text' => '4', 'is_correct' => true],
                ],
            ],
        ],
    ]);

    LessonItem::factory()->forLesson($lesson)->create([
        'type' => 'reading',
        'body' => '<p>Read me</p>',
    ]);

    $response = $this->actingAs($fixture['student'])
        ->get(route('courses.lesson', [$fixture['course'], $lesson]));

    $response->assertOk();

    $json = $response->getContent();

    // Quiz answer keys never leak into the shared payload.
    expect($json)->toContain('Read me')
        ->and($json)->not->toContain('is_correct');
});

it('keeps lesson items isolated per workspace', function () {
    $fixture = lessonItemsCourseFixture();
    $lesson = $fixture['lesson'];
    $item = LessonItem::factory()->forLesson($lesson)->create();

    expect($item->workspace_id)->toBe($lesson->workspace_id)
        ->and($item->workspace->id)->toBe($lesson->workspace_id);

    // Progress rows are user-scoped, not workspace-scoped: tenant scope
    // flows through lesson -> module -> course.
    expect(Schema::hasColumn('lesson_item_progress', 'workspace_id'))->toBeFalse();
});
