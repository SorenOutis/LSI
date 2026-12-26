<?php

use App\Filament\Pages\AdminAiChat;
use App\Filament\Pages\AdsenseSettings;
use App\Filament\Pages\AiDailyReports;
use App\Filament\Pages\AiSettings;
use App\Filament\Pages\AiUsageDashboard;
use App\Filament\Pages\BackupRestore;
use App\Filament\Pages\CommunityInvites;
use App\Filament\Pages\GradingSheetWorkspace;
use App\Filament\Pages\Leaderboards;
use App\Filament\Pages\LoungeSettings;
use App\Filament\Pages\MaintenanceSettings;
use App\Filament\Pages\PaymentsSales;
use App\Filament\Pages\PlatformGraph;
use App\Filament\Pages\PricingSettings;
use App\Filament\Pages\SeasonalThemeSettings;
use App\Filament\Pages\StudentPageControls;
use App\Filament\Pages\WorkspaceOverview;
use App\Filament\Resources\ActivityTasks\ActivityTaskResource;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\AiEssayFeedbackDrafts\AiEssayFeedbackDraftResource;
use App\Filament\Resources\AiQuestionDrafts\AiQuestionDraftResource;
use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Filament\Resources\AnonymousMessages\AnonymousMessageResource;
use App\Filament\Resources\Assignments\AssignmentResource;
use App\Filament\Resources\Badges\BadgeResource;
use App\Filament\Resources\CommunityFeatured\CommunityProfileFeaturedResource;
use App\Filament\Resources\CommunityPosts\CommunityPostResource;
use App\Filament\Resources\CommunityStories\CommunityStoryResource;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\ExamSubmissions\ExamSubmissionResource;
use App\Filament\Resources\Grades\GradeResource;
use App\Filament\Resources\LearningMaterialCategories\LearningMaterialCategoryResource;
use App\Filament\Resources\LearningMaterials\LearningMaterialResource;
use App\Filament\Resources\Merches\MerchResource;
use App\Filament\Resources\PlatformAiBots\PlatformAiBotResource;
use App\Filament\Resources\ProfileMusicTracks\ProfileMusicTrackResource;
use App\Filament\Resources\Rewards\RewardResource;
use App\Filament\Resources\Seasons\SeasonResource;
use App\Filament\Resources\Sections\SectionResource;
use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Vouchers\VoucherResource;
use App\Filament\Resources\Workspaces\WorkspaceResource;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;

it('registers organized navigation groups with low-frequency groups collapsed by default', function () {
    $groups = Filament::getPanel('admin')->getNavigationGroups();

    $labels = [];
    $collapsed = [];

    foreach ($groups as $group) {
        if ($group instanceof NavigationGroup) {
            $labels[] = $group->getLabel();
            $collapsed[$group->getLabel()] = $group->isCollapsed();
        } else {
            $labels[] = (string) $group;
        }
    }

    expect($labels)->toBe([
        'Academics',
        'Assessments & Grading',
        'AI Studio',
        'Community',
        'Gamification & Shop',
        'Billing & Revenue',
        'Administration',
        'System',
        'Games',
    ])
        ->and($collapsed['Games'] ?? false)->toBeTrue()
        ->and($collapsed['System'] ?? false)->toBeTrue()
        ->and($collapsed['Academics'] ?? true)->toBeFalse()
        ->and($collapsed['Assessments & Grading'] ?? true)->toBeFalse();
});

it('assigns non-colliding groups and sort positions across every admin sidebar item', function () {
    $expected = [
        'Academics' => [
            CourseResource::class => 1,
            LearningMaterialResource::class => 2,
            LearningMaterialCategoryResource::class => 3,
            StudyDeckResource::class => 4,
        ],
        'Assessments & Grading' => [
            ExamResource::class => 1,
            ExamSubmissionResource::class => 2,
            AssignmentResource::class => 3,
            ActivityTaskResource::class => 4,
            GradingSheetWorkspace::class => 5,
            GradeResource::class => 6,
        ],
        'AI Studio' => [
            AdminAiChat::class => 1,
            PlatformAiBotResource::class => 2,
            AiQuestionDraftResource::class => 4,
            AiEssayFeedbackDraftResource::class => 5,
            AiDailyReports::class => 6,
            PlatformGraph::class => 7,
            AiUsageDashboard::class => 8,
        ],
        'Community' => [
            AnnouncementResource::class => 1,
            SupportTicketResource::class => 2,
            AnonymousMessageResource::class => 3,
            CommunityPostResource::class => 4,
            CommunityStoryResource::class => 5,
            CommunityProfileFeaturedResource::class => 6,
            CommunityInvites::class => 7,
            LoungeSettings::class => 8,
        ],
        'Gamification & Shop' => [
            SeasonResource::class => 1,
            Leaderboards::class => 2,
            BadgeResource::class => 3,
            RewardResource::class => 4,
            MerchResource::class => 5,
            ProfileMusicTrackResource::class => 6,
        ],
        'Billing & Revenue' => [
            PaymentsSales::class => 1,
            VoucherResource::class => 2,
            PricingSettings::class => 3,
        ],
        'Administration' => [
            SectionResource::class => 1,
            UserResource::class => 2,
            AdminResource::class => 3,
            WorkspaceOverview::class => 4,
            WorkspaceResource::class => 5,
        ],
        'System' => [
            AiSettings::class => 1,
            StudentPageControls::class => 2,
            SeasonalThemeSettings::class => 3,
            MaintenanceSettings::class => 4,
            AdsenseSettings::class => 6,
            BackupRestore::class => 7,
        ],
    ];

    foreach ($expected as $groupName => $items) {
        $seenSorts = [];
        foreach ($items as $class => $expectedSort) {
            expect($class::getNavigationGroup())->toBe($groupName)
                ->and($class::getNavigationSort())->toBe($expectedSort);
            expect($seenSorts)->not->toContain($expectedSort);
            $seenSorts[] = $expectedSort;
        }
    }

    expect(config('filament-jobs-monitor.resources.navigation_group'))->toBe('System')
        ->and(config('filament-jobs-monitor.resources.navigation_sort'))->toBe(5);
});

it('renders the organized navigation groups on the admin dashboard sidebar', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $response = $this->get('/admin');
    $response->assertSuccessful()
        ->assertSee('Academics')
        ->assertSee('Assessments & Grading')
        ->assertSee('AI Studio')
        ->assertSee('Community')
        ->assertSee('Gamification & Shop')
        ->assertSee('Games')
        ->assertSee('Administration')
        ->assertSee('System');
});
