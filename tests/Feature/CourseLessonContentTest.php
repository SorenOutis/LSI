<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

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
});

it('creates the enriched lesson columns', function () {
    expect(Schema::hasColumns('lessons', ['objectives', 'estimated_minutes', 'key_takeaways']))->toBeTrue();
});

it('shows objectives, minutes and takeaways on the lesson page', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create();
    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create([
        'objectives' => [
            'Explain how spaced repetition schedules reviews',
            'Identify the two levers of retention',
            '   ',
            42,
        ],
        'estimated_minutes' => 15,
        'key_takeaways' => ['Review beats re-reading', '  ', null],
    ]);
    $this->student->courses()->attach($course->id);

    $this->get(route('courses.lesson', [$course, $lesson]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('lesson.objectives', [
                'Explain how spaced repetition schedules reviews',
                'Identify the two levers of retention',
            ])
            ->where('lesson.keyTakeaways', ['Review beats re-reading'])
            ->where('lesson.estimatedMinutes', 15));
});

it('renders lessons without objectives, minutes or takeaways as plain lessons', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create();
    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create();
    $this->student->courses()->attach($course->id);

    $this->get(route('courses.lesson', [$course, $lesson]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('lesson.objectives', [])
            ->where('lesson.keyTakeaways', [])
            ->where('lesson.estimatedMinutes', null));
});
