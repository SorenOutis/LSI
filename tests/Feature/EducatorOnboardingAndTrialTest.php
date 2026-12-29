<?php

use App\Console\Commands\SendWorkspaceTrialReminders;
use App\Filament\Pages\WorkspaceLocked;
use App\Filament\Resources\Workspaces\Pages\ListWorkspaces;
use App\Filament\Widgets\WorkspacePricingWidget;
use App\Mail\WorkspaceTrialReminderMail;
use App\Models\EducatorAccessRequest;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::flushAllCaches();
    Setting::setGlobal(EducatorAccessRequest::SETTING_APPROVAL_REQUIRED, '0');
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

it('passes initialMonths from query string to educator onboarding page', function (): void {
    $this->get('/educator/onboarding?months=12')
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Educator/Onboarding')
            ->where('initialMonths', 12));
});

it('continues with free trial when subscribe_now is false during onboarding', function (): void {
    $response = $this->postJson(route('educator.onboarding.store'), [
        'name' => 'Prof. Trial Flow',
        'email' => 'trial.flow@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'workspace_name' => 'Trial Flow Academy',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'section_name' => 'STEM 11-B',
        'subscribe_now' => false,
        'months' => 6,
    ]);

    $response->assertSuccessful()
        ->assertJson([
            'ok' => true,
            'subscribed' => false,
            'checkoutUrl' => null,
            'paidPlan' => null,
        ]);

    $user = User::query()->where('email', 'trial.flow@school.edu.ph')->firstOrFail();
    $workspace = Workspace::query()->findOrFail($user->current_workspace_id);
    expect($workspace->isOnActiveTrial())->toBeTrue()
        ->and($workspace->hasActivePaidPlan())->toBeFalse();
});

it('activates paid plan immediately in demo mode when subscribe_now is true and Stripe is unconfigured', function (): void {
    config(['services.stripe.secret' => null]);

    $response = $this->postJson(route('educator.onboarding.store'), [
        'name' => 'Prof. Paid Demo',
        'email' => 'paid.demo@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'workspace_name' => 'Paid Demo College',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'section_name' => 'CS 101',
        'subscribe_now' => true,
        'months' => 6,
    ]);

    $response->assertSuccessful()
        ->assertJson([
            'ok' => true,
            'subscribed' => true,
            'checkoutUrl' => null,
        ])
        ->assertJsonPath('paidPlan.months', 6)
        ->assertJsonPath('paidPlan.label', '6 Months');

    $user = User::query()->where('email', 'paid.demo@school.edu.ph')->firstOrFail();
    $workspace = Workspace::query()->findOrFail($user->current_workspace_id);
    expect($workspace->hasActivePaidPlan())->toBeTrue()
        ->and($workspace->paid_seats)->toBe(1);
});

it('returns a Stripe checkoutUrl when subscribe_now is true and Stripe is configured', function (): void {
    config(['services.polar.access_token' => 'polar_oat_onboarding']);

    $this->mock(PolarCheckoutService::class, function (MockInterface $mock): void {
        $mock->makePartial();
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('createWorkspaceSeatCheckoutSession')
            ->once()
            ->withArgs(fn ($user, $workspace, $seats, $cycle, $success, $cancel, $months): bool => $seats === 1 && $months === 12)
            ->andReturn(['id' => 'chk_onboard_12', 'url' => 'https://sandbox.polar.sh/checkout/chk_onboard_12']);
    });

    $response = $this->postJson(route('educator.onboarding.store'), [
        'name' => 'Prof. Stripe Flow',
        'email' => 'stripe.flow@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'workspace_name' => 'Stripe Flow High',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'section_name' => 'ABM 12-A',
        'subscribe_now' => true,
        'months' => 12,
    ]);

    $response->assertSuccessful()
        ->assertJson([
            'ok' => true,
            'subscribed' => false,
            'checkoutUrl' => 'https://sandbox.polar.sh/checkout/chk_onboard_12',
        ]);
});

