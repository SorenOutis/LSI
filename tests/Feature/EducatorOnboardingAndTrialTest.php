<?php

use App\Console\Commands\SendWorkspaceTrialReminders;
use App\Filament\Pages\WorkspaceLocked;
use App\Filament\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Widgets\WorkspacePricingWidget;
use App\Mail\WorkspaceTrialReminderMail;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::flushAllCaches();
});

it('onboards a new educator with a 14-day free trial, workspace, section, and sample content', function (): void {
    $response = $this->postJson(route('educator.onboarding.store'), [
        'name' => 'Prof. Clara Reyes',
        'email' => 'clara.reyes@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'workspace_name' => 'St. Jude STEM Academy',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'section_name' => 'STEM 11-A',
        'preferred_billing_cycle' => 'semester',
        'seed_sample_content' => true,
    ]);

    $response->assertSuccessful()
        ->assertJson([
            'ok' => true,
            'sampleSeeded' => true,
            'adminUrl' => '/admin',
        ])
        ->assertJsonPath('workspace.name', 'St. Jude STEM Academy')
        ->assertJsonPath('workspace.trialDays', 14)
        ->assertJsonPath('section.name', 'STEM 11-A');

    $user = User::query()->where('email', 'clara.reyes@school.edu.ph')->firstOrFail();
    expect($user->is_admin)->toBeTrue()
        ->and($user->is_super_admin)->toBeFalse();

    $workspace = Workspace::query()->findOrFail($user->current_workspace_id);
    expect($workspace->isOnActiveTrial())->toBeTrue()
        ->and($workspace->hasActiveAccess())->toBeTrue()
        ->and($workspace->trialDaysRemaining())->toBeGreaterThanOrEqual(13)
        ->and($workspace->preferred_billing_cycle)->toBe('semester');

    $section = Section::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->firstOrFail();
    expect($section->join_code)->not->toBeEmpty()
        ->and($section->school_level)->toBe(Section::SCHOOL_LEVEL_SENIOR_HIGH);

    $this->assertDatabaseHas('exams', [
        'workspace_id' => $workspace->id,
        'title' => 'Sample Diagnostic Quiz',
    ]);
});

it('shows the active trial badge on WorkspacePricingWidget and locks expired workspaces while bypassing super admins', function (): void {
    $workspace = Workspace::factory()->create([
        'name' => 'Trial High',
        'trial_ends_at' => now()->addDays(11),
    ]);
    $admin = User::factory()->admin()->create();
    $workspace->users()->attach($admin->id, ['role' => Workspace::ROLE_OWNER]);
    $admin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $superAdmin = User::factory()->superAdmin()->create();
    app(WorkspaceContext::class)->set($workspace->id);

    $this->actingAs($admin);
    Livewire::test(WorkspacePricingWidget::class)
        ->assertSee('Free Trial')
        ->assertSee('days left');

    // Expire trial
    $workspace->forceFill(['trial_ends_at' => now()->subDay()])->save();

    $this->actingAs($admin)
        ->get('/admin')
        ->assertRedirect('/admin/workspace-locked');

    $this->actingAs($admin)
        ->get('/admin/workspace-locked')
        ->assertSuccessful()
        ->assertSee('Trial High is paused')
        ->assertSee('Export Gradebook CSV');

    // Super Admin is completely unaffected
    $this->actingAs($superAdmin)
        ->get('/admin')
        ->assertSuccessful();

    // Gradebook CSV export still works while locked
    $this->actingAs($admin);
    $csvResponse = (new WorkspaceLocked)->exportGradesCsv();
    expect($csvResponse->headers->get('content-type'))->toContain('text/csv');

    // Paying immediately unlocks the workspace
    app(StripeCourseCheckoutService::class)->grantWorkspaceSeatPlan(
        $workspace,
        $admin,
        'pi_unlock_trial',
        1,
        'semester',
        19900,
        'Stripe',
    );
    expect($workspace->fresh()->hasActiveAccess())->toBeTrue();

    $this->actingAs($admin)
        ->get('/admin')
        ->assertSuccessful();
});

it('allows super admins to extend trials, grant complimentary access, and lock/unlock workspaces', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $workspace = Workspace::factory()->create([
        'name' => 'Tenant School',
        'trial_ends_at' => now()->subDays(2),
    ]);

    $this->actingAs($superAdmin);

    Livewire::test(ListWorkspaces::class)
        ->assertCanSeeTableRecords([$workspace])
        ->callAction(TestAction::make('extendTrial')->table($workspace))
        ->assertNotified();

    expect($workspace->fresh()->isOnActiveTrial())->toBeTrue();

    Livewire::test(ListWorkspaces::class)
        ->callAction(TestAction::make('lockWorkspace')->table($workspace))
        ->assertNotified();

    expect($workspace->fresh()->isManuallyLocked())->toBeTrue()
        ->and($workspace->fresh()->hasActiveAccess())->toBeFalse();

    Livewire::test(ListWorkspaces::class)
        ->callAction(TestAction::make('unlockWorkspace')->table($workspace))
        ->assertNotified();

    expect($workspace->fresh()->isManuallyLocked())->toBeFalse()
        ->and($workspace->fresh()->hasActiveAccess())->toBeTrue();

    Livewire::test(ListWorkspaces::class)
        ->callAction(TestAction::make('toggleComplimentary')->table($workspace))
        ->assertNotified();

    expect($workspace->fresh()->is_complimentary)->toBeTrue()
        ->and($workspace->fresh()->accessStatusLabel())->toBe('Complimentary');
});

