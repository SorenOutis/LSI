<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\ActivityHubController;
use App\Http\Controllers\Admin\ExamAnswerReportController;
use App\Http\Controllers\Admin\ExamSubmissionController;
use App\Http\Controllers\Admin\GraphifyController;
use App\Http\Controllers\AiAppManifestController;
use App\Http\Controllers\AiReportDownloadController;
use App\Http\Controllers\AnonymousMessageController;
use App\Http\Controllers\Api\BonusClaimController;
use App\Http\Controllers\Api\ClaimXpController;
use App\Http\Controllers\Api\DashboardExamsController;
use App\Http\Controllers\Api\LeaderboardController;
use App\Http\Controllers\Api\LeaderboardToggleBlurController;
use App\Http\Controllers\Api\MaintenanceStatusController;
use App\Http\Controllers\Api\StreakRestoreController;
use App\Http\Controllers\Api\XpHistoryController;
use App\Http\Controllers\Api\YearWrapController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AssignmentGroupController;
use App\Http\Controllers\AssignmentInviteController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CertificateReleaseCheckoutController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ChatHistoryController;
use App\Http\Controllers\CommunityAppManifestController;
use App\Http\Controllers\CommunityCommentController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\CommunityInviteController;
use App\Http\Controllers\CommunityPostController;
use App\Http\Controllers\CommunityProfileFeaturedController;
use App\Http\Controllers\CommunityStoryController;
use App\Http\Controllers\CookiePolicyController;
use App\Http\Controllers\CourseAccessCheckoutController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\CspReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EducatorOnboardingController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\FaviconController;
use App\Http\Controllers\Games\GamesController;
use App\Http\Controllers\Games\TowerDefenseController;
use App\Http\Controllers\GradeController;
use App\Http\Controllers\HowItWorksController;
use App\Http\Controllers\LeaderboardController as LeaderboardPageController;
use App\Http\Controllers\LeaveImpersonationController;
use App\Http\Controllers\LibraryHubController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PendingAiActionController;
use App\Http\Controllers\PolarWebhookController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\ProfileKudoController;
use App\Http\Controllers\ProfileMusicStreamController;
use App\Http\Controllers\PublicProfileController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\ShsCourseOptInController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\StudyCertificateController;
use App\Http\Controllers\StudyController;
use App\Http\Controllers\StudyPracticeController;
use App\Http\Controllers\StudySetupController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\TermsController;
use App\Http\Controllers\UserFollowController;
use App\Http\Controllers\VoucherPreviewController;
use App\Http\Controllers\WelcomeController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceSeatCheckoutController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// ─── Public routes ────────────────────────────────────────────────────────

Route::get('/', WelcomeController::class)->name('home');
Route::get('/about', AboutController::class)->name('about');
Route::get('/shop', ShopController::class)->name('shop');
Route::get('/how-it-works', HowItWorksController::class)->name('how-it-works');
Route::get('/privacy', PrivacyPolicyController::class)->name('privacy');
Route::get('/terms', TermsController::class)->name('terms');
Route::get('/cookies', CookiePolicyController::class)->name('cookies');
Route::get('/educator/onboarding', [EducatorOnboardingController::class, 'show'])->name('educator.onboarding');
Route::post('/educator/onboarding/request', [EducatorOnboardingController::class, 'requestAccess'])
    ->middleware('throttle:6,1')
    ->name('educator.onboarding.request');
Route::post('/educator/onboarding', [EducatorOnboardingController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('educator.onboarding.store');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/assessment-to-next-lesson', [BlogController::class, 'pillar'])->name('blog.pillar');
Route::get('/blog/{slug}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/certificate/{uuid}', [StudyCertificateController::class, 'publicShow'])
    ->middleware('throttle:60,1')
    ->name('certificate.public');
Route::get('/certificates/verify/{code}', [StudyCertificateController::class, 'verify'])
    ->middleware('throttle:60,1')
    ->name('certificates.verify');

// ─── Social login (Google / GitHub) ───────────────────────────────────────
// Plain GET redirects: OAuth needs real browser navigation, not Inertia visits.
// Not restricted to guests — an authenticated visit links the provider to the
// account that is already signed in.

Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])
    ->whereIn('provider', ['google', 'github'])
    ->middleware('throttle:10,1')
    ->name('social.redirect');

Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])
    ->whereIn('provider', ['google', 'github'])
    ->middleware('throttle:10,1')
    ->name('social.callback');

