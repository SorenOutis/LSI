<?php

use App\Enums\LessonItemType;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyDeck;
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

    $this->admin = User::factory()->superAdmin()->create();
    $this->admin->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    $this->actingAs($this->student);
    $this->withoutVite();
});

function sequentialCourseFixture(bool $enforceSequence = true): array
{
    $course = Course::factory()->forWorkspace(test()->workspace)->create([
        'admin_id' => test()->admin->id,
        'name' => 'Relational Database Engineering',
        'enforce_sequence' => $enforceSequence,
    ]);
    $course->sections()->attach(test()->section->id);

    $module = CourseModule::factory()->create([
        'course_id' => $course->id,
        'workspace_id' => $course->workspace_id,
        'admin_id' => $course->admin_id,
        'sort_order' => 1,
    ]);

    $lessons = collect([1, 2, 3])->map(fn (int $order) => Lesson::factory()->create([
        'course_module_id' => $module->id,
        'workspace_id' => $course->workspace_id,
        'admin_id' => $course->admin_id,
        'title' => "Topic {$order}",
        'sort_order' => $order,
    ]));

    return [$course, $lessons[0], $lessons[1], $lessons[2]];
}

it('locks subsequent lessons until prior topics are completed when enforce_sequence is enabled', function (): void {
    [$course, $lesson1, $lesson2, $lesson3] = sequentialCourseFixture(true);

    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Show')
            ->where('course.enforceSequence', true)
            ->where('modules.0.lessons.0.locked', false)
            ->where('modules.0.lessons.1.locked', true)
            ->where('modules.0.lessons.2.locked', true)
        );

    // Direct access to locked lesson redirects back to the syllabus.
    $this->get(route('courses.lesson', [$course, $lesson2]))
        ->assertRedirect(route('courses.show', $course))
        ->assertSessionHas('warning');

    // Completing a locked lesson directly is forbidden.
    $this->post(route('courses.lesson.complete', [$course, $lesson2]))
        ->assertForbidden();

    // Opening Lesson 1 shows nextLessonLocked = true while Lesson 1 is incomplete.
    $this->get(route('courses.lesson', [$course, $lesson1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('nextLessonLocked', true)
            ->where('modules.0.lessons.0.locked', false)
            ->where('modules.0.lessons.1.locked', true)
            ->where('modules.0.lessons.2.locked', true)
        );

    // Complete Lesson 1 -> Lesson 2 unlocks, Lesson 3 stays locked.
    LessonUserProgress::create([
        'user_id' => $this->student->id,
        'lesson_id' => $lesson1->id,
        'completed' => true,
        'completed_at' => now(),
    ]);

    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('modules.0.lessons.0.locked', false)
            ->where('modules.0.lessons.1.locked', false)
            ->where('modules.0.lessons.2.locked', true)
        );

    $this->get(route('courses.lesson', [$course, $lesson2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('nextLessonLocked', true)
        );

    $this->get(route('courses.lesson', [$course, $lesson3]))
        ->assertRedirect(route('courses.show', $course));
});

it('allows jumping to any lesson when enforce_sequence is disabled for a course', function (): void {
    [$course, $lesson1, $lesson2, $lesson3] = sequentialCourseFixture(false);

    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('course.enforceSequence', false)
            ->where('modules.0.lessons.0.locked', false)
            ->where('modules.0.lessons.1.locked', false)
            ->where('modules.0.lessons.2.locked', false)
        );

    $this->get(route('courses.lesson', [$course, $lesson3]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('nextLessonLocked', false)
        );
});

it('allows admins to preview any lesson even when enforce_sequence is enabled', function (): void {
    [$course, $lesson1, $lesson2, $lesson3] = sequentialCourseFixture(true);

    $this->actingAs($this->admin);

    $this->get(route('courses.lesson', [$course, $lesson3]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('modules.0.lessons.0.locked', false)
            ->where('modules.0.lessons.1.locked', false)
            ->where('modules.0.lessons.2.locked', false)
        );
});

it('hides course flashcards and practice decks until their topic is completed when enforce_sequence is enabled', function (): void {
    [$course, $lesson1, $lesson2] = sequentialCourseFixture(true);

    $deck1 = StudyDeck::factory()->create([
        'workspace_id' => $this->workspace->id,
        'title' => 'Topic 1 Deck',
        'status' => 'published',
        'source_lesson_id' => $lesson1->id,
    ]);
    $deck2 = StudyDeck::factory()->create([
        'workspace_id' => $this->workspace->id,
        'title' => 'Topic 2 Deck',
        'status' => 'published',
        'source_lesson_id' => $lesson2->id,
    ]);

    LessonItem::create([
        'lesson_id' => $lesson1->id,
        'type' => LessonItemType::StudyDeck,
        'title' => 'Topic 1 Flashcards',
        'study_deck_id' => $deck1->id,
        'sort_order' => 1,
    ]);
    LessonItem::create([
        'lesson_id' => $lesson2->id,
        'type' => LessonItemType::StudyDeck,
        'title' => 'Topic 2 Flashcards',
        'study_deck_id' => $deck2->id,
        'sort_order' => 1,
    ]);

    // Before completing any topic, no decks are shown.
    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('decks', 0)
        );

    // Completing Topic 1 unlocks only Topic 1's deck.
    LessonUserProgress::create([
        'user_id' => $this->student->id,
        'lesson_id' => $lesson1->id,
        'completed' => true,
        'completed_at' => now(),
    ]);

    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('decks', 1)
            ->where('decks.0.title', 'Topic 1 Deck')
        );
});
