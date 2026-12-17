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
use App\Support\WorkspaceContext;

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

it('assigns the default active workspace on registration so self-study students see open subjects and courses', function () {
    $workspace = Workspace::query()->whereNull('archived_at')->orderBy('id')->first()
        ?? Workspace::query()->create([
            'name' => 'Default Workspace',
            'slug' => 'default-workspace',
        ]);

    $course = app(WorkspaceContext::class)->run($workspace, function () use ($workspace): Course {
        $course = Course::query()->forceCreate([
            'workspace_id' => $workspace->id,
            'name' => 'Python Automation',
            'is_published' => true,
        ]);
        $module = CourseModule::query()->forceCreate([
            'course_id' => $course->id,
            'title' => 'Foundations',
            'sort_order' => 1,
        ]);
        $lesson = Lesson::query()->forceCreate([
            'course_module_id' => $module->id,
            'title' => 'Variables',
            'sort_order' => 1,
            'is_published' => true,
        ]);
        StudyDeck::query()->forceCreate([
            'workspace_id' => $workspace->id,
            'title' => 'Python Basics',
            'slug' => 'python-basics-open',
            'subject' => 'Python',
            'status' => 'published',
            'source_lesson_id' => $lesson->id,
        ]);

        return $course;
    });

    $this->post('/register', [
        'first_name' => 'Self',
        'last_name' => 'Learner',
        'email' => 'self_learner@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'terms' => true,
    ])->assertRedirect();

    $user = User::query()->where('email', 'self_learner@example.com')->firstOrFail();
    expect($user->current_workspace_id)->toBe($workspace->id);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('studySetup.subjects', ['Python']));

    $this->actingAs($user)
        ->get('/study')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('courses.0.id', $course->id)
            ->where('courses.0.name', 'Python Automation'));
});
