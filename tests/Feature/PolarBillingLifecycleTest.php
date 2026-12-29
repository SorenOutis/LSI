<?php

use App\Filament\Pages\WorkspaceBilling;
use App\Mail\PaymentInvoiceMail;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    config([
        'services.polar.access_token' => 'test',
        'services.polar.api_url' => 'https://api.polar.sh',
        'services.polar.webhook_secret' => 'secret',
    ]);
});

/** Fake Polar: one paid checkout with a taxed order (1008 total, 900 refundable). */
function fakePolar(
    array $meta,
    string $refundStatus = 'succeeded',
    string $checkoutId = 'chk_1',
    string $orderId = 'ord_1',
    int $totalAmount = 1008,
    int $refundableAmount = 900,
): array {
    $order = [
        'id' => $orderId,
        'checkout_id' => $checkoutId,
        'status' => 'paid',
        'total_amount' => $totalAmount,
        'refundable_amount' => $refundableAmount,
        'metadata' => $meta,
    ];

    Http::fake([
        "*/v1/checkouts/{$checkoutId}" => Http::response([
            'id' => $checkoutId,
            'status' => 'succeeded',
            'total_amount' => $totalAmount,
            'metadata' => $meta,
        ]),
        "*/v1/orders/{$orderId}" => Http::response($order),
        '*/v1/orders/*' => Http::response(['items' => [$order]]),
        '*/v1/refunds/' => Http::response(['id' => 'ref_1', 'status' => $refundStatus]),
    ]);

    return $order;
}

/** Deliver a signed webhook through the real route. */
function deliverWebhook(array $order): TestResponse
{
    $body = json_encode(['type' => 'order.paid', 'data' => $order]);
    $time = (string) time();
    $signature = base64_encode(hash_hmac('sha256', "msg.{$time}.{$body}", 'secret', true));

    return test()->call('POST', route('webhooks.polar'), server: [
        'HTTP_WEBHOOK_ID' => 'msg', 'HTTP_WEBHOOK_TIMESTAMP' => $time,
        'HTTP_WEBHOOK_SIGNATURE' => "v1,{$signature}", 'CONTENT_TYPE' => 'application/json',
    ], content: $body);
}

it('records one course access payment whichever arrives first, and keeps access revoked after a refund', function (string $first): void {
    $user = User::factory()->create();
    $order = fakePolar(['purpose' => PaymentTransaction::TYPE_COURSE_ACCESS, 'user_id' => (string) $user->id]);
    $url = route('courses.access.checkout.success', ['checkout_id' => 'chk_1']);
    $success = fn () => $this->actingAs($user->fresh())->get($url);
    $webhook = fn () => deliverWebhook($order)->assertAccepted();

    foreach ($first === 'success' ? [$success, $webhook] : [$webhook, $success] as $step) {
        $step();
    }

    $transaction = PaymentTransaction::query()->sole();
    expect($transaction->reference)->toBe('chk_1')
        ->and($transaction->meta['polar_order_id'])->toBe('ord_1')
        ->and($user->fresh()->has_paid_course_access)->toBeTrue();

    Mail::assertQueued(PaymentInvoiceMail::class, 1);

    expect(app(PolarCheckoutService::class)->refundTransaction($transaction)['ok'])->toBeTrue();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/refunds/')
        && $request['order_id'] === 'ord_1' && $request['amount'] === 900);

    $success()
        ->assertSessionHas('error')
        ->assertSessionMissing('paymentConfirmation');
    $webhook();

    expect($user->fresh()->has_paid_course_access)->toBeFalse()
        ->and(PaymentTransaction::query()->count())->toBe(1);
})->with(['success', 'webhook']);

