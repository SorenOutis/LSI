<?php

use App\Filament\Pages\PaymentsSales;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\EducatorAccessRequest;
use App\Models\PaymentTransaction;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Voucher;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use App\Support\PaymentPricing;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::flushAllCaches();
    Setting::setGlobal(EducatorAccessRequest::SETTING_APPROVAL_REQUIRED, '0');
    Mail::fake();

    config([
        'services.polar.access_token' => 'polar_oat_test_token',
        'services.polar.webhook_secret' => 'whsec_'.base64_encode('test-polar-webhook-secret-key'),
        'services.polar.api_url' => 'https://sandbox-api.polar.sh',
        'services.polar.currency' => 'usd',
        'services.polar.php_per_usd' => 56.0,
        'services.polar.course_access_product_id' => 'prod_course_123',
        'services.polar.certificate_release_product_id' => 'prod_cert_456',
        'services.polar.workspace_seats_product_id' => 'prod_seats_789',
    ]);
});

function signPolarWebhook(string $payload, string $webhookId = 'msg_test_1', ?int $timestamp = null): array
{
    $ts = (string) ($timestamp ?? time());
    $secret = (string) config('services.polar.webhook_secret');
    $decoded = base64_decode(substr($secret, 6), true);
    $signature = base64_encode(hash_hmac('sha256', "{$webhookId}.{$ts}.{$payload}", $decoded, true));

    return [
        'webhook-id' => $webhookId,
        'webhook-timestamp' => $ts,
        'webhook-signature' => "v1,{$signature}",
    ];
}

it('creates a free trial workspace without requiring a card or redirecting to Polar checkout', function (): void {
    Http::fake();

    $response = $this->postJson(route('educator.onboarding.store'), [
        'name' => 'No Card Teacher',
        'email' => 'nocard@school.edu.ph',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'terms' => true,
        'workspace_name' => 'Free Trial Academy',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'section_name' => 'STEM 12-A',
        'subscribe_now' => false,
    ]);

    $response->assertSuccessful()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('subscribed', false)
        ->assertJsonPath('checkoutUrl', null)
        ->assertJsonPath('workspace.trialDays', 14);

    Http::assertNothingSent();

    $user = User::query()->where('email', 'nocard@school.edu.ph')->firstOrFail();
    $workspace = Workspace::query()->findOrFail($user->current_workspace_id);

    expect($workspace->isOnActiveTrial())->toBeTrue()
        ->and($workspace->hasActiveAccess())->toBeTrue();
});

it('creates dynamic Polar checkout sessions for course access with PHP to USD conversion and voucher discounts', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '560');

    $user = User::factory()->create(['email' => 'learner@example.com', 'has_paid_course_access' => false]);
    $voucher = Voucher::query()->create([
        'code' => 'HALF50',
        'name' => '50% Off',
        'discount_type' => Voucher::DISCOUNT_PERCENT,
        'discount_value' => 50,
        'applies_to' => Voucher::APPLIES_COURSE_ACCESS,
        'is_active' => true,
    ]);

    Http::fake([
        'https://sandbox-api.polar.sh/v1/checkouts/' => Http::response([
            'id' => 'chk_course_001',
            'url' => 'https://sandbox.polar.sh/checkout/chk_course_001',
        ], 201),
    ]);

    $response = $this->actingAs($user)
        ->postJson(route('courses.access.checkout'), [
            'return_to' => 'dashboard',
            'voucher_code' => 'HALF50',
        ]);

    $response->assertOk()
        ->assertJsonPath('session_id', 'chk_course_001')
        ->assertJsonPath('checkout_url', 'https://sandbox.polar.sh/checkout/chk_course_001');

    Http::assertSent(function (HttpRequest $request) use ($user, $voucher): bool {
        $data = $request->data();

        // 560 PHP / 2 (50% voucher) = 280 PHP / 56 = 5.00 USD = 500 cents
        return $request->url() === 'https://sandbox-api.polar.sh/v1/checkouts/'
            && $request->hasHeader('Polar-Version', PolarCheckoutService::API_VERSION)
            && ($data['products'][0] ?? null) === 'prod_course_123'
            && ($data['prices']['prod_course_123'][0]['price_amount'] ?? null) === 500
            && ($data['prices']['prod_course_123'][0]['price_currency'] ?? null) === 'usd'
            && str_contains((string) ($data['success_url'] ?? ''), 'checkout_id={CHECKOUT_ID}')
            && ($data['customer_email'] ?? null) === $user->email
            && ($data['metadata']['voucher_code'] ?? null) === $voucher->code
            && ($data['metadata']['expected_amount_centavos'] ?? null) === '28000';
    });
});

