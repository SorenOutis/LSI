<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonQuiz;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CourseProgressService;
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

    $this->admin = User::factory()->admin()->create();
    $this->admin->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    $this->actingAs($this->student);
    $this->withoutVite();
});

function courseFixture(): Course
{
    return Course::factory()->forWorkspace(test()->workspace)->create([
        'admin_id' => test()->admin->id,
        'name' => 'Digital Literacy',
    ]);
}

function lessonFixture(Course $course, array $attributes = []): Lesson
{
    $module = CourseModule::factory()->create([
        'course_id' => $course->id,
        'workspace_id' => $course->workspace_id,
        'admin_id' => $course->admin_id,
    ]);

    return Lesson::factory()->create(array_merge([
        'course_module_id' => $module->id,
        'workspace_id' => $course->workspace_id,
        'admin_id' => $course->admin_id,
        'title' => 'Lesson '.fake()->unique()->numberBetween(1, 999),
    ], $attributes));
}

it('marks a quiz-less lesson complete, updates the pivot and awards mirrored XP', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course, ['title' => 'Study Skills Basics']);

    $this->student->courses()->attach($course->id);

    $seasonProgress = $this->student->seasonProgress()->firstOrCreate(
        ['season_id' => $this->season->id],
        ['exp' => 0, 'level' => 1, 'points' => 0],
    );
    $seasonProgress->refresh();
    $sectionExpBefore = $this->student->activeSectionProgress($this->section->id)->exp;

    $this->post(route('courses.lesson.complete', [$course, $lesson]))
        ->assertRedirect(route('courses.lesson', [$course, $lesson]));

    $progress = LessonUserProgress::query()
        ->where('user_id', $this->student->id)
        ->where('lesson_id', $lesson->id)
        ->firstOrFail();

    expect($progress->completed)->toBeTrue();
    expect($progress->attempts)->toBe(0);
    expect($progress->quiz_score)->toBeNull();

    $this->student->refresh();
    $pivot = $this->student->courses()->where('course_id', $course->id)->first()->pivot;
    expect((int) $pivot->completed_lessons)->toBe(1);
    expect((int) $pivot->xp_earned)->toBe(10);

    $seasonProgress->refresh();
    expect((int) $seasonProgress->exp)->toBe(10);

    expect((float) ($this->student->activeSectionProgress($this->section->id)->exp - $sectionExpBefore))->toBe(10.0);

    $history = $this->student->gamificationHistories()
        ->where('reason', 'Course Lesson')
        ->latest('id')
        ->first();
    expect($history)->not->toBeNull();
    expect((float) $history->amount_xp)->toBe(10.0);
    expect((int) $history->season_id)->toBe($this->season->id);

    $this->get(route('courses.lesson', [$course, $lesson]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('userProgress.completed', true)
            ->where('lessonCompleted.xpAwarded', 10));
});

it('is idempotent — marking complete twice pays XP once', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course);
    $this->student->courses()->attach($course->id);

    $this->post(route('courses.lesson.complete', [$course, $lesson]))->assertRedirect();
    $this->post(route('courses.lesson.complete', [$course, $lesson]))->assertRedirect();

    $historyCount = $this->student->gamificationHistories()
        ->where('reason', 'Course Lesson')
        ->count();
    expect($historyCount)->toBe(1);

    $pivot = $this->student->courses()->where('course_id', $course->id)->first()->pivot;
    expect((int) $pivot->xp_earned)->toBe(10);
    expect((int) $pivot->completed_lessons)->toBe(1);
});

it('refuses mark-complete for lessons that have a quiz', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course);
    LessonQuiz::factory()->create(['lesson_id' => $lesson->id]);
    $this->student->courses()->attach($course->id);

    $this->post(route('courses.lesson.complete', [$course, $lesson]))
        ->assertRedirect()
        ->assertSessionHasErrors(['lesson']);

    expect(LessonUserProgress::query()->count())->toBe(0);
});

it('marks complete preserves an existing quiz score from earlier attempts', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course);
    LessonQuiz::factory()->create(['lesson_id' => $lesson->id, 'pass_score' => 90]);
    $this->student->courses()->attach($course->id);

    // A failed attempt (below the 90% pass line) records score + attempts.
    $progress = LessonUserProgress::factory()->create([
        'user_id' => $this->student->id,
        'lesson_id' => $lesson->id,
        'completed' => false,
        'quiz_score' => 50,
        'attempts' => 1,
        'quiz_answers' => [],
    ]);

    // Teacher removes the quiz (model delete also clears its quiz item) and
    // strips the item sequence, so the lesson falls back to the legacy
    // mark-complete path with the student's earlier quiz score preserved.
    $lesson->quiz?->delete();
    $lesson->items()->delete();

    $this->post(route('courses.lesson.complete', [$course, $lesson]))->assertRedirect();

    $progress->refresh();
    expect($progress->completed)->toBeTrue();
    expect($progress->quiz_score)->toBe(50);
    expect($progress->attempts)->toBe(1);
    expect($progress->completed_at)->not->toBeNull();
});

