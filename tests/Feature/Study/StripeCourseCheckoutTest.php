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
use App\Services\StripeCourseCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('services.stripe.secret', 'sk_test_example_secret');
    config()->set('services.stripe.webhook_secret', 'whsec_test_secret');
    config()->set('services.stripe.currency', 'php');
    config()->set('services.stripe.course_access_amount', 49900);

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

it('creates a Stripe Checkout session and returns Inertia location redirect when Stripe is configured', function (): void {
    $expectedUrl = 'https://checkout.stripe.com/c/pay/cs_test_123';

    $this->mock(StripeCourseCheckoutService::class, function (MockInterface $mock) use ($expectedUrl): void {
        $mock->shouldReceive('isConfigured')->twice()->andReturn(true);
        $mock->shouldReceive('createCheckoutSession')
            ->twice()
            ->withArgs(function (User $user, string $successUrl, string $cancelUrl, ?string $courseUuid): bool {
                return $user->is($this->guest)
                    && str_contains($successUrl, 'session_id={CHECKOUT_SESSION_ID}')
                    && str_contains($successUrl, $this->course->uuid)
                    && str_contains($cancelUrl, $this->course->uuid)
                    && $courseUuid === $this->course->uuid;
            })
            ->andReturn([
                'id' => 'cs_test_123',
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
            'session_id' => 'cs_test_123',
        ]);
});

it('unlocks course access on verified Stripe success redirect and rejects mismatched or unpaid sessions', function (): void {
    $this->mock(StripeCourseCheckoutService::class, function (MockInterface $mock): void {
        $mock->makePartial();
        $mock->shouldReceive('retrieveCheckoutSession')
            ->with('cs_test_unpaid')
            ->once()
            ->andReturn((object) [
                'id' => 'cs_test_unpaid',
                'payment_status' => 'unpaid',
                'client_reference_id' => (string) $this->guest->id,
                'payment_intent' => null,
                'metadata' => (object) ['user_id' => (string) $this->guest->id],
            ]);

        $mock->shouldReceive('retrieveCheckoutSession')
            ->with('cs_test_other_user')
            ->once()
            ->andReturn((object) [
                'id' => 'cs_test_other_user',
                'payment_status' => 'paid',
                'client_reference_id' => (string) ($this->guest->id + 999),
                'payment_intent' => 'pi_other',
                'metadata' => (object) ['user_id' => (string) ($this->guest->id + 999)],
            ]);

        $mock->shouldReceive('retrieveCheckoutSession')
            ->with('cs_test_paid')
            ->once()
            ->andReturn((object) [
                'id' => 'cs_test_paid',
                'payment_status' => 'paid',
                'client_reference_id' => (string) $this->guest->id,
                'payment_intent' => 'pi_test_999',
                'metadata' => (object) ['user_id' => (string) $this->guest->id],
            ]);
    });

    $this->get(route('courses.access.checkout.success', [
        'course' => $this->course->uuid,
        'session_id' => 'cs_test_unpaid',
    ]))
        ->assertRedirect(route('courses.show', $this->course))
        ->assertSessionHas('error')
        ->assertSessionHas('paymentNotice', fn (array $notice): bool => $notice['tone'] === 'warning');

    expect($this->guest->fresh()->has_paid_course_access)->toBeFalse();

    $this->get(route('courses.access.checkout.success', [
        'course' => $this->course->uuid,
        'session_id' => 'cs_test_other_user',
    ]))
        ->assertRedirect(route('courses.show', $this->course))
        ->assertSessionHas('error')
        ->assertSessionHas('paymentNotice', fn (array $notice): bool => $notice['tone'] === 'warning');

    expect($this->guest->fresh()->has_paid_course_access)->toBeFalse();

    $this->get(route('courses.access.checkout.success', [
        'course' => $this->course->uuid,
        'session_id' => 'cs_test_paid',
    ]))
        ->assertRedirect(route('courses.show', $this->course))
        ->assertSessionHas('success')
        ->assertSessionHas('paymentConfirmation', fn (array $confirmation): bool => $confirmation['status'] === 'succeeded'
            && $confirmation['provider'] === 'Stripe'
            && $confirmation['amountLabel'] === '₱499'
            && $confirmation['reference'] === 'pi_test_999');

    $this->guest->refresh();

    expect($this->guest->has_paid_course_access)->toBeTrue()
        ->and($this->guest->course_access_paid_at)->not->toBeNull()
        ->and($this->guest->course_access_payment_reference)->toBe('pi_test_999');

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

    // Grant access via service (same path as Stripe success & webhook).
    app(StripeCourseCheckoutService::class)->grantCourseAccess($this->guest, 'pi_multi_course_1');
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
            ->where('auth.user.course_access_payment_reference', 'pi_multi_course_1'));
});

it('redirects back to course with ?unlock=1 on Stripe cancel', function (): void {
    $this->get(route('courses.access.checkout.cancel', [
        'course' => $this->course->uuid,
    ]))
        ->assertRedirect(route('courses.show', ['course' => $this->course, 'unlock' => 1]))
        ->assertSessionHas('status')
        ->assertSessionHas('paymentNotice', fn (array $notice): bool => $notice['tone'] === 'neutral');
});

it('unlocks course access on valid Stripe webhook signature and is idempotent', function (): void {
    $webhookSecret = 'whsec_test_secret';
    $payload = json_encode([
        'id' => 'evt_test_1',
        'object' => 'event',
        'type' => 'checkout.session.completed',
        'data' => [
            'object' => [
                'id' => 'cs_test_webhook_1',
                'object' => 'checkout.session',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_test_webhook_1',
                'client_reference_id' => (string) $this->guest->id,
                'metadata' => [
                    'user_id' => (string) $this->guest->id,
                    'purpose' => 'course_access',
                ],
            ],
        ],
    ], JSON_THROW_ON_ERROR);

    $timestamp = time();
    $signedPayload = "{$timestamp}.{$payload}";
    $signature = hash_hmac('sha256', $signedPayload, $webhookSecret);
    $header = "t={$timestamp},v1={$signature}";

    // Invalid signature is rejected.
    $this->call(
        'POST',
        route('webhooks.stripe'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=invalid",
        ],
        $payload,
    )->assertStatus(400);

    expect($this->guest->fresh()->has_paid_course_access)->toBeFalse();

    // Valid signature unlocks access.
    $this->call(
        'POST',
        route('webhooks.stripe'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $header,
        ],
        $payload,
    )->assertOk()->assertJson(['received' => true]);

    $this->guest->refresh();
    $firstPaidAt = $this->guest->course_access_paid_at;

    expect($this->guest->has_paid_course_access)->toBeTrue()
        ->and($firstPaidAt)->not->toBeNull()
        ->and($this->guest->course_access_payment_reference)->toBe('pi_test_webhook_1');

    // Replaying the webhook is idempotent and does not overwrite course_access_paid_at.
    $this->travel(5)->minutes();

    $newTimestamp = time();
    $newSignature = hash_hmac('sha256', "{$newTimestamp}.{$payload}", $webhookSecret);

    $this->call(
        'POST',
        route('webhooks.stripe'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$newTimestamp},v1={$newSignature}",
        ],
        $payload,
    )->assertOk()->assertJson(['received' => true]);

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

    app(StripeCourseCheckoutService::class)->grantCourseAccess($this->guest, 'pi_lb_pro_1');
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
