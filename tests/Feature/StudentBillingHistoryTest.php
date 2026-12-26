<?php

use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows a student only their own payment receipts on the billing settings page', function () {
    $student = User::factory()->create(['has_paid_course_access' => true, 'course_access_paid_at' => now()]);
    $other = User::factory()->create();

    $ownTx = PaymentTransaction::query()->create([
        'user_id' => $student->id,
        'type' => PaymentTransaction::TYPE_COURSE_ACCESS,
        'status' => 'paid',
        'amount_centavos' => 49900,
        'currency' => 'PHP',
        'provider' => 'Stripe',
        'reference' => 'pi_own_receipt',
        'description' => 'LSI Pro · Lifetime Access',
        'paid_at' => now(),
    ]);

    PaymentTransaction::query()->create([
        'user_id' => $other->id,
        'type' => PaymentTransaction::TYPE_COURSE_ACCESS,
        'status' => 'paid',
        'amount_centavos' => 49900,
        'currency' => 'PHP',
        'provider' => 'Stripe',
        'reference' => 'pi_other_secret',
        'description' => 'LSI Pro · Lifetime Access',
        'paid_at' => now(),
    ]);

    $this->actingAs($student)
        ->get(route('billing.index'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Billing')
            ->where('accountPlan.hasCourseAccess', true)
            ->has('transactions', 1)
            ->where('transactions.0.reference', 'pi_own_receipt')
            ->where('transactions.0.invoiceNumber', $ownTx->invoiceNumber())
            ->where('transactions.0.amountLabel', '₱499'));
});
