<?php

use App\Filament\Pages\WorkspaceLocked;
use App\Models\AiBot;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\CommunityPost;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\ExamSubmission;
use App\Models\Grade;
use App\Models\Section;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Workspace;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

function buildTwoSchoolsFixture(): array
{
    $schoolA = Workspace::factory()->create([
        'name' => 'Northwind Academy',
        'trial_ends_at' => now()->addDays(14),
    ]);
    $schoolB = Workspace::factory()->create([
        'name' => 'Southbridge College',
        'trial_ends_at' => now()->addDays(14),
    ]);

    $ownerA = User::factory()->admin()->create(['name' => 'Principal Northwind']);
    $schoolA->users()->attach($ownerA->id, ['role' => Workspace::ROLE_OWNER]);
    $ownerA->forceFill(['current_workspace_id' => $schoolA->id])->save();
    $teacherA = User::factory()->admin()->create(['name' => 'Teacher Northwind']);
    $schoolA->users()->attach($teacherA->id, ['role' => Workspace::ROLE_ADMIN]);
    $teacherA->forceFill(['current_workspace_id' => $schoolA->id])->save();
    $studentA = User::factory()->create(['name' => 'Student Northwind']);
    $schoolA->users()->attach($studentA->id, ['role' => Workspace::ROLE_STUDENT]);
    $studentA->forceFill(['current_workspace_id' => $schoolA->id])->save();

    $ownerB = User::factory()->admin()->create(['name' => 'Principal Southbridge']);
    $schoolB->users()->attach($ownerB->id, ['role' => Workspace::ROLE_OWNER]);
    $ownerB->forceFill(['current_workspace_id' => $schoolB->id])->save();
    $teacherB = User::factory()->admin()->create(['name' => 'Teacher Southbridge']);
    $schoolB->users()->attach($teacherB->id, ['role' => Workspace::ROLE_ADMIN]);
    $teacherB->forceFill(['current_workspace_id' => $schoolB->id])->save();
    $studentB = User::factory()->create(['name' => 'Student Southbridge']);
    $schoolB->users()->attach($studentB->id, ['role' => Workspace::ROLE_STUDENT]);
    $studentB->forceFill(['current_workspace_id' => $schoolB->id])->save();

    $sectionA = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolA->id,
        'admin_id' => $ownerA->id,
        'name' => 'Northwind 10-A',
        'join_code' => Section::generateUniqueJoinCode(),
    ]);
    $sectionB = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'admin_id' => $ownerB->id,
        'name' => 'Southbridge 10-B',
        'join_code' => Section::generateUniqueJoinCode(),
    ]);

    $studentA->sections()->attach($sectionA->id);
    $studentB->sections()->attach($sectionB->id);

    $examA = Exam::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolA->id,
        'admin_id' => $ownerA->id,
        'section_id' => $sectionA->id,
        'title' => 'Northwind Midterm',
        'exam_date' => now()->addDay()->toDateString(),
        'duration_minutes' => 30,
        'status' => 'published',
    ]);
    $partA = ExamPart::query()->create([
        'exam_id' => $examA->id,
        'title' => 'Part 1',
        'type' => 'multiple_choice',
        'sort_order' => 1,
        'points' => 10,
        'questions' => [['question_number' => 1, 'question' => '2+2?', 'type' => 'multiple_choice', 'options' => ['3', '4'], 'answer' => '4', 'points' => 10]],
    ]);

    $examB = Exam::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'admin_id' => $ownerB->id,
        'section_id' => $sectionB->id,
        'title' => 'Southbridge Secret Midterm',
        'exam_date' => now()->addDay()->toDateString(),
        'duration_minutes' => 30,
        'status' => 'published',
    ]);
    $partB = ExamPart::query()->create([
        'exam_id' => $examB->id,
        'title' => 'Secret Part 1',
        'type' => 'multiple_choice',
        'sort_order' => 1,
        'points' => 10,
        'questions' => [['question_number' => 1, 'question' => 'Secret?', 'type' => 'multiple_choice', 'options' => ['Yes', 'No'], 'answer' => 'Yes', 'points' => 10]],
    ]);

    $unassignedExamB = Exam::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'admin_id' => $ownerB->id,
        'section_id' => null,
        'title' => 'Southbridge Unassigned Secret Exam',
        'exam_date' => now()->addDay()->toDateString(),
        'duration_minutes' => 30,
        'status' => 'published',
    ]);
    $unassignedPartB = ExamPart::query()->create([
        'exam_id' => $unassignedExamB->id,
        'title' => 'Unassigned Part',
        'type' => 'multiple_choice',
        'sort_order' => 1,
        'points' => 10,
        'questions' => [['question_number' => 1, 'question' => 'Top secret?', 'type' => 'multiple_choice', 'options' => ['A', 'B'], 'answer' => 'A', 'points' => 10]],
    ]);

    $submissionA = ExamSubmission::query()->create([
        'user_id' => $studentA->id,
        'exam_id' => $examA->id,
        'exam_part_id' => $partA->id,
        'answers' => [['question_number' => 1, 'answer' => '4']],
        'status' => 'graded',
        'score' => 10,
    ]);
    $submissionB = ExamSubmission::query()->create([
        'user_id' => $studentB->id,
        'exam_id' => $examB->id,
        'exam_part_id' => $partB->id,
        'answers' => [['question_number' => 1, 'answer' => 'Yes']],
        'status' => 'graded',
        'score' => 10,
    ]);

    $assignmentA = Assignment::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolA->id,
        'admin_id' => $ownerA->id,
        'title' => 'Northwind Essay',
        'due_date' => now()->addDays(7),
    ]);
    $assignmentA->sections()->attach($sectionA->id);

    $assignmentB = Assignment::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'admin_id' => $ownerB->id,
        'title' => 'Southbridge Secret Essay',
        'due_date' => now()->addDays(7),
    ]);
    $assignmentB->sections()->attach($sectionB->id);

    $gradeA = Grade::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolA->id,
        'user_id' => $studentA->id,
        'section_id' => $sectionA->id,
        'subject' => 'Math',
        'period' => 'Q1',
        'score' => 92,
        'max_score' => 100,
        'recorded_by' => $ownerA->id,
    ]);
    $gradeB = Grade::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'user_id' => $studentB->id,
        'section_id' => $sectionB->id,
        'subject' => 'Biology',
        'period' => 'Q1',
        'score' => 88,
        'max_score' => 100,
        'recorded_by' => $ownerB->id,
    ]);

    $announcementA = Announcement::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolA->id,
        'admin_id' => $ownerA->id,
        'title' => 'Northwind Memo',
        'description' => 'Internal A',
        'is_active' => true,
    ]);
    $announcementB = Announcement::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'admin_id' => $ownerB->id,
        'title' => 'Southbridge Confidential Memo',
        'description' => 'Internal B',
        'is_active' => true,
    ]);

    $ticketA = SupportTicket::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolA->id,
        'user_id' => $studentA->id,
        'subject' => 'Northwind Ticket',
        'message' => 'Help A',
        'status' => 'open',
    ]);
    $ticketB = SupportTicket::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'user_id' => $studentB->id,
        'subject' => 'Southbridge Secret Ticket',
        'message' => 'Help B',
        'status' => 'open',
    ]);

    $postA = CommunityPost::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolA->id,
        'user_id' => $studentA->id,
        'content' => 'Northwind Lounge Post',
    ]);
    $postB = CommunityPost::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'user_id' => $studentB->id,
        'content' => 'Southbridge Private Post',
    ]);

    $botA = AiBot::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolA->id,
        'slug' => 'northwind-helper',
        'name' => 'Northwind Helper',
        'role' => 'Assistant',
        'is_active' => true,
    ]);
    $botB = AiBot::withoutGlobalScope('workspace')->create([
        'workspace_id' => $schoolB->id,
        'slug' => 'southbridge-helper',
        'name' => 'Southbridge Helper',
        'role' => 'Assistant',
        'is_active' => true,
    ]);

    return compact(
        'schoolA', 'schoolB',
        'ownerA', 'teacherA', 'studentA',
        'ownerB', 'teacherB', 'studentB',
        'sectionA', 'sectionB',
        'examA', 'partA', 'examB', 'partB', 'unassignedExamB', 'unassignedPartB',
        'submissionA', 'submissionB',
        'assignmentA', 'assignmentB',
        'gradeA', 'gradeB',
        'announcementA', 'announcementB',
        'ticketA', 'ticketB',
        'postA', 'postB',
        'botA', 'botB',
    );
}

