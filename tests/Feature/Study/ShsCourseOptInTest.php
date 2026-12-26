<?php

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->otherWorkspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);

    $this->shsSection = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'STEM-11A',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);

    $this->collegeSection = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'BSCS-2A',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);

    $this->shsStudent = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->shsStudent->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $this->shsStudent->sections()->attach($this->shsSection->id, ['season_id' => $this->season->id]);

    $this->publishedCourseA = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'SQL Engineering',
        'is_published' => true,
    ]);
    $moduleA = CourseModule::factory()->forCourse($this->publishedCourseA)->create(['sort_order' => 1]);
    Lesson::factory()->forModule($moduleA)->create(['sort_order' => 1, 'is_published' => true]);

    $this->publishedCourseB = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Git Workflows',
        'is_published' => true,
    ]);
    $moduleB = CourseModule::factory()->forCourse($this->publishedCourseB)->create(['sort_order' => 1]);
    Lesson::factory()->forModule($moduleB)->create(['sort_order' => 1, 'is_published' => true]);

    $this->draftCourse = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Draft Course',
        'is_published' => false,
    ]);

    $this->otherWorkspaceCourse = Course::factory()->forWorkspace($this->otherWorkspace)->create([
        'name' => 'Other Workspace Course',
        'is_published' => true,
    ]);
});

it('shows shsCourseOptIn with published workspace courses only for SHS students', function (): void {
    $this->actingAs($this->shsStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shsCourseOptIn.needed', true)
            ->has('shsCourseOptIn.courses', 2)
            ->where('shsCourseOptIn.courses.0.name', 'Git Workflows')
            ->where('shsCourseOptIn.courses.1.name', 'SQL Engineering'));

    $collegeStudent = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $collegeStudent->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $collegeStudent->sections()->attach($this->collegeSection->id, ['season_id' => $this->season->id]);

    $this->actingAs($collegeStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shsCourseOptIn.needed', false)
            ->has('shsCourseOptIn.courses', 0));

    $guest = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $guest->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    $this->actingAs($guest)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shsCourseOptIn.needed', false)
            ->has('shsCourseOptIn.courses', 0));
});

it('enrolls an SHS student in chosen published courses, ignores invalid ones, and hides the opt-in afterwards', function (): void {
    $this->actingAs($this->shsStudent)
        ->post(route('dashboard.shs-courses.store'), [
            'action' => 'enroll',
            'course_ids' => [
                $this->publishedCourseA->id,
                $this->draftCourse->id,
                $this->otherWorkspaceCourse->id,
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $this->shsStudent->refresh();

    expect($this->shsStudent->courses()->pluck('courses.id')->all())
        ->toBe([$this->publishedCourseA->id])
        ->and($this->shsStudent->onboardingTours()['shs-it-courses-optin'] ?? null)
        ->toBe('done');

    $this->actingAs($this->shsStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shsCourseOptIn.needed', false)
            ->has('courseCatalog', 1)
            ->where('courseCatalog.0.name', 'SQL Engineering'));
});

it('skips the SHS IT courses opt-in without enrolling and does not prompt again', function (): void {
    $this->actingAs($this->shsStudent)
        ->post(route('dashboard.shs-courses.store'), [
            'action' => 'skip',
        ])
        ->assertRedirect();

    $this->shsStudent->refresh();

    expect($this->shsStudent->courses()->count())->toBe(0)
        ->and($this->shsStudent->onboardingTours()['shs-it-courses-optin'] ?? null)
        ->toBe('skipped');

    $this->actingAs($this->shsStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shsCourseOptIn.needed', false));
});
