<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDailyAward;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudyOverviewService;
use Carbon\CarbonImmutable;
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

function overviewCourseDeck(User $user, string $courseName = 'Computer Science'): array
{
    $course = Course::factory()->forWorkspace(test()->workspace)->create([
        'name' => $courseName,
        'is_published' => true,
    ]);
    $module = CourseModule::factory()->forCourse($course)->create(['title' => 'Module 1']);
    $lesson = Lesson::factory()->forModule($module)->create(['title' => 'Cell Biology lesson']);

    $deck = StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create([
            'title' => 'Cell Biology',
            'new_cards_per_day' => 20,
            'reviews_per_day' => 100,
            'source_lesson_id' => $lesson->id,
        ]);

    StudyCard::factory()->for($deck, 'deck')->create(['position' => 0, 'front' => 'New card']);

    $due = StudyCard::factory()->for($deck, 'deck')->create(['position' => 1, 'front' => 'Due card']);
    StudyCardState::factory()->due()->create([
        'user_id' => $user->id,
        'study_card_id' => $due->id,
    ]);

    return [$course, $lesson, $deck];
}

function overviewStandaloneDeck(User $user): StudyDeck
{
    $deck = StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create(['title' => 'Standalone deck', 'new_cards_per_day' => 20, 'reviews_per_day' => 100]);

    StudyCard::factory()->for($deck, 'deck')->create(['position' => 0, 'front' => 'New card']);
    $due = StudyCard::factory()->for($deck, 'deck')->create(['position' => 1, 'front' => 'Due card']);
    StudyCardState::factory()->due()->create([
        'user_id' => $user->id,
        'study_card_id' => $due->id,
    ]);

    return $deck;
}

it('summarises due, new and award totals for the dashboard', function () {
    [$course, $lesson, $deck] = overviewCourseDeck($this->student);

    StudyDailyAward::create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'awarded_on' => CarbonImmutable::now()->startOfDay(),
        'cards_reviewed' => 2,
        'xp_awarded' => 2,
        'practice_completed' => 1,
        'practice_xp' => 10,
    ]);

    $summary = app(StudyOverviewService::class)->forUser($this->student, CarbonImmutable::now());

    expect($summary['due'])->toBe(1)
        ->and($summary['new'])->toBe(1)
        ->and($summary['reviews_today'])->toBe(2)
        ->and($summary['xp_today'])->toBe(12)
        ->and($summary['practice_today'])->toBe(1)
        ->and($summary['decks'][0]['id'])->toBe($deck->id)
        ->and($summary['decks'][0]['due'])->toBe(1)
        ->and($summary['decks'][0]['new'])->toBe(1)
        ->and($summary['decks'][0]['course_id'])->toBe($course->id)
        ->and($summary['decks'][0]['course_title'])->toBe('Computer Science')
        ->and($summary['courses'][0]['id'])->toBe($course->id)
        ->and($summary['courses'][0]['title'])->toBe('Computer Science')
        ->and($summary['courses'][0]['due'])->toBe(1)
        ->and($summary['courses'][0]['new'])->toBe(1)
        ->and($summary['courses'][0]['decks'][0]['id'])->toBe($deck->id)
        ->and($summary['courses'][0]['decks'][0]['lesson_title'])->toBe('Cell Biology lesson');
});

it('respects the per-deck daily caps in the summary', function () {
    [, , $deck] = overviewCourseDeck($this->student);
    $deck->update(['reviews_per_day' => 1, 'new_cards_per_day' => 0]);

    $summary = app(StudyOverviewService::class)->forUser($this->student, CarbonImmutable::now());

    expect($summary['due'])->toBe(1)
        ->and($summary['new'])->toBe(0);
});

it('excludes standalone decks that do not belong to a course', function () {
    overviewStandaloneDeck($this->student);

    $summary = app(StudyOverviewService::class)->forUser($this->student, CarbonImmutable::now());

    expect($summary['due'])->toBe(0)
        ->and($summary['new'])->toBe(0)
        ->and($summary['decks'])->toBe([])
        ->and($summary['courses'])->toBe([]);
});

it('only counts decks from courses available to the student', function () {
    [$course] = overviewCourseDeck($this->student);
    // Section-restricted course the student is not in.
    $otherSection = Section::factory()->forSeason($this->season)->create(['workspace_id' => $this->workspace->id]);
    $hiddenCourse = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Hidden Course',
        'is_published' => true,
    ]);
    $hiddenCourse->sections()->attach($otherSection->id);
    $hiddenModule = CourseModule::factory()->forCourse($hiddenCourse)->create(['title' => 'Hidden module']);
    $hiddenLesson = Lesson::factory()->forModule($hiddenModule)->create(['title' => 'Hidden lesson']);
    $hiddenDeck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'title' => 'Hidden deck',
        'source_lesson_id' => $hiddenLesson->id,
        'new_cards_per_day' => 20,
        'reviews_per_day' => 100,
    ]);
    StudyCard::factory()->for($hiddenDeck, 'deck')->create(['position' => 0, 'front' => 'Hidden new']);

    $summary = app(StudyOverviewService::class)->forUser($this->student, CarbonImmutable::now());

    expect($summary['due'])->toBe(1)
        ->and($summary['new'])->toBe(1)
        ->and(collect($summary['courses'])->pluck('id')->all())->toBe([$course->id]);
});

it('passes the summary to the dashboard page', function () {
    overviewCourseDeck($this->student);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('studyToday.due', 1)
            ->where('studyToday.new', 1)
            ->where('studyToday.courses.0.title', 'Computer Science')
            ->where('studyToday.courses.0.due', 1)
            ->where('studyToday.decks.0.title', 'Cell Biology'));
});

it('keeps a picked-subject course whose decks have no subject set', function () {
    [$unmapped] = overviewCourseDeck($this->student, 'Unmapped Course');
    $mapped = overviewCourseDeck($this->student, 'Mapped Course');
    $mapped[2]->update(['subject' => 'Algebra']);

    $this->student->forceFill(['study_preferences' => [
        'goals' => ['pass_exams'],
        'subjects' => ['Biology'],
        'level' => 'starting',
        'daily_minutes' => 10,
        'completed_at' => now()->toIso8601String(),
    ]])->save();

    $summary = app(StudyOverviewService::class)->forUser($this->student, CarbonImmutable::now());

    expect(collect($summary['courses'])->pluck('id')->all())->toBe([$unmapped->id]);
});

it('does not pass a study summary to the activity hub', function () {
    overviewCourseDeck($this->student);

    $this->get(route('activities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Activities/Index')
            ->missing('studySummary'));
});
