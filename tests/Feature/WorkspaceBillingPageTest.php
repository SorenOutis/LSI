<?php

use App\Filament\Pages\PricingSettings;
use App\Filament\Pages\WorkspaceBilling;
use App\Models\PaymentTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::flushAllCaches();
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP, '50');
});

it('computes accurate multi-month discounts from the dynamic monthly base rate', function (): void {
    $one = PaymentPricing::workspaceDurationSummary(2, 1);
    $three = PaymentPricing::workspaceDurationSummary(2, 3);
    $six = PaymentPricing::workspaceDurationSummary(2, 6);
    $twelve = PaymentPricing::workspaceDurationSummary(2, 12);

    expect($one['discountPercent'])->toBe(0)
        ->and($one['totalPhp'])->toBe(100)
        ->and($three['discountPercent'])->toBe(10)
        ->and($three['originalTotalPhp'])->toBe(300)
        ->and($three['totalPhp'])->toBe(270)
        ->and($three['savingsPhp'])->toBe(30)
        ->and($six['discountPercent'])->toBe(18)
        ->and($six['totalPhp'])->toBe(492)
        ->and($six['tag'])->toBe('Most Popular')
        ->and($twelve['discountPercent'])->toBe(25)
        ->and($twelve['totalPhp'])->toBe(900)
        ->and($twelve['savingsPhp'])->toBe(300)
        ->and($twelve['tag'])->toBe('Best Value');
});

it('supports custom slider months (1-12) and super-admin-configurable discount percentages', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_DISCOUNT_3M_PERCENT, '12');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_DISCOUNT_6M_PERCENT, '20');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_DISCOUNT_12M_PERCENT, '30');

    $fiveMonths = PaymentPricing::workspaceDurationSummary(2, 5);
    $eightMonths = PaymentPricing::workspaceDurationSummary(2, 8);
    $twelveMonths = PaymentPricing::workspaceDurationSummary(2, 12);

    expect($fiveMonths['label'])->toBe('5 Months')
        ->and($fiveMonths['discountPercent'])->toBe(12)
        ->and($fiveMonths['totalPhp'])->toBe(440)
        ->and($eightMonths['discountPercent'])->toBe(20)
        ->and($eightMonths['totalPhp'])->toBe(640)
        ->and($twelveMonths['discountPercent'])->toBe(30)
        ->and($twelveMonths['totalPhp'])->toBe(840);

    $workspace = Workspace::factory()->create(['trial_ends_at' => now()->addDays(10)]);
    $wsAdmin = User::factory()->admin()->create();
    $workspace->users()->attach($wsAdmin->id, ['role' => Workspace::ROLE_OWNER]);
    $wsAdmin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $this->actingAs($wsAdmin);
    app(WorkspaceContext::class)->set($workspace->id);

    Livewire::test(WorkspaceBilling::class)
        ->set('selectedMonths', 5)
        ->assertSee('5 Months')
        ->assertSee('Save 12%')
        ->assertSee('₱220');
});

it('shows the topbar plan pill only to workspace admins and declutters the dashboard widget', function (): void {
    $workspace = Workspace::factory()->create([
        'name' => 'Header Pill School',
        'trial_ends_at' => now()->addDays(12),
    ]);
    $wsAdmin = User::factory()->admin()->create();
    $workspace->users()->attach($wsAdmin->id, ['role' => Workspace::ROLE_OWNER]);
    $wsAdmin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($wsAdmin)
        ->get('/admin')
        ->assertSuccessful()
        ->assertSee('data-testid="topbar-workspace-plan-pill"', false)
        ->assertSee('/admin/workspace-billing', false)
        ->assertDontSee('data-testid="workspace-pricing-widget"', false);

    $this->actingAs($superAdmin)
        ->get('/admin')
        ->assertSuccessful()
        ->assertDontSee('data-testid="topbar-workspace-plan-pill"', false);
});

