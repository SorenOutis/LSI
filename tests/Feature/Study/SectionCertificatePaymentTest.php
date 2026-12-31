<?php

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CertificateImageRenderer;
use App\Services\PolarCheckoutService;
use App\Support\PaymentPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('services.stripe.secret', 'sk_test_example_secret');
    config()->set('services.stripe.webhook_secret', 'whsec_test_secret');
    Setting::setGlobal(PaymentPricing::KEY_SECTION_CERTIFICATE_PAID, '1');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '199');
    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '499');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_WATERMARK_TEXT, 'KOAMISHIN');

    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'BSCS-4A',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);

    $this->student = User::factory()->create([
        'first_name' => 'Maria',
        'middle_name' => null,
        'last_name' => 'Santos',
        'current_workspace_id' => $this->workspace->id,
        'has_paid_course_access' => false,
    ]);
    $this->student->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $this->course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Web Engineering',
        'is_published' => true,
        'enforce_sequence' => false,
    ]);
    $this->student->courses()->attach($this->course->id);

    $this->module = CourseModule::factory()->forCourse($this->course)->create(['sort_order' => 1]);
    $this->lesson = Lesson::factory()->forModule($this->module)->create(['sort_order' => 1, 'is_published' => true]);

    $this->actingAs($this->student);
    $this->withoutVite();
});

it('requires payment to release a section student certificate, watermarks preview, and blocks download until paid', function (): void {
    $this->post(route('courses.lesson.complete', [$this->course, $this->lesson]))
        ->assertRedirect();

    $cert = CourseCertificate::firstOrFail();
    expect($cert->isReleasedFor($this->student))->toBeFalse();

    // Certificates page reports requires_payment = true and watermarked preview URL.
    $this->get(route('study.certificates'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('certificates.0.requires_payment', true)
            ->where('certificates.0.is_released', false)
            ->where('certificates.0.release_price_label', '₱199')
            ->where('certificates.0.watermark_text', 'KOAMISHIN')
            ->where('certificates.0.render_url', fn (string $url): bool => str_contains($url, 'v=preview')));

    // Preview render succeeds and differs from the clean unwatermarked PNG.
    $previewResponse = $this->get(route('study.certificates.render', $cert->uuid))->assertOk();
    $cleanBytes = app(CertificateImageRenderer::class)->renderPng($cert, 'Maria Santos', watermarked: false);
    expect($previewResponse->getContent())->not->toBe($cleanBytes);

    // Download is blocked with 403 until paid.
    $this->get(route('study.certificates.download', $cert->uuid))->assertForbidden();

    // Public verification shows valid = true, released = false.
    $this->get(route('certificate.public', $cert->uuid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('valid', true)
            ->where('released', false));
});

it('applies admin global pricing and per-course certificate price overrides', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '699');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '299');

    expect(PaymentPricing::courseAccessPricePhp())->toBe(699)
        ->and(PaymentPricing::courseAccessAmountCentavos())->toBe(69900)
        ->and(PaymentPricing::courseAccessPriceLabel())->toBe('₱699')
        ->and(PaymentPricing::certificateReleasePricePhp($this->course))->toBe(299)
        ->and(PaymentPricing::certificateReleasePriceLabel($this->course))->toBe('₱299');

    // Per-course override wins over global setting.
    $this->course->update([
        'certificate_config' => array_merge($this->course->normalizedCertificateConfig(), [
            'release_price_php' => 350,
        ]),
    ]);
    $this->course->refresh();

    expect(PaymentPricing::certificateReleasePricePhp($this->course))->toBe(350)
        ->and(PaymentPricing::certificateReleaseAmountCentavos($this->course))->toBe(35000)
        ->and(PaymentPricing::certificateReleasePriceLabel($this->course))->toBe('₱350');
});