it('completes a quiz lesson through the quiz path with XP and parity', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course, ['title' => 'Research Basics']);
    LessonQuiz::factory()->create([
        'lesson_id' => $lesson->id,
        'questions' => [
            ['text' => 'What is 2 + 2?', 'options' => [
                ['text' => '3'],
                ['text' => '4', 'is_correct' => true],
            ]],
            ['text' => 'What is 3 + 3?', 'options' => [
                ['text' => '5'],
                ['text' => '6', 'is_correct' => true],
            ]],
        ],
        'pass_score' => 75,
        'allowed_attempts' => 0,
    ]);
    $this->student->courses()->attach($course->id);

    $seasonProgress = $this->student->seasonProgress()->firstOrCreate(
        ['season_id' => $this->season->id],
        ['exp' => 0, 'level' => 1, 'points' => 0],
    );
    $seasonProgress->refresh();
    $sectionExpBefore = $this->student->activeSectionProgress($this->section->id)->exp;

    $this->post(route('courses.lesson.quiz', [$course, $lesson]), [
        'answers' => [
            ['questionIndex' => 0, 'selectedOptionIndex' => 1],
            ['questionIndex' => 1, 'selectedOptionIndex' => 1],
        ],
    ])->assertRedirect(route('courses.lesson', [$course, $lesson]));

    $progress = LessonUserProgress::query()
        ->where('user_id', $this->student->id)
        ->where('lesson_id', $lesson->id)
        ->firstOrFail();
    expect($progress->completed)->toBeTrue();
    expect($progress->quiz_score)->toBe(100);
    expect($progress->attempts)->toBe(1);

    $pivot = $this->student->courses()->where('course_id', $course->id)->first()->pivot;
    expect((int) $pivot->completed_lessons)->toBe(1);
    expect((int) $pivot->xp_earned)->toBe(10);

    $seasonProgress->refresh();
    expect((int) $seasonProgress->exp)->toBe(10);
    expect((float) ($this->student->activeSectionProgress($this->section->id)->exp - $sectionExpBefore))->toBe(10.0);

    $history = $this->student->gamificationHistories()
        ->where('reason', 'Course Lesson')
        ->latest('id')
        ->first();
    expect($history)->not->toBeNull();
    expect((int) $history->season_id)->toBe($this->season->id);
});

it('never un-completes a lesson when a later quiz attempt fails', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course);
    LessonQuiz::factory()->create([
        'lesson_id' => $lesson->id,
        'questions' => [
            ['text' => 'What is 2 + 2?', 'options' => [
                ['text' => '3'],
                ['text' => '4', 'is_correct' => true],
            ]],
        ],
        'pass_score' => 75,
        'allowed_attempts' => 0,
    ]);
    $this->student->courses()->attach($course->id);

    // Pass first.
    $this->post(route('courses.lesson.quiz', [$course, $lesson]), [
        'answers' => [['questionIndex' => 0, 'selectedOptionIndex' => 1]],
    ])->assertRedirect();

    // Then fail — completion must survive.
    $this->post(route('courses.lesson.quiz', [$course, $lesson]), [
        'answers' => [['questionIndex' => 0, 'selectedOptionIndex' => 0]],
    ])->assertRedirect();

    $progress = LessonUserProgress::query()
        ->where('user_id', $this->student->id)
        ->where('lesson_id', $lesson->id)
        ->firstOrFail();
    expect($progress->completed)->toBeTrue();
    expect($progress->attempts)->toBe(2);
    expect($progress->quiz_score)->toBe(0);

    $pivot = $this->student->courses()->where('course_id', $course->id)->first()->pivot;
    expect((int) $pivot->completed_lessons)->toBe(1);
    expect((int) $pivot->xp_earned)->toBe(10);
});

it('does not pay a second course XP when the same card content is paid through study', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course);
    $this->student->courses()->attach($course->id);

    // Mark complete twice across a rolled-back attempt: only one XP row.
    $this->post(route('courses.lesson.complete', [$course, $lesson]))->assertRedirect();

    $xpRows = $this->student->gamificationHistories()
        ->where('reason', 'Course Lesson')
        ->count();
    $studyRows = $this->student->gamificationHistories()
        ->where('reason', 'Study Review')
        ->count();

    expect($xpRows)->toBe(1);
    expect($studyRows)->toBe(0);
});

