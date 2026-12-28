<?php

use App\Enums\StudyDeckStatus;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Services\LeaderboardService;
use App\Services\PolarCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('services.polar.access_token', 'polar_oat_test_secret');
    config()->set('services.polar.webhook_secret', 'whsec_test_secret');
    config()->set('services.polar.course_access_product_id', 'prod_course_test');
    config()->set('services.polar.currency', 'usd');
    config()->set('services.polar.php_per_usd', 56);

    $this->workspace = Workspace::factory()->create();

    $this->guest = User::factory()->create([
        'current_workspace_id' => $this->workspace->id,
        'has_paid_course_access' => false,
    ]);
    $this->guest->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    $this->course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'SQL Mastery',
        'is_published' => true,
        'enforce_sequence' => false,
    ]);

    $this->module1 = CourseModule::factory()->forCourse($this->course)->create(['sort_order' => 1, 'title' => 'Module 1']);
    $this->module2 = CourseModule::factory()->forCourse($this->course)->create(['sort_order' => 2, 'title' => 'Module 2']);

    $this->lesson1 = Lesson::factory()->forModule($this->module1)->create(['sort_order' => 1, 'is_published' => true]);
    $this->lesson2 = Lesson::factory()->forModule($this->module2)->create(['sort_order' => 1, 'is_published' => true]);

    StudyDeck::factory()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $this->lesson1->id,
        'status' => StudyDeckStatus::Published,
    ]);

    $this->actingAs($this->guest);
    $this->withoutVite();
});

