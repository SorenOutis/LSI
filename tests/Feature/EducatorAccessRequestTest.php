<?php

use App\Filament\Pages\EducatorRequests;
use App\Filament\Widgets\AdminCommandCenterWidget;
use App\Mail\EducatorAccessInviteMail;
use App\Mail\EducatorAccessRequestedMail;
use App\Models\EducatorAccessRequest;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::flushAllCaches();
    Mail::fake();
});

it('shows the approval request gate by default and notifies super admins when an educator submits a request', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();

    $this->get(route('educator.onboarding'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Educator/Onboarding')
            ->where('approvalRequired', true)
            ->where('invite', null));

    $response = $this->postJson(route('educator.onboarding.request'), [
        'name' => 'Prof. Elena Cruz',
        'email' => 'elena.cruz@school.edu.ph',
        'workspace_name' => 'Cruz Science High',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'notes' => '3 STEM sections',
    ]);

    $response->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('email', 'elena.cruz@school.edu.ph');

    expect(EducatorAccessRequest::query()->count())->toBe(1)
        ->and(EducatorAccessRequest::query()->sole()->status)->toBe(EducatorAccessRequest::STATUS_PENDING)
        ->and(User::query()->where('email', 'elena.cruz@school.edu.ph')->exists())->toBeFalse()
        ->and(
            $superAdmin->fresh()->notifications()
                ->get()
                ->filter(fn ($n): bool => ($n->data['title'] ?? null) === 'New educator access request')
                ->count()
        )->toBe(1);

    Mail::assertQueued(EducatorAccessRequestedMail::class, fn (EducatorAccessRequestedMail $mail): bool => $mail->hasTo($superAdmin->email));

    // Submitting again for the same pending email updates instead of duplicating
    $this->postJson(route('educator.onboarding.request'), [
        'name' => 'Prof. Elena Cruz Updated',
        'email' => 'ELENA.CRUZ@school.edu.ph',
        'workspace_name' => 'Cruz Science Academy',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ])->assertOk();

    expect(EducatorAccessRequest::query()->count())->toBe(1)
        ->and(EducatorAccessRequest::query()->sole()->workspace_name)->toBe('Cruz Science Academy');
});

it('blocks uninvited educator signups and prevents students from self-promoting to admin', function (): void {
    // Uninvited signup rejected
    $this->postJson(route('educator.onboarding.store'), [
        'name' => 'Uninvited Teacher',
        'email' => 'uninvited@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'workspace_name' => 'Unauthorized School',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'section_name' => 'STEM 11-A',
    ])->assertStatus(403);

    expect(User::query()->where('email', 'uninvited@school.edu.ph')->exists())->toBeFalse();

    // Logged-in student cannot self-promote even if approval gate is turned off
    Setting::setGlobal(EducatorAccessRequest::SETTING_APPROVAL_REQUIRED, '0');
    $student = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);

    $this->actingAs($student)
        ->postJson(route('educator.onboarding.store'), [
            'workspace_name' => 'Sneaky Workspace',
            'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
            'section_name' => 'Section A',
        ])
        ->assertStatus(422);

    expect($student->fresh()->is_admin)->toBeFalse();
});