it('blocks School A owner from viewing or editing School B records across Filament and admin routes', function (): void {
    $f = buildTwoSchoolsFixture();

    $this->actingAs($f['ownerA']);
    app(WorkspaceContext::class)->set($f['schoolA']->id);

    $blockedUrls = [
        "/admin/exams/{$f['examB']->id}/edit",
        "/admin/exam-submissions/{$f['submissionB']->id}/edit",
        "/admin/sections/{$f['sectionB']->id}/edit",
        "/admin/users/{$f['studentB']->id}/edit",
        "/admin/grades/{$f['gradeB']->id}/edit",
        "/admin/assignments/{$f['assignmentB']->id}/edit",
        "/admin/announcements/{$f['announcementB']->id}/edit",
        "/admin/support-tickets/{$f['ticketB']->id}/edit",
        "/admin/community-posts/{$f['postB']->id}/edit",
        route('admin.exams.submissions.by-exam', $f['examB']),
    ];

    foreach ($blockedUrls as $url) {
        $status = $this->get($url)->getStatusCode();
        expect($status)->toBeIn([403, 404], "Expected 403/404 for cross-school URL {$url}, got {$status}");
    }

    // List pages must not leak School B records
    $this->get('/admin/exams')
        ->assertSuccessful()
        ->assertSee('Northwind Midterm')
        ->assertDontSee('Southbridge Secret Midterm');

    $this->get('/admin/sections')
        ->assertSuccessful()
        ->assertSee('Northwind 10-A')
        ->assertDontSee('Southbridge 10-B');

    $this->get('/admin/assignments')
        ->assertSuccessful()
        ->assertSee('Northwind Essay')
        ->assertDontSee('Southbridge Secret Essay');

    $this->get('/admin/announcements')
        ->assertSuccessful()
        ->assertSee('Northwind Memo')
        ->assertDontSee('Southbridge Confidential Memo');

    $this->get('/admin/support-tickets')
        ->assertSuccessful()
        ->assertSee('Northwind Ticket')
        ->assertDontSee('Southbridge Secret Ticket');

    // AI bots remain strictly tenant-scoped
    expect(AiBot::query()->pluck('name')->all())->toBe(['Northwind Helper']);
});

