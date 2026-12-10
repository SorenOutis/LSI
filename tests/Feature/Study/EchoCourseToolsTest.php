<?php

use App\Ai\Support\ToolRegistry;
use App\Ai\Tools\AssignCoursesToSectionsTool;
use App\Ai\Tools\ManageCourseCertificateTool;
use App\Ai\Tools\ManageCourseModuleTool;
use App\Ai\Tools\ManageLessonTool;
use App\Ai\Tools\StudyDecksAdminTool;
use App\Ai\Tools\UpdateStudyDeckTool;
use App\Enums\StudyDeckStatus;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\Request as AiToolRequest;

uses(RefreshDatabase::class);

it('registers the new course and visibility tools in ToolRegistry', function (): void {
    expect(ToolRegistry::classFor('manage_course_module'))->toBe(ManageCourseModuleTool::class)
        ->and(ToolRegistry::classFor('assign_courses_to_sections'))->toBe(AssignCoursesToSectionsTool::class)
        ->and(ToolRegistry::classFor('manage_course_certificate'))->toBe(ManageCourseCertificateTool::class);
});

it('lets Echo create, update, and delete course modules via manage_course_module', function (): void {
    $workspace = Workspace::factory()->create();
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);
    $course = Course::factory()->forWorkspace($workspace)->create(['name' => 'Python Basics']);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);

    $tool = new ManageCourseModuleTool;

    $createOut = (string) $tool->handle(new AiToolRequest([
        'operation' => 'create',
        'course_id' => $course->id,
        'title' => 'Module 1: Variables',
        'description' => 'Types and expressions.',
    ]));
    expect($createOut)->toContain('PENDING HUMAN APPROVAL');

    $createAction = PendingAiAction::query()->where('action_type', 'manage_course_module')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($createAction)();

    $module = CourseModule::withoutGlobalScopes()->where('course_id', $course->id)->firstOrFail();
    expect($module->title)->toBe('Module 1: Variables');

    $updateOut = (string) $tool->handle(new AiToolRequest([
        'operation' => 'update',
        'module_id' => $module->id,
        'title' => 'Module 1: Variables & Types',
    ]));
    expect($updateOut)->toContain('PENDING HUMAN APPROVAL');

    $updateAction = PendingAiAction::query()->where('action_type', 'manage_course_module')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($updateAction)();

    expect($module->fresh()->title)->toBe('Module 1: Variables & Types');

    $deleteOut = (string) $tool->handle(new AiToolRequest([
        'operation' => 'delete',
        'module_id' => $module->id,
    ]));
    expect($deleteOut)->toContain('PENDING HUMAN APPROVAL');

    $deleteAction = PendingAiAction::query()->where('action_type', 'manage_course_module')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($deleteAction)();

    expect(CourseModule::withoutGlobalScopes()->find($module->id))->toBeNull();
});

it('lets Echo bulk-assign sections and publish state across multiple courses in one approval card', function (): void {
    $workspace = Workspace::factory()->create();
    $season = Season::factory()->active()->create(['workspace_id' => $workspace->id]);
    $drinks = Section::factory()->forSeason($season)->create(['workspace_id' => $workspace->id, 'name' => 'Drinks']);
    $snacks = Section::factory()->forSeason($season)->create(['workspace_id' => $workspace->id, 'name' => 'Snacks']);

    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $c1 = Course::factory()->forWorkspace($workspace)->create(['name' => 'Course One', 'is_published' => true]);
    $c2 = Course::factory()->forWorkspace($workspace)->create(['name' => 'Course Two', 'is_published' => true]);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);

    $tool = new AssignCoursesToSectionsTool;

    // Replace mode assigns Drinks to both courses in a single approval card.
    $out = (string) $tool->handle(new AiToolRequest([
        'course_ids' => [$c1->id, $c2->id],
        'section_ids' => [$drinks->id],
        'mode' => 'replace',
    ]));
    expect($out)->toContain('PENDING HUMAN APPROVAL');

    $action = PendingAiAction::query()->where('action_type', 'assign_courses_to_sections')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($action)();

    expect($c1->sections()->pluck('sections.id')->all())->toBe([$drinks->id])
        ->and($c2->sections()->pluck('sections.id')->all())->toBe([$drinks->id]);

    // Add mode appends Snacks without removing Drinks, hides both courses, and marks certificates coming_soon.
    $addOut = (string) $tool->handle(new AiToolRequest([
        'course_ids' => [$c1->id, $c2->id],
        'section_ids' => [$snacks->id],
        'mode' => 'add',
        'is_published' => false,
        'certificate_status' => Course::CERTIFICATE_COMING_SOON,
    ]));
    expect($addOut)->toContain('PENDING HUMAN APPROVAL');

    $addAction = PendingAiAction::query()->where('action_type', 'assign_courses_to_sections')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($addAction)();

    expect($c1->fresh()->is_published)->toBeFalse()
        ->and($c1->fresh()->certificateStatus())->toBe(Course::CERTIFICATE_COMING_SOON)
        ->and($c2->fresh()->certificateStatus())->toBe(Course::CERTIFICATE_COMING_SOON)
        ->and($c1->sections()->pluck('sections.id')->sort()->values()->all())->toBe([$drinks->id, $snacks->id])
        ->and($c2->sections()->pluck('sections.id')->sort()->values()->all())->toBe([$drinks->id, $snacks->id]);
});

