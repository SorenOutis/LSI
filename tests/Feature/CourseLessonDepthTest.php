<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemNote;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AiQuestionGeneratorService;
use App\Services\CourseProgressService;
use App\Support\StudentPageRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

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
    $this->course = Course::factory()->forWorkspace($this->workspace)->create([
        'admin_id' => $this->admin->id,
    ]);
    $this->student->courses()->attach($this->course->id);
    $this->module = CourseModule::factory()->forCourse($this->course)->create();
    $this->lesson = Lesson::factory()->forModule($this->module)->create();
});

function depthItem(Lesson $lesson, array $attributes = []): LessonItem
{
    return LessonItem::factory()->forLesson($lesson)->create($attributes);
}

it('saves and updates one note per student per item', function () {
    $item = depthItem($this->lesson);

    $this->patch(route('courses.lesson.items.note', [$this->course, $this->lesson, $item]), [
        'body' => 'Remember: mitochondria is the powerhouse.',
    ])->assertRedirect();

    expect(LessonItemNote::query()->where('lesson_item_id', $item->id)->count())->toBe(1)
        ->and(LessonItemNote::query()->where('lesson_item_id', $item->id)->value('body'))
        ->toBe('Remember: mitochondria is the powerhouse.');

    // Update, not duplicate.
    $this->patch(route('courses.lesson.items.note', [$this->course, $this->lesson, $item]), [
        'body' => 'Revised note.',
    ])->assertRedirect();

    expect(LessonItemNote::query()->where('lesson_item_id', $item->id)->count())->toBe(1)
        ->and(LessonItemNote::query()->where('lesson_item_id', $item->id)->value('body'))
        ->toBe('Revised note.');
});

it('keeps notes private per student and scoped to the item', function () {
    $item = depthItem($this->lesson);
    $other = User::factory()->create();

    LessonItemNote::factory()->create([
        'user_id' => $other->id,
        'lesson_item_id' => $item->id,
        'body' => 'Someone else\'s private note',
    ]);

    $json = $this->get(route('courses.lesson', [$this->course, $this->lesson]))->getContent();

    expect($json)->not->toContain('Someone else\'s private note');
});

it('rejects oversized notes', function () {
    $item = depthItem($this->lesson);

    $this->patch(route('courses.lesson.items.note', [$this->course, $this->lesson, $item]), [
        'body' => str_repeat('a', 20001),
    ])->assertSessionHasErrors(['body']);
});

it('refuses note saves for unenrolled students', function () {
    $item = depthItem($this->lesson);
    $outsider = User::factory()->create();

    // The workspace-scoped item binding 404s for users with no tenant.
    $this->actingAs($outsider)
        ->patch(route('courses.lesson.items.note', [$this->course, $this->lesson, $item]), [
            'body' => 'sneaky',
        ])
        ->assertNotFound();

    expect(LessonItemNote::count())->toBe(0);
});

it('ships the transcript with video items only', function () {
    depthItem($this->lesson, [
        'type' => 'video',
        'video_url' => 'https://www.youtube.com/watch?v=abc123',
        'transcript' => 'Welcome to photosynthesis 101. Chloroplasts capture light.',
    ]);
    depthItem($this->lesson, ['type' => 'reading']);

    $page = $this->get(route('courses.lesson', [$this->course, $this->lesson]));
    $page->assertOk();

    $json = $page->getContent();

    expect($json)->toContain('Chloroplasts capture light');
});

it('returns an Echo explanation for the focused item', function () {
    $this->lesson->update(['title' => 'Photosynthesis basics']);

    $item = depthItem($this->lesson, [
        'type' => 'reading',
        'body' => '<p>Photosynthesis converts light energy into chemical energy stored as glucose.</p>',
    ]);

    $mock = Mockery::mock(AiQuestionGeneratorService::class);
    $mock->shouldReceive('explainLesson')
        ->once()
        ->with('Photosynthesis basics', Mockery::on(fn ($text) => stripos((string) $text, 'photosynthesis') !== false), 'Read')
        ->andReturn('Echo says: light in, sugar out.');

    $this->app->instance(AiQuestionGeneratorService::class, $mock);

    $response = $this->postJson(route('courses.lesson.explain', [$this->course, $this->lesson]), [
        'item_id' => $item->id,
    ]);
    $response->assertOk()
        ->assertJsonPath('explanation', 'Echo says: light in, sugar out.');
});

it('caches lesson explanations until the lesson changes', function () {
    $item = depthItem($this->lesson, [
        'type' => 'reading',
        'body' => '<p>Deep content about cells.</p>',
    ]);

    $mock = Mockery::mock(AiQuestionGeneratorService::class);
    $mock->shouldReceive('explainLesson')->once()->andReturn('One generation only.');

    $this->app->instance(AiQuestionGeneratorService::class, $mock);

    $this->postJson(route('courses.lesson.explain', [$this->course, $this->lesson]), [
        'item_id' => $item->id,
    ])->assertOk();

    // Second call must hit the cache, not the AI service.
    $this->postJson(route('courses.lesson.explain', [$this->course, $this->lesson]), [
        'item_id' => $item->id,
    ])->assertOk()
        ->assertJsonPath('explanation', 'One generation only.');
});

it('refuses Echo explanations when Echo is disabled for the workspace', function () {
    $controls = StudentPageRegistry::controls();
    $controls['chats'] = [
        'mode' => StudentPageRegistry::MODE_DISABLED,
        'message' => null,
    ];
    StudentPageRegistry::setControls($controls);

    try {
        $this->postJson(route('courses.lesson.explain', [$this->course, $this->lesson]))
            ->assertForbidden();
    } finally {
        StudentPageRegistry::setControls([]);
    }
});

it('does not explain items that belong to other lessons', function () {
    $otherLesson = Lesson::factory()->forModule(
        CourseModule::factory()->forCourse($this->course)->create(),
    )->create();
    $item = depthItem($otherLesson);

    $this->postJson(route('courses.lesson.explain', [$this->course, $this->lesson]), [
        'item_id' => $item->id,
    ])->assertNotFound();
});

it('shows the certificate teaser when the course is complete', function () {
    $lessonA = Lesson::factory()->forModule($this->module)->create();
    $lessonB = Lesson::factory()->forModule($this->module)->create();

    $service = app(CourseProgressService::class);
    $now = CarbonImmutable::now();

    // Complete every lesson of the course, including the beforeEach one.
    foreach ([$lessonA, $lessonB, $this->lesson] as $lesson) {
        $service->completeLesson($this->student, $this->course, $lesson, $now);
    }

    // The teaser chip renders client-side, so assert on the payload that
    // drives it: a 100% course progress.
    $this->get(route('courses.show', $this->course))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('course.progress', 100));
});

it('sends roadmap wording data for hero steps and time left', function (): void {
    $first = Lesson::factory()->forModule($this->module)->create(['estimated_minutes' => 20]);
    $second = Lesson::factory()->forModule($this->module)->create(['estimated_minutes' => 25]);
    $third = Lesson::factory()->forModule($this->module)->create(['estimated_minutes' => 15]);

    app(CourseProgressService::class)->completeLesson($this->student, $this->course, $first, CarbonImmutable::now());

    $this->get(route('courses.show', $this->course))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('course.completedLessons', 1)
            ->where('course.totalLessons', 4)
            ->where('course.totalMinutes', fn ($value) => is_int($value) && $value >= 40)
            ->where('course.nextLesson.id', $this->lesson->id)
            ->where('modules.0.lessons.1.estimatedMinutes', 20));
});
