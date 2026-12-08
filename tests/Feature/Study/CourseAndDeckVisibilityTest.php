<?php

use App\Ai\Tools\CoursesAdminTool;
use App\Ai\Tools\CreateCourseTool;
use App\Ai\Tools\UpdateCourseTool;
use App\Enums\StudyDeckStatus;
use App\Filament\Resources\StudyDecks\Pages\ListStudyDecks;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\PendingAiAction;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AiActionExecutor;
use App\Support\WorkspaceContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Tools\Request as AiToolRequest;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('hides disabled courses and disabled lessons from students while keeping admin access', function (): void {
    $workspace = Workspace::factory()->create();
    $season = Season::factory()->active()->create(['workspace_id' => $workspace->id]);
    $section = Section::factory()->forSeason($season)->create(['workspace_id' => $workspace->id]);

    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $student = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $student->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $student->sections()->attach($section->id, ['season_id' => $season->id]);

    $course = Course::factory()->forWorkspace($workspace)->create(['is_published' => true]);
    $student->courses()->attach($course->id);

    $module = CourseModule::factory()->forCourse($course)->create(['workspace_id' => $workspace->id]);
    $activeLesson = Lesson::factory()->forModule($module)->create([
        'workspace_id' => $workspace->id,
        'title' => 'Active Lesson',
        'is_published' => true,
        'sort_order' => 1,
    ]);
    $disabledLesson = Lesson::factory()->forModule($module)->create([
        'workspace_id' => $workspace->id,
        'title' => 'Disabled Lesson',
        'is_published' => false,
        'sort_order' => 2,
    ]);

    $this->withoutVite();

    // Student sees only the published lesson; disabled lesson returns 404 and is excluded from totalLessons.
    $this->actingAs($student)
        ->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('course.totalLessons', 1)
            ->has('modules.0.lessons', 1)
            ->where('modules.0.lessons.0.title', 'Active Lesson'));

    $this->actingAs($student)
        ->get(route('courses.lesson', [$course, $disabledLesson]))
        ->assertNotFound();

    // Disabling the entire course hides it from /study and blocks student access.
    $course->forceFill(['is_published' => false])->save();

    $this->actingAs($student)
        ->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('courses', 0));

    $this->actingAs($student)
        ->get(route('courses.show', $course))
        ->assertForbidden();

    // Admins can still open the course and its disabled lesson.
    $this->actingAs($admin)
        ->get(route('courses.lesson', [$course, $disabledLesson]))
        ->assertOk();
});

it('syncs linked lesson visibility when unpublishing or publishing a study deck in Filament', function (): void {
    $workspace = Workspace::factory()->create();
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $course = Course::factory()->forWorkspace($workspace)->create(['is_published' => true]);
    $module = CourseModule::factory()->forCourse($course)->create(['workspace_id' => $workspace->id]);
    $lesson = Lesson::factory()->forModule($module)->create([
        'workspace_id' => $workspace->id,
        'title' => 'Binary Numbers',
        'is_published' => true,
    ]);

    $deck = StudyDeck::factory()->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $admin->id,
        'source_lesson_id' => $lesson->id,
        'status' => StudyDeckStatus::Published,
        'published_at' => now(),
    ]);
    StudyCard::factory()->create(['study_deck_id' => $deck->id]);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(ListStudyDecks::class)
        ->callAction(TestAction::make('unpublish')->table($deck), [
            'sync_lesson' => true,
        ])
        ->assertNotified('Deck moved to draft');

    expect($deck->fresh()->status)->toBe(StudyDeckStatus::Draft)
        ->and($lesson->fresh()->is_published)->toBeFalse();

    Livewire::test(ListStudyDecks::class)
        ->callAction(TestAction::make('publish')->table($deck), [
            'sync_lesson' => true,
        ])
        ->assertNotified('Deck published');

    expect($deck->fresh()->status)->toBe(StudyDeckStatus::Published)
        ->and($lesson->fresh()->is_published)->toBeTrue();
});

