<?php

use App\Filament\Resources\CommunityFeatured\CommunityProfileFeaturedResource;
use App\Filament\Widgets\WorkspacePricingWidget;
use App\Models\Announcement;
use App\Models\CommunityPost;
use App\Models\CommunityProfileFeatured;
use App\Models\Course;
use App\Models\Exam;
use App\Models\PaymentTransaction;
use App\Models\Section;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CourseCatalogService;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('enforces the exact workspace admin allow-list and blocks all super-admin-only pages and resources', function (): void {
    $workspace = Workspace::factory()->create(['trial_ends_at' => now()->addDays(14)]);
    $wsAdmin = User::factory()->admin()->create();
    $workspace->users()->attach($wsAdmin->id, ['role' => Workspace::ROLE_OWNER]);
    $wsAdmin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $this->actingAs($wsAdmin);

    $allowedUrls = [
        '/admin',
        '/admin/exams',
        '/admin/exam-submissions',
        '/admin/assignments',
        '/admin/activity-tasks',
        '/admin/grading-sheet-workspace',
        '/admin/grades',
        '/admin/ai-chat',
        '/admin/announcements',
        '/admin/support-tickets',
        '/admin/community-posts',
        '/admin/community-stories',
        '/admin/community-featured',
        '/admin/leaderboards',
        '/admin/sections',
        '/admin/users',
    ];

    foreach ($allowedUrls as $url) {
        $this->get($url)->assertSuccessful();
    }

    $blockedUrls = [
        // Academics (Super Admin only)
        '/admin/courses',
        '/admin/learning-materials',
        '/admin/learning-material-categories',
        '/admin/study-decks',
        '/admin/study-deck-categories',
        '/admin/course-certificates',
        '/admin/student-course-progress',
        // Non-Echo AI Studio
        '/admin/ai-question-drafts',
        '/admin/ai-essay-feedback-drafts',
        '/admin/echo-unmatched-prompts',
        '/admin/platform-ai-bots',
        '/admin/ai-daily-reports',
        '/admin/platform-graph',
        '/admin/ai-usage-dashboard',
        // Community extras
        '/admin/ngl-messages',
        '/admin/community-invites',
        '/admin/community-settings',
        // Gamification shop
        '/admin/seasons',
        '/admin/badges',
        '/admin/rewards',
        '/admin/merches',
        '/admin/profile-music-tracks',
        // Administration, Billing, System
        '/admin/admins',
        '/admin/workspaces',
        '/admin/payments-sales',
        '/admin/vouchers',
        '/admin/pricing-settings',
        '/admin/ai-settings',
        '/admin/student-page-controls',
        '/admin/queue-monitors',
    ];

    foreach ($blockedUrls as $url) {
        $this->get($url)->assertForbidden();
    }
});