it('lets Echo update course certificates, disable individual lessons, and sync linked lessons on study deck updates', function (): void {
    $workspace = Workspace::factory()->create();
    $admin = User::factory()->superAdmin()->create(['current_workspace_id' => $workspace->id]);
    $admin->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $course = Course::factory()->forWorkspace($workspace)->create(['name' => 'Systems Design']);
    $module = CourseModule::factory()->forCourse($course)->create(['workspace_id' => $workspace->id]);
    $lesson = Lesson::factory()->forModule($module)->create([
        'workspace_id' => $workspace->id,
        'title' => 'Load Balancing',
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

    // 1. Certificate & learner badge update.
    $certOut = (string) (new ManageCourseCertificateTool)->handle(new AiToolRequest([
        'course_id' => $course->id,
        'learner_badge_name' => 'Systems Architect',
        'name_y' => 52,
        'name_size' => 'xl',
        'code_size' => 'lg',
        'code_x' => 66,
        'code_y' => 85,
        'verify_x' => 85,
        'verify_y' => 85,
    ]));
    expect($certOut)->toContain('PENDING HUMAN APPROVAL');
    $certAction = PendingAiAction::query()->where('action_type', 'manage_course_certificate')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($certAction)();

    expect($course->fresh()->learner_badge_name)->toBe('Systems Architect')
        ->and($course->fresh()->normalizedCertificateConfig()['name_y'])->toBe(52)
        ->and($course->fresh()->normalizedCertificateConfig()['name_size'])->toBe('xl')
        ->and($course->fresh()->normalizedCertificateConfig()['code_size'])->toBe('lg')
        ->and($course->fresh()->normalizedCertificateConfig()['code_x'])->toBe(66)
        ->and($course->fresh()->normalizedCertificateConfig()['code_y'])->toBe(85)
        ->and($course->fresh()->normalizedCertificateConfig()['verify_x'])->toBe(85)
        ->and($course->fresh()->normalizedCertificateConfig()['verify_y'])->toBe(85);

    // 2. Unpublish study deck with sync_lesson = true disables linked lesson too.
    $deckOut = (string) (new UpdateStudyDeckTool)->handle(new AiToolRequest([
        'deck_id' => $deck->id,
        'status' => 'draft',
        'sync_lesson' => true,
        'explain_with_echo' => false,
        'practice_xp' => 25,
    ]));
    expect($deckOut)->toContain('PENDING HUMAN APPROVAL');
    $deckAction = PendingAiAction::query()->where('action_type', 'update_study_deck')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($deckAction)();

    expect($deck->fresh()->status)->toBe(StudyDeckStatus::Draft)
        ->and($deck->fresh()->explain_with_echo)->toBeFalse()
        ->and($deck->fresh()->practice_xp)->toBe(25)
        ->and($lesson->fresh()->is_published)->toBeFalse();

    // 3. ManageLessonTool can re-enable the lesson directly.
    $lessonOut = (string) (new ManageLessonTool)->handle(new AiToolRequest([
        'operation' => 'update',
        'lesson_id' => $lesson->id,
        'is_published' => true,
    ]));
    expect($lessonOut)->toContain('PENDING HUMAN APPROVAL');
    $lessonAction = PendingAiAction::query()->where('action_type', 'manage_lesson')->latest('id')->firstOrFail();
    app(AiActionExecutor::class)->prepare($lessonAction)();

    expect($lesson->fresh()->is_published)->toBeTrue();

    // 4. StudyDecksAdminTool surfaces course_name and linked_lesson_published.
    $decksJson = json_decode((string) (new StudyDecksAdminTool)->handle(new AiToolRequest([])), true);
    expect($decksJson['decks'][0]['course_name'])->toBe('Systems Design')
        ->and($decksJson['decks'][0]['linked_lesson_published'])->toBeTrue();
});
