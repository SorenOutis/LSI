<?php

use App\Filament\Pages\WorkspaceBilling;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('purges only non-complimentary locked workspaces past the 37-day window', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $owner = User::factory()->admin()->create();

    $expiredLocked = Workspace::factory()->create([
        'name' => 'Expired Locked',
        'is_complimentary' => false,
        'locked_at' => CarbonImmutable::now()->subDays(38),
        'created_by' => $owner->id,
    ]);
    $expiredLocked->users()->attach($owner->id, ['role' => Workspace::ROLE_OWNER]);

    $withinRetention = Workspace::factory()->create([
        'name' => 'Within Retention',
        'is_complimentary' => false,
        'locked_at' => CarbonImmutable::now()->subDays(30),
        'created_by' => $owner->id,
    ]);

    $complimentary = Workspace::factory()->create([
        'name' => 'Complimentary Old',
        'is_complimentary' => true,
        'locked_at' => CarbonImmutable::now()->subDays(60),
        'created_by' => $owner->id,
    ]);

    $activePaid = Workspace::factory()->create([
        'name' => 'Active Paid',
        'is_complimentary' => false,
        'locked_at' => null,
        'plan_expires_at' => CarbonImmutable::now()->addDays(20),
        'created_by' => $owner->id,
    ]);

    $superAdminWorkspace = Workspace::factory()->create([
        'name' => 'Super Admin WS',
        'is_complimentary' => false,
        'locked_at' => CarbonImmutable::now()->subDays(60),
        'created_by' => $superAdmin->id,
    ]);

    $this->artisan('workspaces:purge-expired-locked --dry-run')
        ->expectsOutputToContain('Dry run: 1 workspace(s) eligible for purge')
        ->assertSuccessful();

    expect(Workspace::query()->find($expiredLocked->id))->not->toBeNull();

    $this->artisan('workspaces:purge-expired-locked')
        ->expectsOutputToContain('Purged 1 expired locked workspace(s).')
        ->assertSuccessful();

    expect(Workspace::query()->find($expiredLocked->id))->toBeNull()
        ->and(Workspace::query()->find($withinRetention->id))->not->toBeNull()
        ->and(Workspace::query()->find($complimentary->id))->not->toBeNull()
        ->and(Workspace::query()->find($activePaid->id))->not->toBeNull()
        ->and(Workspace::query()->find($superAdminWorkspace->id))->not->toBeNull();
});