it('strictly isolates tenant data between workspace admins and super admin', function (): void {
    $wsA = Workspace::factory()->create(['name' => 'School A', 'trial_ends_at' => now()->addDays(14)]);
    $wsB = Workspace::factory()->create(['name' => 'School B', 'trial_ends_at' => now()->addDays(14)]);

    $adminA = User::factory()->admin()->create();
    $wsA->users()->attach($adminA->id, ['role' => Workspace::ROLE_OWNER]);
    $adminA->forceFill(['current_workspace_id' => $wsA->id])->save();

    $adminB = User::factory()->admin()->create();
    $wsB->users()->attach($adminB->id, ['role' => Workspace::ROLE_OWNER]);
    $adminB->forceFill(['current_workspace_id' => $wsB->id])->save();

    $studentA = User::factory()->create(['name' => 'Student Alpha', 'current_workspace_id' => $wsA->id]);
    $wsA->users()->attach($studentA->id, ['role' => Workspace::ROLE_STUDENT]);

    $studentB = User::factory()->create(['name' => 'Student Beta', 'current_workspace_id' => $wsB->id]);
    $wsB->users()->attach($studentB->id, ['role' => Workspace::ROLE_STUDENT]);

    $sectionA = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'admin_id' => $adminA->id,
        'name' => 'Alpha Section 1',
        'join_code' => Section::generateUniqueJoinCode(),
    ]);
    $sectionB = Section::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'admin_id' => $adminB->id,
        'name' => 'Beta Section 9',
        'join_code' => Section::generateUniqueJoinCode(),
    ]);

    Exam::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'admin_id' => $adminA->id,
        'title' => 'Alpha Private Exam',
        'exam_date' => now()->addWeek()->toDateString(),
        'duration_minutes' => 30,
        'status' => 'draft',
    ]);
    Exam::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'admin_id' => $adminB->id,
        'title' => 'Beta Secret Exam',
        'exam_date' => now()->addWeek()->toDateString(),
        'duration_minutes' => 30,
        'status' => 'draft',
    ]);

    Announcement::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'admin_id' => $adminA->id,
        'title' => 'Alpha Notice',
        'description' => 'Only for A',
        'is_active' => true,
    ]);
    Announcement::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'admin_id' => $adminB->id,
        'title' => 'Beta Secret Notice',
        'description' => 'Only for B',
        'is_active' => true,
    ]);

    SupportTicket::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'user_id' => $studentA->id,
        'subject' => 'Alpha Help Request',
        'message' => 'Need help',
        'status' => 'open',
    ]);
    SupportTicket::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'user_id' => $studentB->id,
        'subject' => 'Beta Private Ticket',
        'message' => 'Need help',
        'status' => 'open',
    ]);

    CommunityPost::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'user_id' => $studentA->id,
        'content' => 'Alpha Lounge Post',
    ]);
    CommunityPost::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'user_id' => $studentB->id,
        'content' => 'Beta Private Lounge Post',
    ]);

    $featuredA = CommunityProfileFeatured::query()->create([
        'user_id' => $studentA->id,
        'media_url' => 'featured/a.jpg',
        'media_type' => 'image',
        'title' => 'Alpha Highlight',
    ]);
    $featuredB = CommunityProfileFeatured::query()->create([
        'user_id' => $studentB->id,
        'media_url' => 'featured/b.jpg',
        'media_type' => 'image',
        'title' => 'Beta Secret Highlight',
    ]);

    $this->actingAs($adminA);
    app(WorkspaceContext::class)->set($wsA->id);

    expect(Section::query()->pluck('id')->all())->toBe([$sectionA->id])
        ->and(Exam::query()->pluck('title')->all())->toBe(['Alpha Private Exam'])
        ->and(Announcement::query()->pluck('title')->all())->toBe(['Alpha Notice'])
        ->and(SupportTicket::query()->pluck('subject')->all())->toBe(['Alpha Help Request'])
        ->and(CommunityPost::query()->pluck('content')->all())->toBe(['Alpha Lounge Post'])
        ->and(CommunityProfileFeaturedResource::getEloquentQuery()->pluck('id')->all())->toBe([$featuredA->id])
        ->and(CommunityProfileFeaturedResource::getEloquentQuery()->pluck('id')->all())->not->toContain($featuredB->id)
        ->and(Section::query()->pluck('id')->all())->not->toContain($sectionB->id);
});

it('displays super admin courses globally by default and hides non-global courses from other workspaces', function (): void {
    $superWs = Workspace::factory()->create(['name' => 'Super Platform']);
    $otherWs = Workspace::factory()->create(['name' => 'Other School']);

    $student = User::factory()->create(['current_workspace_id' => $otherWs->id]);
    $otherWs->users()->attach($student->id, ['role' => Workspace::ROLE_STUDENT]);

    $globalCourse = Course::withoutGlobalScope('workspace')->create([
        'workspace_id' => $superWs->id,
        'name' => 'Global AI Track',
        'is_published' => true,
        'is_global' => true,
    ]);

    $privateCourse = Course::withoutGlobalScope('workspace')->create([
        'workspace_id' => $superWs->id,
        'name' => 'Super Private Track',
        'is_published' => true,
        'is_global' => false,
    ]);

    app(WorkspaceContext::class)->set($otherWs->id);
    $visibleIds = app(CourseCatalogService::class)->visibleCourseIds($student);

    expect($visibleIds)->toContain($globalCourse->id)
        ->and($visibleIds)->not->toContain($privateCourse->id);
});

it('reopens the latest workspace seat receipt with PDF download button on WorkspacePricingWidget', function (): void {
    $workspace = Workspace::factory()->create([
        'name' => 'Receipt School',
        'paid_seats' => 3,
        'billing_cycle' => 'semester',
        'plan_paid_at' => now(),
        'plan_expires_at' => now()->addMonths(6),
    ]);
    $admin = User::factory()->admin()->create(['email' => 'principal@receipt.edu']);
    $workspace->users()->attach($admin->id, ['role' => Workspace::ROLE_OWNER]);
    $admin->forceFill(['current_workspace_id' => $workspace->id])->save();

    PaymentTransaction::query()->create([
        'user_id' => $admin->id,
        'workspace_id' => $workspace->id,
        'type' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
        'status' => 'paid',
        'amount_centavos' => 59700,
        'currency' => 'PHP',
        'provider' => 'Stripe',
        'reference' => 'pi_ws_receipt_check',
        'description' => 'Workspace Seats · Per Semester — Receipt School',
        'meta' => ['seats' => 3, 'cycle' => 'semester'],
        'paid_at' => now(),
    ]);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($workspace->id);

    Livewire::test(WorkspacePricingWidget::class)
        ->assertSee('View Receipt')
        ->call('openLastReceipt')
        ->assertSee('Official Payment Receipt')
        ->assertSee('pi_ws_receipt_check')
        ->assertSee('Download PDF Receipt')
        ->assertSee('principal@receipt.edu');
});
