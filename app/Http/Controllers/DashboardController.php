<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\Season;
use App\Models\StudyDeck;
use App\Models\User;
use App\Services\BadgeAwardService;
use App\Services\BonusXpService;
use App\Services\ClaimXpService;
use App\Services\CourseCatalogService;
use App\Services\CourseResumeService;
use App\Services\LeaderboardService;
use App\Services\PolarCheckoutService;
use App\Services\StreakRestoreService;
use App\Services\StreakService;
use App\Services\UpcomingExamsService;
use App\Services\YearWrapService;
use App\Study\StudyOverviewService;
use App\Support\PaymentPricing;
use App\Support\PublicFileUrl;
use App\Support\StudyPreferences;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Phase 3.3 — Extract the 230-line dashboard closure into a controller.
 *
 * Target: under 40 lines by composing LeaderboardService, StreakService,
 * UpcomingExamsService, and keeping only view-specific wiring here.
 */
class DashboardController extends Controller
{
    private const ANNOUNCEMENT_PREVIEW_LIMIT = 10;

    private const COURSE_PREVIEW_LIMIT = 12;

    private const BADGE_PREVIEW_LIMIT = 12;

    private const SEASON_OPTION_LIMIT = 20;

    public function __construct(
        protected StreakService $streakService,
        protected StreakRestoreService $streakRestoreService,
        protected LeaderboardService $leaderboardService,
        protected UpcomingExamsService $upcomingExamsService,
        protected BadgeAwardService $badgeAwardService,
        protected ClaimXpService $claimXpService,
        protected BonusXpService $bonusXpService,
        protected StudyOverviewService $studyOverview,
        protected YearWrapService $yearWrapService,
    ) {}