it('resumes pending onboarding checkout on browser back without redirecting to /admin and avoids duplicate workspaces', function (): void {
    config(['services.polar.access_token' => 'polar_oat_onboarding_back']);

    $this->mock(PolarCheckoutService::class, function (MockInterface $mock): void {
        $mock->makePartial();
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('createWorkspaceSeatCheckoutSession')
            ->once()
            ->withArgs(fn ($user, $workspace, $seats, $cycle, $success, $cancel, $months): bool => $seats === 1
                && $months === 12
                && str_contains($cancel, '/educator/onboarding')
                && str_contains($cancel, 'checkout=canceled'))
            ->andReturn(['id' => 'chk_back_12', 'url' => 'https://sandbox.polar.sh/checkout/chk_back_12']);
        $mock->shouldReceive('createWorkspaceSeatCheckoutSession')
            ->once()
            ->withArgs(fn ($user, $workspace, $seats, $cycle, $success, $cancel, $months): bool => $seats === 1 && $months === 6)
            ->andReturn(['id' => 'chk_back_6', 'url' => 'https://sandbox.polar.sh/checkout/chk_back_6']);
    });

    // Step 1: initial signup chooses subscribe_now (12 mo) -> redirected to Polar
    $this->postJson(route('educator.onboarding.store'), [
        'name' => 'Prof. Back Button',
        'email' => 'back.button@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'workspace_name' => 'Back Button Academy',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'section_name' => 'STEM 12-B',
        'subscribe_now' => true,
        'months' => 12,
    ])->assertSuccessful()
        ->assertJsonPath('checkoutUrl', 'https://sandbox.polar.sh/checkout/chk_back_12');

    // Step 2: user presses browser Back to /educator/onboarding -> must NOT redirect to /admin
    $this->get('/educator/onboarding')
        ->assertSuccessful()
        ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Educator/Onboarding')
            ->where('pendingCheckout.workspaceName', 'Back Button Academy')
            ->where('pendingCheckout.sectionName', 'STEM 12-B')
            ->where('pendingCheckout.months', 12));

    // Step 3: retry checkout with 6 months -> reuses same workspace/user (no duplicates)
    $this->postJson(route('educator.onboarding.store'), [
        'subscribe_now' => true,
        'months' => 6,
    ])->assertSuccessful()
        ->assertJsonPath('checkoutUrl', 'https://sandbox.polar.sh/checkout/chk_back_6');

    expect(User::query()->where('email', 'back.button@school.edu.ph')->count())->toBe(1)
        ->and(Workspace::query()->where('name', 'Back Button Academy')->count())->toBe(1);

    // Step 4: switching to Free trial clears pending session -> /educator/onboarding now redirects to /admin
    $this->postJson(route('educator.onboarding.store'), [
        'subscribe_now' => false,
    ])->assertSuccessful()
        ->assertJsonPath('subscribed', false)
        ->assertJsonPath('workspace.name', 'Back Button Academy');

    $this->get('/educator/onboarding')
        ->assertRedirect('/admin');
});

it('redirects canceled Stripe seat checkouts to onboarding when pending or to workspace-locked when locked', function (): void {
    $pendingWs = Workspace::factory()->create(['trial_ends_at' => now()->addDays(14)]);
    $pendingOwner = User::factory()->admin()->create();
    $pendingWs->users()->attach($pendingOwner->id, ['role' => Workspace::ROLE_OWNER]);
    $pendingOwner->forceFill(['current_workspace_id' => $pendingWs->id])->save();

    $this->actingAs($pendingOwner)
        ->withSession(['educator_onboarding_pending_checkout' => [
            'workspace_id' => $pendingWs->id,
            'section_id' => 1,
            'months' => 12,
            'sample_seeded' => true,
        ]])
        ->get(route('admin.workspace-seats.checkout.cancel'))
        ->assertRedirect(route('educator.onboarding', ['checkout' => 'canceled']));

    session()->forget('educator_onboarding_pending_checkout');

    $lockedWs = Workspace::factory()->create(['trial_ends_at' => now()->subDay()]);
    $lockedOwner = User::factory()->admin()->create();
    $lockedWs->users()->attach($lockedOwner->id, ['role' => Workspace::ROLE_OWNER]);
    $lockedOwner->forceFill(['current_workspace_id' => $lockedWs->id])->save();

    $this->actingAs($lockedOwner)
        ->get(route('admin.workspace-seats.checkout.cancel'))
        ->assertRedirect('/admin/workspace-locked');
});