// ─── Community Lounge Invites ──────────────────────────────────────────────
Route::get('community/join/{token}', [CommunityInviteController::class, 'accept'])
    ->middleware('student.page:community')
    ->name('community.join');

// ─── Crawler-facing routes ────────────────────────────────────────────────

Route::get('/robots.txt', RobotsController::class);
Route::get('/sitemap.xml', SitemapController::class);
Route::post('/csp/report', CspReportController::class)
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->middleware('throttle:csp-reports')
    ->name('csp.report');
Route::post('webhooks/polar', PolarWebhookController::class)
    ->name('webhooks.polar');
Route::post('webhooks/stripe', StripeWebhookController::class)
    ->name('webhooks.stripe');

// ─── Branding ───────────────────────────────────────────────────────────────

// Serves the uploaded school logo as the site favicon (falling back to the
// bundled /favicon.ico when no logo is set).
Route::get('/favicon.png', FaviconController::class)->name('favicon');

// Echo AI PWA manifest with the school accent color applied. The static
// public/ai-assistant.webmanifest remains the source of truth for
// name/scope/icons; this only overrides theme/background colors.
Route::get('/echo-ai.webmanifest', AiAppManifestController::class)->name('ai-app-manifest');

// Community Lounge student PWA manifest (school-branded name and icons).
Route::get('/community.webmanifest', CommunityAppManifestController::class)->name('community-app-manifest');

// Streams approved profile music with full CORS headers so Web Audio
// AnalyserNode can read real frequency amplitudes with 0 CORS errors.
Route::get('profile-music/{track}/stream', [ProfileMusicStreamController::class, 'stream'])
    ->name('profile-music.stream');

// Polled by the Maintenance page (every 30s) so students are brought back
// automatically when maintenance turns off. Public on purpose: logged-out
// students stare at the maintenance screen too. Stays reachable during
// maintenance via the EnsurePlatformMaintenance allowlist.
Route::get('api/maintenance-status', MaintenanceStatusController::class)
    ->middleware('throttle:60,1')
    ->name('api.maintenance-status');

// ─── Authenticated routes ─────────────────────────────────────────────────

