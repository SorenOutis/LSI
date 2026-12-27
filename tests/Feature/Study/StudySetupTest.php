<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Support\StudyPreferences;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Alpha',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $this->student = User::factory()->create();
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $this->actingAs($this->student);
    $this->withoutVite();
});

function studySetupDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create($attributes);
}

it('auto-opens the setup flow for a new student', function () {
    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->where('setup.needed', true)
            ->where('setup.prefs', null));
});

it('stores the five answers and closes the flow', function () {
    $this->post(route('study.setup.store'), [
        'goals' => ['pass_exams', 'master_flashcards'],
        'subjects' => ['Biology'],
        'level' => 'getting_there',
        'daily_minutes' => 10,
    ])->assertRedirect();

    $this->student->refresh();

    expect($this->student->onboardingTours()['study-setup'] ?? null)->toBe('done')
        ->and($this->student->study_preferences)->toMatchArray([
            'goals' => ['pass_exams', 'master_flashcards'],
            'subjects' => ['Biology'],
            'level' => 'getting_there',
            'daily_minutes' => 10,
        ]);

    expect(StudyPreferences::for($this->student)->dailyMinutes())->toBe(10);
});

it('refuses unknown answers', function () {
    $this->post(route('study.setup.store'), [
        'goals' => ['nonsense'],
        'subjects' => ['Biology'],
        'level' => 'expert',
        'daily_minutes' => 45,
    ])->assertSessionHasErrors(['goals.0', 'level', 'daily_minutes']);

    expect($this->student->refresh()->study_preferences)->toBeNull();
});

it('does not reopen once the plan is stored', function () {
    $this->post(route('study.setup.store'), [
        'goals' => ['keep_up'],
        'subjects' => ['Biology'],
        'level' => 'starting',
        'daily_minutes' => 20,
    ]);

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('setup.needed', false)
            ->where('setup.prefs.goals.0', 'keep_up')
            ->where('setup.prefs.daily_minutes', 20));
});

it('refuses to save without subjects when the workspace has any', function () {
    studySetupDeck(['title' => 'Cell deck', 'subject' => 'Biology']);

    $this->post(route('study.setup.store'), [
        'goals' => ['keep_up'],
        'subjects' => [],
        'level' => 'starting',
        'daily_minutes' => 20,
    ])->assertSessionHasErrors(['subjects']);

    $this->student->refresh();

    expect($this->student->study_preferences)->toBeNull();

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('setup.needed', true));
});

it('re-prompts a student who previously skipped setup', function () {
    $this->student->forceFill([
        'onboarding_tours' => ['study-setup' => 'skipped'],
    ])->save();

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('setup.needed', true));
});

it('applies the preferred subjects until a filter overrides them', function () {
    studySetupDeck(['title' => 'Cell deck', 'subject' => 'Biology']);
    studySetupDeck(['title' => 'Algebra deck', 'subject' => 'Algebra']);

    $this->post(route('study.setup.store'), [
        'goals' => ['pass_exams'],
        'subjects' => ['Biology'],
        'level' => 'starting',
        'daily_minutes' => 10,
    ]);

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('decks', 1)
            ->where('decks.0.title', 'Cell deck'));

    $this->get(route('study.index', ['subject' => 'Algebra']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('decks', 1)
            ->where('decks.0.title', 'Algebra deck'));
});

it('still sends the daily reminder payload when the student has no section', function () {
    $this->student->sections()->detach();

    $this->post(route('study.setup.store'), [
        'goals' => ['pass_exams'],
        'subjects' => ['Biology'],
        'level' => 'starting',
        'daily_minutes' => 10,
    ]);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('dailyStudyReminder.needed', true)
            ->where('dailyStudyReminder.subjects.0', 'Biology')
            ->where('dailyStudyReminder.daily_minutes', 10));
});

it('only shows courses for the picked subjects', function () {
    $makeCourse = function (string $name, string $subject) {
        $course = Course::factory()->forWorkspace(test()->workspace)->create([
            'name' => $name,
            'is_published' => true,
        ]);
        $module = CourseModule::factory()->forCourse($course)->create();
        $lesson = Lesson::factory()->forModule($module)->create(['is_published' => true]);

        StudyDeck::factory()
            ->published()
            ->forWorkspace(test()->workspace)
            ->create(['source_lesson_id' => $lesson->id, 'subject' => $subject]);

        return $course;
    };

    $makeCourse('Biology Course', 'Biology');
    $makeCourse('Algebra Course', 'Algebra');

    $this->post(route('study.setup.store'), [
        'goals' => ['pass_exams'],
        'subjects' => ['Biology'],
        'level' => 'starting',
        'daily_minutes' => 10,
    ]);

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 1)
            ->where('courses.0.name', 'Biology Course'));
});

it('keeps a visible course whose decks carry no subject when the picked subjects have no decks yet', function () {
    $course = Course::factory()->forWorkspace(test()->workspace)->create([
        'name' => 'Open Course',
        'is_published' => true,
    ]);
    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create(['is_published' => true]);

    StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create(['source_lesson_id' => $lesson->id, 'subject' => null]);

    $this->post(route('study.setup.store'), [
        'goals' => ['pass_exams'],
        'subjects' => ['Biology'],
        'level' => 'starting',
        'daily_minutes' => 10,
    ]);

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 1)
            ->where('courses.0.name', 'Open Course'));
});

it('requires onboarding setup for college students and newly registered guests, and skips SHS and admins', function () {
    // College student sees studySetup.needed = true on /dashboard until completed.
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isCollegeStudent', true)
            ->where('requiresOnboarding', true)
            ->where('studySetup.needed', true));

    // Senior High student does not see onboarding on /dashboard or /study.
    $shsSection = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'STEM-11',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);
    $shsStudent = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $shsStudent->sections()->attach($shsSection->id, ['season_id' => $this->season->id]);

    $this->actingAs($shsStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isCollegeStudent', false)
            ->where('requiresOnboarding', false)
            ->where('studySetup.needed', false));

    $this->actingAs($shsStudent)
        ->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('setup.needed', false));

    // Newly registered guest (no section) sees onboarding on /dashboard and /study until completed.
    $guest = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

    $this->actingAs($guest)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isCollegeStudent', false)
            ->where('requiresOnboarding', true)
            ->where('studySetup.needed', true));

    $this->actingAs($guest)
        ->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('setup.needed', true));

    // Admin user does not see onboarding on /dashboard.
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $this->workspace->id]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('requiresOnboarding', false)
            ->where('studySetup.needed', false));
});
