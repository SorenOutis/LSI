<?php

use App\Exceptions\AiBudgetExceededException;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AiBudgetManager;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::flushAllCaches();
});

it('enforces the 35-student-per-seat cap on paid workspaces and expands capacity when seats are added', function (): void {
    $workspace = Workspace::factory()->create([
        'name' => 'Paid Seat High',
        'paid_seats' => 1,
        'billing_cycle' => 'monthly',
        'plan_paid_at' => now(),
        'plan_expires_at' => now()->addMonth(),
    ]);
    $owner = User::factory()->admin()->create();
    $workspace->users()->attach($owner->id, ['role' => Workspace::ROLE_OWNER]);
    $owner->forceFill(['current_workspace_id' => $workspace->id])->save();

    $section1 = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $owner->id,
        'name' => 'Grade 11-A',
        'join_code' => Section::generateUniqueJoinCode(),
    ]);
    $section2 = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $owner->id,
        'name' => 'Grade 11-B',
        'join_code' => Section::generateUniqueJoinCode(),
    ]);

    // Fill 34 existing students, then join #35 via join-by-code
    $students = User::factory()->count(34)->create(['current_workspace_id' => $workspace->id]);
    foreach ($students as $student) {
        $workspace->users()->attach($student->id, ['role' => Workspace::ROLE_STUDENT]);
    }

    // Students must NOT inflate billable admin/teacher seats
    expect($workspace->billableSeatCount())->toBe(1)
        ->and($workspace->maxStudentLimit())->toBe(35);

    $student35 = User::factory()->create();
    $this->actingAs($student35)
        ->postJson(route('sections.join-by-code'), ['code' => $section1->join_code])
        ->assertSuccessful()
        ->assertJson(['valid' => true]);

    expect($workspace->students()->count())->toBe(35);

    // Student #36 is blocked via join-by-code
    $student36 = User::factory()->create();
    $this->actingAs($student36)
        ->postJson(route('sections.join-by-code'), ['code' => $section1->join_code])
        ->assertStatus(422)
        ->assertJson(['valid' => false])
        ->assertJsonPath('message', fn (string $m): bool => str_contains($m, '35-student capacity'));

    // Student #36 is blocked via updateSection
    $this->actingAs($student36)
        ->patch(route('profile.section.update'), ['section_ids' => [$section1->id]])
        ->assertSessionHasErrors('section_ids');

    // Existing member (#35) CAN still join another section in the same full workspace
    $this->actingAs($student35)
        ->postJson(route('sections.join-by-code'), ['code' => $section2->join_code])
        ->assertSuccessful()
        ->assertJson(['valid' => true]);

    // Filament CreateUser blocks creating student #36 while at capacity
    $this->actingAs($owner);
    app(WorkspaceContext::class)->set($workspace->id);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'first_name' => 'Student',
            'last_name' => 'Thirty Six',
            'email' => 'student36@paid.edu',
            'password' => 'Password123!',
            'is_admin' => false,
        ])
        ->call('create')
        ->assertNotified('Student limit reached');

    expect(User::query()->where('email', 'student36@paid.edu')->exists())->toBeFalse();

    // Upgrading to 2 paid seats allows #36 through #70 and blocks #71
    $workspace->forceFill(['paid_seats' => 2])->save();
    expect($workspace->fresh()->maxStudentLimit())->toBe(70);

    $this->actingAs($student36)
        ->postJson(route('sections.join-by-code'), ['code' => $section1->join_code])
        ->assertSuccessful()
        ->assertJson(['valid' => true]);

    $extraStudents = User::factory()->count(34)->create(['current_workspace_id' => $workspace->id]);
    foreach ($extraStudents as $student) {
        $workspace->users()->attach($student->id, ['role' => Workspace::ROLE_STUDENT]);
    }
    expect($workspace->students()->count())->toBe(70);

    $student71 = User::factory()->create();
    $this->actingAs($student71)
        ->postJson(route('sections.join-by-code'), ['code' => $section1->join_code])
        ->assertStatus(422)
        ->assertJson(['valid' => false])
        ->assertJsonPath('message', fn (string $m): bool => str_contains($m, '70-student capacity'));
});