it('lets workspace admins switch durations, view receipts, and initiate multi-month Stripe checkout on /admin/workspace-billing', function (): void {
    config(['services.stripe.secret' => 'sk_test_billing_page']);

    $workspace = Workspace::factory()->create([
        'name' => 'Billing Page School',
        'trial_ends_at' => now()->addDays(10),
    ]);
    $wsAdmin = User::factory()->admin()->create(['email' => 'owner@billing.edu']);
    $workspace->users()->attach($wsAdmin->id, ['role' => Workspace::ROLE_OWNER]);
    $wsAdmin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($superAdmin)->get('/admin/workspace-billing')->assertForbidden();

    $tx = PaymentTransaction::query()->create([
        'user_id' => $wsAdmin->id,
        'workspace_id' => $workspace->id,
        'type' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
        'status' => 'paid',
        'amount_centavos' => 24600,
        'currency' => 'PHP',
        'provider' => 'Stripe',
        'reference' => 'pi_billing_hist_1',
        'description' => 'Workspace Seats · 6 Months — Billing Page School',
        'meta' => ['seats' => 1, 'months' => 6],
        'paid_at' => now(),
    ]);

    $this->actingAs($wsAdmin);
    app(WorkspaceContext::class)->set($workspace->id);

    $this->get('/admin/workspace-billing')
        ->assertSuccessful()
        ->assertSee('Billing Page School')
        ->assertSee('Save 10%')
        ->assertSee('Save 18%')
        ->assertSee('Save 25%')
        ->assertSee('pi_billing_hist_1');

    Livewire::test(WorkspaceBilling::class)
        ->call('selectMonths', 12)
        ->assertSee('₱450')
        ->call('openReceipt', $tx->id)
        ->assertSee('Official Payment Receipt')
        ->assertSee('Download PDF Receipt');

    $this->mock(StripeCourseCheckoutService::class, function (MockInterface $mock) use ($wsAdmin, $workspace): void {
        $mock->makePartial();
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('createWorkspaceSeatCheckoutSession')
            ->once()
            ->withArgs(fn ($u, $w, $seats, $cycle, $s, $c, $months): bool => $u->id === $wsAdmin->id
                && $w->id === $workspace->id
                && $seats === 1
                && $months === 12)
            ->andReturn(['id' => 'cs_12m', 'url' => 'https://checkout.stripe.com/pay/cs_12m']);
    });

    Livewire::test(WorkspaceBilling::class)
        ->call('selectMonths', 12)
        ->call('startCheckout')
        ->assertRedirect('https://checkout.stripe.com/pay/cs_12m');
});

it('allows super admin to view pre-filled pricing & trial settings under Billing & Revenue and save updates', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($superAdmin);

    $this->get('/admin/pricing-settings')
        ->assertSuccessful()
        ->assertSee('Pricing & Trial Settings')
        ->assertSee('Educator Free Trial Controls')
        ->assertSee('Billing & Revenue');

    Livewire::test(PricingSettings::class)
        ->assertFormSet([
            PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP => 499,
            PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP => 50,
            PaymentPricing::KEY_WORKSPACE_TRIAL_DAYS => 14,
            PaymentPricing::KEY_WORKSPACE_TRIAL_MAX_STUDENTS => 35,
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_3M_PERCENT => 10,
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_6M_PERCENT => 18,
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_12M_PERCENT => 25,
        ])
        ->fillForm([
            PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP => 79,
            PaymentPricing::KEY_WORKSPACE_TRIAL_DAYS => 21,
            PaymentPricing::KEY_WORKSPACE_DISCOUNT_6M_PERCENT => 20,
        ])
        ->call('save')
        ->assertNotified('Pricing & trial settings saved');

    expect(PaymentPricing::workspaceSeatMonthlyPricePhp())->toBe(79)
        ->and(PaymentPricing::workspaceTrialDays())->toBe(21)
        ->and(PaymentPricing::workspaceDiscount6mPercent())->toBe(20);
});