it('sends expiring-soon and expired trial reminder emails idempotently', function (): void {
    Mail::fake();

    $expiringWs = Workspace::factory()->create([
        'name' => 'Expiring Soon School',
        'trial_ends_at' => now()->addDays(2),
    ]);
    $expiringOwner = User::factory()->admin()->create(['email' => 'soon@school.edu']);
    $expiringWs->users()->attach($expiringOwner->id, ['role' => Workspace::ROLE_OWNER]);

    $expiredWs = Workspace::factory()->create([
        'name' => 'Expired School',
        'trial_ends_at' => now()->subHour(),
    ]);
    $expiredOwner = User::factory()->admin()->create(['email' => 'expired@school.edu']);
    $expiredWs->users()->attach($expiredOwner->id, ['role' => Workspace::ROLE_OWNER]);

    $this->artisan(SendWorkspaceTrialReminders::class)->assertSuccessful();
    $this->artisan(SendWorkspaceTrialReminders::class)->assertSuccessful();

    Mail::assertQueued(WorkspaceTrialReminderMail::class, 2);
    Mail::assertQueued(WorkspaceTrialReminderMail::class, fn (WorkspaceTrialReminderMail $m): bool => $m->hasTo('soon@school.edu') && $m->stage === 'expiring_soon');
    Mail::assertQueued(WorkspaceTrialReminderMail::class, fn (WorkspaceTrialReminderMail $m): bool => $m->hasTo('expired@school.edu') && $m->stage === 'expired');
});

it('blocks students from joining a free-trial workspace beyond the configured seat cap', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_TRIAL_MAX_STUDENTS, '5');

    $workspace = Workspace::factory()->create([
        'trial_ends_at' => now()->addDays(10),
    ]);
    $section = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Cap Test Section',
        'join_code' => Section::generateUniqueJoinCode(),
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);

    foreach (range(1, 5) as $i) {
        $existing = User::factory()->create();
        $workspace->users()->attach($existing->id, ['role' => Workspace::ROLE_STUDENT]);
    }

    $sixthStudent = User::factory()->create();

    $this->actingAs($sixthStudent)
        ->postJson(route('sections.join-by-code'), ['code' => $section->join_code])
        ->assertStatus(422)
        ->assertJson(['valid' => false]);
});

it('blocks regular workspace admins from accessing super-admin-only pages and resources', function (): void {
    $workspace = Workspace::factory()->create(['trial_ends_at' => now()->addDays(14)]);
    $wsAdmin = User::factory()->admin()->create();
    $workspace->users()->attach($wsAdmin->id, ['role' => Workspace::ROLE_OWNER]);
    $wsAdmin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $restrictedUrls = [
        '/admin/ai-settings',
        '/admin/ai-usage-dashboard',
        '/admin/student-page-controls',
        '/admin/community-settings',
        '/admin/community-invites',
        '/admin/payments-sales',
        '/admin/vouchers',
        '/admin/workspaces',
        '/admin/badges',
        '/admin/merches',
        '/admin/seasons',
        '/admin/rewards',
        '/admin/profile-music-tracks',
        '/admin/queue-monitors',
    ];

    $this->actingAs($wsAdmin);
    foreach ($restrictedUrls as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('blocks admin accounts from signing in on the student login page and redirects workspace admins away from student pages', function (): void {
    $workspace = Workspace::factory()->create(['trial_ends_at' => now()->addDays(14)]);
    $wsAdmin = User::factory()->admin()->create([
        'email' => 'teacher.guard@school.edu',
        'password' => bcrypt('Password123!'),
    ]);
    $workspace->users()->attach($wsAdmin->id, ['role' => Workspace::ROLE_OWNER]);
    $wsAdmin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $superAdmin = User::factory()->superAdmin()->create([
        'email' => 'super.guard@school.edu',
        'password' => bcrypt('Password123!'),
    ]);

    foreach ([$wsAdmin, $superAdmin] as $adminAccount) {
        $this->post('/login', [
            'email' => $adminAccount->email,
            'password' => 'Password123!',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    $this->actingAs($wsAdmin);
    foreach (['/dashboard', '/study', '/settings/profile', '/settings/billing'] as $studentUrl) {
        $this->get($studentUrl)->assertRedirect('/admin');
    }

    $this->getJson('/dashboard')->assertForbidden();
});