it('rejects invalid Polar webhook signatures and fulfills paid orders idempotently', function (): void {
    $user = User::factory()->create(['has_paid_course_access' => false]);

    $payload = json_encode([
        'type' => 'order.paid',
        'data' => [
            'id' => 'ord_polar_001',
            'checkout_id' => 'chk_polar_001',
            'status' => 'paid',
            'total_amount' => 891,
            'currency' => 'usd',
            'metadata' => [
                'purpose' => PaymentTransaction::TYPE_COURSE_ACCESS,
                'user_id' => (string) $user->id,
                'expected_amount_centavos' => '49900',
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    // Invalid signature -> 403
    $this->call(
        'POST',
        route('webhooks.polar'),
        [],
        [],
        [],
        [
            'HTTP_WEBHOOK_ID' => 'msg_bad',
            'HTTP_WEBHOOK_TIMESTAMP' => (string) time(),
            'HTTP_WEBHOOK_SIGNATURE' => 'v1,invalid',
            'CONTENT_TYPE' => 'application/json',
        ],
        $payload,
    )->assertStatus(403);

    expect($user->fresh()->has_paid_course_access)->toBeFalse();

    // Valid signature -> 202 and unlocks access
    $headers = signPolarWebhook($payload, 'msg_valid_1');
    $this->call(
        'POST',
        route('webhooks.polar'),
        [],
        [],
        [],
        [
            'HTTP_WEBHOOK_ID' => $headers['webhook-id'],
            'HTTP_WEBHOOK_TIMESTAMP' => $headers['webhook-timestamp'],
            'HTTP_WEBHOOK_SIGNATURE' => $headers['webhook-signature'],
            'CONTENT_TYPE' => 'application/json',
        ],
        $payload,
    )->assertStatus(202)
        ->assertJson(['received' => true]);

    expect($user->fresh()->has_paid_course_access)->toBeTrue()
        ->and($user->fresh()->course_access_payment_reference)->toBe('chk_polar_001');

    // Duplicate delivery stays idempotent (still 1 transaction)
    $this->call(
        'POST',
        route('webhooks.polar'),
        [],
        [],
        [],
        [
            'HTTP_WEBHOOK_ID' => $headers['webhook-id'],
            'HTTP_WEBHOOK_TIMESTAMP' => $headers['webhook-timestamp'],
            'HTTP_WEBHOOK_SIGNATURE' => $headers['webhook-signature'],
            'CONTENT_TYPE' => 'application/json',
        ],
        $payload,
    )->assertStatus(202);

    expect(PaymentTransaction::query()->where('reference', 'chk_polar_001')->count())->toBe(1);
});

it('revokes access on full Polar order.refunded webhook and keeps access on partial refund', function (): void {
    $user = User::factory()->create(['has_paid_course_access' => false]);
    $polar = app(PolarCheckoutService::class);
    $polar->grantCourseAccess($user, 'ord_refund_001', 49900, 'Polar', [
        'polar_order_id' => 'ord_refund_001',
        'polar_amount' => 891,
    ]);

    expect($user->fresh()->has_paid_course_access)->toBeTrue();

    // Partial refund keeps access
    $partialPayload = json_encode([
        'type' => 'order.refunded',
        'data' => [
            'id' => 'ord_refund_001',
            'status' => 'partially_refunded',
            'total_amount' => 891,
            'refunded_amount' => 200,
        ],
    ], JSON_THROW_ON_ERROR);
    $partialHeaders = signPolarWebhook($partialPayload, 'msg_partial_1');
    $this->call('POST', route('webhooks.polar'), [], [], [], [
        'HTTP_WEBHOOK_ID' => $partialHeaders['webhook-id'],
        'HTTP_WEBHOOK_TIMESTAMP' => $partialHeaders['webhook-timestamp'],
        'HTTP_WEBHOOK_SIGNATURE' => $partialHeaders['webhook-signature'],
        'CONTENT_TYPE' => 'application/json',
    ], $partialPayload)->assertStatus(202);

    expect($user->fresh()->has_paid_course_access)->toBeTrue()
        ->and(PaymentTransaction::query()->where('reference', 'ord_refund_001')->first()->status)->toBe('paid');

    // Full refund revokes access and marks transaction refunded
    $fullPayload = json_encode([
        'type' => 'order.refunded',
        'data' => [
            'id' => 'ord_refund_001',
            'status' => 'refunded',
            'total_amount' => 891,
            'refunded_amount' => 891,
        ],
    ], JSON_THROW_ON_ERROR);
    $fullHeaders = signPolarWebhook($fullPayload, 'msg_full_1');
    $this->call('POST', route('webhooks.polar'), [], [], [], [
        'HTTP_WEBHOOK_ID' => $fullHeaders['webhook-id'],
        'HTTP_WEBHOOK_TIMESTAMP' => $fullHeaders['webhook-timestamp'],
        'HTTP_WEBHOOK_SIGNATURE' => $fullHeaders['webhook-signature'],
        'CONTENT_TYPE' => 'application/json',
    ], $fullPayload)->assertStatus(202);

    expect($user->fresh()->has_paid_course_access)->toBeFalse()
        ->and(PaymentTransaction::query()->where('reference', 'ord_refund_001')->first()->status)->toBe('refunded');
});

it('lets a super admin refund a Polar payment via PaymentsSales and revokes workspace/certificate access', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $workspace = Workspace::factory()->create();
    $student = User::factory()->create(['current_workspace_id' => $workspace->id]);
    $course = Course::factory()->forWorkspace($workspace)->create(['name' => 'SQL Mastery']);
    $cert = CourseCertificate::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $student->id,
        'course_id' => $course->id,
        'paid_at' => null,
    ]);

    app(PolarCheckoutService::class)->grantCertificateRelease($cert, 'ord_cert_999', 19900, 'Polar', [
        'polar_order_id' => 'ord_cert_999',
        'polar_amount' => 355,
    ]);

    $tx = PaymentTransaction::query()->where('reference', 'ord_cert_999')->firstOrFail();

    Http::fake([
        'https://sandbox-api.polar.sh/v1/orders/ord_cert_999' => Http::response(['id' => 'ord_cert_999', 'refundable_amount' => 355]),
        'https://sandbox-api.polar.sh/v1/refunds/' => Http::response([
            'id' => 'ref_polar_777',
            'status' => 'succeeded',
        ], 201),
    ]);

    $this->actingAs($superAdmin);

    Livewire::test(PaymentsSales::class)
        ->callAction(TestAction::make('refund')->table($tx), [
            'reason' => 'customer_request',
            'comment' => 'Requested within 14 days',
        ])
        ->assertNotified('Refund processed');

    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://sandbox-api.polar.sh/v1/refunds/'
        && ($request->data()['order_id'] ?? null) === 'ord_cert_999'
        && ($request->data()['amount'] ?? null) === 355
        && ($request->data()['reason'] ?? null) === 'customer_request'
        && ($request->data()['revoke_benefits'] ?? false) === true);

    expect($tx->fresh()->status)->toBe('refunded')
        ->and($tx->fresh()->meta['polar_refund_id'] ?? null)->toBe('ref_polar_777')
        ->and($cert->fresh()->paid_at)->toBeNull();
});

