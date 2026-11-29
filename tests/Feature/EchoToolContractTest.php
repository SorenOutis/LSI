<?php

declare(strict_types=1);

use App\Ai\Skills\AdminAssistantSkill;
use App\Ai\Support\AdminAssistantIntent;
use App\Ai\Tools\AiActionLogTool;
use App\Ai\Tools\AnnouncementsAdminTool;
use App\Ai\Tools\AssignmentsAdminTool;
use App\Ai\Tools\AtRiskStudentsTool;
use App\Ai\Tools\CoursesAdminTool;
use App\Ai\Tools\CreateExamTool;
use App\Ai\Tools\GradeSubmissionTool;
use App\Ai\Tools\LearningMaterialsAdminTool;
use App\Ai\Tools\RecordActivityTaskScoreTool;
use App\Ai\Tools\RecordGradeTool;
use App\Ai\Tools\SectionsAdminTool;
use App\Ai\Tools\StudentsTool;
use App\Ai\Tools\SupportTicketsTool;
use App\Ai\Tools\UpdateGradeTool;
use App\Ai\Tools\UserActivityTool;
use App\Models\ActivityTask;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\ExamSubmission;
use App\Models\Grade;
use App\Models\LearningMaterial;
use App\Models\PendingAiAction;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Services\AiPolicyEngineService;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;

uses(RefreshDatabase::class);

/**
 * Decode a read tool's JSON envelope into an array.
 *
 * @param  class-string  $tool
 * @return array<string, mixed>
 */
function echoToolEnvelope(string $tool, array $payload = []): array
{
    return json_decode((string) (new $tool)->handle(new Request($payload)), true);
}

it('reports the true total and never presents a capped list as complete', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $workspaceId = app(WorkspaceContext::class)->id();
    $section = Section::factory()->create(['name' => 'Contract Section']);

    foreach (['Alpha Quiz', 'Beta Quiz', 'Gamma Review'] as $title) {
        Assignment::query()->create([
            'workspace_id' => $workspaceId,
            'admin_id' => $admin->id,
            'title' => $title,
            'due_date' => now()->addWeek(),
        ])->sections()->sync([$section->id]);
    }

    Announcement::query()->create([
        'workspace_id' => $workspaceId,
        'admin_id' => $admin->id,
        'title' => 'Global Notice',
        'description' => 'Workspace-wide.',
    ]);
    Announcement::query()->create([
        'workspace_id' => $workspaceId,
        'admin_id' => $admin->id,
        'title' => 'Section Notice',
        'description' => 'Only for one section.',
        'section_id' => $section->id,
    ]);

    foreach ([1, 2, 3] as $index) {
        LearningMaterial::factory()->create([
            'workspace_id' => $workspaceId,
            'admin_id' => $admin->id,
            'title' => "Material {$index}",
            'status' => LearningMaterial::STATUS_PUBLISHED,
        ]);
        Course::query()->create([
            'workspace_id' => $workspaceId,
            'admin_id' => $admin->id,
            'name' => "Course {$index}",
        ]);
    }

    $assignments = echoToolEnvelope(AssignmentsAdminTool::class, ['limit' => 2]);

    expect($assignments['total'])->toBe(3)
        ->and($assignments['returned'])->toBe(2)
        ->and($assignments['has_more'])->toBeTrue()
        ->and($assignments['message'])->toContain('NOT complete')
        ->and($assignments['assignments'])->toHaveCount(2);

    $narrowed = echoToolEnvelope(AssignmentsAdminTool::class, ['search' => 'Beta']);

    expect($narrowed['total'])->toBe(1)
        ->and($narrowed['has_more'])->toBeFalse()
        ->and($narrowed['message'] ?? null)->toBeNull()
        ->and($narrowed['filters'])->toBe(['search' => 'Beta'])
        ->and($narrowed['assignments'][0]['title'])->toBe('Beta Quiz');

    $announcements = echoToolEnvelope(AnnouncementsAdminTool::class, ['section_id' => $section->id, 'limit' => 1]);

    expect($announcements['total'])->toBe(2)
        ->and($announcements['returned'])->toBe(1)
        ->and($announcements['has_more'])->toBeTrue()
        ->and($announcements['filters']['section_id'])->toBe($section->id);

    expect(echoToolEnvelope(LearningMaterialsAdminTool::class, ['limit' => 1])['total'])->toBe(3)
        ->and(echoToolEnvelope(CoursesAdminTool::class, ['limit' => 1])['total'])->toBe(3)
        ->and(echoToolEnvelope(SectionsAdminTool::class, ['search' => 'Contract'])['total'])->toBe(1);
});