Route::middleware(['auth', 'verified', 'banned.redirect'])->group(function () {
    Route::get('grades', [GradeController::class, 'index'])
        ->middleware('student.page:grades')
        ->name('grades');
    Route::get('api/grades', [GradeController::class, 'apiIndex'])
        ->middleware('student.page:grades')
        ->name('api.grades');

    Route::get('dashboard', DashboardController::class)
        ->middleware('student.page:dashboard')
        ->name('dashboard');

    Route::get('community', [CommunityController::class, 'index'])
        ->middleware('student.page:community')
        ->name('community.index');
    Route::post('community/section', [CommunityController::class, 'selectSection'])
        ->middleware('student.page:community')
        ->name('community.section.select');
    Route::post('community/join-by-code', [CommunityInviteController::class, 'joinByCode'])
        ->middleware('student.page:community')
        ->name('community.join-by-code');
    Route::get('community/presence', [CommunityController::class, 'presence'])
        ->middleware('student.page:community')
        ->name('community.presence');
    Route::get('community/users/{user:public_id}/preview', [CommunityController::class, 'userPreview'])
        ->middleware('student.page:community')
        ->name('community.users.preview');
    Route::get('community/u/{user:public_id}', [CommunityController::class, 'userProfile'])
        ->middleware('student.page:community')
        ->name('community.users.show');
    Route::post('community/posts', [CommunityPostController::class, 'store'])
        ->middleware('student.page:community')
        ->name('community.posts.store');
    Route::post('community/posts/{post}/like', [CommunityPostController::class, 'toggleLike'])
        ->middleware('student.page:community')
        ->name('community.posts.like');
    Route::post('community/media/{media}/like', [CommunityPostController::class, 'toggleMediaLike'])
        ->middleware('student.page:community')
        ->name('community.media.like');
    Route::post('community/posts/{post}/bookmark', [CommunityPostController::class, 'toggleBookmark'])
        ->middleware('student.page:community')
        ->name('community.posts.bookmark');
    Route::post('community/posts/{post}/hide', [CommunityPostController::class, 'toggleHide'])
        ->middleware('student.page:community')
        ->name('community.posts.hide');
    Route::match(['put', 'patch'], 'community/posts/{post}', [CommunityPostController::class, 'update'])
        ->middleware('student.page:community')
        ->name('community.posts.update');
    Route::delete('community/posts/{post}', [CommunityPostController::class, 'destroy'])
        ->middleware('student.page:community')
        ->name('community.posts.destroy');
    Route::post('community/posts/{post}/comments', [CommunityCommentController::class, 'store'])
        ->middleware('student.page:community')
        ->name('community.posts.comments.store');
    Route::post('community/comments/{comment}/like', [CommunityCommentController::class, 'toggleLike'])
        ->middleware('student.page:community')
        ->name('community.comments.like');
    Route::match(['put', 'patch'], 'community/comments/{comment}', [CommunityCommentController::class, 'update'])
        ->middleware('student.page:community')
        ->name('community.comments.update');
    Route::delete('community/comments/{comment}', [CommunityCommentController::class, 'destroy'])
        ->middleware('student.page:community')
        ->name('community.comments.destroy');
    Route::post('community/stories', [CommunityStoryController::class, 'store'])
        ->middleware('student.page:community')
        ->name('community.stories.store');
    Route::get('community/stories/archive', [CommunityStoryController::class, 'archive'])
        ->middleware('student.page:community')
        ->name('community.stories.archive');
    Route::post('community/stories/{story}/view', [CommunityStoryController::class, 'view'])
        ->middleware('student.page:community')
        ->name('community.stories.view');
    Route::post('community/stories/{story}/reactions', [CommunityStoryController::class, 'react'])
        ->middleware('student.page:community')
        ->name('community.stories.react');
    Route::delete('community/stories/{story}', [CommunityStoryController::class, 'destroy'])
        ->middleware('student.page:community')
        ->name('community.stories.destroy');
    Route::post('community/profile/featured', [CommunityProfileFeaturedController::class, 'store'])
        ->middleware('student.page:community')
        ->name('community.profile.featured.store');
    Route::delete('community/profile/featured/{featured}', [CommunityProfileFeaturedController::class, 'destroy'])
        ->middleware('student.page:community')
        ->name('community.profile.featured.destroy');

    Route::get('calendar', CalendarController::class)
        ->middleware('student.page:calendar')
        ->name('calendar');

    Route::get('impersonation/leave', LeaveImpersonationController::class);

    Route::get('leaderboard', LeaderboardPageController::class)
        ->middleware('student.page:leaderboard')
        ->name('leaderboard');

    Route::post('workspaces/{workspace:public_id}/activate', [WorkspaceController::class, 'activate'])
        ->name('workspaces.activate');
    Route::post('workspaces/{workspace:public_id}/inspect', [WorkspaceController::class, 'inspect'])
        ->name('workspaces.inspect');
    Route::delete('workspaces/inspection', [WorkspaceController::class, 'stopInspecting'])
        ->name('workspaces.inspection.stop');

    // Onboarding tours: recorded on the account so a finished/skipped tour
    // never replays, on any device.
    Route::post('dashboard/shs-courses', ShsCourseOptInController::class)
        ->middleware('throttle:20,1')
        ->name('dashboard.shs-courses.store');
    Route::post('onboarding/{tour}', [OnboardingController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('onboarding.store');
    Route::delete('onboarding/{tour}', [OnboardingController::class, 'destroy'])
        ->middleware('throttle:30,1')
        ->name('onboarding.destroy');

    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

    Route::get('u/{user:public_id}', [PublicProfileController::class, 'show'])->name('users.show');
    Route::post('u/{user:public_id}/follow', [UserFollowController::class, 'store'])->name('users.follow');
    Route::delete('u/{user:public_id}/follow', [UserFollowController::class, 'destroy'])->name('users.unfollow');
    Route::post('u/{user:public_id}/kudos', [ProfileKudoController::class, 'store'])->name('users.kudos');
    Route::get('users/{user:public_id}/xp-history', XpHistoryController::class)->name('users.xp-history');
    Route::patch('profile/section', [ProfileController::class, 'updateSection'])->name('profile.section.update');
    Route::post('sections/join-by-code', [ProfileController::class, 'joinByCode'])->name('sections.join-by-code');
    Route::post('sections/{section}/verify-password', [ProfileController::class, 'verifySectionPassword'])->name('sections.verify-password');

    Route::post('api/leaderboard/toggle-blur', LeaderboardToggleBlurController::class)
        ->middleware(['auth', 'verified'])
        ->name('api.leaderboard.toggle-blur');

    Route::get('assignments', [AssignmentController::class, 'index'])->middleware('student.page:assignments')->name('assignments.index');
    Route::post('assignments/{assignment}/submit', [AssignmentController::class, 'store'])->middleware('student.page:assignments')->name('assignments.submit');

    // Student-formed groups for group activities (shared submission).
    Route::get('assignments/{assignment}/groups/candidates', [AssignmentGroupController::class, 'candidates'])->middleware('student.page:assignments')->name('assignments.groups.candidates');
    Route::delete('assignments/{assignment}/groups/members/{user}', [AssignmentGroupController::class, 'removeMember'])->middleware('student.page:assignments')->name('assignments.groups.members.destroy');
    Route::post('assignments/{assignment}/invites', [AssignmentInviteController::class, 'store'])->middleware('student.page:assignments')->name('assignments.invites.store');
    Route::post('assignments/{assignment}/invites/{invite}/respond', [AssignmentInviteController::class, 'respond'])->middleware('student.page:assignments')->name('assignments.invites.respond');
    Route::delete('assignments/{assignment}/invites/{invite}', [AssignmentInviteController::class, 'destroy'])->middleware('student.page:assignments')->name('assignments.invites.destroy');
    Route::post('assignments/{assignment}/feedback-seen', [AssignmentController::class, 'markFeedbackSeen'])->middleware('student.page:assignments')->name('assignments.feedback.seen');

    // Activity Hub — focused exam workspace.
    Route::get('activities', [ActivityHubController::class, 'index'])->middleware('student.page:exams')->name('activities.index');
    Route::get('api/activities', [ActivityHubController::class, 'listing'])->middleware('student.page:exams')->name('activities.listing');

    // Legacy /exams route kept for backward compat — now serves the same hub
    Route::get('exams', [ActivityHubController::class, 'index'])->middleware('student.page:exams')->name('exams.index');
    Route::get('api/exams', [ExamController::class, 'listing'])->middleware('student.page:exams')->name('exams.listing');
    Route::get('exams/{exam}/review', [ExamController::class, 'review'])->middleware('student.page:exams')->name('exams.review');
    Route::get('exams/{exam}', [ExamController::class, 'show'])->middleware('student.page:exams')->name('exams.show');
    Route::post('exams/pre-warm-ai', [ExamController::class, 'preWarmAI'])->middleware('student.page:exams')->name('exams.preWarmAI');
    Route::post('exams/{exam}/monitor-progress', [ExamController::class, 'monitorProgress'])->middleware(['student.page:exams', 'throttle:exams.progress'])->name('exams.monitorProgress');
    // ℹ️ Scope binding via explicit controller check rather than
    // ->scopeBindings(), because the route parameter `{examPart}` does not
    // match the relationship name (`parts`) and Laravel's automatic scoping
    // would call the non-existent method Exam::examParts().
    Route::post('exams/{exam}/parts/{examPart}/start', [ExamController::class, 'startPart'])
        ->middleware(['student.page:exams', 'throttle:exams.start'])
        ->name('exams.startPart');
    Route::put('exams/{exam}/parts/{examPart}/answers', [ExamController::class, 'saveAnswers'])
        ->middleware(['student.page:exams', 'throttle:exams.answers'])
        ->name('exams.saveAnswers');
    Route::post('exams/{exam}/parts/{examPart}/submit', [ExamController::class, 'submitPart'])
        ->middleware(['student.page:exams', 'throttle:exams.submit'])
        ->name('exams.submitPart');
    Route::get('exams/{exam}/parts/{examPart}/status', [ExamController::class, 'partStatus'])
        ->middleware(['student.page:exams', 'throttle:exams.status'])
        ->name('exams.partStatus');

    Route::get('ngl', [AnonymousMessageController::class, 'index'])->middleware('student.page:ngl')->name('ngl.index');
    Route::get('api/ngl', [AnonymousMessageController::class, 'feed'])->middleware('student.page:ngl')->name('ngl.feed');
    Route::post('ngl', [AnonymousMessageController::class, 'store'])->middleware('student.page:ngl')->name('ngl.store');
    Route::post('ngl/{message}/like', [AnonymousMessageController::class, 'like'])->middleware('student.page:ngl')->name('ngl.like');

    // ─── API routes (season-scoped) ─────────────────────────────────
    Route::get('api/leaderboard', LeaderboardController::class)
        ->middleware(['auth', 'verified'])
        ->name('api.leaderboard');

    Route::get('api/dashboard-exams', DashboardExamsController::class)
        ->middleware(['auth', 'verified'])
        ->name('api.dashboard-exams');

    // Daily XP Claim
    Route::post('api/claim-xp', ClaimXpController::class)
        ->middleware(['auth', 'verified', 'throttle:claim-xp'])
        ->name('api.claim-xp');

    Route::post('api/claim-xp/prompt-shown', [ClaimXpController::class, 'promptShown'])
        ->middleware(['auth', 'verified', 'throttle:claim-xp'])
        ->name('api.claim-xp.prompt-shown');

    // Bonus XP Claim (flat amount, inside Level → XP History modal)
    Route::post('api/claim-bonus-xp', BonusClaimController::class)
        ->middleware(['auth', 'verified', 'throttle:claim-bonus-xp'])
        ->name('api.claim-bonus-xp');

    // Streak Restore (spend seasonal XP to backfill a missed day)
    Route::post('api/streak-restore', StreakRestoreController::class)
        ->middleware(['auth', 'verified', 'throttle:streak-restore'])
        ->name('api.streak-restore');

    // Personalized Year Wrap recap
    Route::get('api/year-wrap/{year}', YearWrapController::class)
        ->whereNumber('year')
        ->middleware(['auth', 'verified'])
        ->name('api.year-wrap');

    Route::post('api/chat', ChatController::class)->middleware('throttle:chat')->name('chat');
    Route::post('api/chat/stream', [ChatController::class, 'stream'])->middleware('throttle:chat')->name('chat.stream');
    Route::get('api/chat/history', [ChatController::class, 'getHistory'])->middleware('throttle:chat')->name('chat.history');
    Route::post('api/chat/clear', [ChatController::class, 'clearHistory'])->middleware('throttle:chat')->name('chat.clear');

    // Human approval boundary for AI write tools. The AI can only stage an
    // immutable preview; these nonce-protected endpoints are browser actions.
    Route::get('api/ai-actions', [PendingAiActionController::class, 'index'])
        ->middleware('throttle:ai-actions')
        ->name('ai-actions.index');
    Route::post('api/ai-actions/{action:public_id}/approve', [PendingAiActionController::class, 'approve'])
        ->middleware('throttle:ai-actions')
        ->name('ai-actions.approve');
    Route::post('api/ai-actions/{action:public_id}/reject', [PendingAiActionController::class, 'reject'])
        ->middleware('throttle:ai-actions')
        ->name('ai-actions.reject');
    Route::patch('api/ai-actions/{action:public_id}/draft', [PendingAiActionController::class, 'updateDraft'])
        ->middleware('throttle:ai-actions')
        ->name('ai-actions.update-draft');
    Route::patch('api/ai-actions/{action:public_id}/artifact-draft', [PendingAiActionController::class, 'updateArtifactDraft'])
        ->middleware('throttle:ai-actions')
        ->name('ai-actions.update-artifact-draft');
    Route::patch('api/ai-actions/{action:public_id}/study-deck-draft', [PendingAiActionController::class, 'updateStudyDeckDraft'])
        ->middleware('throttle:ai-actions')
        ->name('ai-actions.update-study-deck-draft');

    Route::get('ai-reports/{workspace}/{filename}', AiReportDownloadController::class)
        ->middleware('signed')
        ->name('ai-reports.download');

    // Chats history (persisted conversations from the AI widget)
    Route::get('chats', [ChatHistoryController::class, 'index'])
        ->middleware('student.page:chats')
        ->name('chats.index');
    Route::get('chats/{session}', [ChatHistoryController::class, 'show'])
        ->middleware('student.page:chats')
        ->name('chats.show');
    Route::get('api/chats', [ChatHistoryController::class, 'sessions'])
        ->middleware(['student.page:chats', 'throttle:chats'])
        ->name('chats.sessions');
    Route::post('api/chats', [ChatHistoryController::class, 'store'])
        ->middleware('throttle:chats')
        ->name('chats.store');
    Route::get('api/chats/search', [ChatHistoryController::class, 'search'])
        ->middleware(['student.page:chats', 'throttle:chats'])
        ->name('chats.search');
    Route::get('api/chats/mentions', [ChatHistoryController::class, 'mentions'])
        ->middleware('throttle:chats')
        ->name('chats.mentions');
    Route::patch('api/chats/preferences', [ChatHistoryController::class, 'updatePreferences'])
        ->middleware('throttle:chats')
        ->name('chats.preferences.update');
    Route::patch('api/chats/preferences/model', [ChatHistoryController::class, 'updateModel'])
        ->middleware('throttle:chats')
        ->name('chats.model.update');
    Route::get('api/chats/{session}/messages', [ChatHistoryController::class, 'messages'])
        ->middleware(['student.page:chats', 'throttle:chats'])
        ->name('chats.messages');
    Route::post('api/chats/{session}/messages', [ChatHistoryController::class, 'message'])
        ->middleware('throttle:chats')
        ->name('chats.message');
    Route::post('api/chats/{session}/messages/{message}/feedback', [ChatHistoryController::class, 'feedback'])
        ->middleware('throttle:chats')
        ->name('chats.messages.feedback');
    Route::post('api/chats/{session}/stream', [ChatHistoryController::class, 'stream'])
        ->middleware('throttle:chats')
        ->name('chats.stream');
    Route::patch('api/chats/{session}', [ChatHistoryController::class, 'update'])
        ->middleware('throttle:chats')
        ->name('chats.update');
    Route::delete('api/chats/{session}', [ChatHistoryController::class, 'destroy'])
        ->middleware('throttle:chats')
        ->name('chats.destroy');
    Route::post('api/chats/transcribe', [ChatHistoryController::class, 'transcribe'])
        ->middleware('throttle:chats')
        ->name('chats.transcribe');

    // Games hub
    Route::get('games', [GamesController::class, 'index'])->middleware('student.page:games')->name('games.index');

    // Tower Defense game routes
    // ─────────────────────────────────────────────
    // Courses (LMS Learning Portal)
    // ─────────────────────────────────────────────
    // The catalog lives in the study hub now; keep the old URL working.
    Route::redirect('courses', '/study', 301)->name('courses.index');
    Route::post('vouchers/preview', VoucherPreviewController::class)
        ->middleware('throttle:30,1')
        ->name('vouchers.preview');
    Route::post('admin/workspace-seats/checkout', WorkspaceSeatCheckoutController::class)
        ->middleware('throttle:10,1')
        ->name('admin.workspace-seats.checkout');
    Route::get('admin/workspace-seats/checkout/success', [WorkspaceSeatCheckoutController::class, 'success'])
        ->name('admin.workspace-seats.checkout.success');
    Route::get('admin/workspace-seats/checkout/cancel', [WorkspaceSeatCheckoutController::class, 'cancel'])
        ->name('admin.workspace-seats.checkout.cancel');
    Route::post('courses/access/checkout', CourseAccessCheckoutController::class)
        ->middleware('throttle:10,1')
        ->name('courses.access.checkout');
    Route::get('courses/access/checkout/success', [CourseAccessCheckoutController::class, 'success'])
        ->name('courses.access.checkout.success');
    Route::get('courses/access/checkout/cancel', [CourseAccessCheckoutController::class, 'cancel'])
        ->name('courses.access.checkout.cancel');
    Route::get('courses/{course}', [CourseController::class, 'show'])
        ->middleware('student.page:courses')
        ->name('courses.show');
    Route::get('courses/{course}/lessons/{lesson}', [CourseController::class, 'lesson'])
        ->middleware('student.page:courses')
        ->name('courses.lesson');
    Route::post('courses/{course}/lessons/{lesson}/quiz', [CourseController::class, 'submitQuiz'])
        ->middleware(['student.page:courses', 'throttle:10,1'])
        ->name('courses.lesson.quiz');
    Route::post('courses/{course}/lessons/{lesson}/complete', [CourseController::class, 'completeLesson'])
        ->middleware(['student.page:courses', 'throttle:30,1'])
        ->name('courses.lesson.complete');
    Route::post('courses/{course}/lessons/{lesson}/items/{item}/complete', [CourseController::class, 'completeItem'])
        ->middleware(['student.page:courses', 'throttle:60,1'])
        ->name('courses.lesson.items.complete');
    Route::post('courses/{course}/lessons/{lesson}/items/{item}/review', [CourseController::class, 'reviewItem'])
        ->middleware(['student.page:courses', 'throttle:60,1'])
        ->name('courses.lesson.items.review');
    Route::patch('courses/{course}/lessons/{lesson}/items/{item}/progress', [CourseController::class, 'saveItemProgress'])
        ->middleware(['student.page:courses', 'throttle:60,1'])
        ->name('courses.lesson.items.progress');
    Route::patch('courses/{course}/lessons/{lesson}/items/{item}/note', [CourseController::class, 'saveItemNote'])
        ->middleware(['student.page:courses', 'throttle:60,1'])
        ->name('courses.lesson.items.note');
    Route::post('courses/{course}/lessons/{lesson}/explain', [CourseController::class, 'explainLesson'])
        ->middleware(['student.page:courses', 'throttle:lesson.explain'])
        ->name('courses.lesson.explain');

    // Library Hub — free PDF learning materials per section
    Route::get('library', [LibraryHubController::class, 'index'])
        ->middleware('student.page:library')
        ->name('library.index');
    Route::get('library/{material}/file', [LibraryHubController::class, 'file'])
        ->middleware('student.page:library')
        ->name('library.file');

    // Study — flashcard decks with spaced review sessions.
    Route::get('study', [StudyController::class, 'index'])
        ->middleware('student.page:study')
        ->name('study.index');
    Route::post('study/setup', [StudySetupController::class, 'store'])
        ->middleware(['student.page:study', 'throttle:30,1'])
        ->name('study.setup.store');
    Route::get('study/certificates', [StudyCertificateController::class, 'index'])
        ->middleware('student.page:study')
        ->name('study.certificates');
    Route::get('study/certificates/{certificate}/render', [StudyCertificateController::class, 'render'])
        ->name('study.certificates.render');
    Route::get('study/certificates/{certificate}/download', [StudyCertificateController::class, 'download'])
        ->name('study.certificates.download');
    Route::post('study/certificates/{certificate}/checkout', CertificateReleaseCheckoutController::class)
        ->middleware('throttle:10,1')
        ->name('study.certificates.checkout');
    Route::get('study/certificates/{certificate}/checkout/success', [CertificateReleaseCheckoutController::class, 'success'])
        ->name('study.certificates.checkout.success');
    Route::get('study/certificates/{certificate}/checkout/cancel', [CertificateReleaseCheckoutController::class, 'cancel'])
        ->name('study.certificates.checkout.cancel');
    Route::redirect('study/decks', '/study');
    Route::get('study/decks/{deck}', [StudyController::class, 'show'])
        ->middleware('student.page:study')
        ->name('study.show');
    Route::post('study/decks/{deck}/sessions', [StudyController::class, 'start'])
        ->middleware(['student.page:study', 'throttle:30,1'])
        ->name('study.start');
    Route::post('study/decks/{deck}/learn', [StudyController::class, 'startLearn'])
        ->middleware(['student.page:study', 'throttle:30,1'])
        ->name('study.learn.start');
    Route::get('study/sessions/{session}', [StudyController::class, 'session'])
        ->middleware('student.page:study')
        ->name('study.session');
    Route::post('study/sessions/{session}/answer', [StudyController::class, 'answer'])
        ->middleware(['student.page:study', 'throttle:120,1'])
        ->name('study.answer');
    Route::post('study/sessions/{session}/abandon', [StudyController::class, 'abandon'])
        ->middleware(['student.page:study', 'throttle:30,1'])
        ->name('study.abandon');
    Route::post('study/cards/{card}/explain', [StudyController::class, 'explain'])
        ->middleware(['student.page:study', 'throttle:study.explain'])
        ->name('study.explain');
    Route::post('study/decks/{deck}/practice', [StudyPracticeController::class, 'start'])
        ->middleware(['student.page:study', 'throttle:30,1'])
        ->name('study.practice.start');
    Route::get('study/practice/{session}', [StudyPracticeController::class, 'show'])
        ->middleware('student.page:study')
        ->name('study.practice.show');
    Route::post('study/practice/{session}/hint', [StudyPracticeController::class, 'hint'])
        ->middleware(['student.page:study', 'throttle:120,1'])
        ->name('study.practice.hint');
    Route::post('study/practice/{session}/check', [StudyPracticeController::class, 'check'])
        ->middleware(['student.page:study', 'throttle:120,1'])
        ->name('study.practice.check');
    Route::post('study/practice/{session}/submit', [StudyPracticeController::class, 'submit'])
        ->middleware(['student.page:study', 'throttle:120,1'])
        ->name('study.practice.submit');
    Route::post('study/practice/{session}/retry', [StudyPracticeController::class, 'retry'])
        ->middleware(['student.page:study', 'throttle:30,1'])
        ->name('study.practice.retry');

    Route::prefix('games/tower-defense')->name('games.tower-defense.')->group(function () {
        Route::get('/', [TowerDefenseController::class, 'index'])->middleware('student.page:games')->name('index');
        Route::get('/play/{level}', [TowerDefenseController::class, 'play'])->middleware('student.page:games')->name('play');
        Route::post('/runs', [TowerDefenseController::class, 'startRun'])->middleware(['student.page:games', 'throttle:30,1'])->name('runs.start');
        Route::post('/runs/{run}/finish', [TowerDefenseController::class, 'finishRun'])->middleware(['student.page:games', 'throttle:30,1'])->name('runs.finish');
        Route::get('/leaderboard/{level}', [TowerDefenseController::class, 'leaderboard'])->middleware('student.page:games')->name('leaderboard');
    });

    // Support — submit concerns, track status and replies.
    Route::get('support', [SupportTicketController::class, 'index'])->name('support.index');
    Route::post('support', [SupportTicketController::class, 'store'])->middleware('throttle:10,1')->name('support.store');
    Route::post('support/{ticket}/reply', [SupportTicketController::class, 'reply'])->middleware('throttle:10,1')->name('support.reply');

    // Admin routes
    Route::get('admin/exams/submissions', [ExamSubmissionController::class, 'index'])->name('admin.exams.submissions');
    Route::get('admin/exams/{exam}/submissions', [ExamSubmissionController::class, 'examSubmissions'])->name('admin.exams.submissions.by-exam');
    Route::get('admin/exams/{exam}/answer-report', [ExamAnswerReportController::class, 'show'])->name('admin.exams.answer-report');
    Route::get('admin/graphify/view/{type?}', [GraphifyController::class, 'show'])->name('admin.graphify.view');
});

require __DIR__.'/settings.php';