it('records one certificate release payment whichever arrives first, and keeps it revoked after a refund', function (string $first): void {
    $user = User::factory()->create();
    $workspace = Workspace::createForOwner($user, 'Cert School');
    $course = Course::factory()->forWorkspace($workspace)->create(['name' => 'Applied Physics']);
    $certificate = CourseCertificate::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'course_id' => $course->id,
        'paid_at' => null,
    ]);

    $order = fakePolar([
        'purpose' => PaymentTransaction::TYPE_CERTIFICATE_RELEASE,
        'user_id' => (string) $user->id,
        'certificate_uuid' => (string) $certificate->uuid,
        'expected_amount_centavos' => '19900',
    ]);

    $url = route('study.certificates.checkout.success', ['certificate' => $certificate->uuid, 'checkout_id' => 'chk_1']);
    $success = fn () => $this->actingAs($user->fresh())->get($url);
    $webhook = fn () => deliverWebhook($order)->assertAccepted();

    foreach ($first === 'success' ? [$success, $webhook] : [$webhook, $success] as $step) {
        $step();
    }

    $transaction = PaymentTransaction::query()->sole();
    expect($transaction->reference)->toBe('chk_1')
        ->and($transaction->meta['polar_order_id'])->toBe('ord_1')
        ->and($certificate->fresh()->paid_at)->not->toBeNull();

    Mail::assertQueued(PaymentInvoiceMail::class, 1);

    expect(app(PolarCheckoutService::class)->refundTransaction($transaction)['ok'])->toBeTrue();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/refunds/')
        && $request['order_id'] === 'ord_1' && $request['amount'] === 900);

    $success()
        ->assertSessionHas('error')
        ->assertSessionMissing('paymentConfirmation');
    $webhook();

    expect($certificate->fresh()->paid_at)->toBeNull()
        ->and(PaymentTransaction::query()->count())->toBe(1);
})->with(['success', 'webhook']);

it('records one workspace seat payment whichever arrives first, and keeps it locked after a refund', function (string $first): void {
    $user = User::factory()->create(['is_admin' => true]);
    $workspace = Workspace::createForOwner($user, 'School');
    $order = fakePolar([
        'purpose' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
        'user_id' => (string) $user->id,
        'workspace_id' => (string) $workspace->id,
        'seats' => '1',
        'months' => '1',
        'cycle' => 'monthly',
        'expected_amount_centavos' => '4900',
    ]);
    $success = fn () => $this->actingAs($user)->get(route('admin.workspace-seats.checkout.success', ['checkout_id' => 'chk_1']));
    $webhook = fn () => deliverWebhook($order)->assertAccepted();

    foreach ($first === 'success' ? [$success, $webhook] : [$webhook, $success] as $step) {
        $step();
    }

    $transaction = PaymentTransaction::query()->sole();
    expect($transaction->reference)->toBe('chk_1')
        ->and($transaction->meta['polar_order_id'])->toBe('ord_1')
        ->and($workspace->fresh()->hasActivePaidPlan())->toBeTrue();

    Mail::assertQueued(PaymentInvoiceMail::class, 1);

    expect(app(PolarCheckoutService::class)->refundTransaction($transaction)['ok'])->toBeTrue();

    $success()
        ->assertSessionHas('error')
        ->assertSessionMissing('workspacePaymentConfirmation');
    $webhook();

    expect($workspace->fresh()->hasActivePaidPlan())->toBeFalse()
        ->and($workspace->fresh()->locked_at)->not->toBeNull()
        ->and(PaymentTransaction::query()->count())->toBe(1);
})->with(['success', 'webhook']);

it('looks up the Polar order by checkout_id when refunding before the webhook arrives', function (): void {
    $user = User::factory()->create();
    fakePolar(['purpose' => PaymentTransaction::TYPE_COURSE_ACCESS, 'user_id' => (string) $user->id]);

    $this->actingAs($user)->get(route('courses.access.checkout.success', ['checkout_id' => 'chk_1']));

    $transaction = PaymentTransaction::query()->sole();
    expect($transaction->meta['polar_order_id'] ?? null)->toBeNull();

    $result = app(PolarCheckoutService::class)->refundTransaction($transaction);

    expect($result['ok'])->toBeTrue()
        ->and($transaction->fresh()->status)->toBe('refunded')
        ->and($transaction->fresh()->meta['polar_order_id'] ?? null)->toBe('ord_1')
        ->and($user->fresh()->has_paid_course_access)->toBeFalse();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/orders/') && str_contains($request->url(), 'checkout_id=chk_1'));
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v1/refunds/')
        && $request['order_id'] === 'ord_1' && $request['amount'] === 900);
});

