<?php

use App\Models\Season;
use App\Models\Section;
use App\Models\User;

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