it('never locks out students or teachers in the middle of an exam when the trial expires', function (): void {
    $workspace = Workspace::factory()->create([
        'name' => 'Live Exam School',
        'trial_ends_at' => now()->addHour(),
    ]);
    $owner = User::factory()->admin()->create();
    $workspace->users()->attach($owner->id, ['role' => Workspace::ROLE_OWNER]);
    $owner->forceFill(['current_workspace_id' => $workspace->id])->save();

    $section = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $owner->id,
        'name' => 'Live Exam Section',
        'join_code' => Section::generateUniqueJoinCode(),
    ]);

    $activeStudent = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $workspace->users()->attach($activeStudent->id, ['role' => Workspace::ROLE_STUDENT]);
    $activeStudent->sections()->attach($section->id);

    $lateStudent = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $workspace->users()->attach($lateStudent->id, ['role' => Workspace::ROLE_STUDENT]);
    $lateStudent->sections()->attach($section->id);

    $exam = Exam::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $owner->id,
        'section_id' => $section->id,
        'title' => 'Midterm Live',
        'exam_date' => now()->toDateString(),
        'duration_minutes' => 60,
        'status' => 'published',
    ]);
    $part = ExamPart::query()->create([
        'exam_id' => $exam->id,
        'title' => 'Part 1',
        'type' => 'multiple_choice',
        'sort_order' => 1,
        'points' => 10,
        'questions' => [['question_number' => 1, 'question' => '1+1?', 'type' => 'multiple_choice', 'options' => ['1', '2'], 'answer' => '2', 'points' => 10]],
    ]);

    // Student starts the exam while trial is active
    $this->actingAs($activeStudent)
        ->postJson(route('exams.startPart', [$exam, $part]))
        ->assertSuccessful();

    // Trial expires right in the middle of the exam
    $workspace->forceFill(['trial_ends_at' => now()->subMinute()])->save();
    expect($workspace->fresh()->hasActiveAccess())->toBeFalse()
        ->and($workspace->fresh()->hasActiveInProgressExam())->toBeTrue();

    // Teacher/owner is NOT locked out while the exam is in progress
    $this->actingAs($owner)
        ->get('/admin')
        ->assertSuccessful();

    // Active student can still view, save answers, and submit
    $this->actingAs($activeStudent)
        ->get(route('exams.show', $exam))
        ->assertSuccessful();

    $this->actingAs($activeStudent)
        ->putJson(route('exams.saveAnswers', [$exam, $part]), [
            'answers' => [['question_number' => 1, 'answer' => 1]],
        ])
        ->assertSuccessful();

    // Another student who has NOT started cannot start a new exam on the paused workspace
    $this->actingAs($lateStudent)
        ->postJson(route('exams.startPart', [$exam, $part]))
        ->assertForbidden();

    // Active student submits their exam cleanly
    $this->actingAs($activeStudent)
        ->post(route('exams.submitPart', [$exam, $part]), [
            'answers' => [['question_number' => 1, 'answer' => '2']],
        ])
        ->assertRedirect(route('exams.show', $exam));

    // Now that the exam is finished, the owner IS redirected to workspace-locked
    expect($workspace->fresh()->hasActiveAccess())->toBeFalse()
        ->and($workspace->fresh()->hasActiveInProgressExam())->toBeFalse();
    $this->actingAs($owner)
        ->get('/admin')
        ->assertRedirect('/admin/workspace-locked');
});

it('enables Echo AI default usage limits and blocks requests beyond the daily token cap', function (): void {
    $workspace = Workspace::factory()->create(['trial_ends_at' => now()->addDays(14)]);
    $owner = User::factory()->admin()->create();
    $workspace->users()->attach($owner->id, ['role' => Workspace::ROLE_OWNER]);
    $owner->forceFill(['current_workspace_id' => $workspace->id])->save();

    $this->actingAs($owner);
    app(WorkspaceContext::class)->set($workspace->id);

    $budgets = app(AiBudgetManager::class);
    $limits = $budgets->limits();

    expect($budgets->enabled())->toBeTrue()
        ->and($limits['daily_tokens'])->toBe(PaymentPricing::DEFAULT_ECHO_AI_DAILY_TOKENS)
        ->and($limits['monthly_tokens'])->toBe(PaymentPricing::DEFAULT_ECHO_AI_MONTHLY_TOKENS)
        ->and(PaymentPricing::echoAiUsageLimitLabel())->toBe('50K tokens/day · 500K tokens/month');

    expect(fn () => $budgets->reserve('openai', 'gpt-4o-mini', 'chat', 40_000, 20_000))
        ->toThrow(AiBudgetExceededException::class);
});
