<?php

use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Support\StudyPreferences;

it('restricts class-only routes to students with an enrolled section while allowing dashboard and study', function () {
    $student = User::factory()->create();

    $this->actingAs($student)->get('/dashboard')->assertSuccessful();
    $this->actingAs($student)->get('/study')->assertSuccessful();

    foreach (['/activities', '/calendar', '/library', '/grades', '/chats', '/games'] as $classRoute) {
        $this->actingAs($student)
            ->get($classRoute)
            ->assertRedirect(route('dashboard'));
    }
});

it('unlocks class routes once a student joins a section', function () {
    $season = Season::factory()->active()->create();
    $section = Section::factory()->forSeason($season)->create();
    $student = User::factory()->create();
    $student->sections()->attach($section->id, ['season_id' => $season->id]);

    foreach (['/activities', '/calendar', '/library', '/grades'] as $classRoute) {
        $this->actingAs($student)
            ->get($classRoute)
            ->assertSuccessful();
    }
});

it('allows admins without a section to access class routes', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    foreach (['/activities', '/calendar', '/library', '/grades'] as $classRoute) {
        $this->actingAs($admin)
            ->get($classRoute)
            ->assertSuccessful();
    }
});

it('allows a sectionless student to complete study setup with an empty subjects array', function () {
    $student = User::factory()->create();

    $this->actingAs($student)
        ->post('/study/setup', [
            'goals' => [StudyPreferences::GOALS[0]],
            'subjects' => [],
            'level' => StudyPreferences::LEVELS[0],
            'daily_minutes' => 10,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $this->actingAs($student)
        ->get('/study')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('setup.needed', false));
});

it('shows a server-side masked community leaderboard on dashboard for sectionless students', function () {
    $season = Season::factory()->active()->create();

    $topLearner = User::factory()->create(['name' => 'Nina Cruz']);
    $topLearner->seasonProgress()->create([
        'season_id' => $season->id,
        'exp' => 450,
        'level' => 5,
        'points' => 45,
    ]);

    $selfStudy = User::factory()->create(['name' => 'Mina Lopez']);
    $selfStudy->seasonProgress()->create([
        'season_id' => $season->id,
        'exp' => 120,
        'level' => 2,
        'points' => 12,
    ]);

    $response = $this->actingAs($selfStudy)
        ->get('/dashboard')
        ->assertSuccessful();

    $boards = $response->original->getData()['page']['props']['sectionLeaderboards'] ?? [];
    expect($boards)->toHaveCount(1)
        ->and($boards[0]['sectionName'])->toBe('Community Leaderboard')
        ->and($boards[0]['isMasked'])->toBeTrue();

    $users = collect($boards[0]['users']);
    $otherRow = $users->firstWhere('id', $topLearner->id);
    $viewerRow = $users->firstWhere('id', $selfStudy->id);

    expect($otherRow['name'])->toBe('N*** C***')
        ->and($otherRow['publicId'])->toBeNull()
        ->and($otherRow['avatar'])->toBeNull()
        ->and($otherRow['masked'])->toBeTrue()
        ->and($viewerRow['name'])->toBe('Mina Lopez')
        ->and($viewerRow['isCurrentUser'])->toBeTrue()
        ->and($viewerRow['masked'])->toBeFalse();
});