it('creates Stripe checkout session for certificate release, verifies success, handles cancel, and releases via signed webhook idempotently', function (): void {
    $this->post(route('courses.lesson.complete', [$this->course, $this->lesson]))->assertRedirect();
    $cert = CourseCertificate::firstOrFail();

    $expectedUrl = 'https://sandbox.polar.sh/checkout/chk_cert_123';

    $this->mock(PolarCheckoutService::class, function (MockInterface $mock) use ($cert, $expectedUrl): void {
        $mock->makePartial();
        $mock->shouldReceive('isConfigured')->andReturn(true);
        $mock->shouldReceive('createCertificateCheckoutSession')
            ->once()
            ->andReturn(['id' => 'chk_cert_123', 'url' => $expectedUrl]);
        $mock->shouldReceive('retrieveCheckoutSession')
            ->with('chk_cert_paid')
            ->once()
            ->andReturn([
                'id' => 'chk_cert_paid',
                'status' => 'succeeded',
                'total_amount' => 355,
                'currency' => 'usd',
                'external_customer_id' => (string) $this->student->id,
                'metadata' => [
                    'purpose' => 'certificate_release',
                    'user_id' => (string) $this->student->id,
                    'certificate_uuid' => (string) $cert->uuid,
                    'expected_amount_centavos' => '19900',
                ],
            ]);
    });

    // Checkout redirects via Inertia location.
    $this->post(route('study.certificates.checkout', $cert->uuid), [], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', $expectedUrl);

    // Cancel redirects back cleanly.
    $this->get(route('study.certificates.checkout.cancel', $cert->uuid))
        ->assertRedirect(route('study.certificates', ['preview' => $cert->id]))
        ->assertSessionHas('status');

    // Success verifies session, unlocks certificate, flashes confirmation, and sends 1 notification.
    $this->get(route('study.certificates.checkout.success', [
        'certificate' => $cert->uuid,
        'checkout_id' => 'chk_cert_paid',
    ]))
        ->assertRedirect(route('study.certificates', ['preview' => $cert->id]))
        ->assertSessionHas('paymentConfirmation', fn (array $c): bool => $c['badgeLabel'] === 'CERTIFICATE RELEASED'
            && $c['reference'] === 'chk_cert_paid'
            && $c['amountLabel'] === '₱199'
            && $c['certificateCode'] === $cert->certificate_code
            && str_contains((string) ($c['certificateRenderUrl'] ?? ''), '/study/certificates/'.$cert->uuid.'/render')
            && str_contains((string) ($c['certificateDownloadUrl'] ?? ''), '/study/certificates/'.$cert->uuid.'/download'));

    $cert->refresh();
    $firstPaidAt = $cert->paid_at;

    expect($cert->isReleasedFor($this->student))->toBeTrue()
        ->and($firstPaidAt)->not->toBeNull()
        ->and($cert->payment_amount_centavos)->toBe(19900)
        ->and($this->student->notifications()->where('data->type', 'certificate_released')->count())->toBe(1);

    // Download now succeeds and serves clean unwatermarked PNG.
    $download = $this->get(route('study.certificates.download', $cert->uuid))->assertOk();
    $cleanBytes = app(CertificateImageRenderer::class)->renderPng($cert, 'Maria Santos', watermarked: false);
    expect($download->getContent())->toBe($cleanBytes);

    // Public verification now shows released = true.
    $this->get(route('certificate.public', $cert->uuid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('valid', true)
            ->where('released', true));

    // Replaying a signed webhook for the same certificate is idempotent.
    $payload = json_encode([
        'id' => 'evt_cert_1',
        'object' => 'event',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_cert_paid',
                'object' => 'checkout.session',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_cert_999',
                'amount_total' => 19900,
                'client_reference_id' => (string) $this->student->id,
                'metadata' => [
                    'purpose' => 'certificate_release',
                    'user_id' => (string) $this->student->id,
                    'certificate_uuid' => (string) $cert->uuid,
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $ts = time();
    $sig = hash_hmac('sha256', "{$ts}.{$payload}", 'whsec_test_secret');

    $this->call('POST', route('webhooks.stripe'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1={$sig}",
    ], $payload)->assertOk()->assertJson(['received' => true]);

    expect($cert->fresh()->paid_at->equalTo($firstPaidAt))->toBeTrue()
        ->and($this->student->notifications()->where('data->type', 'certificate_released')->count())->toBe(1);
});

it('releases certificates automatically without extra payment for LSI Pro learners', function (): void {
    $this->student->update(['has_paid_course_access' => true]);
    $this->post(route('courses.lesson.complete', [$this->course, $this->lesson]))->assertRedirect();

    $cert = CourseCertificate::firstOrFail();

    expect($cert->isReleasedFor($this->student->fresh()))->toBeTrue();
    $this->get(route('study.certificates.download', $cert->uuid))->assertOk();
});
