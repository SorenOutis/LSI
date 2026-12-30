<?php

use App\Filament\Pages\WorkspaceBilling;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

it('purges only non-complimentary locked workspaces past the 37-day window', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $owner = User::factory()->admin()->create();

    $expiredLocked = Workspace::factory()->create([
        'name' => 'Expired Locked',
        'is_complimentary' => false,
        'locked_at' => CarbonImmutable::now()->subDays(38),
        'created_by' => $owner->id,
    ]);
    $expiredLocked->users()->attach($owner->id, ['role' => Workspace::ROLE_OWNER]);

    $withinRetention = Workspace::factory()->create([
        'name' => 'Within Retention',
        'is_complimentary' => false,
        'locked_at' => CarbonImmutable::now()->subDays(30),
        'created_by' => $owner->id,
    ]);

    $complimentary = Workspace::factory()->create([
        'name' => 'Complimentary Old',
        'is_complimentary' => true,
        'locked_at' => CarbonImmutable::now()->subDays(60),
        'created_by' => $owner->id,
    ]);

    $activePaid = Workspace::factory()->create([
        'name' => 'Active Paid',
        'is_complimentary' => false,
        'locked_at' => null,
        'plan_expires_at' => CarbonImmutable::now()->addDays(20),
        'created_by' => $owner->id,
    ]);

    $superAdminWorkspace = Workspace::factory()->create([
        'name' => 'Super Admin WS',
        'is_complimentary' => false,
        'locked_at' => CarbonImmutable::now()->subDays(60),
        'created_by' => $superAdmin->id,
    ]);

    $this->artisan('workspaces:purge-expired-locked --dry-run')
        ->expectsOutputToContain('Dry run: 1 workspace(s) eligible for purge')
        ->assertSuccessful();

    expect(Workspace::query()->find($expiredLocked->id))->not->toBeNull();

    $this->artisan('workspaces:purge-expired-locked')
        ->expectsOutputToContain('Purged 1 expired locked workspace(s).')
        ->assertSuccessful();

    expect(Workspace::query()->find($expiredLocked->id))->toBeNull()
        ->and(Workspace::query()->find($withinRetention->id))->not->toBeNull()
        ->and(Workspace::query()->find($complimentary->id))->not->toBeNull()
        ->and(Workspace::query()->find($activePaid->id))->not->toBeNull()
        ->and(Workspace::query()->find($superAdminWorkspace->id))->not->toBeNull();
});

it('blocks demo checkout fallback in production when Polar token is blank', function (): void {
    config()->set('services.polar.access_token', '');
    $originalEnv = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $student = User::factory()->create(['has_paid_course_access' => false]);
        $section = Section::factory()->create();
        $student->sections()->attach($section->id);
        $course = Course::factory()->create();
        $certificate = CourseCertificate::factory()->create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'paid_at' => null,
        ]);
        config()->set('services.payments.section_certificate_payment_required', true);

        $this->actingAs($student)
            ->postJson(route('courses.access.checkout'), [
                'payment_method' => 'gcash',
                'billing_name' => 'Test Student',
            ])
            ->assertStatus(503)
            ->assertJsonPath('message', PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE);

        expect($student->fresh()->has_paid_course_access)->toBeFalse();

        $this->actingAs($student)
            ->postJson(route('study.certificates.checkout', ['certificate' => $certificate->uuid]))
            ->assertStatus(503)
            ->assertJsonPath('message', PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE);

        expect($certificate->fresh()->paid_at)->toBeNull();

        $workspace = Workspace::factory()->create(['plan_expires_at' => null]);
        $admin = User::factory()->admin()->create(['current_workspace_id' => $workspace->id]);
        $workspace->users()->attach($admin->id, ['role' => Workspace::ROLE_OWNER]);

        $this->actingAs($admin)
            ->postJson(route('admin.workspace-seats.checkout'), ['months' => 1])
            ->assertStatus(503)
            ->assertJsonPath('message', PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE);

        expect($workspace->fresh()->plan_expires_at)->toBeNull();

        $this->actingAs($admin);
        Livewire::test(WorkspaceBilling::class)
            ->call('startCheckout')
            ->assertSet('showCheckoutModal', false)
            ->call('confirmDemoPayment')
            ->assertNotified('Checkout unavailable');

        expect($workspace->fresh()->plan_expires_at)->toBeNull();
    } finally {
        app()->detectEnvironment(fn (): string => $originalEnv);
    }
});

it('extends plan expiry from the existing future date on early renewal', function (): void {
    $now = CarbonImmutable::parse('2026-12-30 12:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);

    try {
        $workspace = Workspace::factory()->create([
            'plan_expires_at' => $now->addDays(15),
        ]);
        $admin = User::factory()->admin()->create(['current_workspace_id' => $workspace->id]);

        app(PolarCheckoutService::class)->grantWorkspaceSeatPlan(
            $workspace,
            $admin,
            'WS-EARLY-1',
            2,
            'monthly',
            10000,
            'Polar',
            1,
        );

        $expected = $now->addDays(15)->addMonth();
        expect($workspace->fresh()->plan_expires_at?->equalTo($expected))->toBeTrue();
    } finally {
        CarbonImmutable::setTestNow();
    }
});

it('keeps the workspace unlocked when refunding an older seat payment while a newer payment is still active', function (): void {
    $now = CarbonImmutable::parse('2026-12-30 12:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);

    try {
        $service = app(PolarCheckoutService::class);
        $workspace = Workspace::factory()->create([
            'plan_expires_at' => null,
            'locked_at' => null,
        ]);
        $admin = User::factory()->admin()->create(['current_workspace_id' => $workspace->id]);

        [$olderTx] = [$service->grantWorkspaceSeatPlan(
            $workspace,
            $admin,
            'WS-OLD-1',
            2,
            'monthly',
            10000,
            'Demo Checkout',
            1,
        )];

        $newerTx = $service->grantWorkspaceSeatPlan(
            $workspace->fresh(),
            $admin,
            'WS-NEW-2',
            3,
            'monthly',
            15000,
            'Demo Checkout',
            1,
        );

        $expectedNewerExpiry = CarbonImmutable::parse($newerTx->meta['expires_at']);

        $service->refundTransaction($olderTx, 'duplicate', 'Old duplicate refunded');

        $afterFirstRefund = $workspace->fresh();
        expect($afterFirstRefund->locked_at)->toBeNull()
            ->and($afterFirstRefund->plan_expires_at?->equalTo($expectedNewerExpiry))->toBeTrue()
            ->and($afterFirstRefund->last_payment_reference)->toBe('WS-NEW-2')
            ->and($afterFirstRefund->paid_seats)->toBe(3)
            ->and($olderTx->fresh()->status)->toBe('refunded');

        $service->refundTransaction($newerTx, 'customer_request', 'Latest payment refunded');

        $afterSecondRefund = $workspace->fresh();
        expect($afterSecondRefund->locked_at)->not->toBeNull()
            ->and($afterSecondRefund->hasActivePaidPlan())->toBeFalse();
    } finally {
        CarbonImmutable::setTestNow();
    }
});