it('keeps every read list on the same envelope even when nothing matches', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    foreach ([
        AtRiskStudentsTool::class => 'students',
        SupportTicketsTool::class => 'tickets',
        UserActivityTool::class => 'users',
        AiActionLogTool::class => 'actions',
    ] as $tool => $key) {
        $payload = echoToolEnvelope($tool);

        expect($payload)->toHaveKeys(['total', 'returned', 'has_more', $key])
            ->and($payload['total'])->toBe(0)
            ->and($payload['returned'])->toBe(0)
            ->and($payload['has_more'])->toBeFalse();
    }
});

it('keeps the student list at a constant query count as the roster grows', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create();

    $enroll = function (int $count) use ($section): void {
        foreach (range(1, $count) as $index) {
            $student = User::factory()->create(['name' => 'Roster Student '.$index.' '.uniqid()]);
            $section->users()->attach($student->id);
        }
    };

    $enroll(2);

    DB::enableQueryLog();
    echoToolEnvelope(StudentsTool::class);
    $baseline = count(DB::getQueryLog());
    DB::flushQueryLog();

    $enroll(6);
    DB::flushQueryLog();

    echoToolEnvelope(StudentsTool::class);
    $grown = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($grown)->toBe($baseline);

    $payload = echoToolEnvelope(StudentsTool::class, ['limit' => 3]);

    expect($payload['total'])->toBe(8)
        ->and($payload['returned'])->toBe(3)
        ->and($payload['has_more'])->toBeTrue();
});

it('rejects scores above the declared maximum across every grading tool', function () {
    $season = Season::factory()->active()->create();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $workspaceId = app(WorkspaceContext::class)->id();
    $section = Section::factory()->forSeason($season)->create();
    $student = User::factory()->create(['name' => 'Score Student']);
    $section->users()->attach($student->id, ['season_id' => $season->id]);

    expect((string) (new RecordGradeTool)->handle(new Request([
        'student_id' => $student->id,
        'section_id' => $section->id,
        'subject' => 'Mathematics',
        'period' => 'Midterm',
        'score' => 120,
        'max_score' => 100,
    ])))->toContain('is higher than max_score 100');

    $grade = Grade::factory()->create([
        'workspace_id' => $workspaceId,
        'user_id' => $student->id,
        'section_id' => $section->id,
        'score' => 90,
        'max_score' => 100,
    ]);

    expect((string) (new UpdateGradeTool)->handle(new Request([
        'grade_id' => $grade->id,
        'max_score' => 80,
    ])))->toContain('would exceed max_score 80')
        ->and((string) (new UpdateGradeTool)->handle(new Request([
            'grade_id' => $grade->id,
            'score' => 85,
            'max_score' => 80,
        ])))->toContain('would exceed max_score 80');

    $task = ActivityTask::query()->create([
        'workspace_id' => $workspaceId,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'title' => 'Short Quiz',
        'task_type' => 'Performance Task',
        'term' => 'Midterm',
        'max_points' => 20,
        'due_date' => now()->addDays(3)->toDateString(),
    ]);

    expect((string) (new RecordActivityTaskScoreTool)->handle(new Request([
        'student_id' => $student->id,
        'task_id' => $task->id,
        'score' => 35,
    ])))->toContain('is higher than the max points for');

    $exam = Exam::factory()->create(['section_id' => $section->id, 'admin_id' => $admin->id]);
    $part = ExamPart::factory()->forExam($exam)->create(['points' => 25, 'questions' => []]);
    $submission = ExamSubmission::factory()->forSubmission($student, $exam, $part)->create();

    expect((string) (new GradeSubmissionTool)->handle(new Request([
        'submission_id' => $submission->id,
        'score' => 40,
    ])))->toContain("exceeds the exam's total points (25)");

    expect(PendingAiAction::count())->toBe(0);
});