it('creates a Polar Checkout session and returns Inertia location redirect when Polar is configured', function (): void {
    $expectedUrl = 'https://sandbox.polar.sh/checkout/chk_test_123';

    $this->mock(PolarCheckoutService::class, function (MockInterface $mock) use ($expectedUrl): void {
        $mock->shouldReceive('isConfigured')->twice()->andReturn(true);
        $mock->shouldReceive('createCheckoutSession')
            ->twice()
            ->withArgs(function (User $user, string $successUrl, string $cancelUrl, ?string $courseUuid): bool {
                return $user->is($this->guest)
                    && str_contains($successUrl, $this->course->uuid)
                    && str_contains($cancelUrl, $this->course->uuid)
                    && $courseUuid === $this->course->uuid;
            })
            ->andReturn([
                'id' => 'chk_test_123',
                'url' => $expectedUrl,
            ]);
    });

    $this->post(route('courses.access.checkout'), [
        'course_uuid' => $this->course->uuid,
    ], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', $expectedUrl);

    $this->postJson(route('courses.access.checkout'), [
        'course_uuid' => $this->course->uuid,
    ])
        ->assertOk()
        ->assertJson([
            'checkout_url' => $expectedUrl,
            'session_id' => 'chk_test_123',
        ]);
});

it('unlocks course access on verified Polar success redirect and rejects mismatched or unpaid sessions', function (): void {
    $this->mock(PolarCheckoutService::class, function (MockInterface $mock): void {
        $mock->makePartial();
        $mock->shouldReceive('retrieveCheckoutSession')
            ->with('chk_test_unpaid')
            ->once()
            ->andReturn([
                'id' => 'chk_test_unpaid',
                'status' => 'open',
                'external_customer_id' => (string) $this->guest->id,
                'metadata' => ['user_id' => (string) $this->guest->id],
            ]);

        $mock->shouldReceive('retrieveCheckoutSession')
            ->with('chk_test_other_user')
            ->once()
            ->andReturn([
                'id' => 'chk_test_other_user',
                'status' => 'succeeded',
                'external_customer_id' => (string) ($this->guest->id + 999),
                'metadata' => ['user_id' => (string) ($this->guest->id + 999)],
            ]);

        $mock->shouldReceive('retrieveCheckoutSession')
            ->with('chk_test_paid')
            ->once()
            ->andReturn([
                'id' => 'chk_test_paid',
                'status' => 'succeeded',
                'external_customer_id' => (string) $this->guest->id,
                'total_amount' => 891,
                'currency' => 'usd',
                'metadata' => [
                    'user_id' => (string) $this->guest->id,
                    'expected_amount_centavos' => '49900',
                ],
            ]);
    });

    $this->get(route('courses.access.checkout.success', [
        'course' => $this->course->uuid,
        'checkout_id' => 'chk_test_unpaid',
    ]))
        ->assertRedirect(route('courses.show', $this->course))
        ->assertSessionHas('error')
        ->assertSessionHas('paymentNotice', fn (array $notice): bool => $notice['tone'] === 'warning');

    expect($this->guest->fresh()->has_paid_course_access)->toBeFalse();

    $this->get(route('courses.access.checkout.success', [
        'course' => $this->course->uuid,
        'checkout_id' => 'chk_test_other_user',
    ]))
        ->assertRedirect(route('courses.show', $this->course))
        ->assertSessionHas('error')
        ->assertSessionHas('paymentNotice', fn (array $notice): bool => $notice['tone'] === 'warning');

    expect($this->guest->fresh()->has_paid_course_access)->toBeFalse();

    $this->get(route('courses.access.checkout.success', [
        'course' => $this->course->uuid,
        'checkout_id' => 'chk_test_paid',
    ]))
        ->assertRedirect(route('courses.show', $this->course))
        ->assertSessionHas('success')
        ->assertSessionHas('paymentConfirmation', fn (array $confirmation): bool => $confirmation['status'] === 'succeeded'
            && $confirmation['provider'] === 'Polar'
            && $confirmation['amountLabel'] === '₱499'
            && $confirmation['reference'] === 'chk_test_paid');

    $this->guest->refresh();

    expect($this->guest->has_paid_course_access)->toBeTrue()
        ->and($this->guest->course_access_paid_at)->not->toBeNull()
        ->and($this->guest->course_access_payment_reference)->toBe('chk_test_paid');

    $proNotifications = $this->guest->notifications()
        ->where('data->type', 'course_access_unlocked')
        ->get();

    expect($proNotifications)->toHaveCount(1)
        ->and($proNotifications->first()->data['title'])->toBe('Welcome to LSI Pro!');
});

it('unlocks Modules 2+ across other courses and exposes PRO status on profile and settings', function (): void {
    $secondCourse = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Docker Fundamentals',
        'is_published' => true,
        'enforce_sequence' => false,
    ]);
    $secondMod1 = CourseModule::factory()->forCourse($secondCourse)->create(['sort_order' => 1, 'title' => 'Module 1']);
    $secondMod2 = CourseModule::factory()->forCourse($secondCourse)->create(['sort_order' => 2, 'title' => 'Module 2']);
    $secondLesson1 = Lesson::factory()->forModule($secondMod1)->create(['sort_order' => 1, 'is_published' => true]);
    $secondLesson2 = Lesson::factory()->forModule($secondMod2)->create(['sort_order' => 1, 'is_published' => true]);
    StudyDeck::factory()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $secondLesson1->id,
        'status' => StudyDeckStatus::Published,
    ]);

    // Before paying: profile is not PRO and second course Module 2 is locked.
    $this->get(route('users.show', $this->guest))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('profileUser.isPro', false)
            ->where('auth.user.is_pro', false));

    $this->get(route('courses.lesson', [$secondCourse, $secondLesson2]))
        ->assertRedirect(route('courses.show', $secondCourse))
        ->assertSessionHas('openPaywall', true);

    // Grant access via service (same path as Polar success & webhook).
    app(PolarCheckoutService::class)->grantCourseAccess($this->guest, 'ord_multi_course_1');
    $this->guest->refresh();

    // After paying: Module 2 is unlocked on both the first and second course.
    $this->get(route('courses.lesson', [$this->course, $this->lesson2]))->assertOk();
    $this->get(route('courses.lesson', [$secondCourse, $secondLesson2]))->assertOk();

    // Public profile exposes isPro=true.
    $this->get(route('users.show', $this->guest))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('profileUser.isPro', true)
            ->where('auth.user.is_pro', true));

    // Settings profile exposes PRO status and payment reference.
    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.is_pro', true)
            ->where('auth.user.has_paid_course_access', true)
            ->where('auth.user.course_access_payment_reference', 'ord_multi_course_1'));
});

it('redirects back to course with ?unlock=1 on Stripe cancel', function (): void {
    $this->get(route('courses.access.checkout.cancel', [
        'course' => $this->course->uuid,
    ]))
        ->assertRedirect(route('courses.show', ['course' => $this->course, 'unlock' => 1]))
        ->assertSessionHas('status')
        ->assertSessionHas('paymentNotice', fn (array $notice): bool => $notice['tone'] === 'neutral');
});

