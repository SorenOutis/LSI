<?php

use App\Enums\LessonItemType;
use App\Enums\StudyDeckStatus;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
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
    $this->actingAs($this->student)->withoutVite();

    $this->course = Course::factory()->forWorkspace($this->workspace)->create(['name' => 'Digital Literacy']);
    $this->module = CourseModule::factory()->forCourse($this->course)->create(['title' => 'Module 1']);
    $this->lesson = Lesson::factory()->forModule($this->module)->create(['title' => 'Study Skills']);
});

function sectionDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()->forWorkspace(test()->workspace)->create(array_merge([
        'status' => StudyDeckStatus::Published,
        'source_lesson_id' => test()->lesson->id,
    ], $attributes));
}

it('allows a student whose section is on a deck sourcing the course', function (): void {
    $deck = sectionDeck();
    $deck->sections()->attach($this->section->id);

    $this->get(route('courses.lesson', ['course' => $this->course, 'lesson' => $this->lesson]))
        ->assertOk();
});

it('blocks students when a published source deck is only shared with another section', function (): void {
    $otherSection = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Beta',
    ]);
    $deck = sectionDeck();
    $deck->sections()->attach($otherSection->id);

    $this->get(route('courses.lesson', ['course' => $this->course, 'lesson' => $this->lesson]))
        ->assertForbidden();
});

it('lets workspace members view a course lesson linked from an open workspace deck', function (): void {
    sectionDeck(); // No section targets means the published deck is open in this workspace.

    $this->get(route('courses.lesson', ['course' => $this->course, 'lesson' => $this->lesson]))
        ->assertOk();
});

it('blocks students whose deck access comes from an unpublished deck', function (): void {
    $deck = sectionDeck(['status' => StudyDeckStatus::Draft]);
    $deck->sections()->attach($this->section->id);

    $this->get(route('courses.lesson', ['course' => $this->course, 'lesson' => $this->lesson]))
        ->assertForbidden();
});

it('grants course-page access through a section-shared deck', function (): void {
    $deck = sectionDeck();
    $deck->sections()->attach($this->section->id);

    $this->get(route('courses.show', $this->course))->assertOk();
});

it('does not let an open deck expose its source course in another workspace', function (): void {
    sectionDeck();

    $otherWorkspace = Workspace::factory()->create();
    $outsider = User::factory()->create();
    $outsider->workspaces()->attach($otherWorkspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $outsider->forceFill(['current_workspace_id' => $otherWorkspace->id])->save();
    $this->actingAs($outsider);

    expect($this->course->isVisibleTo($outsider))->toBeFalse();

    $this->get(route('courses.lesson', ['course' => $this->course->id, 'lesson' => $this->lesson->id]))
        ->assertNotFound();
});

it('still allows directly enrolled students regardless of decks', function (): void {
    $this->student->courses()->syncWithoutDetaching([$this->course->id => ['xp_earned' => 0]]);

    $this->get(route('courses.lesson', ['course' => $this->course, 'lesson' => $this->lesson]))
        ->assertOk();
});

it('credits the lesson deck item when a section-shared student finishes a session', function (): void {
    $deck = sectionDeck();
    $deck->sections()->attach($this->section->id);
    StudyCard::factory()->count(3)->create(['study_deck_id' => $deck->id]);

    $item = LessonItem::factory()->forLesson($this->lesson)->create([
        'type' => LessonItemType::StudyDeck,
        'study_deck_id' => $deck->id,
    ]);

    $service = app(CourseProgressService::class);
    $service->completeDeckItem($this->student, $deck->refresh(), now()->toImmutable());

    expect($item->progress()->where('user_id', $this->student->id)->where('status', 'completed')->exists())->toBeTrue();
});

it('surfaces section-shared courses and resume context on the study hub while isolating other workspaces', function (): void {
    $deck = sectionDeck();
    $deck->sections()->attach($this->section->id);

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->has('courses', 1)
            ->where('courses.0.id', $this->course->id)
            ->where('courses.0.nextLesson.id', $this->lesson->id)
            ->where('resume.course.id', $this->course->id)
            ->where('resume.lesson.id', $this->lesson->id));

    $otherWorkspace = Workspace::factory()->create();
    $outsider = User::factory()->create();
    $outsider->workspaces()->attach($otherWorkspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $outsider->forceFill(['current_workspace_id' => $otherWorkspace->id])->save();
    $this->actingAs($outsider);

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->has('courses', 0)
            ->where('resume', null));
});