it('deletes nullOnDelete tenant rows when purging a workspace while preserving payment audit history', function (): void {
    $owner = User::factory()->admin()->create();
    $student = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'name' => 'Purge Leak Check WS',
        'is_complimentary' => false,
        'locked_at' => CarbonImmutable::now()->subDays(40),
        'created_by' => $owner->id,
    ]);
    $workspace->users()->attach($owner->id, ['role' => Workspace::ROLE_OWNER]);
    $owner->forceFill(['current_workspace_id' => $workspace->id])->save();

    $section = Section::factory()->create(['workspace_id' => $workspace->id]);
    $assignment = Assignment::query()->create([
        'workspace_id' => $workspace->id,
        'title' => 'Private Group Assignment',
        'description' => 'Group task inside purged workspace',
    ]);
    $now = CarbonImmutable::now();

    $activityTaskId = DB::table('activity_tasks')->insertGetId([
        'workspace_id' => $workspace->id,
        'section_id' => $section->id,
        'title' => 'School Quiz',
        'term' => 'Midterm',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $assignmentGroupId = DB::table('assignment_groups')->insertGetId([
        'workspace_id' => $workspace->id,
        'assignment_id' => $assignment->id,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $assignmentGroupInviteId = DB::table('assignment_group_invites')->insertGetId([
        'workspace_id' => $workspace->id,
        'assignment_id' => $assignment->id,
        'group_id' => $assignmentGroupId,
        'inviter_id' => $owner->id,
        'invitee_id' => $student->id,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $communityStoryId = DB::table('community_stories')->insertGetId([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'media_url' => 'https://example.test/story.jpg',
        'media_type' => 'image',
        'expires_at' => $now->addDay(),
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $echoPromptId = DB::table('echo_unmatched_prompts')->insertGetId([
        'workspace_id' => $workspace->id,
        'prompt' => 'Private school prompt',
        'normalized_prompt' => 'private school prompt',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $learningMaterialCategoryId = DB::table('learning_material_categories')->insertGetId([
        'workspace_id' => $workspace->id,
        'name' => 'Private Category',
        'slug' => 'private-category-'.$workspace->id,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $learningMaterialId = DB::table('learning_materials')->insertGetId([
        'workspace_id' => $workspace->id,
        'learning_material_category_id' => $learningMaterialCategoryId,
        'title' => 'Private Handout',
        'file_path' => 'materials/private.pdf',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $profileMusicTrackId = DB::table('profile_music_tracks')->insertGetId([
        'workspace_id' => $workspace->id,
        'title' => 'School Theme',
        'artist' => 'School Band',
        'audio_path' => 'music/theme.mp3',
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $studyDeckCategoryId = DB::table('study_deck_categories')->insertGetId([
        'workspace_id' => $workspace->id,
        'name' => 'Private Deck Cat',
        'slug' => 'private-deck-cat-'.$workspace->id,
        'created_at' => $now,
        'updated_at' => $now,
    ]);
    $supportTicketId = DB::table('support_tickets')->insertGetId([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'subject' => 'Private school ticket',
        'message' => 'Confidential support message',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $paymentTx = PaymentTransaction::query()->create([
        'reference' => 'WS-AUDIT-'.$workspace->id,
        'user_id' => $owner->id,
        'workspace_id' => $workspace->id,
        'type' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
        'status' => 'paid',
        'amount_centavos' => 10000,
        'currency' => 'PHP',
        'provider' => 'Polar',
        'description' => 'Audit record',
        'paid_at' => $now->subDays(50),
    ]);

    $this->artisan('workspaces:purge-expired-locked')
        ->expectsOutputToContain('Purged 1 expired locked workspace(s).')
        ->assertSuccessful();

    $insertedRows = [
        'activity_tasks' => $activityTaskId,
        'assignment_group_invites' => $assignmentGroupInviteId,
        'assignment_groups' => $assignmentGroupId,
        'community_stories' => $communityStoryId,
        'echo_unmatched_prompts' => $echoPromptId,
        'learning_materials' => $learningMaterialId,
        'learning_material_categories' => $learningMaterialCategoryId,
        'profile_music_tracks' => $profileMusicTrackId,
        'study_deck_categories' => $studyDeckCategoryId,
        'support_tickets' => $supportTicketId,
    ];

    foreach ($insertedRows as $table => $id) {
        expect(DB::table($table)->where('id', $id)->exists())->toBeFalse("Expected {$table}#{$id} to be deleted with workspace")
            ->and(DB::table($table)->whereNull('workspace_id')->count())->toBe(0, "Expected no orphaned NULL-workspace rows in {$table}");
    }

    expect($owner->fresh()->current_workspace_id)->toBeNull()
        ->and($paymentTx->fresh())->not->toBeNull()
        ->and($paymentTx->fresh()->workspace_id)->toBeNull();
});

it('blocks demo checkout fallback in production when Polar token is blank', function (): void {
    config()->set('services.polar.access_token', '');
    $originalEnv = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $student = User::factory()->create(['has_paid_course_access' => false]);
        $section = Section::factory()->create();
        $student->sections()->attach($section->id);
        $course = Course::factory()->create();
        $certificate = CourseCertificate::factory()->create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'paid_at' => null,
        ]);
        config()->set('services.payments.section_certificate_payment_required', true);

        $this->actingAs($student)
            ->postJson(route('courses.access.checkout'), [
                'payment_method' => 'gcash',
                'billing_name' => 'Test Student',
            ])
            ->assertStatus(503)
            ->assertJsonPath('message', PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE);

        expect($student->fresh()->has_paid_course_access)->toBeFalse();

        $this->actingAs($student)
            ->postJson(route('study.certificates.checkout', ['certificate' => $certificate->uuid]))
            ->assertStatus(503)
            ->assertJsonPath('message', PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE);

        expect($certificate->fresh()->paid_at)->toBeNull();

        $workspace = Workspace::factory()->create(['plan_expires_at' => null]);
        $admin = User::factory()->admin()->create(['current_workspace_id' => $workspace->id]);
        $workspace->users()->attach($admin->id, ['role' => Workspace::ROLE_OWNER]);

        $this->actingAs($admin)
            ->postJson(route('admin.workspace-seats.checkout'), ['months' => 1])
            ->assertStatus(503)
            ->assertJsonPath('message', PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE);

        expect($workspace->fresh()->plan_expires_at)->toBeNull();

        $this->actingAs($admin);
        Livewire::test(WorkspaceBilling::class)
            ->call('startCheckout')
            ->assertSet('showCheckoutModal', false)
            ->call('confirmDemoPayment')
            ->assertNotified('Checkout unavailable');

        expect($workspace->fresh()->plan_expires_at)->toBeNull();
    } finally {
        app()->detectEnvironment(fn (): string => $originalEnv);
    }
});

it('extends plan expiry from the existing future date on early renewal', function (): void {
    $now = CarbonImmutable::parse('2026-12-30 12:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);

    try {
        $workspace = Workspace::factory()->create([
            'plan_expires_at' => $now->addDays(15),
        ]);
        $admin = User::factory()->admin()->create(['current_workspace_id' => $workspace->id]);

        app(PolarCheckoutService::class)->grantWorkspaceSeatPlan(
            $workspace,
            $admin,
            'WS-EARLY-1',
            2,
            'monthly',
            10000,
            'Polar',
            1,
        );

        $expected = $now->addDays(15)->addMonth();
        expect($workspace->fresh()->plan_expires_at?->equalTo($expected))->toBeTrue();
    } finally {
        CarbonImmutable::setTestNow();
    }
});

it('recomputes stacked workspace expiry accurately when refunding an older, middle, or newer seat payment', function (): void {
    try {
        $service = app(PolarCheckoutService::class);
        $admin = User::factory()->admin()->create();

        // Case 1: 2-payment stack — refund older payment (Jan 1 + Jan 15 => Mar 1; refund Jan 1 => Feb 15, NOT Mar 1)
        $ws1 = Workspace::factory()->create(['plan_expires_at' => null, 'locked_at' => null]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC'));
        $tx1 = $service->grantWorkspaceSeatPlan($ws1, $admin, 'WS-OLD-1', 2, 'monthly', 10000, 'Demo Checkout', 1);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-15 12:00:00', 'UTC'));
        $tx2 = $service->grantWorkspaceSeatPlan($ws1->fresh(), $admin, 'WS-NEW-2', 3, 'monthly', 15000, 'Demo Checkout', 1);

        expect($ws1->fresh()->plan_expires_at?->equalTo(CarbonImmutable::parse('2027-03-01 12:00:00', 'UTC')))->toBeTrue();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-16 12:00:00', 'UTC'));
        $service->refundTransaction($tx1, 'duplicate', 'Old duplicate refunded');

        $afterOlderRefund = $ws1->fresh();
        expect($afterOlderRefund->locked_at)->toBeNull()
            ->and($afterOlderRefund->plan_expires_at?->equalTo(CarbonImmutable::parse('2027-02-15 12:00:00', 'UTC')))->toBeTrue()
            ->and($afterOlderRefund->last_payment_reference)->toBe('WS-NEW-2')
            ->and($afterOlderRefund->paid_seats)->toBe(3)
            ->and($tx1->fresh()->status)->toBe('refunded');

        $service->refundTransaction($tx2, 'customer_request', 'Latest payment refunded');

        $afterBothRefunded = $ws1->fresh();
        expect($afterBothRefunded->locked_at)->not->toBeNull()
            ->and($afterBothRefunded->hasActivePaidPlan())->toBeFalse();

        // Case 2: 3-payment stack — refund middle payment (Jan 1 + Jan 10 + Jan 20 => Apr 1; refund Jan 10 => Mar 1)
        $ws2 = Workspace::factory()->create(['plan_expires_at' => null, 'locked_at' => null]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC'));
        $service->grantWorkspaceSeatPlan($ws2, $admin, 'WS-M1', 2, 'monthly', 10000, 'Demo Checkout', 1);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-10 12:00:00', 'UTC'));
        $middleTx = $service->grantWorkspaceSeatPlan($ws2->fresh(), $admin, 'WS-M2', 2, 'monthly', 10000, 'Demo Checkout', 1);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-20 12:00:00', 'UTC'));
        $service->grantWorkspaceSeatPlan($ws2->fresh(), $admin, 'WS-M3', 4, 'monthly', 20000, 'Demo Checkout', 1);

        expect($ws2->fresh()->plan_expires_at?->equalTo(CarbonImmutable::parse('2027-04-01 12:00:00', 'UTC')))->toBeTrue();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-21 12:00:00', 'UTC'));
        $service->refundTransaction($middleTx, 'duplicate', 'Middle payment refunded');

        $afterMiddleRefund = $ws2->fresh();
        expect($afterMiddleRefund->locked_at)->toBeNull()
            ->and($afterMiddleRefund->plan_expires_at?->equalTo(CarbonImmutable::parse('2027-03-01 12:00:00', 'UTC')))->toBeTrue()
            ->and($afterMiddleRefund->last_payment_reference)->toBe('WS-M3')
            ->and($afterMiddleRefund->paid_seats)->toBe(4);

        // Case 3: 2-payment stack — refund newer payment (Jan 1 + Jan 15 => refund Jan 15 => Feb 1)
        $ws3 = Workspace::factory()->create(['plan_expires_at' => null, 'locked_at' => null]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC'));
        $service->grantWorkspaceSeatPlan($ws3, $admin, 'WS-FIRST', 2, 'monthly', 10000, 'Demo Checkout', 1);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-15 12:00:00', 'UTC'));
        $newerTx = $service->grantWorkspaceSeatPlan($ws3->fresh(), $admin, 'WS-SECOND', 5, 'monthly', 25000, 'Demo Checkout', 1);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-01-16 12:00:00', 'UTC'));
        $service->refundTransaction($newerTx, 'customer_request', 'Newer payment refunded');

        $afterNewerRefund = $ws3->fresh();
        expect($afterNewerRefund->locked_at)->toBeNull()
            ->and($afterNewerRefund->plan_expires_at?->equalTo(CarbonImmutable::parse('2027-02-01 12:00:00', 'UTC')))->toBeTrue()
            ->and($afterNewerRefund->last_payment_reference)->toBe('WS-FIRST')
            ->and($afterNewerRefund->paid_seats)->toBe(2);
    } finally {
        CarbonImmutable::setTestNow();
    }
});
