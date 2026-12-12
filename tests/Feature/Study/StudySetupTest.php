<?php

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
        'level' => 'expert',
        'daily_minutes' => 45,
    ])->assertSessionHasErrors(['goals.0', 'level', 'daily_minutes']);

    expect($this->student->refresh()->study_preferences)->toBeNull();
});

it('does not reopen once the plan is stored', function () {
    $this->post(route('study.setup.store'), [
        'goals' => ['keep_up'],
        'subjects' => [],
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

it('closes the flow on skip without storing a plan', function () {
    $this->post(route('study.setup.store'), ['skipped' => true])->assertRedirect();

    $this->student->refresh();

    expect($this->student->onboardingTours()['study-setup'] ?? null)->toBe('skipped')
        ->and($this->student->study_preferences)->toBeNull();

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('setup.needed', false));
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