it('does not duplicate an old row whose reference is the Polar order ID', function (): void {
    $user = User::factory()->create(['has_paid_course_access' => true, 'course_access_payment_reference' => 'ord_old_1']);
    PaymentTransaction::query()->create([
        'reference' => 'ord_old_1',
        'user_id' => $user->id,
        'workspace_id' => $user->current_workspace_id,
        'type' => PaymentTransaction::TYPE_COURSE_ACCESS,
        'status' => 'paid',
        'amount_centavos' => 49900,
        'currency' => 'PHP',
        'provider' => 'Polar',
        'description' => 'LSI Pro · Lifetime Access',
        'meta' => [
            'polar_order_id' => 'ord_old_1',
            'polar_checkout_id' => 'chk_old_1',
        ],
        'paid_at' => now(),
    ]);

    $order = fakePolar(
        ['purpose' => PaymentTransaction::TYPE_COURSE_ACCESS, 'user_id' => (string) $user->id],
        checkoutId: 'chk_old_1',
        orderId: 'ord_old_1',
    );

    $this->actingAs($user)->get(route('courses.access.checkout.success', ['checkout_id' => 'chk_old_1']));
    deliverWebhook($order)->assertAccepted();

    expect(PaymentTransaction::query()->count())->toBe(1)
        ->and(PaymentTransaction::query()->sole()->reference)->toBe('ord_old_1');
    Mail::assertNothingQueued();
});

