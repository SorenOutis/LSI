<?php

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyDeck;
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
    $lessonA = Lesson::factory()->forModule($moduleA)->create(['sort_order' => 1, 'is_published' => true]);
    StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $lessonA->id,
    ]);

    $this->publishedCourseB = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Git Workflows',
        'is_published' => true,
    ]);
    $moduleB = CourseModule::factory()->forCourse($this->publishedCourseB)->create(['sort_order' => 1]);
    $lessonB = Lesson::factory()->forModule($moduleB)->create(['sort_order' => 1, 'is_published' => true]);
    StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $lessonB->id,
    ]);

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

it('skips the SHS IT courses opt-in, hides unchosen global-deck courses, and allows re-opting in later', function (): void {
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
            ->where('shsCourseOptIn.needed', false)
            ->where('shsCourseOptIn.canOptIn', true)
            ->has('shsCourseOptIn.courses', 2)
            ->has('courseCatalog', 0)
            ->where('studyToday.new', 0)
            ->where('studyToday.due', 0)
            ->where('resumeLearning', null));

    $this->actingAs($this->shsStudent)
        ->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 0)
            ->has('decks', 0));

    // Re-opt in later for only 1 course: upgrades status to done and shows only that course.
    $this->actingAs($this->shsStudent)
        ->post(route('dashboard.shs-courses.store'), [
            'action' => 'enroll',
            'course_ids' => [$this->publishedCourseA->id],
        ])
        ->assertRedirect();

    $this->shsStudent->refresh();

    expect($this->shsStudent->onboardingTours()['shs-it-courses-optin'] ?? null)
        ->toBe('done')
        ->and($this->shsStudent->courses()->pluck('courses.id')->all())
        ->toBe([$this->publishedCourseA->id]);

    $this->actingAs($this->shsStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shsCourseOptIn.needed', false)
            ->where('shsCourseOptIn.canOptIn', true)
            ->has('shsCourseOptIn.courses', 1)
            ->has('courseCatalog', 1)
            ->where('courseCatalog.0.name', 'SQL Engineering')
            ->has('studyToday.courses', 1)
            ->where('studyToday.courses.0.title', 'SQL Engineering'));
});

it('keeps started or certified courses visible on /study even when an SHS student skipped opt-in', function (): void {
    $lesson = Lesson::withoutGlobalScopes()
        ->whereHas('module', fn ($query) => $query->withoutGlobalScopes()->where('course_id', $this->publishedCourseA->id))
        ->firstOrFail();

    LessonUserProgress::create([
        'user_id' => $this->shsStudent->id,
        'lesson_id' => $lesson->id,
        'completed' => true,
        'completed_at' => now(),
    ]);

    $certificate = CourseCertificate::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->shsStudent->id,
        'course_id' => $this->publishedCourseA->id,
    ]);

    $this->actingAs($this->shsStudent)
        ->post(route('dashboard.shs-courses.store'), [
            'action' => 'skip',
        ])
        ->assertRedirect();

    $this->actingAs($this->shsStudent)
        ->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 1)
            ->where('courses.0.id', $this->publishedCourseA->id)
            ->where('courses.0.progress', 100)
            ->where('courses.0.certificateId', $certificate->id));
});
