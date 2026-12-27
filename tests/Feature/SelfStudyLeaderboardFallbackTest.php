<?php

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use App\Services\LeaderboardService;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows the privacy-masked Community Leaderboard to self-study students even when their workspace has no active season', function (): void {
    $wsA = Workspace::factory()->create(['name' => 'Default Workspace']);
    $wsB = Workspace::factory()->create(['name' => 'School With Season']);

    $season = Season::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'name' => 'SY 2026-2027',
        'start_date' => now()->subMonth(),
        'end_date' => now()->addMonths(5),
        'is_active' => true,
    ]);

    $viewer = User::factory()->create([
        'name' => 'Self Study Pro',
        'current_workspace_id' => $wsA->id,
        'has_paid_course_access' => true,
        'exp' => 150,
        'level' => 2,
    ]);
    $otherLearner = User::factory()->create([
        'name' => 'Nina Cruz',
        'current_workspace_id' => $wsB->id,
        'has_paid_course_access' => true,
        'exp' => 300,
        'level' => 4,
    ]);

    DB::table('season_progress')->insert([
        'user_id' => $otherLearner->id,
        'season_id' => $season->id,
        'exp' => 420,
        'level' => 5,
        'points' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($viewer);
    app(WorkspaceContext::class)->set($wsA->id);

    // Confirm workspace-scoped Season::current() is null for this viewer
    expect(Season::current())->toBeNull();

    $boards = app(LeaderboardService::class)->forViewer($viewer, null);

    expect($boards)->toHaveCount(1)
        ->and($boards[0]['sectionName'])->toBe('Community Leaderboard')
        ->and($boards[0]['isMasked'])->toBeTrue()
        ->and($boards[0]['totalPlayers'])->toBe(2);

    $users = collect($boards[0]['users']);
    $otherRow = $users->firstWhere('id', $otherLearner->id);
    $viewerRow = $users->firstWhere('id', $viewer->id);

    expect($otherRow['name'])->toBe('N*** C***')
        ->and($otherRow['masked'])->toBeTrue()
        ->and($otherRow['avatar'])->toBeNull()
        ->and($otherRow['publicId'])->toBeNull()
        ->and($otherRow['isPro'])->toBeTrue()
        ->and($otherRow['xp'])->toBe(420.0)
        ->and($viewerRow['name'])->toBe('Self Study Pro')
        ->and($viewerRow['masked'])->toBeFalse()
        ->and($viewerRow['isPro'])->toBeTrue()
        ->and($viewerRow['xp'])->toBe(150.0);
});

it('ranks self-study students by overall user XP when zero seasons exist', function (): void {
    $leader = User::factory()->create([
        'name' => 'Alex Rivera',
        'exp' => 500,
        'level' => 6,
        'has_paid_course_access' => false,
    ]);
    $viewer = User::factory()->create([
        'name' => 'Jamie Santos',
        'exp' => 250,
        'level' => 3,
        'has_paid_course_access' => true,
    ]);

    $this->actingAs($viewer);

    $boards = app(LeaderboardService::class)->forViewer($viewer, null);

    expect($boards)->toHaveCount(1)
        ->and($boards[0]['sectionName'])->toBe('Community Leaderboard')
        ->and($boards[0]['users']->pluck('id')->all())->toBe([$leader->id, $viewer->id])
        ->and($boards[0]['users'][0]['name'])->toBe('A*** R*****')
        ->and($boards[0]['users'][1]['name'])->toBe('Jamie Santos')
        ->and($boards[0]['users'][1]['isPro'])->toBeTrue();
});

it('keeps section-enrolled students isolated to their own section leaderboard', function (): void {
    $wsA = Workspace::factory()->create();
    $wsB = Workspace::factory()->create();

    $season = Season::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'name' => 'SY 2026-2027',
        'start_date' => now()->subMonth(),
        'end_date' => now()->addMonths(5),
        'is_active' => true,
    ]);

    $sectionA = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'name' => 'Section Alpha',
        'join_code' => Section::generateUniqueJoinCode(),
        'season_id' => $season->id,
        'leaderboard_enabled' => true,
    ]);

    $studentA = User::factory()->create(['current_workspace_id' => $wsA->id]);
    $studentA->sections()->attach($sectionA->id, ['season_id' => $season->id]);

    $studentB = User::factory()->create(['current_workspace_id' => $wsB->id, 'name' => 'Outsider Student']);

    $this->actingAs($studentA);
    app(WorkspaceContext::class)->set($wsA->id);

    $boards = app(LeaderboardService::class)->forViewer($studentA, $season);

    expect($boards)->toHaveCount(1)
        ->and($boards[0]['sectionName'])->toBe('Section Alpha')
        ->and($boards[0]['users']->pluck('id')->all())->toBe([$studentA->id])
        ->and($boards[0]['users']->pluck('id')->all())->not->toContain($studentB->id);
});

it('returns the Community Leaderboard and active season on /api/leaderboard for self-study users without a workspace season', function (): void {
    $wsA = Workspace::factory()->create();
    $wsB = Workspace::factory()->create();

    $season = Season::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'name' => 'SY 2026-2027',
        'start_date' => now()->subMonth(),
        'end_date' => now()->addMonths(5),
        'is_active' => true,
    ]);

    $viewer = User::factory()->create([
        'name' => 'Api Self Study',
        'current_workspace_id' => $wsA->id,
        'has_paid_course_access' => true,
    ]);
    $other = User::factory()->create([
        'name' => 'Maria Clara',
        'current_workspace_id' => $wsB->id,
        'exp' => 200,
    ]);

    $this->actingAs($viewer)
        ->getJson('/api/leaderboard')
        ->assertSuccessful()
        ->assertJsonPath('selectedSeason.id', $season->id)
        ->assertJsonPath('selectedSeason.name', 'SY 2026-2027')
        ->assertJsonPath('leaderboards.0.sectionName', 'Community Leaderboard')
        ->assertJsonPath('leaderboards.0.isMasked', true);
});

it('keeps earned self-study certificates visible on /dashboard after joining a school in another workspace', function (): void {
    $selfStudyWs = Workspace::factory()->create(['name' => 'Self Study WS']);
    $schoolWs = Workspace::factory()->create(['name' => 'School WS']);

    $student = User::factory()->create([
        'current_workspace_id' => $schoolWs->id,
        'has_paid_course_access' => true,
    ]);

    $course = Course::withoutGlobalScope('workspace')->create([
        'workspace_id' => $selfStudyWs->id,
        'name' => 'SQL Mastery',
        'is_published' => true,
        'is_global' => true,
    ]);

    CourseCertificate::withoutGlobalScope('workspace')->create([
        'workspace_id' => $selfStudyWs->id,
        'user_id' => $student->id,
        'course_id' => $course->id,
        'certificate_code' => 'CERT-CROSS-WS-1',
        'verification_code' => 'VERIFY-CROSS-WS-1',
        'issued_at' => now(),
    ]);

    $this->actingAs($student)
        ->get('/dashboard')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->where('certificateSummary.total', 1)
            ->where('certificateSummary.released', 1));
});