it('lets a super admin approve and email a single-use signed invite, send direct invites, and reject requests', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $requestRecord = EducatorAccessRequest::query()->create([
        'name' => 'Prof. Marco Lim',
        'email' => 'marco.lim@school.edu.ph',
        'workspace_name' => 'Lim Tech College',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'status' => EducatorAccessRequest::STATUS_PENDING,
    ]);

    $this->actingAs($superAdmin);

    // Approve & Send Email
    Livewire::test(EducatorRequests::class)
        ->assertCanSeeTableRecords([$requestRecord])
        ->callAction(TestAction::make('approveAndSend')->table($requestRecord))
        ->assertNotified('Verification email sent');

    $requestRecord->refresh();
    expect($requestRecord->status)->toBe(EducatorAccessRequest::STATUS_INVITED)
        ->and($requestRecord->inviteUrl())->not->toBeNull();

    Mail::assertQueued(EducatorAccessInviteMail::class, fn (EducatorAccessInviteMail $mail): bool => $mail->hasTo('marco.lim@school.edu.ph'));

    // Send Direct Invite
    Livewire::test(EducatorRequests::class)
        ->callAction('sendDirectInvite', [
            'name' => 'Prof. Bea Tan',
            'email' => 'bea.tan@school.edu.ph',
            'workspace_name' => 'Tan Academy',
            'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        ])
        ->assertNotified('Invite email sent');

    $directRecord = EducatorAccessRequest::query()->where('email', 'bea.tan@school.edu.ph')->firstOrFail();
    expect($directRecord->status)->toBe(EducatorAccessRequest::STATUS_INVITED);
    Mail::assertQueued(EducatorAccessInviteMail::class, fn (EducatorAccessInviteMail $mail): bool => $mail->hasTo('bea.tan@school.edu.ph'));

    // Reject direct invite -> invalidates token
    Livewire::test(EducatorRequests::class)
        ->callAction(TestAction::make('reject')->table($directRecord), [
            'rejection_reason' => 'Duplicate school account',
        ])
        ->assertNotified('Request rejected');

    expect($directRecord->fresh()->status)->toBe(EducatorAccessRequest::STATUS_REJECTED)
        ->and($directRecord->fresh()->invite_token)->toBeNull();
});

it('allows completing onboarding once via a valid signed invite URL and blocks replay or tampering', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $record = EducatorAccessRequest::query()->create([
        'name' => 'Prof. Ana Reyes',
        'email' => 'ana.reyes@school.edu.ph',
        'workspace_name' => 'Reyes STEM School',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'status' => EducatorAccessRequest::STATUS_PENDING,
    ]);

    $inviteUrl = $record->issueInvite($superAdmin);
    $token = $record->invite_token;

    // Tampered URL (missing signature) shows inviteError and does not unlock form
    $this->get(route('educator.onboarding', ['token' => $token]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('invite', null)
            ->whereNot('inviteError', null));

    // Valid signed URL unlocks form with prefilled email
    $this->get($inviteUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('invite.email', 'ana.reyes@school.edu.ph')
            ->where('invite.token', $token)
            ->where('inviteError', null));

    // Wrong email with valid token is rejected
    $this->postJson(route('educator.onboarding.store'), [
        'invite_token' => $token,
        'name' => 'Prof. Ana Reyes',
        'email' => 'other.person@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'workspace_name' => 'Reyes STEM School',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'section_name' => 'STEM 12-A',
    ])->assertStatus(422);

    // Correct email completes onboarding and marks invite used
    $this->postJson(route('educator.onboarding.store'), [
        'invite_token' => $token,
        'name' => 'Prof. Ana Reyes',
        'email' => 'ana.reyes@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'workspace_name' => 'Reyes STEM School',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'section_name' => 'STEM 12-A',
    ])->assertSuccessful()
        ->assertJsonPath('ok', true);

    $record->refresh();
    $user = User::query()->where('email', 'ana.reyes@school.edu.ph')->firstOrFail();
    $workspace = Workspace::query()->findOrFail($user->current_workspace_id);

    expect($user->is_admin)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($workspace->isOnActiveTrial())->toBeTrue()
        ->and($record->status)->toBe(EducatorAccessRequest::STATUS_COMPLETED)
        ->and($record->invite_token)->toBeNull()
        ->and($record->user_id)->toBe($user->id)
        ->and($record->workspace_id)->toBe($workspace->id);

    // Revisiting the used invite URL after signing out shows inviteError
    auth()->logout();
    $this->get($inviteUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('invite', null)
            ->whereNot('inviteError', null));
});

it('defers Year Wrap and Daily XP popup for newly registered Day-1 students only', function (): void {
    $this->travelTo(CarbonImmutable::create(2026, 12, 27, 14, 0, 0, config('app.timezone')));

    $workspace = Workspace::factory()->create();
    $newStudent = User::factory()->create([
        'email_verified_at' => now(),
        'created_at' => now()->subMinutes(10),
    ]);
    $olderStudent = User::factory()->create([
        'email_verified_at' => now(),
        'created_at' => CarbonImmutable::create(2026, 10, 15, 10, 0, 0),
    ]);

    foreach ([$newStudent, $olderStudent] as $student) {
        $workspace->users()->attach($student->id, ['role' => Workspace::ROLE_STUDENT]);
        $student->forceFill(['current_workspace_id' => $workspace->id])->save();
    }

    $this->actingAs($newStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('yearWrap.available', false)
            ->where('claimXp.showPrompt', false));

    $this->actingAs($olderStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('yearWrap.available', true)
            ->where('claimXp.showPrompt', true));
});

it('shows the workspace name and quick-start card with join code on AdminCommandCenterWidget', function (): void {
    $educator = User::factory()->admin()->create(['name' => 'Prof. Rivera']);
    $workspace = Workspace::createForOwner($educator, 'Rivera Science High');
    $section = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'admin_id' => $educator->id,
        'name' => 'STEM 12-A',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'join_code' => 'ABCD1234',
        'leaderboard_enabled' => true,
        'activity_record_enabled' => true,
    ]);

    app(WorkspaceContext::class)->set($workspace->id);
    $this->actingAs($educator);

    Livewire::test(AdminCommandCenterWidget::class)
        ->assertSee('Rivera Science High')
        ->assertSee('Get your class live in 3 steps')
        ->assertSee('STEM 12-A')
        ->assertSee(Section::formatJoinCode($section->join_code));
});