it('skips order.paid webhooks whose order status is refunded', function (): void {
    $user = User::factory()->create(['has_paid_course_access' => false]);

    deliverWebhook([
        'id' => 'ord_ref_1',
        'checkout_id' => 'chk_ref_1',
        'status' => 'refunded',
        'total_amount' => 1008,
        'metadata' => [
            'purpose' => PaymentTransaction::TYPE_COURSE_ACCESS,
            'user_id' => (string) $user->id,
        ],
    ])->assertAccepted();

    expect($user->fresh()->has_paid_course_access)->toBeFalse()
        ->and(PaymentTransaction::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('changes nothing when Polar fails or cancels the refund, returns 404, or errors', function (string $scenario): void {
    $user = User::factory()->create();
    $meta = ['purpose' => PaymentTransaction::TYPE_COURSE_ACCESS, 'user_id' => (string) $user->id];
    $order = ['id' => 'ord_1', 'checkout_id' => 'chk_1', 'status' => 'paid', 'total_amount' => 1008, 'refundable_amount' => 900, 'metadata' => $meta];

    if ($scenario === 'failed' || $scenario === 'canceled') {
        Http::fake([
            '*/v1/orders/ord_1' => Http::response($order),
            '*/v1/refunds/' => Http::response(['id' => 'ref_1', 'status' => $scenario]),
        ]);
    } elseif ($scenario === 'not_found') {
        Http::fake([
            '*/v1/orders/ord_1' => Http::response(['detail' => 'Not found'], 404),
        ]);
    } else {
        Http::fake([
            '*/v1/orders/ord_1' => Http::response($order),
            '*/v1/refunds/' => Http::response(['detail' => 'Server error'], 500),
        ]);
    }

    deliverWebhook($order);
    $transaction = PaymentTransaction::query()->sole();

    expect(app(PolarCheckoutService::class)->refundTransaction($transaction)['ok'])->toBeFalse()
        ->and($transaction->fresh()->status)->toBe('paid')
        ->and($user->fresh()->has_paid_course_access)->toBeTrue();
})->with(['failed', 'canceled', 'not_found', 'server_error']);

it('allows a new purchase with a fresh checkout ID to unlock access after a refund', function (): void {
    $user = User::factory()->create();
    $meta = ['purpose' => PaymentTransaction::TYPE_COURSE_ACCESS, 'user_id' => (string) $user->id];
    $firstOrder = fakePolar($meta, checkoutId: 'chk_1', orderId: 'ord_1');

    deliverWebhook($firstOrder)->assertAccepted();
    $firstTx = PaymentTransaction::query()->sole();
    expect(app(PolarCheckoutService::class)->refundTransaction($firstTx)['ok'])->toBeTrue()
        ->and($user->fresh()->has_paid_course_access)->toBeFalse();

    $secondOrder = ['id' => 'ord_2', 'checkout_id' => 'chk_2', 'status' => 'paid', 'total_amount' => 1008, 'refundable_amount' => 900, 'metadata' => $meta];
    deliverWebhook($secondOrder)->assertAccepted();

    expect($user->fresh()->has_paid_course_access)->toBeTrue()
        ->and($user->fresh()->course_access_payment_reference)->toBe('chk_2')
        ->and(PaymentTransaction::query()->count())->toBe(2);
    Mail::assertQueued(PaymentInvoiceMail::class, 2);
});

it('refunds Demo Checkout transactions locally without calling Polar', function (): void {
    Http::fake();
    $user = User::factory()->create();
    app(PolarCheckoutService::class)->grantCourseAccess($user, 'PAY-DEMO-1234', 49900, 'Demo Checkout');

    $transaction = PaymentTransaction::query()->sole();
    $result = app(PolarCheckoutService::class)->refundTransaction($transaction);

    expect($result['ok'])->toBeTrue()
        ->and($result['refund_id'])->toBeNull()
        ->and($transaction->fresh()->status)->toBe('refunded')
        ->and($user->fresh()->has_paid_course_access)->toBeFalse();

    Http::assertNothingSent();
});

it('clears stale /admin intended URL when visiting /register so students do not hit 403', function (): void {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->withSession(['url.intended' => url('/admin/workspace-billing')])
        ->get(route('register'))
        ->assertOk()
        ->assertSessionMissing('url.intended');

    $this->withSession(['url.intended' => url('/admin')])
        ->get(route('login'))
        ->assertOk()
        ->assertSessionMissing('url.intended');
});

it('returns a friendly message instead of 500 when Polar rejects customer_email on checkout', function (): void {
    config(['services.polar.course_access_product_id' => 'prod_course_123']);
    $user = User::factory()->create(['email' => 'student@luav6.test']);

    Http::fake([
        '*/v1/checkouts/' => Http::response([
            'error' => 'RequestValidationError',
            'detail' => [['loc' => ['body', 'CheckoutProductsCreate', 'customer_email'], 'msg' => 'Invalid email']],
        ], 422),
    ]);

    $this->actingAs($user)
        ->postJson(route('courses.access.checkout'), ['return_to' => 'dashboard'])
        ->assertStatus(422)
        ->assertJsonPath(
            'message',
            'Your account email address could not be verified by our payment provider. Please update your email in Settings and try again.',
        );
});

it('shows a danger notification instead of 500 when Polar rejects workspace billing checkout', function (): void {
    config(['services.polar.workspace_seats_product_id' => 'prod_ws_123']);
    $user = User::factory()->create(['is_admin' => true, 'email' => 'teacher@luav6.test']);
    Workspace::createForOwner($user, 'Teacher School');

    Http::fake([
        '*/v1/checkouts/' => Http::response([
            'error' => 'RequestValidationError',
            'detail' => [['loc' => ['body', 'CheckoutProductsCreate', 'customer_email'], 'msg' => 'Invalid email']],
        ], 422),
    ]);

    $this->actingAs($user);

    Livewire::test(WorkspaceBilling::class)
        ->call('startCheckout')
        ->assertNotified('Checkout unavailable');
});
