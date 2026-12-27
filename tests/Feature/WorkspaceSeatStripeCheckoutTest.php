<?php

use App\Filament\Widgets\WorkspacePricingWidget;
use App\Mail\PaymentInvoiceMail;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Mockery\MockInterface;
use Stripe\Event;

uses(RefreshDatabase::class);

it('initiates Stripe Checkout for workspace seats and activates plan via webhook', function () {
    Mail::fake();
    config([
        'services.stripe.secret' => 'sk_test_ws',
        'services.stripe.webhook_secret' => 'whsec_test_ws',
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

    $this->mock(StripeCourseCheckoutService::class, function (MockInterface $mock) use ($admin, $workspace, $expectedTotalCentavos): void {
        $mock->makePartial();
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('createWorkspaceSeatCheckoutSession')
            ->once()
            ->withArgs(fn ($u, $w, $seats, $cycle): bool => $u->id === $admin->id
                && $w->id === $workspace->id
                && $seats === 2
                && $cycle === 'semester')
            ->andReturn(['id' => 'cs_ws_123', 'url' => 'https://checkout.stripe.com/pay/cs_ws_123']);

        $event = Event::constructFrom([
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_ws_123',
                    'payment_intent' => 'pi_ws_123',
                    'payment_status' => 'paid',
                    'amount_total' => $expectedTotalCentavos,
                    'client_reference_id' => (string) $admin->id,
                    'metadata' => [
                        'purpose' => 'workspace_seats',
                        'user_id' => (string) $admin->id,
                        'workspace_id' => (string) $workspace->id,
                        'seats' => '2',
                        'cycle' => 'semester',
                    ],
                ],
            ],
        ]);

        $mock->shouldReceive('constructWebhookEvent')->once()->andReturn($event);
    });

    $this->actingAs($admin)
        ->post(route('admin.workspace-seats.checkout'), ['billing_cycle' => 'semester'])
        ->assertRedirect('https://checkout.stripe.com/pay/cs_ws_123');

    $this->postJson('/webhooks/stripe', ['type' => 'checkout.session.completed'], [
        'Stripe-Signature' => 'sig_test',
    ])->assertSuccessful();

    $workspace->refresh();
    expect($workspace->paid_seats)->toBe(2)
        ->and($workspace->billing_cycle)->toBe('semester')
        ->and($workspace->plan_expires_at)->not->toBeNull()
        ->and($workspace->last_payment_reference)->toBe('pi_ws_123');

    $this->assertDatabaseHas('payment_transactions', [
        'reference' => 'pi_ws_123',
        'workspace_id' => $workspace->id,
        'type' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
        'amount_centavos' => $expectedTotalCentavos,
        'provider' => 'Stripe',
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
