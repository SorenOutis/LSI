<?php

use App\Filament\Widgets\WorkspacePricingWidget;
use App\Mail\PaymentInvoiceMail;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

it('initiates Polar Checkout for workspace seats and activates plan via webhook', function () {
    Mail::fake();
    config([
        'services.polar.access_token' => 'polar_oat_ws',
        'services.polar.webhook_secret' => 'whsec_test_ws',
        'services.polar.workspace_seats_product_id' => 'prod_ws_test',
    ]);

    $workspace = Workspace::factory()->create(['name' => 'Alpha Academy']);
    $admin = User::factory()->admin()->create();
    $workspace->users()->attach($admin->id, ['role' => Workspace::ROLE_OWNER]);
    $admin->forceFill(['current_workspace_id' => $workspace->id])->save();
    $teacher = User::factory()->admin()->create();
    $workspace->users()->attach($teacher->id, ['role' => Workspace::ROLE_ADMIN]);
    $student = User::factory()->create();
    $workspace->users()->attach($student->id, ['role' => Workspace::ROLE_STUDENT]);
    app(WorkspaceContext::class)->set($workspace->id);

    expect($workspace->billableSeatCount())->toBe(2);

    $expectedTotalCentavos = PaymentPricing::workspaceSeatTotalPhp(2, 'semester') * 100;

    $this->mock(PolarCheckoutService::class, function (MockInterface $mock) use ($admin, $workspace, $expectedTotalCentavos): void {
        $mock->makePartial();
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('createWorkspaceSeatCheckoutSession')
            ->once()
            ->withArgs(fn ($u, $w, $seats, $cycle): bool => $u->id === $admin->id
                && $w->id === $workspace->id
                && $seats === 2
                && $cycle === 'semester')
            ->andReturn(['id' => 'chk_ws_123', 'url' => 'https://sandbox.polar.sh/checkout/chk_ws_123']);

        $event = [
            'type' => 'order.paid',
            'data' => [
                'id' => 'ord_ws_123',
                'checkout_id' => 'chk_ws_123',
                'total_amount' => 711,
                'currency' => 'usd',
                'customer' => [
                    'external_id' => (string) $admin->id,
                ],
                'metadata' => [
                    'purpose' => 'workspace_seats',
                    'user_id' => (string) $admin->id,
                    'workspace_id' => (string) $workspace->id,
                    'seats' => '2',
                    'cycle' => 'semester',
                    'expected_amount_centavos' => (string) $expectedTotalCentavos,
                ],
            ],
        ];

        $mock->shouldReceive('verifyWebhook')->once()->andReturn($event);
    });

    $this->actingAs($admin)
        ->post(route('admin.workspace-seats.checkout'), ['billing_cycle' => 'semester'])
        ->assertRedirect('https://sandbox.polar.sh/checkout/chk_ws_123');

    $this->postJson('/webhooks/polar', ['type' => 'order.paid'], [
        'webhook-id' => 'msg_ws_123',
        'webhook-timestamp' => (string) time(),
        'webhook-signature' => 'v1,sig_test',
    ])->assertStatus(202);

    $workspace->refresh();
    expect($workspace->paid_seats)->toBe(2)
        ->and($workspace->billing_cycle)->toBe('semester')
        ->and($workspace->plan_expires_at)->not->toBeNull()
        ->and($workspace->last_payment_reference)->toBe('ord_ws_123');

    $this->assertDatabaseHas('payment_transactions', [
        'reference' => 'ord_ws_123',
        'workspace_id' => $workspace->id,
        'type' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
        'amount_centavos' => $expectedTotalCentavos,
        'provider' => 'Polar',
    ]);

    Mail::assertQueued(PaymentInvoiceMail::class);
});

it('displays active workspace plan status and hydrates confirmation modal on WorkspacePricingWidget', function () {
    $workspace = Workspace::factory()->create([
        'name' => 'Beta School',
        'paid_seats' => 5,
        'billing_cycle' => 'semester',
        'plan_paid_at' => now(),
        'plan_expires_at' => now()->addMonths(6),
    ]);
    $admin = User::factory()->admin()->create();
    $workspace->users()->attach($admin->id, ['role' => Workspace::ROLE_OWNER]);
    $admin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);

    session()->flash('workspacePaymentConfirmation', [
        'badgeLabel' => 'WORKSPACE PLAN CONFIRMED',
        'title' => 'Payment Confirmed',
        'workspaceName' => 'Beta School',
        'planLabel' => 'Workspace Seats · Per Semester',
        'seatsLabel' => '5 seats × ₱199 / seat / sem',
        'cycleLabel' => 'Per Semester',
        'amountLabel' => '₱995',
        'provider' => 'Stripe',
        'invoiceNumber' => 'INV-2026-000099',
        'reference' => 'pi_test_ws_99',
        'paidAt' => 'Dec 27, 2026 · 1:00 AM',
    ]);

    Livewire::test(WorkspacePricingWidget::class)
        ->assertSee('5 paid')
        ->assertSee('INV-2026-000099')
        ->assertSee('pi_test_ws_99');
});