it('blocks a score above its maximum at the policy gate', function () {
    $engine = app(AiPolicyEngineService::class);
    $admin = User::factory()->superAdmin()->create();

    $record = $engine->evaluateAction('record_grade', [
        'student_id' => 1,
        'section_id' => 1,
        'subject' => 'Mathematics',
        'period' => 'Midterm',
        'score' => 120,
        'max_score' => 100,
    ], $admin);

    expect($record->allowed)->toBeFalse()
        ->and($record->violations)->toContain('score_exceeds_max_score');

    $update = $engine->evaluateAction('update_grade', [
        'grade_id' => 1,
        'changes' => ['score' => 90, 'max_score' => 70],
    ], $admin);

    expect($update->allowed)->toBeFalse()
        ->and($update->violations)->toContain('score_exceeds_max_score');

    $activity = $engine->evaluateAction('record_activity_task_score', [
        'student_id' => 1,
        'items' => [['activity_task_id' => 1, 'score' => 30, 'max_points' => 20]],
    ], $admin);

    expect($activity->allowed)->toBeFalse()
        ->and($activity->violations)->toContain('score_exceeds_max_score');

    $safe = $engine->evaluateAction('record_grade', [
        'student_id' => 1,
        'section_id' => 1,
        'subject' => 'Mathematics',
        'period' => 'Midterm',
        'score' => 95,
        'max_score' => 100,
    ], $admin);

    expect($safe->violations)->not->toContain('score_exceeds_max_score');
});

it('stages an empty exam draft with an explicit warning instead of pretending it has items', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $result = (string) (new CreateExamTool)->handle(new Request(['title' => 'Blank Draft Quiz']));

    expect($result)->toContain('PENDING HUMAN APPROVAL')
        ->and($result)->toContain('questions_attached: 0');

    $action = PendingAiAction::query()->where('action_type', 'create_exam')->firstOrFail();

    expect((string) $action->summary)->toContain('NO questions yet');
});

it('routes realistic admin messages to the matching tool group without falling back to every tool', function () {
    $corpus = [
        'how many exams do I have?' => AdminAssistantIntent::EXAMS,
        "show me section A's grades" => AdminAssistantIntent::GRADES,
        'post an announcement about Friday quiz' => AdminAssistantIntent::ANNOUNCEMENTS,
        'create an exam for section A next Monday' => AdminAssistantIntent::EXAMS,
        'add a new student named Jane Cruz' => AdminAssistantIntent::USERS,
        "what's the leaderboard for section B?" => AdminAssistantIntent::GAMIFICATION,
        'upload the syllabus for the new module' => AdminAssistantIntent::MATERIALS,
        'remind students about the deadline' => AdminAssistantIntent::ANNOUNCEMENTS,
        'close the draft exam' => AdminAssistantIntent::EXAMS,
        'delete the old announcement' => AdminAssistantIntent::ANNOUNCEMENTS,
        'record a grade of 95 for Alice' => AdminAssistantIntent::GRADES,
        'export the grade report' => AdminAssistantIntent::EXPORT,
        'show me recent support tickets' => AdminAssistantIntent::SUPPORT,
        'update the exam schedule' => AdminAssistantIntent::EXAMS,
        'make a new section for BSIT 2-A' => AdminAssistantIntent::SECTIONS,
        'what is the average score of the midterm exam?' => AdminAssistantIntent::GRADES,
    ];

    foreach ($corpus as $message => $expectedGroup) {
        $groups = AdminAssistantIntent::detect($message);

        expect($groups)->toContain($expectedGroup)
            ->and($groups)->not->toContain(AdminAssistantIntent::ALL);
    }

    expect(AdminAssistantIntent::detect('who has not logged in for two weeks?'))
        ->toBe([AdminAssistantIntent::READ])
        ->and(AdminAssistantIntent::detect('please update that for me'))
        ->toBe([AdminAssistantIntent::ALL]);
});

it('documents the list envelope and score rules for the model', function () {
    $instructions = AdminAssistantSkill::instructions();

    expect($instructions)->toContain('has_more')
        ->and($instructions)->toContain('never describe the list as complete')
        ->and($instructions)->toContain('max_score');
});