it('delivers paymentNotice to the study page when checkout is canceled without a course', function (): void {
    $student = User::factory()->create(['has_paid_course_access' => false]);

    $this->actingAs($student)
        ->followingRedirects()
        ->get(route('courses.access.checkout.cancel'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Study/Index')
            ->where('paymentNotice.tone', 'neutral')
            ->where('paymentNotice.title', 'Checkout canceled')
            ->where('paymentNotice.message', 'No payment was charged. You can unlock Modules 2+ anytime or join a class section for free.'));
});

it('surfaces a missing-scope error when Polar returns 403 during refund order lookup', function (): void {
    $student = User::factory()->create(['has_paid_course_access' => false]);
    $polar = app(PolarCheckoutService::class);
    $polar->grantCourseAccess($student, 'chk_scope_403', 49900, 'Polar', [
        'polar_checkout_id' => 'chk_scope_403',
        'polar_amount' => 891,
    ]);

    $tx = PaymentTransaction::query()->where('reference', 'chk_scope_403')->firstOrFail();

    Http::fake([
        'https://sandbox-api.polar.sh/v1/orders/*' => Http::response([
            'error' => 'insufficient_scope',
            'error_description' => 'The request requires higher privileges than provided by the access token. Any of these scopes grants access: orders:read.',
        ], 403),
    ]);

    $result = $polar->refundTransaction($tx, 'customer_request', 'E2E refund test');

    expect($result['ok'])->toBeFalse()
        ->and($result['message'])->toContain('orders:read')
        ->and($tx->fresh()->status)->toBe('paid')
        ->and($student->fresh()->has_paid_course_access)->toBeTrue();
});