it('restricts course visibility to assigned sections when sections are selected on a course', function (): void {
    $workspace = Workspace::factory()->create();
    $season = Season::factory()->active()->create(['workspace_id' => $workspace->id]);
    $sectionA = Section::factory()->forSeason($season)->create(['workspace_id' => $workspace->id, 'name' => 'Section A']);
    $sectionB = Section::factory()->forSeason($season)->create(['workspace_id' => $workspace->id, 'name' => 'Section B']);

    $studentA = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $studentA->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $studentA->sections()->attach($sectionA->id, ['season_id' => $season->id]);

    $studentB = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $studentB->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $studentB->sections()->attach($sectionB->id, ['season_id' => $season->id]);

    $course = Course::factory()->forWorkspace($workspace)->create(['is_published' => true, 'name' => 'Section A Only Course']);
    $module = CourseModule::factory()->forCourse($course)->create(['workspace_id' => $workspace->id]);
    $lesson = Lesson::factory()->forModule($module)->create(['workspace_id' => $workspace->id, 'is_published' => true]);
    $deck = StudyDeck::factory()->create([
        'workspace_id' => $workspace->id,
        'source_lesson_id' => $lesson->id,
        'status' => StudyDeckStatus::Published,
        'published_at' => now(),
    ]);
    StudyCard::factory()->create(['study_deck_id' => $deck->id]);

    $course->sections()->sync([$sectionA->id]);

    $this->withoutVite();

    // Student in Section A sees the course and its linked study deck on /study and can open both.
    $this->actingAs($studentA)
        ->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 1)
            ->where('courses.0.name', 'Section A Only Course')
            ->has('decks', 1));

    $this->actingAs($studentA)
        ->get(route('courses.show', $course))
        ->assertOk();

    $this->actingAs($studentA)
        ->get(route('study.show', $deck))
        ->assertOk();

    // Student in Section B does not see the course OR its linked study deck on /study and gets 403 on both.
    $this->actingAs($studentB)
        ->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courses', 0)
            ->has('decks', 0));

    $this->actingAs($studentB)
        ->get(route('courses.show', $course))
        ->assertForbidden();

    $this->actingAs($studentB)
        ->get(route('study.show', $deck))
        ->assertForbidden();
});

it('lets Echo AI assign sections and published state via create_course, update_course, and courses_admin', function (): void {
    $workspace = Workspace::factory()->create();
    $season = Season::factory()->active()->create(['workspace_id' => $workspace->id]);
    $drinks = Section::factory()->forSeason($season)->create(['workspace_id' => $workspace->id, 'name' => 'Drinks']);
    $snacks = Section::factory()->forSeason($season)->create(['workspace_id' => $workspace->id, 'name' => 'Snacks']);

    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);

    // 1. Create a course scoped to Drinks via Echo AI.
    $createTool = new CreateCourseTool;
    $createOutput = (string) $createTool->handle(new AiToolRequest([
        'name' => 'Data Engineering 101',
        'description' => 'Pipelines and warehouses.',
        'total_lessons' => 12,
        'is_published' => true,
        'section_ids' => [$drinks->id],
    ]));

    expect($createOutput)->toContain('PENDING HUMAN APPROVAL');

    $createAction = PendingAiAction::query()->where('action_type', 'create_course')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($createAction)();

    $course = Course::withoutGlobalScopes()->where('name', 'Data Engineering 101')->firstOrFail();
    expect($course->is_published)->toBeTrue()
        ->and($course->sections()->pluck('sections.id')->all())->toBe([$drinks->id]);

    // 2. Update the course to assign both Drinks and Snacks and hide it.
    $updateTool = new UpdateCourseTool;
    $updateOutput = (string) $updateTool->handle(new AiToolRequest([
        'course_id' => $course->id,
        'section_ids' => [$drinks->id, $snacks->id],
        'is_published' => false,
    ]));

    expect($updateOutput)->toContain('PENDING HUMAN APPROVAL');

    $updateAction = PendingAiAction::query()->where('action_type', 'update_course')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($updateAction)();

    $course->refresh();
    expect($course->is_published)->toBeFalse()
        ->and($course->sections()->pluck('sections.id')->sort()->values()->all())->toBe([$drinks->id, $snacks->id]);

    // 3. CoursesAdminTool reports is_published and sections back to Echo.
    $listJson = json_decode((string) (new CoursesAdminTool)->handle(new AiToolRequest(['search' => 'Data Engineering'])), true);
    expect($listJson['courses'][0]['is_published'])->toBeFalse()
        ->and(collect($listJson['courses'][0]['sections'])->pluck('name')->sort()->values()->all())->toBe(['Drinks', 'Snacks']);
});