it('prevents School A owner from switching into School B and scopes locked CSV exports strictly to School A', function (): void {
    $f = buildTwoSchoolsFixture();

    $this->actingAs($f['ownerA']);
    app(WorkspaceContext::class)->set($f['schoolA']->id);

    expect(fn () => $f['ownerA']->activateWorkspace($f['schoolB']))
        ->toThrow(HttpException::class);

    $f['schoolA']->forceFill(['trial_ends_at' => now()->subDay()])->save();

    $response = (new WorkspaceLocked)->exportGradesCsv();
    ob_start();
    $response->sendContent();
    $csv = (string) ob_get_clean();

    expect($csv)
        ->toContain($f['studentA']->email)
        ->toContain('Northwind 10-A')
        ->not->toContain($f['studentB']->email)
        ->not->toContain('Southbridge 10-B');
});

it('blocks School A student from accessing School B section-targeted and unassigned exams', function (): void {
    $f = buildTwoSchoolsFixture();

    $this->actingAs($f['studentA']);
    app(WorkspaceContext::class)->set($f['schoolA']->id);

    // Section-targeted School B exam
    $this->get(route('exams.show', $f['examB']))->assertForbidden();
    $this->postJson(route('exams.startPart', [$f['examB'], $f['partB']]))->assertForbidden();
    $this->putJson(route('exams.saveAnswers', [$f['examB'], $f['partB']]), [
        'answers' => [['question_number' => 1, 'answer' => 0]],
    ])->assertForbidden();
    $this->post(route('exams.submitPart', [$f['examB'], $f['partB']]), [
        'answers' => [['question_number' => 1, 'answer' => 'Yes']],
    ])->assertForbidden();
    $this->getJson(route('exams.review', $f['examB']))->assertForbidden();

    // Unassigned (section_id = null) School B exam must ALSO be blocked
    $this->get(route('exams.show', $f['unassignedExamB']))->assertForbidden();
    $this->postJson(route('exams.startPart', [$f['unassignedExamB'], $f['unassignedPartB']]))->assertForbidden();
    $this->putJson(route('exams.saveAnswers', [$f['unassignedExamB'], $f['unassignedPartB']]), [
        'answers' => [['question_number' => 1, 'answer' => 0]],
    ])->assertForbidden();
    $this->post(route('exams.submitPart', [$f['unassignedExamB'], $f['unassignedPartB']]), [
        'answers' => [['question_number' => 1, 'answer' => 'A']],
    ])->assertForbidden();
    $this->getJson(route('exams.review', $f['unassignedExamB']))->assertForbidden();

    // School A student can still open their own exam
    $this->get(route('exams.show', $f['examA']))->assertSuccessful();
});