    public function __invoke(Request $request)
    {
        $user = $request->user();
        $currentSeason = Season::current();

        // ── Streak ─────────────────────────────────────────────────
        $this->streakService->touch($user);

        // ── Activity / Login Dates for Heatmap + streak calendar ───
        // Shares the active-day definition with StreakRestoreService so the
        // calendar can never disagree with the streak it is supposed to explain.
        $loginDates = $this->streakRestoreService->activityDates(
            $user,
            StreakRestoreService::CALENDAR_WINDOW_DAYS,
        );

        if ($user->last_login_at && $user->last_login_at->isToday()) {
            $today = now()->toDateString();
            if (! $loginDates->contains($today)) {
                $loginDates->push($today);
            }
        }

        // ── Seasonal Progress ──────────────────────────────────────
        $seasonalProgress = $user->activeSeasonProgress();
        $seasonalExp = $seasonalProgress?->exp ?? 0;
        $seasonalLevel = $seasonalProgress?->level ?? 1;
        $seasonalPoints = $seasonalProgress?->points ?? 0;

        $this->badgeAwardService->awardEligibleBadges(
            $user,
            (int) $seasonalLevel,
            $currentSeason?->id
        );

        $earnedBadgeCount = $user->badges()->count();
        $earnedBadges = $user->badges()
            ->orderByPivot('created_at', 'desc')
            ->limit(self::BADGE_PREVIEW_LIMIT)
            ->get();

        $badgeSeasonNames = Season::query()
            ->whereIn('id', $earnedBadges->pluck('pivot.season_id')->filter()->unique())
            ->pluck('name', 'id');

        $availableSeasonModels = $this->leaderboardService->availableSeasons($user)
            ->take(self::SEASON_OPTION_LIMIT);

        $availableSeasons = $availableSeasonModels
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])
            ->values()
            ->all();

        $initialSeason = $availableSeasonModels->first() ?? $currentSeason;

        $sectionIds = $initialSeason
            ? $user->sections()->wherePivot('season_id', $initialSeason->id)->pluck('sections.id')
            : $user->sections()->pluck('sections.id');

        // ── Announcements ──────────────────────────────────────────
        // Section-targeted announcements are only shown to students
        // enrolled in that section; announcements without a section
        // are shown to everyone.
        $studentSectionIds = $user->sections->pluck('id');

        $announcements = Announcement::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query
                ->whereNull('section_id')
                ->orWhereIn('section_id', $studentSectionIds))
            ->with('section:id,name')
            ->latest()
            ->limit(self::ANNOUNCEMENT_PREVIEW_LIMIT)
            ->get()
            ->map(fn (Announcement $announcement) => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'description' => $announcement->description,
                'link' => $announcement->link,
                'sectionName' => $announcement->section?->name,
                'createdAt' => $announcement->created_at?->diffForHumans(),
            ])
            ->values();

        // ── Courses ────────────────────────────────────────────────
        $coursesResource = $user->courses();
        if ($initialSeason) {
            $coursesResource->wherePivot('season_id', $initialSeason->id);
        }
        $courses = $coursesResource
            ->limit(self::COURSE_PREVIEW_LIMIT)
            ->get()
            ->map(function ($course) {
                return [
                    'id' => $course->id,
                    'name' => $course->name,
                    'progress' => $course->total_lessons > 0
                        ? round(($course->pivot->completed_lessons / $course->total_lessons) * 100)
                        : 0,
                    'completedLessons' => $course->pivot->completed_lessons,
                    'totalLessons' => $course->total_lessons,
                    'xpEarned' => $course->pivot->xp_earned,
                    'nextDeadline' => $course->pivot->next_deadline ?? 'To be announced',
                ];
            });

        // ── Assignments ────────────────────────────────────────────
        // Driven by section targeting so upcoming work shows up before the
        // student has submitted anything, not only afterwards.
        $allSectionIds = $user->sections()->pluck('sections.id');
        $submissionPivots = $user->assignments()->get()->keyBy('id');

        $assignments = Assignment::query()
            ->visibleToSections($allSectionIds)
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->get()
            ->map(function ($assignment) use ($submissionPivots) {
                $due = $assignment->due_date;
                $pivot = $submissionPivots->get($assignment->id)?->pivot;

                return [
                    'id' => $assignment->id,
                    'title' => $assignment->title,
                    'description' => $assignment->description,
                    'dueDate' => $due ? $due->format('M d, Y') : 'No deadline',
                    'dueAtIso' => $assignment->dueDateForClient(),
                    'isOverdue' => $due ? $due->isPast() : false,
                    'submitted' => (bool) ($pivot?->submitted ?? false),
                    'status' => $pivot?->status ?? 'Pending',
                    'grade' => $pivot?->grade,
                ];
            })
            ->values();

        // ── Upcoming Exams ─────────────────────────────────────────
        $upcomingExams = $this->upcomingExamsService->forUser($user, $sectionIds);

        // ── Leaderboard ────────────────────────────────────────────
        $effectiveSeason = $this->leaderboardService->resolveEffectiveSeasonForViewer($user, $initialSeason);
        $sectionLeaderboards = $this->leaderboardService->forViewer($user, $effectiveSeason);

        // ── Daily Claim ────────────────────────────────────────────
        $canClaim = $this->claimXpService->canClaim($user);
        $claimAmount = $this->claimXpService->claimAmount($user);
        $nextClaimAt = $this->claimXpService->nextClaimAt($user);

        // ── Bonus Claim (flat, inside Level modal) ─────────────────
        $bonusCanClaim = $this->bonusXpService->canClaim($user);
        $bonusAmount = $this->bonusXpService->bonusXp();
        $bonusNextClaimAt = $this->bonusXpService->nextClaimAt($user);
        $bonusLastClaimedAt = $this->bonusXpService->lastClaimedAt($user);

        $isNewlyRegistered = $user->created_at !== null && $user->created_at->greaterThan(now()->subHours(24));

        // Offer the claim popup once per calendar day instead of once per
        // session. Newly registered Day-1 accounts skip the blocking popup
        // (they still see the inline Daily XP card) so onboarding stays calm.
        $promptShownOn = $request->session()->get('daily_claim_prompt_shown_on');
        $showClaimPrompt = $canClaim && ! $isNewlyRegistered && $promptShownOn !== now()->toDateString();

        // Consume the per-day flag only when the prompt is actually delivered
        // now. Users without a section see the section-selection modal first,
        // so their prompt (and flag) is deferred: either the client marks it as
        // shown via api/claim-xp/prompt-shown when it opens, or it is set here
        // on the reload after they join a section.
        if ($user->sections->isNotEmpty() && $showClaimPrompt) {
            $request->session()->put('daily_claim_prompt_shown_on', now()->toDateString());
        }

        $historyQuery = $user->gamificationHistories()
            ->when($currentSeason, fn ($query) => $query->where('season_id', $currentSeason->id))
            // Back-office manual XP/point adjustments are audit-only and
            // aren't surfaced on the student's dashboard.
            ->where('reason', '!=', 'Admin Adjustment');

        // Aggregate in SQL instead of hydrating the student's complete ledger.
        // These queries stay constant in memory even after years of activity.
        $xpBreakdown = (clone $historyQuery)
            ->where('amount_xp', '!=', 0)
            ->select('reason')
            ->selectRaw('SUM(amount_xp) as total_amount, COUNT(*) as entry_count')
            ->groupBy('reason')
            ->get()
            ->map(fn ($entry) => [
                'label' => $entry->reason ?: 'Other activity',
                'amount' => (float) $entry->total_amount,
                'count' => (int) $entry->entry_count,
            ])->values();

        $pointsBreakdown = (clone $historyQuery)
            ->where('amount_points', '!=', 0)
            ->select('reason')
            ->selectRaw('SUM(amount_points) as total_amount, COUNT(*) as entry_count')
            ->groupBy('reason')
            ->get()
            ->map(fn ($entry) => [
                'label' => $entry->reason ?: 'Other activity',
                'amount' => (float) $entry->total_amount,
                'count' => (int) $entry->entry_count,
            ])->values();

        // The card is a recent-activity preview, not an unbounded ledger.
        $xpHistory = (clone $historyQuery)
            ->where('amount_xp', '!=', 0)
            ->latest('created_at')
            ->latest('id')
            ->limit(30)
            ->get(['id', 'amount_xp', 'reason', 'description', 'created_at'])
            ->map(fn ($entry) => [
                'id' => $entry->id,
                'reason' => $entry->reason,
                'description' => $entry->description,
                'amount' => (float) $entry->amount_xp,
                'createdAt' => $entry->created_at->toIso8601String(),
                'isClaim' => in_array($entry->reason, ['Daily Claim', 'Bonus Claim'], true),
            ])->values();

        // ── Streak Restore ─────────────────────────────────────────
        $restoreCosts = $this->streakRestoreService->costs();
        $restoreUsed = $this->streakRestoreService->usedThisMonth($user);
        $restoreLimit = $this->streakRestoreService->monthlyLimit();
        $restoredDates = $this->streakRestoreService->restoredDates($user);

        $studyToday = $this->studyOverview->forUser($user, CarbonImmutable::now());
        $studyPrefs = StudyPreferences::for($user);
        $targetMinutes = (int) ($studyPrefs->dailyMinutes() ?? 10);
        $targetCards = max(5, $targetMinutes);
        $completedCards = (int) ($studyToday['reviews_today'] ?? 0);
        $dailyGoal = [
            'targetMinutes' => $targetMinutes,
            'targetCards' => $targetCards,
            'completedCards' => $completedCards,
            'progressPercent' => (int) min(100, round(($completedCards / $targetCards) * 100)),
            'met' => $completedCards >= $targetCards,
        ];

        $courseCatalog = app(CourseCatalogService::class)
            ->forUser($user)
            ->take(4)
            ->map(function (array $course): array {
                $totalLessons = (int) $course['totalLessons'];
                $completedLessons = (int) $course['completedLessons'];
                $isCompleted = $totalLessons > 0 && $completedLessons >= $totalLessons;
                $url = $course['nextLesson']['url'] ?? route('courses.show', $course['uuid']);

                return [
                    'id' => (int) $course['id'],
                    'uuid' => (string) $course['uuid'],
                    'name' => (string) $course['name'],
                    'totalLessons' => $totalLessons,
                    'completedLessons' => $completedLessons,
                    'progress' => (int) $course['progress'],
                    'url' => (string) $url,
                    'isCompleted' => $isCompleted,
                ];
            })
            ->values()
            ->all();

        $earnedCertificates = CourseCertificate::withoutGlobalScope('workspace')
            ->where('user_id', $user->id)
            ->with('course:id,name,certificate_config')
            ->latest('issued_at')
            ->get();

        $releasedCertCount = 0;
        $pendingPaymentCount = 0;
        $firstPendingCert = null;

        foreach ($earnedCertificates as $certificate) {
            if ($certificate->isReleasedFor($user)) {
                $releasedCertCount++;
            } else {
                $pendingPaymentCount++;

                if ($firstPendingCert === null) {
                    $firstPendingCert = [
                        'id' => (int) $certificate->id,
                        'courseName' => (string) ($certificate->course?->name ?? ($certificate->meta['course_name'] ?? 'Course')),
                        'url' => route('study.certificates', ['preview' => $certificate->id]),
                    ];
                }
            }
        }

        $certificateSummary = [
            'total' => $earnedCertificates->count(),
            'released' => $releasedCertCount,
            'pendingPaymentCount' => $pendingPaymentCount,
            'pendingCert' => $firstPendingCert,
        ];

        return inertia('Dashboard', [
            'claimXp' => [
                'enabled' => $this->claimXpService->isEnabled(),
                'canClaim' => $canClaim,
                'amount' => $claimAmount,
                'baseXp' => $this->claimXpService->baseXp(),
                'nextClaimAt' => $nextClaimAt?->toIso8601String(),
                'lastClaimedAt' => $user->last_claimed_at?->toIso8601String(),
                'showPrompt' => $showClaimPrompt,
            ],
            'bonusXp' => [
                'enabled' => $this->bonusXpService->isEnabled(),
                'canClaim' => $bonusCanClaim,
                'amount' => $bonusAmount,
                'nextClaimAt' => $bonusNextClaimAt?->toIso8601String(),
                'lastClaimedAt' => $bonusLastClaimedAt?->toIso8601String(),
            ],
            'statsBreakdown' => [
                'xp' => $xpBreakdown,
                'points' => $pointsBreakdown,
            ],
            'xpHistory' => $xpHistory,
            'userStats' => [
                'totalXP' => $seasonalExp,
                'level' => $seasonalLevel,
                'currentXP' => $seasonalExp % 100,
                'maxXPForLevel' => 100,
                'rank' => 'Player',
                'rankNumber' => count($sectionLeaderboards) > 0 ? $sectionLeaderboards[0]['userRank'] : 0,
                'totalPlayers' => count($sectionLeaderboards) > 0 ? $sectionLeaderboards[0]['totalPlayers'] : 0,
                'achievements' => $earnedBadgeCount,
                'points' => $seasonalPoints,
                'streak' => $user->current_streak,
                'longestStreak' => (int) ($user->longest_streak ?? 0),
                'joinedAt' => $user->created_at->format('M Y'),
            ],
            'userBadges' => $earnedBadges->map(fn ($badge) => [
                'id' => $badge->id,
                'name' => $badge->name,
                'description' => $badge->description,
                'requiredLevel' => $badge->required_level,
                'image' => PublicFileUrl::resolve($badge->image_path),
                'iconUrl' => $badge->icon_url,
                'earnedSeason' => $badge->pivot->season_id
                    ? ($badgeSeasonNames[$badge->pivot->season_id] ?? 'Unknown Season')
                    : null,
                'earnedAt' => optional($badge->pivot->created_at)?->format('M d, Y'),
            ])->values(),
            'loginDates' => $loginDates,
            'streakRestore' => [
                'enabled' => $this->streakRestoreService->isEnabled(),
                'limit' => $restoreLimit,
                'used' => $restoreUsed,
                'remaining' => max(0, $restoreLimit - $restoreUsed),
                'costs' => $restoreCosts,
                'nextCost' => $restoreCosts[min($restoreUsed, count($restoreCosts) - 1)],
                'restoredDates' => $restoredDates,
                'resetsAt' => now()->addMonthNoOverflow()->startOfMonth()->format('M j'),
            ],
            'studyToday' => $studyToday,
            'dailyGoal' => $dailyGoal,
            'courseCatalog' => $courseCatalog,
            'certificateSummary' => $certificateSummary,
            'pricing' => [
                'hasPaidCourseAccess' => (bool) $user->has_paid_course_access,
                'isSectionStudent' => $user->sections()->exists(),
                'courseAccessPricePhp' => PaymentPricing::courseAccessPricePhp(),
                'courseAccessPriceLabel' => PaymentPricing::courseAccessPriceLabel(),
                'certificateReleasePricePhp' => PaymentPricing::certificateReleasePricePhp(),
                'certificateReleasePriceLabel' => PaymentPricing::certificateReleasePriceLabel(),
                'sectionCertificatePaymentRequired' => PaymentPricing::sectionCertificatePaymentRequired(),
                'checkoutUrl' => route('courses.access.checkout'),
                'joinSectionUrl' => route('sections.join-by-code'),
                'stripeEnabled' => app(PolarCheckoutService::class)->isConfigured(),
                'polarEnabled' => app(PolarCheckoutService::class)->isConfigured(),
                'latestReceipt' => $this->latestCourseAccessReceipt($user),
            ],
            'shsCourseOptIn' => $this->shsCourseOptInPayload($user),
            'studySetup' => $this->studySetupPayload($user, $allSectionIds->all()),
            'isCollegeStudent' => $user->isCollegeStudent(),
            'requiresOnboarding' => $user->requiresStudyOnboarding(),
            'resumeLearning' => app(CourseResumeService::class)->forUser($user),
            'dailyStudyReminder' => $this->dailyStudyReminder($user),
            'announcements' => $announcements,
            'courses' => $courses,
            'assignments' => $assignments,
            'upcomingExams' => $upcomingExams,
            'sectionLeaderboards' => $sectionLeaderboards,
            'activeSeason' => $effectiveSeason ? [
                'id' => $effectiveSeason->id,
                'name' => $effectiveSeason->name,
                'startDate' => $effectiveSeason->start_date?->toIso8601String(),
                'endDate' => $effectiveSeason->end_date?->toIso8601String(),
            ] : null,
            'sectionName' => $user->sections->pluck('name')->join(', '),
            'availableSeasons' => $availableSeasons,
            'yearWrap' => (function () use ($user): array {
                $wrapYear = $this->yearWrapService->activeYear() ?? YearWrapService::DEFAULT_YEAR;
                $tourId = $this->yearWrapService->tourId($wrapYear);

                return [
                    'available' => $this->yearWrapService->isAvailable($wrapYear)
                        && $this->yearWrapService->isEligibleUser($user, $wrapYear),
                    'year' => $wrapYear,
                    'tourId' => $tourId,
                    'seen' => isset($user->onboardingTours()[$tourId]),
                ];
            })(),
        ]);
    }

    /**
     * Build the learner's latest LSI Pro payment receipt for the dashboard card.
     *
     * @return array<string, mixed>|null
     */
    private function latestCourseAccessReceipt(User $user): ?array
    {
        if (! $user->has_paid_course_access) {
            return null;
        }

        $transaction = PaymentTransaction::query()
            ->where('user_id', $user->id)
            ->where('type', PaymentTransaction::TYPE_COURSE_ACCESS)
            ->latest('paid_at')
            ->first();

        if ($transaction !== null) {
            return [
                'status' => 'succeeded',
                'planLabel' => 'LSI Pro · Lifetime',
                'accessLabel' => 'All Modules & Certificates',
                'invoiceNumber' => $transaction->invoiceNumber(),
                'reference' => $transaction->reference,
                'amountLabel' => $transaction->amountLabel(),
                'paidAt' => ($transaction->paid_at ?? now())->toIso8601String(),
                'provider' => $transaction->provider,
                'receiptEmail' => $user->email,
                'courseName' => null,
                'message' => 'Full course access unlocked! All modules and certificates are now available.',
            ];
        }

        if (! filled($user->course_access_payment_reference)) {
            return null;
        }

        $ref = (string) $user->course_access_payment_reference;

        return [
            'status' => 'succeeded',
            'planLabel' => 'LSI Pro · Lifetime',
            'accessLabel' => 'All Modules & Certificates',
            'invoiceNumber' => null,
            'reference' => $ref,
            'amountLabel' => PaymentPricing::courseAccessPriceLabel(),
            'paidAt' => ($user->course_access_paid_at ?? now())->toIso8601String(),
            'provider' => (str_starts_with($ref, 'pi_') || str_starts_with($ref, 'cs_')) ? 'Stripe' : 'Demo Checkout',
            'receiptEmail' => $user->email,
            'courseName' => null,
            'message' => 'Full course access unlocked! All modules and certificates are now available.',
        ];
    }

    /**
     * Once-a-day reminder payload for the dashboard. `needed` is true only
     * when the student has finished Study setup *with subjects* — before
     * that, the setup flow itself owns the page and no reminder may stack
     * on top of it. The frontend shows it once per calendar day.
     *
     * @return array{needed: bool, daily_minutes: int, subjects: array<int, string>, resume: array{course: array{id: int, name: string}, lesson: array{id: int, title: string, url: string}}|null, due: int, new: int, deck: array{id: int, title: string, slug: string, url: string}|null}
     */
    private function dailyStudyReminder($user): array
    {
        $prefs = StudyPreferences::for($user);
        $needed = $prefs->isComplete() && $prefs->subjects() !== [];

        $resume = app(CourseResumeService::class)->forUser($user);

        $overview = $this->studyOverview->forUser($user, CarbonImmutable::now());

        $deck = null;

        foreach ($overview['courses'] ?? [] as $courseGroup) {
            if ((int) ($courseGroup['due'] ?? 0) + (int) ($courseGroup['new'] ?? 0) === 0) {
                continue;
            }

            foreach ($courseGroup['decks'] ?? [] as $deckRow) {
                if ((int) ($deckRow['due'] ?? 0) + (int) ($deckRow['new'] ?? 0) > 0) {
                    $deck = [
                        'id' => (int) $deckRow['id'],
                        'title' => (string) ($deckRow['title'] ?? ''),
                        'slug' => (string) ($deckRow['slug'] ?? ''),
                        'url' => route('study.show', ['deck' => (int) $deckRow['id']]),
                    ];
                    break 2;
                }
            }
        }

        return [
            'needed' => $needed,
            'daily_minutes' => $prefs->dailyMinutes() ?? 10,
            'subjects' => $prefs->subjects(),
            'resume' => $resume !== null ? [
                'course' => $resume['course'],
                'lesson' => $resume['lesson'],
            ] : null,
            'due' => (int) ($overview['due'] ?? 0),
            'new' => (int) ($overview['new'] ?? 0),
            'deck' => $deck,
        ];
    }

    /**
     * Payload for the Study setup onboarding questions shown on the dashboard
     * for newly registered guests and college section students.
     *
     * @param  array<int, int>  $sectionIds
     * @return array{needed: bool, subjects: array<int, string>, prefs: array{goals: array<int, string>, subjects: array<int, string>, level: string|null, daily_minutes: int|null, completed_at: string|null}}
     */
    private function studySetupPayload($user, array $sectionIds): array
    {
        $preferences = StudyPreferences::for($user);

        $subjects = StudyDeck::query()
            ->published()
            ->visibleToSections($sectionIds)
            ->whereNotNull('subject')
            ->distinct()
            ->orderBy('subject')
            ->pluck('subject')
            ->values()
            ->all();

        $needed = $user->requiresStudyOnboarding() && ! $preferences->isComplete();

        return [
            'needed' => $needed,
            'subjects' => $subjects,
            'prefs' => $preferences->toArray(),
        ];
    }

    /**
     * One-time chat-like opt-in (and on-demand re-opt-in catalog) inviting
     * Senior High School students to add real-world IT courses alongside their
     * class subjects.
     *
     * @return array{needed: bool, canOptIn: bool, courses: array<int, array{id: int, name: string, description: string|null, modulesCount: int, lessonsCount: int}>}
     */
    private function shsCourseOptInPayload(User $user): array
    {
        if (! $user->isSeniorHighStudent() && ! $user->has_paid_course_access) {
            return ['needed' => false, 'canOptIn' => false, 'courses' => []];
        }

        $alreadyResponded = isset($user->onboardingTours()[ShsCourseOptInController::TOUR_ID]);

        $workspaceIds = $user->workspaces()
            ->pluck('workspaces.id')
            ->merge($user->sections()->pluck('sections.workspace_id'))
            ->when($user->current_workspace_id !== null, fn ($ids) => $ids->push($user->current_workspace_id))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($workspaceIds === []) {
            return ['needed' => false, 'canOptIn' => false, 'courses' => []];
        }

        $enrolledCourseIds = $user->courses()
            ->pluck('courses.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $courses = Course::withoutGlobalScope('workspace')
            ->whereIn('workspace_id', $workspaceIds)
            ->where('is_published', true)
            ->when($enrolledCourseIds !== [], fn ($q) => $q->whereNotIn('id', $enrolledCourseIds))
            ->withCount('modules')
            ->with(['modules' => fn ($q) => $q->withCount(['lessons' => fn ($lq) => $lq->published()])])
            ->orderBy('name')
            ->limit(12)
            ->get()
            ->map(fn (Course $course): array => [
                'id' => (int) $course->id,
                'name' => (string) $course->name,
                'description' => $course->description !== null ? trim(strip_tags((string) $course->description)) : null,
                'modulesCount' => (int) $course->modules_count,
                'lessonsCount' => (int) $course->modules->sum('lessons_count'),
            ])
            ->values()
            ->all();

        return [
            'needed' => $user->isSeniorHighStudent() && ! $alreadyResponded && $courses !== [],
            'canOptIn' => $courses !== [],
            'courses' => $courses,
        ];
    }
}
