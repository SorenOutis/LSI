<?php

use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Resources\Vouchers\Pages\ViewVoucher;
use App\Filament\Resources\Vouchers\RelationManagers\RedemptionsRelationManager;
use App\Mail\PaymentInvoiceMail;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use App\Support\PaymentPricing;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.polar.access_token' => '',
        'services.polar.webhook_secret' => 'whsec_test_voucher',
    ]);
});

it('allows super admins to create, close, reopen vouchers and view redemptions while blocking regular admins', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $workspace = Workspace::factory()->create();
    $regularAdmin = User::factory()->admin()->create();
    $workspace->users()->attach($regularAdmin->id, ['role' => Workspace::ROLE_OWNER]);
    $regularAdmin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $this->actingAs($regularAdmin)->get('/admin/vouchers')->assertForbidden();

    $this->actingAs($superAdmin);

    Livewire::test(CreateVoucher::class)
        ->fillForm([
            'code' => 'scholar100',
            'name' => 'Batch 2026 Scholars',
            'discount_type' => Voucher::DISCOUNT_FREE,
            'applies_to' => Voucher::APPLIES_ALL,
            'max_uses' => 25,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $voucher = Voucher::query()->where('code', 'SCHOLAR100')->firstOrFail();
    expect($voucher->statusLabel())->toBe('Active')
        ->and($voucher->discountLabel())->toBe('100% Free');

    Livewire::test(ListVouchers::class)
        ->assertCanSeeTableRecords([$voucher])
        ->callAction(TestAction::make('closeCode')->table($voucher))
        ->assertNotified();

    expect($voucher->fresh()->isClosed())->toBeTrue()
        ->and($voucher->fresh()->statusLabel())->toBe('Closed');

    Livewire::test(ListVouchers::class)
        ->callAction(TestAction::make('reopenCode')->table($voucher))
        ->assertNotified();

    expect($voucher->fresh()->isClosed())->toBeFalse()
        ->and($voucher->fresh()->statusLabel())->toBe('Active');

    $student = User::factory()->create(['name' => 'Juan Dela Cruz']);
    VoucherRedemption::query()->create([
        'voucher_id' => $voucher->id,
        'user_id' => $student->id,
        'purpose' => Voucher::APPLIES_COURSE_ACCESS,
        'original_amount_centavos' => 49900,
        'discount_amount_centavos' => 49900,
        'final_amount_centavos' => 0,
        'redeemed_at' => now(),
    ]);

    Livewire::test(RedemptionsRelationManager::class, [
        'ownerRecord' => $voucher,
        'pageClass' => ViewVoucher::class,
    ])
        ->assertCanSeeTableRecords($voucher->redemptions)
        ->assertSee('Juan Dela Cruz')
        ->assertSee($student->email);
});

it('validates voucher previews and rejects closed, expired, maxed-out, wrong-purpose, or already-used codes', function () {
    $student = User::factory()->create();
    $this->actingAs($student);

    Voucher::factory()->percent(50)->create(['code' => 'HALF50']);
    $closed = Voucher::factory()->closed()->create(['code' => 'CLOSED1']);
    $expired = Voucher::factory()->expired()->create(['code' => 'EXPIRED1']);
    $maxed = Voucher::factory()->create(['code' => 'MAXED1', 'max_uses' => 1, 'uses_count' => 1]);
    $certOnly = Voucher::factory()->create(['code' => 'CERTONLY', 'applies_to' => Voucher::APPLIES_CERTIFICATE_RELEASE]);
    $used = Voucher::factory()->create(['code' => 'USED1']);
    VoucherRedemption::query()->create([
        'voucher_id' => $used->id,
        'user_id' => $student->id,
        'purpose' => Voucher::APPLIES_COURSE_ACCESS,
        'original_amount_centavos' => 49900,
        'discount_amount_centavos' => 49900,
        'final_amount_centavos' => 0,
        'redeemed_at' => now(),
    ]);

    $this->postJson(route('vouchers.preview'), [
        'voucher_code' => 'half50',
        'purpose' => Voucher::APPLIES_COURSE_ACCESS,
    ])->assertSuccessful()
        ->assertJson([
            'code' => 'HALF50',
            'discountLabel' => '50% Off',
            'isFree' => false,
        ]);

    foreach ([$closed->code, $expired->code, $maxed->code, $certOnly->code, $used->code, 'NOPE'] as $badCode) {
        $this->postJson(route('vouchers.preview'), [
            'voucher_code' => $badCode,
            'purpose' => Voucher::APPLIES_COURSE_ACCESS,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('voucher_code');
    }
});

it('immediately unlocks LSI Pro on a 100%-free voucher even when Stripe is configured', function () {
    Mail::fake();
    config(['services.stripe.secret' => 'sk_test_configured_should_bypass']);

    $student = User::factory()->create(['has_paid_course_access' => false]);
    $voucher = Voucher::factory()->create(['code' => 'FREEPRO', 'applies_to' => Voucher::APPLIES_COURSE_ACCESS]);

    $this->actingAs($student)
        ->postJson(route('courses.access.checkout'), [
            'voucher_code' => 'freepro',
        ])
        ->assertSuccessful()
        ->assertJson([
            'unlocked' => true,
        ])
        ->assertJsonPath('paymentConfirmation.amountLabel', '₱0')
        ->assertJsonPath('paymentConfirmation.provider', 'Voucher · FREEPRO');

    expect($student->fresh()->has_paid_course_access)->toBeTrue()
        ->and($voucher->fresh()->uses_count)->toBe(1);

    $tx = PaymentTransaction::query()->where('user_id', $student->id)->firstOrFail();
    expect($tx->amount_centavos)->toBe(0)
        ->and($tx->provider)->toBe('Voucher · FREEPRO');

    $this->assertDatabaseHas('voucher_redemptions', [
        'voucher_id' => $voucher->id,
        'user_id' => $student->id,
        'payment_transaction_id' => $tx->id,
        'final_amount_centavos' => 0,
    ]);

    Mail::assertQueued(PaymentInvoiceMail::class);
});

it('immediately releases a certificate with a 100%-free voucher', function () {
    Mail::fake();
    config(['services.stripe.secret' => 'sk_test_configured_should_bypass']);

    $workspace = Workspace::factory()->create();
    $student = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => false,
    ]);
    $course = Course::factory()->create(['workspace_id' => $workspace->id]);
    $certificate = CourseCertificate::query()->create([
        'uuid' => (string) Str::uuid(),
        'certificate_code' => 'CERT-VCH-001',
        'verification_code' => 'VCH001',
        'workspace_id' => $workspace->id,
        'course_id' => $course->id,
        'user_id' => $student->id,
        'issued_at' => now(),
        'paid_at' => null,
        'meta' => ['require_payment' => true],
    ]);

    $voucher = Voucher::factory()->create(['code' => 'FREECERT', 'applies_to' => Voucher::APPLIES_CERTIFICATE_RELEASE]);

    $this->actingAs($student)
        ->postJson(route('study.certificates.checkout', ['certificate' => $certificate->uuid]), [
            'voucher_code' => 'FREECERT',
        ])
        ->assertSuccessful()
        ->assertJson([
            'released' => true,
        ])
        ->assertJsonPath('paymentConfirmation.amountLabel', '₱0')
        ->assertJsonPath('paymentConfirmation.provider', 'Voucher · FREECERT');

    expect($certificate->fresh()->paid_at)->not->toBeNull()
        ->and($certificate->fresh()->payment_amount_centavos)->toBe(0)
        ->and($voucher->fresh()->uses_count)->toBe(1);

    Mail::assertQueued(PaymentInvoiceMail::class);
});

it('passes the discounted amount to Polar checkout and records voucher redemption via webhook', function () {
    Mail::fake();
    config([
        'services.polar.access_token' => 'polar_oat_mock',
        'services.polar.webhook_secret' => 'whsec_test_voucher',
        'services.polar.course_access_product_id' => 'prod_course_test',
    ]);

    $student = User::factory()->create(['has_paid_course_access' => false]);
    $voucher = Voucher::factory()->percent(50)->create(['code' => 'HALFPRO']);
    $originalCentavos = PaymentPricing::courseAccessAmountCentavos();
    $expectedDiscounted = (int) round($originalCentavos * 0.5);

    $this->mock(PolarCheckoutService::class, function (MockInterface $mock) use ($student, $voucher, $expectedDiscounted, $originalCentavos): void {
        $mock->makePartial();
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('createCheckoutSession')
            ->once()
            ->withArgs(fn ($u, $s, $c, $courseUuid, $override, $v): bool => $u->id === $student->id
                && $override === $expectedDiscounted
                && $v?->id === $voucher->id)
            ->andReturn(['id' => 'chk_test_half', 'url' => 'https://sandbox.polar.sh/checkout/chk_test_half']);

        $event = [
            'type' => 'order.paid',
            'data' => [
                'id' => 'ord_test_half',
                'checkout_id' => 'chk_test_half',
                'total_amount' => 446,
                'currency' => 'usd',
                'customer' => [
                    'external_id' => (string) $student->id,
                ],
                'metadata' => [
                    'purpose' => 'course_access',
                    'user_id' => (string) $student->id,
                    'voucher_id' => (string) $voucher->id,
                    'voucher_code' => $voucher->code,
                    'original_amount_centavos' => (string) $originalCentavos,
                    'expected_amount_centavos' => (string) $expectedDiscounted,
                ],
            ],
        ];

        $mock->shouldReceive('verifyWebhook')->once()->andReturn($event);
    });

    $this->actingAs($student)
        ->postJson(route('courses.access.checkout'), ['voucher_code' => 'HALFPRO'])
        ->assertSuccessful()
        ->assertJson(['checkout_url' => 'https://sandbox.polar.sh/checkout/chk_test_half']);

    $this->postJson('/webhooks/polar', ['type' => 'order.paid'], [
        'webhook-id' => 'msg_test_half',
        'webhook-timestamp' => (string) time(),
        'webhook-signature' => 'v1,sig_test',
    ])->assertStatus(202);

    expect($student->fresh()->has_paid_course_access)->toBeTrue()
        ->and($voucher->fresh()->uses_count)->toBe(1);

    $this->assertDatabaseHas('payment_transactions', [
        'reference' => 'ord_test_half',
        'amount_centavos' => $expectedDiscounted,
        'provider' => 'Polar · HALFPRO',
    ]);
    $this->assertDatabaseHas('voucher_redemptions', [
        'voucher_id' => $voucher->id,
        'user_id' => $student->id,
        'final_amount_centavos' => $expectedDiscounted,
    ]);
});
