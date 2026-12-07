<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemProgress;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->admin = User::factory()->create();
    $this->student = User::factory()->create();

    $this->course = Course::factory()->forWorkspace($this->workspace)->create([
        'admin_id' => $this->admin->id,
    ]);
    $this->student->courses()->attach($this->course->id);

    $module = CourseModule::factory()->forCourse($this->course)->create();
    $this->lesson = Lesson::factory()->forModule($module)->create();

    $this->deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $this->lesson->id,
    ]);
    $this->card = StudyCard::factory()->create([
        'study_deck_id' => $this->deck->id,
        'front' => 'What is 1 + 1?',
        'back' => '2',
    ]);

    $this->item = LessonItem::factory()->create([
        'lesson_id' => $this->lesson->id,
        'workspace_id' => $this->lesson->workspace_id,
        'type' => 'study_deck',
        'study_deck_id' => $this->deck->id,
    ]);

    $this->actingAs($this->student);
});

it('exposes the review cards and marks the deck reviewed without completing it', function () {
    $this->get(route('courses.lesson', [$this->course, $this->lesson]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('items.0.deck.reviewed', false)
            ->where('items.0.deck.cards.0.front', 'What is 1 + 1?')
            ->where('items.0.deck.cards.0.back', '2')
            ->where('items.0.completed', false));

    $this->post(route('courses.lesson.items.review', [
        $this->course,
        $this->lesson,
        $this->item,
    ]))->assertRedirect();

    expect(LessonItemProgress::query()
        ->where('user_id', $this->student->id)
        ->where('lesson_item_id', $this->item->id)
        ->whereNotNull('reviewed_at')
        ->exists())->toBeTrue();

    $this->get(route('courses.lesson', [$this->course, $this->lesson]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.0.deck.reviewed', true)
            ->where('items.0.completed', false)
            ->where('items.0.deck.learnable', true));
});

it('serializes multiple-choice answers and choices for the review modal', function () {
    $this->card->update([
        'type' => 'multiple_choice',
        'back' => null,
        'options' => [
            ['label' => 'A', 'text' => 'Merge sort', 'is_correct' => true],
            ['label' => 'B', 'text' => 'Quicksort', 'is_correct' => false],
        ],
    ]);

    $this->get(route('courses.lesson', [$this->course, $this->lesson]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.0.deck.cards.0.back', 'Merge sort')
            ->where('items.0.deck.cards.0.options.0.label', 'A')
            ->where('items.0.deck.cards.0.options.0.text', 'Merge sort')
            ->where('items.0.deck.cards.0.options.1.text', 'Quicksort'));
});

it('does not mark a non-deck item as reviewed', function () {
    $reading = LessonItem::factory()->create([
        'lesson_id' => $this->lesson->id,
        'workspace_id' => $this->lesson->workspace_id,
        'type' => 'reading',
    ]);

    $this->post(route('courses.lesson.items.review', [
        $this->course,
        $this->lesson,
        $reading,
    ]))->assertNotFound();
});