it('unlocks course access on valid Polar webhook signature and is idempotent', function (): void {
    $webhookSecret = 'whsec_test_secret';
    $payload = json_encode([
        'type' => 'order.paid',
        'data' => [
            'id' => 'ord_test_webhook_1',
            'checkout_id' => 'chk_test_webhook_1',
            'total_amount' => 891,
            'currency' => 'usd',
            'customer' => [
                'external_id' => (string) $this->guest->id,
            ],
            'metadata' => [
                'user_id' => (string) $this->guest->id,
                'purpose' => 'course_access',
                'expected_amount_centavos' => '49900',
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $webhookId = 'msg_test_webhook_1';
    $timestamp = (string) time();
    $signedContent = "{$webhookId}.{$timestamp}.{$payload}";
    $signature = base64_encode(hash_hmac('sha256', $signedContent, $webhookSecret, true));

    // Invalid signature is rejected.
    $this->call(
        'POST',
        route('webhooks.polar'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => $webhookId,
            'HTTP_WEBHOOK_TIMESTAMP' => $timestamp,
            'HTTP_WEBHOOK_SIGNATURE' => 'v1,invalid',
        ],
        $payload,
    )->assertStatus(403);

    expect($this->guest->fresh()->has_paid_course_access)->toBeFalse();

    // Valid signature unlocks access.
    $this->call(
        'POST',
        route('webhooks.polar'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => $webhookId,
            'HTTP_WEBHOOK_TIMESTAMP' => $timestamp,
            'HTTP_WEBHOOK_SIGNATURE' => "v1,{$signature}",
        ],
        $payload,
    )->assertStatus(202)->assertJson(['received' => true]);

    $this->guest->refresh();
    $firstPaidAt = $this->guest->course_access_paid_at;

    expect($this->guest->has_paid_course_access)->toBeTrue()
        ->and($firstPaidAt)->not->toBeNull()
        ->and($this->guest->course_access_payment_reference)->toBe('ord_test_webhook_1');

    // Replaying the webhook is idempotent and does not overwrite course_access_paid_at.
    $this->travel(5)->minutes();

    $newTimestamp = (string) time();
    $newSignature = base64_encode(hash_hmac('sha256', "{$webhookId}.{$newTimestamp}.{$payload}", $webhookSecret, true));

    $this->call(
        'POST',
        route('webhooks.polar'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => $webhookId,
            'HTTP_WEBHOOK_TIMESTAMP' => $newTimestamp,
            'HTTP_WEBHOOK_SIGNATURE' => "v1,{$newSignature}",
        ],
        $payload,
    )->assertStatus(202)->assertJson(['received' => true]);

    $this->guest->refresh();

    expect($this->guest->course_access_paid_at->equalTo($firstPaidAt))->toBeTrue()
        ->and($this->guest->notifications()->where('data->type', 'course_access_unlocked')->count())->toBe(1);
});

it('exposes isPro on section and self-study community leaderboards', function (): void {
    $season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $unpaidPeer = User::factory()->create([
        'current_workspace_id' => $this->workspace->id,
        'has_paid_course_access' => false,
    ]);
    $unpaidPeer->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    app(PolarCheckoutService::class)->grantCourseAccess($this->guest, 'ord_lb_pro_1');
    $this->guest->refresh();

    // Self-study community leaderboard (no sections joined).
    $communityBoards = app(LeaderboardService::class)->forViewer($this->guest, $season);
    expect($communityBoards)->not->toBeEmpty();

    $communityUsers = collect($communityBoards[0]['users'])->keyBy('id');
    expect($communityUsers->get($this->guest->id)['isPro'] ?? null)->toBeTrue()
        ->and($communityUsers->get($unpaidPeer->id)['isPro'] ?? null)->toBeFalse();

    // Section leaderboard.
    $section = Section::factory()->forSeason($season)->create([
        'workspace_id' => $this->workspace->id,
        'leaderboard_enabled' => true,
    ]);
    $this->guest->sections()->attach($section->id, ['season_id' => $season->id]);
    $unpaidPeer->sections()->attach($section->id, ['season_id' => $season->id]);

    $sectionBoards = app(LeaderboardService::class)->forViewer($this->guest, $season);
    expect($sectionBoards)->not->toBeEmpty();

    $sectionUsers = collect($sectionBoards[0]['users'])->keyBy('id');
    expect($sectionUsers->get($this->guest->id)['isPro'] ?? null)->toBeTrue()
        ->and($sectionUsers->get($unpaidPeer->id)['isPro'] ?? null)->toBeFalse();
});