it('recounts a drifted pivot back to the progress table', function () {
    $course = courseFixture();
    $lessonA = lessonFixture($course);
    $lessonB = lessonFixture($course);
    $this->student->courses()->attach($course->id);

    $this->post(route('courses.lesson.complete', [$course, $lessonA]))->assertRedirect();

    // Simulate drift: another writer bumped the pivot past the truth.
    $this->student->courses()->updateExistingPivot($course->id, ['completed_lessons' => 99]);

    $pivot = $this->student->courses()->where('course_id', $course->id)->first()->pivot;
    expect((int) $pivot->completed_lessons)->toBe(99);

    // The next completion triggers a recount that heals the counter.
    $this->post(route('courses.lesson.complete', [$course, $lessonB]))->assertRedirect();

    $pivot = $this->student->courses()->where('course_id', $course->id)->first()->pivot;
    expect((int) $pivot->completed_lessons)->toBe(2);
});

it('rejects an unenrolled student and a cross-workspace lesson', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course);

    $this->post(route('courses.lesson.complete', [$course, $lesson]))->assertForbidden();
    expect(LessonUserProgress::query()->count())->toBe(0);

    $otherWorkspace = Workspace::factory()->create();
    $otherCourse = Course::factory()->forWorkspace($otherWorkspace)->create([
        'admin_id' => $this->admin->id,
    ]);
    $otherLesson = lessonFixture($otherCourse);

    $this->get(route('courses.lesson', [$course, $otherLesson]))->assertNotFound();
    $this->post(route('courses.lesson.complete', [$course, $otherLesson]))->assertNotFound();
    expect(LessonUserProgress::query()->count())->toBe(0);
});

it('keeps derived totals in sync when modules change', function () {
    $course = courseFixture();
    lessonFixture($course);
    lessonFixture($course);

    $service = app(CourseProgressService::class);
    expect($service->totalLessons($course))->toBe(2);

    lessonFixture($course);
    expect($service->totalLessons($course))->toBe(3);

    $course->forceFill(['total_lessons' => 1])->save();
    expect($service->totalLessons($course))->toBe(3);
});

it('shows derived totals on the catalog and course pages', function () {
    $course = courseFixture();
    lessonFixture($course);
    lessonFixture($course);
    $course->forceFill(['total_lessons' => 999])->save();
    $this->student->courses()->attach($course->id);

    // The catalog moved into the study hub; the old URL still redirects.
    $this->get(route('courses.index'))->assertRedirect('/study');

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->where('courses.0.totalLessons', 2));

    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Show')
            ->where('course.totalLessons', 2));
});

it('lets a lesson complete flip quiz review mode without regressing the answer key', function () {
    $course = courseFixture();
    $lesson = lessonFixture($course);
    LessonQuiz::factory()->create([
        'lesson_id' => $lesson->id,
        'questions' => [
            ['text' => 'What is 2 + 2?', 'options' => [
                ['text' => '3'],
                ['text' => '4', 'is_correct' => true],
            ]],
        ],
        'pass_score' => 75,
        'allowed_attempts' => 0,
    ]);
    $this->student->courses()->attach($course->id);

    // Before completion: answer key hidden.
    $this->get(route('courses.lesson', [$course, $lesson]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->missing('quiz.questions.0.options.0.is_correct'));

    $this->post(route('courses.lesson.quiz', [$course, $lesson]), [
        'answers' => [['questionIndex' => 0, 'selectedOptionIndex' => 1]],
    ])->assertRedirect();

    // After completion: answer key revealed for review.
    $this->get(route('courses.lesson', [$course, $lesson]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->has('quiz.questions.0.options.0.is_correct'));
});

it('reports accurate courseProgress and serializes legacy question prompts on the lesson page', function () {
    $course = courseFixture();
    $lessonA = lessonFixture($course, ['title' => 'Lesson A']);
    $lessonB = lessonFixture($course, ['title' => 'Lesson B']);
    LessonQuiz::factory()->create([
        'lesson_id' => $lessonB->id,
        'questions' => [
            ['question' => 'Legacy seeded prompt?', 'options' => [
                ['text' => 'Yes', 'is_correct' => true],
                ['text' => 'No', 'is_correct' => false],
            ]],
        ],
        'pass_score' => 70,
        'allowed_attempts' => 0,
    ]);
    $this->student->courses()->attach($course->id);

    $this->post(route('courses.lesson.complete', [$course, $lessonA]))->assertRedirect();

    $this->get(route('courses.lesson', [$course, $lessonB]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('courseProgress.totalLessons', 2)
            ->where('courseProgress.completedLessons', 1)
            ->where('courseProgress.progress', 50)
            ->where('quiz.questions.0.text', 'Legacy seeded prompt?')
            ->where('quiz.questions.0.question', 'Legacy seeded prompt?'));
});

it('exposes nextLesson, totalMinutes and lessonCount on the course page', function () {
    $course = courseFixture();
    lessonFixture($course, ['title' => 'First Topic', 'estimated_minutes' => 12]);
    lessonFixture($course, ['title' => 'Second Topic', 'estimated_minutes' => 8]);
    $this->student->courses()->attach($course->id);

    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Show')
            ->where('course.totalMinutes', 20)
            ->where('course.lessonCount', 2)
            ->where('course.nextLesson.title', 'First Topic'));
});
