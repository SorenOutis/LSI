<script setup lang="ts">
import { Head, Link, usePage, usePoll, router } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowRight,
    BookOpen,
    Check,
    Clock,
    Gift,
    Sparkles,
    X,
} from 'lucide-vue-next';
import {
    onMounted,
    onBeforeUnmount,
    reactive,
    ref,
    computed,
    watch,
} from 'vue';

import CoursePaywallModal from '@/components/courses/CoursePaywallModal.vue';
import type { CoursePaywallState } from '@/components/courses/CoursePaywallModal.vue';
import PaymentConfirmationModal from '@/components/courses/PaymentConfirmationModal.vue';
import type { PaymentConfirmationData } from '@/components/courses/PaymentConfirmationModal.vue';
import CommandBar from '@/components/dashboard/CommandBar.vue';
import CoursesShelfCard from '@/components/dashboard/CoursesShelfCard.vue';
import type {
    CertificateSummaryData,
    DashboardCourseItem,
} from '@/components/dashboard/CoursesShelfCard.vue';
import DailyGoalCard from '@/components/dashboard/DailyGoalCard.vue';
import type { DailyGoalData } from '@/components/dashboard/DailyGoalCard.vue';
import DashboardActivityLedger from '@/components/dashboard/DashboardActivityLedger.vue';
import DashboardPricingCard from '@/components/dashboard/DashboardPricingCard.vue';
import type { DashboardPricingData } from '@/components/dashboard/DashboardPricingCard.vue';
import DashboardQuickHero from '@/components/dashboard/DashboardQuickHero.vue';
import DashboardQuickModal from '@/components/dashboard/DashboardQuickModal.vue';
import DashboardSkeleton from '@/components/dashboard/DashboardSkeleton.vue';
import MobileDashboard from '@/components/dashboard/MobileDashboard.vue';
import ProgressCard from '@/components/dashboard/ProgressCard.vue';
import ResumeLearningCard from '@/components/dashboard/ResumeLearningCard.vue';
import StreakCalendarModal from '@/components/dashboard/StreakCalendarModal.vue';
import TodayPanel from '@/components/dashboard/TodayPanel.vue';
import type { TodayTask } from '@/components/dashboard/TodayPanel.vue';
import YearWrapModal from '@/components/dashboard/YearWrapModal.vue';
import FoxCompanion from '@/components/FoxCompanion.vue';
import ImprovedLeaderboard from '@/components/ImprovedLeaderboard.vue';
import CreatorWelcomeChat from '@/components/onboarding/CreatorWelcomeChat.vue';
import ShsCourseOptInChat from '@/components/onboarding/ShsCourseOptInChat.vue';
import type {
    ShsOptInCourse,
    ShsOptInFinishPayload,
} from '@/components/onboarding/ShsCourseOptInChat.vue';
import StudentV2WelcomeModal from '@/components/onboarding/StudentV2WelcomeModal.vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';
import SectionSelectionModal from '@/components/SectionSelectionModal.vue';
import StreakHeatmap from '@/components/StreakHeatmap.vue';
import DailyStudyReminderModal from '@/components/study/DailyStudyReminderModal.vue';
import type { DailyStudyReminder } from '@/components/study/DailyStudyReminderModal.vue';
import StudySetupFlow from '@/components/study/StudySetupFlow.vue';
import { useDashboardLayoutBreakpoint } from '@/composables/useBreakpoint';
import { useLoader } from '@/composables/useLoader';
import { useSeasonalTheme } from '@/composables/useSeasonalTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import { markDestinationReveal } from '@/lib/destinationReveal';
import {
    getTourStatus,
    resetTourStatus,
    setTourStatus,
} from '@/lib/onboarding';
import type { TourStep } from '@/lib/onboarding';
import { hasPageMountedBefore } from '@/lib/page-mount-state';
import { logout } from '@/routes';

import type { BreadcrumbItem } from '@/types';

const dashboardContainer = ref<HTMLElement | null>(null);
// Drives which composition below mounts (see the MobileDashboard / desktop
// composition blocks). Mirrors the exact CSS rules the old `hidden md:block`
// / `md:hidden` toggle relied on — Tailwind's `md:` breakpoint (768px) plus
// the `html.touch-mobile` override in app.blade.php that keeps touch
// devices under 1024px on the mobile layout — so converting to a real v-if
// doesn't shift the switch point for any device.
const { isMdUp } = useDashboardLayoutBreakpoint();

const {
    isVisible: isLoaderVisible,
    show: showLoader,
    hide: hideLoader,
    hideWhenReady: hideLoaderWhenReady,
} = useLoader();
const { isChristmasActive, greeting: seasonalGreeting } = useSeasonalTheme();

const breadcrumbs: BreadcrumbItem[] = [];

const isRefreshing = ref(false);

const POLL_PROPS = [
    'userStats',
    'notifications',
    'loginDates',
    'announcements',
    'assignments',
    'upcomingExams',
    'sectionLeaderboards',
    'availableSeasons',
    'activeSeason',
    // Keep the daily-claim status + XP history fresh so the level card's
    // "claimed today?" banner and history reflect a claim immediately.
    'claimXp',
    'bonusXp',
    'xpHistory',
    'statsBreakdown',
];
// Dashboard data is intentionally refreshed less often than interaction-heavy
// pages. This avoids repeatedly rebuilding the leaderboard and sidebar on
// lower-end devices while keeping progress reasonably current.
const POLL_INTERVAL_MS = 30000;

const { stop: stopPoll, start: startPoll } = usePoll(
    POLL_INTERVAL_MS,
    {
        only: POLL_PROPS,
        onStart: () => {
            isRefreshing.value = true;
        },
        onFinish: () => {
            isRefreshing.value = false;
        },
    },
    { autoStart: false },
);

const isPollingActive = ref(false);
const resumePolling = () => {
    if (isPollingActive.value) return;
    startPoll();
    isPollingActive.value = true;
};
const pausePolling = () => {
    if (!isPollingActive.value) return;
    stopPoll();
    isPollingActive.value = false;
};

const manualRefresh = () => {
    isRefreshing.value = true;
    const minSpinPromise = new Promise((resolve) => setTimeout(resolve, 500));
    router.reload({
        only: POLL_PROPS,
        onFinish: async () => {
            await minSpinPromise;
            isRefreshing.value = false;
        },
    });
};

const page = usePage();
const userName = computed(() => page.props.auth.user?.name || 'User');
const userAvatar = computed(() => page.props.auth.user?.avatar || undefined);
const userProfileHref = computed(() => {
    const publicId = page.props.auth.user?.public_id;

    return publicId ? `/u/${publicId}` : undefined;
});
const isBanned = computed(() => Boolean(page.props.auth.user?.is_banned));
const banReason = computed(() => page.props.auth.user?.ban_reason || '');
const bannedAt = computed(() => {
    const value = page.props.auth.user?.banned_at;
    if (!value) return '';

    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '' : date.toLocaleString();
});
const showBanModal = ref(false);

// A calmer, context-aware greeting that keeps the dashboard from feeling
// canned. It varies by time of day and the user's current momentum
// (streak / overdue / due-today). The pick is seeded by the calendar day so it
// stays stable all day but feels fresh each morning — no generic "Good
// morning" every single visit. One voice: plain, second person, no hype.
const GREETING_POOLS = {
    night: [
        'Still up',
        'Late one',
        'Quiet hours',
        'Working late',
        'Night shift',
    ],
    early: [
        'Early start',
        'Up before the rest',
        'First light',
        'Early hours',
        'Morning light',
    ],
    morning: ['Good morning', 'Morning', 'Hello', 'New day', 'Fresh start'],
    afternoon: [
        'Good afternoon',
        'Afternoon',
        'Hello again',
        'Midday',
        'Halfway through',
    ],
    evening: [
        'Good evening',
        'Evening',
        'Winding down',
        'Later shift',
        'Almost done',
    ],
    streak: [
        'Still going',
        'On a streak',
        'Kept it up',
        'Consistent',
        'Day after day',
    ],
    champion: [
        'Long streak',
        'Still standing',
        'Built a habit',
        'Weeks of it',
        'Reliable',
    ],
    overdue: [
        'Need a catch up',
        'Some catching up',
        'Behind schedule',
        'Overdue items',
        'Time to catch up',
    ],
    dueToday: [
        'Things due',
        'Due today',
        'Today’s list',
        'A few due',
        'On deck',
    ],
};

const daySeedFor = (poolLength: number) =>
    Math.floor(Date.now() / 86_400_000) % poolLength;

const personalizedGreeting = computed(() => {
    const hour = new Date().getHours();
    const streak = props.userStats.streak;
    const overdue = todaySummary.value.overdueCount;
    const dueToday = todaySummary.value.dueTodayCount;

    const pick = (pool: string[]): string =>
        pool[daySeedFor(pool.length)] ?? pool[0];

    // Context takes priority over the clock: overdue > seasonal > streak > due-today.
    if (overdue > 0) return pick(GREETING_POOLS.overdue);
    if (isChristmasActive.value && seasonalGreeting.value) {
        return seasonalGreeting.value;
    }
    if (streak >= 7) return pick(GREETING_POOLS.champion);
    if (streak >= 3) return pick(GREETING_POOLS.streak);
    if (dueToday > 0) return pick(GREETING_POOLS.dueToday);

    if (hour >= 0 && hour < 4) return pick(GREETING_POOLS.night);
    if (hour >= 4 && hour < 7) return pick(GREETING_POOLS.early);
    if (hour >= 7 && hour < 12) return pick(GREETING_POOLS.morning);
    if (hour >= 12 && hour < 17) return pick(GREETING_POOLS.afternoon);
    if (hour >= 17 && hour < 21) return pick(GREETING_POOLS.evening);
    return pick(GREETING_POOLS.night);
});

const greetingTheme = computed(() => {
    const hour = new Date().getHours();
    const streak = props.userStats.streak;
    const overdue = todaySummary.value.overdueCount;

    if (overdue > 0) return 'bg-[#CB7676]';
    if (streak >= 7) return 'bg-brand';
    if (streak > 0) return 'bg-[#4D9375]';

    if (hour >= 0 && hour < 4) return 'bg-brand';
    if (hour >= 4 && hour < 7) return 'bg-brand';
    if (hour >= 7 && hour < 12) return 'bg-brand';
    if (hour >= 12 && hour < 17) return 'bg-brand';
    if (hour >= 17 && hour < 21) return 'bg-brand';
    return 'bg-brand';
});

// Concise, context-aware subtext for the hero (the "smart" part of the greeting)
const smarterStatus = computed(() => {
    const xpRemaining =
        props.userStats.maxXPForLevel - props.userStats.currentXP;
    const streak = props.userStats.streak;
    const overdue = todaySummary.value.overdueCount;
    const dueToday = todaySummary.value.dueTodayCount;

    if (overdue > 0)
        return `${overdue} task${overdue === 1 ? '' : 's'} behind schedule.`;
    if (xpRemaining < 200)
        return `${xpRemaining} XP to level ${props.userStats.level + 1}.`;
    if (streak >= 3) return `${streak}-day streak.`;
    if (dueToday > 0)
        return `${dueToday} item${dueToday === 1 ? '' : 's'} due today.`;

    return 'Nothing due.';
});

const isBooted = ref(false);

// ─── Onboarding tour ─────────────────────────────────────────────────────────
// Completion is per user *and* per device (localStorage), so a login from a
// new device replays the walkthrough while skipped/finished devices stay
// quiet. The daily-XP claim prompt is held back until the tour resolves so
// the two overlays never stack.
const dashboardTourPending = ref(false);
const isTourActive = ref(false);

const FOX_WELCOME_STORAGE_PREFIX = 'fox-welcome:v1';
const showFoxWelcomeModal = ref(false);
let foxWelcomeTimer: number | null = null;

const foxWelcomeStorageKey = (): string =>
    `${FOX_WELCOME_STORAGE_PREFIX}:${page.props.auth.user?.public_id ?? 'user'}`;

const markFoxWelcomeSeen = (): void => {
    if (typeof window === 'undefined') return;

    try {
        window.localStorage.setItem(foxWelcomeStorageKey(), 'seen');
    } catch {
        // Ignore storage failures; the modal remains dismissible.
    }
};

const dashboardTourSteps: TourStep[] = [
    {
        id: 'welcome',
        title: 'Welcome to your dashboard',
        body: 'This is your home base — XP, streaks, deadlines and your class leaderboard all live here. Here’s a quick tour (you can skip anytime).',
    },
    {
        id: 'hero',
        target: 'dashboard-hero',
        title: 'Your daily snapshot',
        body: 'A personalized greeting with your rank, level and announcements from your teachers. It refreshes automatically.',
    },
    {
        id: 'study',
        target: 'dashboard-study',
        title: 'Today’s study queue',
        body: 'Jump straight into spaced-repetition flashcards and practice drills. Reviewing cards earns Study XP and keeps your streak moving.',
        visual: {
            kind: 'study-hub',
            image: '/images/onboarding/study-hub.png',
        },
    },
    {
        id: 'today',
        target: 'dashboard-today',
        title: 'Today at a glance',
        body: 'What’s due today, overdue, or coming up in the next 24 hours — plus the single most urgent item so you always know what to do next.',
    },
    {
        id: 'daily-reward',
        target: 'dashboard-daily-reward',
        title: 'Claim your daily XP',
        body: 'Come back every day to claim free XP. Longer login streaks earn bigger bonuses.',
    },
    {
        id: 'level',
        target: 'dashboard-progress',
        mobileTarget: 'dashboard-progress-tabs',
        title: 'Level & XP history',
        body: 'Switch between XP, streak and season in one card. Open your full XP history here — every exam, assignment and daily claim that earned you XP.',
    },
    {
        id: 'streak',
        target: 'dashboard-progress',
        mobileTarget: 'dashboard-progress-tabs',
        title: 'Your streak',
        body: 'The Streak tab shows your login streak. Open it to see your streak calendar and your all-time best.',
    },
    {
        id: 'season',
        target: 'dashboard-progress',
        mobileTarget: 'dashboard-progress-tabs',
        title: 'Season progress',
        body: 'Seasons group your class activities. The Season tab shows how many days remain before the season wraps up.',
    },
    {
        id: 'leaderboard',
        target: 'dashboard-leaderboard',
        title: 'Class leaderboard',
        body: 'See where you rank in your section. Earn XP from activities and daily claims to climb the board.',
    },
    {
        id: 'activity',
        target: 'dashboard-activity',
        mobileTarget: 'dashboard-activity-header',
        title: 'Activity heatmap',
        body: 'Your last four weeks at a glance — the greener, the more consistent you’ve been. That’s the tour, have fun!',
    },
];

interface Assignment {
    id: number;
    title: string;
    description: string;
    dueDate: string;
    dueAtIso?: string | null;
    isOverdue: boolean;
    submitted: boolean;
    status: string;
    grade: string | null;
}

interface LeaderboardUser {
    id: number;
    name: string;
    avatar?: string;
    xp: number;
    level: number;
    xpProgress: number;
    streak: number;
    joinedAt: string;
    weeklyXp: number;
    trend: 'up' | 'down' | 'stable';
    isCurrentUser: boolean;
}

interface LeaderboardData {
    sectionId: number;
    sectionName: string;
    /** Present for the super admin's platform-wide view: which workspace the section belongs to. */
    workspaceId?: number | null;
    workspaceName?: string | null;
    users: LeaderboardUser[];
    userRank: number;
    totalPlayers: number;
}

interface Season {
    id: number;
    name: string;
    startDate?: string | null;
    endDate?: string | null;
}

interface Announcement {
    id: number;
    title: string;
    description: string;
    link?: string;
    sectionName?: string | null;
    createdAt?: string | null;
}

interface Exam {
    id: number;
    title: string;
    description: string;
    exam_date: string;
    exam_date_iso?: string | null;
    starts_at_iso?: string | null;
    ends_at_iso?: string | null;
    is_open_now?: boolean;
    is_upcoming?: boolean;
    has_ended?: boolean;
    duration_minutes: number;
    status: string;
    parts_count: number;
    submitted_parts: number;
    is_completed: boolean;
}

const props = defineProps<{
    claimXp: {
        enabled?: boolean;
        canClaim: boolean;
        amount: number;
        baseXp?: number;
        nextClaimAt: string | null;
        lastClaimedAt?: string | null;
        showPrompt?: boolean;
    };
    bonusXp?: {
        enabled?: boolean;
        canClaim: boolean;
        amount: number;
        nextClaimAt: string | null;
        lastClaimedAt?: string | null;
    };
    studyToday?: {
        due: number;
        new: number;
        limited: boolean;
        reviews_today: number;
        xp_today: number;
        practice_today: number;
        decks: {
            id: number;
            title: string;
            slug: string;
            due: number;
            new: number;
        }[];
    };
    dailyGoal?: DailyGoalData | null;
    courseCatalog?: DashboardCourseItem[];
    certificateSummary?: CertificateSummaryData | null;
    pricing?: DashboardPricingData | null;
    shsCourseOptIn?: {
        needed: boolean;
        canOptIn?: boolean;
        courses: ShsOptInCourse[];
    } | null;
    isCollegeStudent?: boolean;
    requiresOnboarding?: boolean;
    studySetup?: {
        needed: boolean;
        subjects: string[];
        prefs: {
            goals: string[];
            subjects: string[];
            level: string | null;
            daily_minutes: number | null;
            completed_at: string | null;
        } | null;
    };
    resumeLearning?: {
        course: { id: number; name: string };
        lesson: { id: number; title: string; url: string };
        item: { title: string; type_label: string } | null;
        completed_lessons: number;
        total_lessons: number;
    } | null;
    dailyStudyReminder?: DailyStudyReminder | null;
    userStats: {
        totalXP: number;
        level: number;
        currentXP: number;
        maxXPForLevel: number;
        rank: string;
        rankNumber: number;
        totalPlayers: number;
        achievements: number;
        points: number;
        streak: number;
        longestStreak: number;
        joinedAt: string;
    };
    statsBreakdown?: {
        xp: { label: string; amount: number; count: number }[];
        points: { label: string; amount: number; count: number }[];
    };
    xpHistory?: {
        id: number;
        reason: string;
        description: string | null;
        amount: number;
        createdAt: string;
        isClaim: boolean;
    }[];
    loginDates?: string[];
    streakRestore?: {
        enabled: boolean;
        limit: number;
        used: number;
        remaining: number;
        costs: number[];
        nextCost: number;
        restoredDates: string[];
        resetsAt: string | null;
    };
    announcements: Announcement[];
    assignments: Assignment[];
    upcomingExams: Exam[];
    sectionLeaderboards: LeaderboardData[];
    activeSeason: Season | null;
    sectionName?: string | null;
    availableSeasons?: Season[];
    yearWrap?: {
        available: boolean;
        year: number;
        tourId: string;
        seen: boolean;
    } | null;
}>();

const userStats = computed(() => props.userStats);

// Section code onboarding now happens interactively inside Soren's Creator
// Welcome Chat after Study Setup, so the standalone SectionSelectionModal no
// longer auto-pops on boot (it remains available on-demand via "Join section").
const claimPromptReady = ref(true);
const sectionFlowResolved = ref(true);

const tourReplayArmedInit =
    typeof window !== 'undefined' &&
    new URLSearchParams(window.location.search).get('tour') === 'replay';
const welcomeReplayArmed =
    typeof window !== 'undefined' &&
    new URLSearchParams(window.location.search).get('welcome') === 'replay';
const creatorReplayArmed =
    typeof window !== 'undefined' &&
    new URLSearchParams(window.location.search).get('creator') === 'replay';
const wrapReplayArmed =
    typeof window !== 'undefined' &&
    new URLSearchParams(window.location.search).get('wrap') === '2026';

// Legacy dashboard tour and V2 showcase no longer auto-run for new students —
// they are replaced by Section Code → Study Setup → Creator Welcome Chat.
// Both remain replayable via ?tour=replay and ?welcome=replay.
dashboardTourPending.value = tourReplayArmedInit;

if (
    (welcomeReplayArmed || creatorReplayArmed || wrapReplayArmed) &&
    typeof window !== 'undefined'
) {
    const params = new URLSearchParams(window.location.search);
    params.delete('welcome');
    params.delete('creator');
    params.delete('wrap');
    const query = params.toString();
    window.history.replaceState(
        null,
        '',
        `${window.location.pathname}${query ? `?${query}` : ''}${window.location.hash}`,
    );
}

const showWelcomeV2Modal = ref(false);
const welcomeV2Pending = ref(
    typeof window !== 'undefined' && !tourReplayArmedInit && welcomeReplayArmed,
);

// ─── Unified new-student onboarding: Study Setup → Creator Chat (with section code) ──
const showStudySetupModal = ref(false);
const showCreatorWelcomeChat = ref(false);
const creatorChatStartAtTour = ref(false);
const unlockedSectionName = ref<string | null>(null);
const showPaywallModal = ref(false);
const activePaymentConfirmation = ref<PaymentConfirmationData | null>(null);
const showPaymentConfirmation = ref(false);
const showDailyGoalModal = ref(false);
const showStreakMapModal = ref(false);
const showActivityModal = ref(false);
const showDailyClaimModal = ref(false);
const isClaimingDailyXp = ref(false);
const dailyClaimError = ref('');
const dailyClaimSuccess = ref<string | null>(null);
const dailyClaimCountdown = ref('');
let dailyClaimTimer: ReturnType<typeof setInterval> | null = null;

const formatDailyClaimCountdown = (): string => {
    const nextIso = props.claimXp?.nextClaimAt;
    if (!nextIso) {
        return '';
    }
    const diffMs = new Date(nextIso).getTime() - Date.now();
    if (Number.isNaN(diffMs) || diffMs <= 0) {
        return '';
    }
    const totalMinutes = Math.floor(diffMs / 60000);
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;
    const seconds = Math.floor((diffMs % 60000) / 1000);
    if (hours > 0) {
        return `${hours}h ${minutes}m`;
    }
    return `${minutes}m ${String(seconds).padStart(2, '0')}s`;
};

const syncDailyClaimTimer = (): void => {
    dailyClaimCountdown.value = formatDailyClaimCountdown();
    if (dailyClaimTimer) {
        clearInterval(dailyClaimTimer);
        dailyClaimTimer = null;
    }
    if (showDailyClaimModal.value && !props.claimXp?.canClaim) {
        dailyClaimTimer = setInterval(() => {
            dailyClaimCountdown.value = formatDailyClaimCountdown();
        }, 1000);
    }
};

watch([showDailyClaimModal, () => props.claimXp?.canClaim], () => {
    syncDailyClaimTimer();
});

onBeforeUnmount(() => {
    if (dailyClaimTimer) {
        clearInterval(dailyClaimTimer);
        dailyClaimTimer = null;
    }
});

const openDailyClaimModal = (): void => {
    dailyClaimError.value = '';
    dailyClaimSuccess.value = null;
    showDailyClaimModal.value = true;
    syncDailyClaimTimer();
};

const submitDailyClaim = async (): Promise<void> => {
    if (isClaimingDailyXp.value || !props.claimXp?.canClaim) {
        return;
    }
    isClaimingDailyXp.value = true;
    dailyClaimError.value = '';
    dailyClaimSuccess.value = null;

    try {
        const res = await axios.post('/api/claim-xp');
        const gained = Number(
            res.data?.amount ??
                res.data?.claimed_amount ??
                props.claimXp.amount,
        );
        dailyClaimSuccess.value =
            res.data?.already_claimed || res.data?.claimed === false
                ? 'Already claimed today! Come back tomorrow for your next reward.'
                : `+${gained} XP claimed! Your streak and progress have been updated.`;
        manualRefresh();
    } catch (error: unknown) {
        const msg =
            axios.isAxiosError(error) &&
            typeof error.response?.data?.message === 'string'
                ? error.response.data.message
                : 'Could not claim your daily XP right now. Please try again.';
        dailyClaimError.value = msg;
    } finally {
        isClaimingDailyXp.value = false;
    }
};
const showYearWrapModal = ref(false);
const yearWrapDismissedInSession = ref(false);
const yearWrapTourId = computed(
    () => props.yearWrap?.tourId ?? 'year-wrap-2026',
);
const yearWrapAvailable = computed(() => Boolean(props.yearWrap?.available));
const openYearWrap = (): void => {
    showYearWrapModal.value = true;
};
const handleYearWrapClose = (completed: boolean): void => {
    showYearWrapModal.value = false;
    yearWrapDismissedInSession.value = true;
    const scope = page.props.auth.user?.public_id ?? '';
    setTourStatus(yearWrapTourId.value, completed ? 'done' : 'skipped', scope);
};

const dashboardPaywallState = computed<CoursePaywallState>(() => ({
    locked: !(props.pricing?.hasPaidCourseAccess ?? false),
    isGuest: !(props.pricing?.isSectionStudent ?? false),
    hasPaidAccess: props.pricing?.hasPaidCourseAccess ?? false,
    freeModulesCount: 1,
    lockedModulesCount: 0,
    priceLabel: props.pricing?.courseAccessPriceLabel ?? '₱499',
    certificateReleasePriceLabel:
        props.pricing?.certificateReleasePriceLabel ?? '₱199',
    sectionCertificatePaymentRequired:
        props.pricing?.sectionCertificatePaymentRequired ?? true,
    checkoutUrl: props.pricing?.checkoutUrl ?? '/courses/access/checkout',
    joinSectionUrl: props.pricing?.joinSectionUrl ?? '/sections/join-by-code',
    stripeEnabled: props.pricing?.stripeEnabled ?? false,
    returnTo: 'dashboard',
}));

const openDashboardPaywall = (): void => {
    showPaywallModal.value = true;
};

const openLatestReceipt = (): void => {
    const receipt = props.pricing?.latestReceipt;
    if (!receipt) {
        return;
    }
    activePaymentConfirmation.value = receipt;
    showPaymentConfirmation.value = true;
};

const closePaymentConfirmation = (): void => {
    showPaymentConfirmation.value = false;
    activePaymentConfirmation.value = null;
    router.reload({
        only: ['auth', 'pricing', 'certificateSummary'],
    });
};

const handlePaywallUnlocked = (): void => {
    router.reload({
        only: ['auth', 'pricing', 'certificateSummary'],
    });
};

const studySetupFinishedInSession = ref(false);
const creatorChatFinishedInSession = ref(false);
const creatorChatDailyMinutes = ref<number>(
    props.studySetup?.prefs?.daily_minutes ?? 10,
);
const creatorChatSubjects = ref<string[]>(
    props.studySetup?.prefs?.subjects ?? [],
);
const studySetupNeeded = computed(
    () =>
        Boolean(props.studySetup?.needed) && !studySetupFinishedInSession.value,
);
const creatorChatPending = computed(() => {
    const eligible = props.requiresOnboarding ?? props.isCollegeStudent;
    if (
        !eligible ||
        studySetupNeeded.value ||
        creatorChatFinishedInSession.value
    ) {
        return false;
    }

    const scope = page.props.auth.user?.public_id ?? '';
    const status = getTourStatus('creator-welcome', scope);

    return status !== 'done' && status !== 'skipped';
});
const showShsCourseOptIn = ref(false);
const shsOptInStartAtPick = ref(false);
const shsOptInDismissedInSession = ref(false);
const shsNeedsCourseFirst = computed(
    () =>
        Boolean(props.shsCourseOptIn?.canOptIn) &&
        (props.courseCatalog?.length ?? 0) === 0,
);
const openShsCoursePicker = (): void => {
    shsOptInStartAtPick.value = true;
    showShsCourseOptIn.value = true;
};
const shsOptInPending = computed(() => {
    if (
        !props.shsCourseOptIn?.needed ||
        props.shsCourseOptIn.courses.length === 0 ||
        shsOptInDismissedInSession.value
    ) {
        return false;
    }

    const scope = page.props.auth.user?.public_id ?? '';
    const onboarding =
        (page.props as { onboarding?: { tours?: Record<string, string> } })
            .onboarding ?? null;

    return getTourStatus('shs-it-courses-optin', scope, onboarding) === null;
});
const onboardingOverlayActive = computed(
    () =>
        showSectionModal.value ||
        showStudySetupModal.value ||
        showCreatorWelcomeChat.value ||
        showShsCourseOptIn.value ||
        studySetupNeeded.value ||
        creatorChatPending.value ||
        shsOptInPending.value,
);
const showOnboardingBlankCanvas = computed(
    () =>
        !isBanned.value &&
        (showStudySetupModal.value ||
            showCreatorWelcomeChat.value ||
            showShsCourseOptIn.value ||
            studySetupNeeded.value ||
            creatorChatPending.value ||
            shsOptInPending.value),
);

const reloadSectionDashboardProps = (): void => {
    router.reload({
        only: [
            'sectionName',
            'isCollegeStudent',
            'requiresOnboarding',
            'studySetup',
            'dailyStudyReminder',
            'studyToday',
            'dailyGoal',
            'courseCatalog',
            'certificateSummary',
            'shsCourseOptIn',
            'resumeLearning',
            'sectionLeaderboards',
            'upcomingExams',
            'assignments',
            'announcements',
            'onboarding',
        ],
        onFinish: () => {
            sectionFlowResolved.value = true;
            claimPromptReady.value = true;
        },
    });
};

const onSectionJoined = (section?: { id: number; name: string }): void => {
    const wasSectionless = !props.sectionName;
    showSectionModal.value = false;
    if (wasSectionless) {
        claimPromptReady.value = false;
        isClaimModalOpen.value = false;
    }
    if (wasSectionless && section?.name) {
        unlockedSectionName.value = section.name;
    }
    reloadSectionDashboardProps();
};

const openUnlockedPagesTour = (): void => {
    unlockedSectionName.value = null;
    creatorChatStartAtTour.value = true;
    showCreatorWelcomeChat.value = true;
};

const onReplayCreatorTourEvent = (): void => {
    if (isBanned.value) return;
    creatorChatFinishedInSession.value = false;
    creatorChatStartAtTour.value = false;
    showCreatorWelcomeChat.value = true;
};

const onShsOptInFinish = (payload?: ShsOptInFinishPayload): void => {
    shsOptInDismissedInSession.value = true;
    shsOptInStartAtPick.value = false;
    showShsCourseOptIn.value = false;

    const destination = payload?.destination;
    const destinationLabel = payload?.destinationLabel;

    if (destination && destination !== '/dashboard') {
        markDestinationReveal();
        showLoader(`Opening ${destinationLabel || 'page'}...`);
        router.visit(destination, {
            preserveScroll: false,
            onFinish: () => hideLoaderWhenReady(),
            onError: () => hideLoader(),
            onCancel: () => hideLoader(),
        });
        return;
    }

    router.reload({
        only: [
            'courseCatalog',
            'resumeLearning',
            'dailyGoal',
            'studyToday',
            'shsCourseOptIn',
            'onboarding',
        ],
    });
};

const onSectionJoinedFromChat = (): void => {
    reloadSectionDashboardProps();
};

const onSectionModalClose = (): void => {
    showSectionModal.value = false;
    claimPromptReady.value = true;
    sectionFlowResolved.value = true;
};

const onStudySetupFinished = (payload: {
    dailyMinutes: number;
    subjects?: string[];
}): void => {
    studySetupFinishedInSession.value = true;
    showStudySetupModal.value = false;
    creatorChatDailyMinutes.value = payload.dailyMinutes;
    creatorChatSubjects.value =
        payload.subjects ?? props.studySetup?.prefs?.subjects ?? [];
    showCreatorWelcomeChat.value = true;
};

const onCreatorWelcomeFinish = (payload?: {
    destination?: string;
    destinationLabel?: string;
}): void => {
    creatorChatFinishedInSession.value = true;
    showCreatorWelcomeChat.value = false;
    creatorChatStartAtTour.value = false;
    const scope = page.props.auth.user?.public_id ?? '';
    const destination = payload?.destination;
    const destinationLabel = payload?.destinationLabel;
    const shouldRevealDestination = Boolean(destination && destinationLabel);

    // Curtain loader covers the navigation, then wipes away to reveal the
    // page the student picked. The destination layout consumes the flag and
    // animates its content in as the curtain lifts.
    if (shouldRevealDestination) {
        markDestinationReveal();
        showLoader(`Opening ${destinationLabel}...`);
    }

    setTourStatus('creator-welcome', 'done', scope, {
        onFinish: () => {
            if (destination && destination !== '/dashboard') {
                router.visit(destination, {
                    preserveScroll: false,
                    onFinish: () => {
                        if (shouldRevealDestination) {
                            // Re-arm the loader's minDisplayMs timer so the
                            // curtain stays visible long enough for the
                            // destination page to mount before it lifts.
                            // The timer is re-anchored inside GlobalLoader
                            // when pendingHide becomes true.
                            hideLoaderWhenReady();
                        }
                    },
                    onError: () => {
                        if (shouldRevealDestination) {
                            hideLoader();
                        }
                    },
                    onCancel: () => {
                        if (shouldRevealDestination) {
                            hideLoader();
                        }
                    },
                });
            } else if (shouldRevealDestination) {
                hideLoaderWhenReady();
            }
        },
    });
    setTourStatus('welcome-v2', 'done', scope, { persistRemote: false });
    setTourStatus('dashboard', 'done', scope, { persistRemote: false });
    markFoxWelcomeSeen();
    markDailyReminderSeen();
    dailyReminderResolved.value = true;
};

// The tour waits for boot + the section flow + the v2 welcome showcase, and
// never runs for banned users.
const tourCanStart = computed(
    () =>
        isBooted.value &&
        !isBanned.value &&
        claimPromptReady.value &&
        !onboardingOverlayActive.value &&
        !welcomeV2Pending.value &&
        !showWelcomeV2Modal.value &&
        tourReplayArmedInit,
);

const resolveWelcomeV2 = (status: 'done' | 'skipped'): void => {
    showWelcomeV2Modal.value = false;
    welcomeV2Pending.value = false;
    setTourStatus('welcome-v2', status, page.props.auth.user?.public_id ?? '');
};

const exploreStudyFromWelcome = (): void => {
    resolveWelcomeV2('done');
    router.visit('/study');
};

// ─── Claim → Echo sequencing ───────────────────────────────────────────────
// The daily-claim auto-prompt must run first (when present), then the Echo
// welcome. Without this, the claim modal opens instantly on login while the
// Echo modal fires 500ms later — stacking both overlays at once. The claim
// button reports its modal visibility via prompt-open/prompt-close so Echo
// waits until the claim flow is fully resolved (dismissed or claimed).
const isClaimModalOpen = ref(false);
const claimPromptResolved = ref(false);
const showSectionModal = ref(false);

const handleClaimPromptOpen = (): void => {
    isClaimModalOpen.value = true;
};

const handleClaimPromptClose = (): void => {
    isClaimModalOpen.value = false;
    claimPromptResolved.value = true;
};

// True while a claim prompt still needs to run first in this session. The
// server prop stays true after a "Later" dismiss (it only flips on reload),
// so the local `claimPromptResolved` flag is what unblocks Echo afterwards.
// Mobile has no auto-prompt modal (MobileDashboard only shows a static
// reward tile), so Echo must not wait there — otherwise it would be blocked
// forever with nothing to resolve it.
const needsClaimFirst = computed(
    () =>
        isMdUp.value &&
        claimPromptReady.value &&
        !onboardingOverlayActive.value &&
        !welcomeV2Pending.value &&
        !showWelcomeV2Modal.value &&
        !dashboardTourPending.value &&
        !isTourActive.value &&
        Boolean(props.claimXp.showPrompt && props.claimXp.canClaim) &&
        !claimPromptResolved.value,
);

// Auto-popup for the legacy Echo welcome modal is disabled in favor of
// Section Code → Study Setup → Creator Welcome Chat.
const foxWelcomeCanOpen = computed(
    () => false && !isClaimModalOpen.value && !needsClaimFirst.value,
);

const scheduleFoxWelcome = (): void => {
    if (!foxWelcomeCanOpen.value || foxWelcomeTimer !== null) return;

    foxWelcomeTimer = window.setTimeout(() => {
        foxWelcomeTimer = null;

        if (foxWelcomeCanOpen.value) {
            showFoxWelcomeModal.value = true;
        }
    }, 500);
};

const dismissFoxWelcome = (): void => {
    if (foxWelcomeTimer !== null) {
        window.clearTimeout(foxWelcomeTimer);
        foxWelcomeTimer = null;
    }

    showFoxWelcomeModal.value = false;
    markFoxWelcomeSeen();
};

const onTourResolved = () => {
    dashboardTourPending.value = false;
    isTourActive.value = false;
    // Leave the progress card the way the user found it.
    progressCardRef.value?.setActivePane('xp');
};

// QA escape hatch (no UI): visiting /dashboard?tour=replay resets the
// dashboard tour and plays it again. Needed because a resolved tour never
// auto-replays — without this, tour changes cannot be re-verified.
const tourRef = ref<InstanceType<typeof OnboardingTour> | null>(null);
let tourReplayArmed =
    typeof window !== 'undefined' &&
    new URLSearchParams(window.location.search).get('tour') === 'replay';

if (tourReplayArmed && typeof window !== 'undefined') {
    const params = new URLSearchParams(window.location.search);
    params.delete('tour');
    const query = params.toString();
    window.history.replaceState(
        null,
        '',
        `${window.location.pathname}${query ? `?${query}` : ''}${window.location.hash}`,
    );
}

watch(
    tourCanStart,
    (ok) => {
        if (ok && tourReplayArmed) {
            tourReplayArmed = false;
            resetTourStatus('dashboard', page.props.auth.user?.public_id ?? '');
            window.setTimeout(() => {
                tourRef.value?.begin();
            }, 600);
        }
    },
    { immediate: true },
);

// The level / streak / season tour steps all spotlight the consolidated
// progress card — flip its tab to the pane each step talks about so the
// highlighted content matches the copy (the card otherwise stays on XP).
const progressCardRef = ref<InstanceType<typeof ProgressCard> | null>(null);
const tourPaneByStep: Record<string, 'xp' | 'streak' | 'season'> = {
    level: 'xp',
    streak: 'streak',
    season: 'season',
};
const onDashboardTourStep = (stepId: string): void => {
    const pane = tourPaneByStep[stepId];
    if (pane) progressCardRef.value?.setActivePane(pane);
};

// Gate the auto-prompt behind the section flow (see claimPromptReady above)
// and the onboarding tour, so overlays never stack on top of each other.
const claimXpForPrompt = computed(() => ({
    ...props.claimXp,
    showPrompt:
        claimPromptReady.value &&
        !onboardingOverlayActive.value &&
        !welcomeV2Pending.value &&
        !showWelcomeV2Modal.value &&
        !dashboardTourPending.value &&
        !isTourActive.value &&
        !showFoxWelcomeModal.value &&
        !showDailyReminderModal.value &&
        !dailyReminderPending.value &&
        Boolean(props.claimXp.showPrompt),
}));

// ─── Once-a-day study reminder ─────────────────────────────────────────────
// After section / welcome / tour / claim / Echo all resolve, the first
// dashboard visit of a calendar day shows the student's daily-plan reminder
// once. The dismissal is stored per user *and* per date in localStorage, so
// reloading, logging in again the same day, or polling never re-shows it —
// but it comes back tomorrow. It is the last overlay in the boot chain.
const DAILY_REMINDER_PREFIX = 'daily-study-reminder:v1';
const showDailyReminderModal = ref(false);
const dailyReminderResolved = ref(false);
const dailyReminderPending = ref(false);
let dailyReminderTimer: number | null = null;

const dailyReminderStorageKey = (): string =>
    `${DAILY_REMINDER_PREFIX}:${page.props.auth.user?.public_id ?? 'user'}`;

const todayKey = (): string => {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${now.getFullYear()}-${month}-${day}`;
};

const hasSeenDailyReminderToday = (): boolean => {
    if (typeof window === 'undefined') return true;
    try {
        return (
            window.localStorage.getItem(dailyReminderStorageKey()) ===
            todayKey()
        );
    } catch {
        return true;
    }
};

const markDailyReminderSeen = (): void => {
    if (typeof window === 'undefined') return;
    try {
        window.localStorage.setItem(dailyReminderStorageKey(), todayKey());
    } catch {
        // Ignore storage failures; the modal remains dismissible.
    }
};

const dailyReminderShouldShow = computed<boolean>(() => {
    const reminder = props.dailyStudyReminder;
    if (!reminder?.needed) return false;
    if (isBanned.value || !sectionFlowResolved.value) return false;
    if (onboardingOverlayActive.value) return false;
    if (showSectionModal.value) return false;
    if (welcomeV2Pending.value || showWelcomeV2Modal.value) return false;
    if (dashboardTourPending.value || isTourActive.value) return false;
    if (isClaimModalOpen.value || needsClaimFirst.value) return false;
    if (showFoxWelcomeModal.value) return false;
    if (dailyReminderResolved.value) return false;
    return true;
});

const scheduleDailyReminder = (): void => {
    if (!dailyReminderShouldShow.value || dailyReminderTimer !== null) return;
    if (dailyReminderPending.value || showDailyReminderModal.value) return;
    if (hasSeenDailyReminderToday()) {
        dailyReminderResolved.value = true;
        return;
    }
    dailyReminderPending.value = true;
    dailyReminderTimer = window.setTimeout(() => {
        dailyReminderTimer = null;
        if (dailyReminderShouldShow.value && !hasSeenDailyReminderToday()) {
            showDailyReminderModal.value = true;
        } else {
            dailyReminderPending.value = false;
        }
    }, 400);
};

watch(
    [
        isBooted,
        isBanned,
        claimPromptReady,
        sectionFlowResolved,
        showSectionModal,
        welcomeV2Pending,
        showWelcomeV2Modal,
        dashboardTourPending,
        isTourActive,
        isClaimModalOpen,
        needsClaimFirst,
        showFoxWelcomeModal,
        dailyReminderResolved,
        showDailyReminderModal,
    ],
    scheduleDailyReminder,
    { immediate: true },
);

const dismissDailyReminder = (): void => {
    if (dailyReminderTimer !== null) {
        window.clearTimeout(dailyReminderTimer);
        dailyReminderTimer = null;
    }
    showDailyReminderModal.value = false;
    dailyReminderPending.value = false;
    dailyReminderResolved.value = true;
    markDailyReminderSeen();
};

// Dismissals persist per user across sessions (localStorage), seeded into a
// reactive Set so both compositions stay in sync.
const dismissedAnnouncementIds = reactive(new Set<number>());
const DISMISSED_ANNOUNCEMENTS_KEY = (): string =>
    `dashboard:dismissed-announcements:${
        page.props.auth.user?.public_id ?? 'user'
    }`;

const loadDismissedAnnouncements = (): void => {
    if (typeof window === 'undefined') return;
    try {
        const raw = window.localStorage.getItem(DISMISSED_ANNOUNCEMENTS_KEY());
        if (!raw) return;
        for (const id of JSON.parse(raw) as number[])
            dismissedAnnouncementIds.add(id);
    } catch {
        // Corrupt or unavailable storage — in-memory dismissal still works.
    }
};
loadDismissedAnnouncements();

const dismissAnnouncement = (id: number): void => {
    dismissedAnnouncementIds.add(id);
    try {
        window.localStorage.setItem(
            DISMISSED_ANNOUNCEMENTS_KEY(),
            JSON.stringify([...dismissedAnnouncementIds]),
        );
    } catch {
        // Ignore storage failures; dismissal remains session-only.
    }
};

const announcements = computed(() =>
    props.announcements.filter((a) => !dismissedAnnouncementIds.has(a.id)),
);
const sectionLeaderboards = computed(() => props.sectionLeaderboards);

const streak = computed(() => ({
    loginDates: props.loginDates ?? [],
}));

// Unified list of items with due-dates for "Today" + "Next Up"
interface DueItem {
    kind: 'exam' | 'assignment';
    title: string;
    dueAt: Date;
    href: string;
    meta?: string;
    isCompleted: boolean;
    isOverdue: boolean;
}

const dueItems = computed<DueItem[]>(() => {
    const items: DueItem[] = [];

    for (const a of props.assignments ?? []) {
        if (!a.dueAtIso) continue;
        const dueAt = new Date(a.dueAtIso);
        if (Number.isNaN(dueAt.getTime())) continue;
        items.push({
            kind: 'assignment',
            title: a.title,
            dueAt,
            href: '/activities',
            meta: a.description,
            isCompleted: a.submitted,
            isOverdue: a.isOverdue,
        });
    }

    for (const e of props.upcomingExams ?? []) {
        // Closed / draft exams are not actionable — they must not count as
        // today, overdue, next-24h, or "next exam".
        if (e.status !== 'published') continue;
        if (!e.exam_date_iso && !e.starts_at_iso) continue;
        const dueAt = new Date(e.starts_at_iso || e.exam_date_iso || '');
        if (Number.isNaN(dueAt.getTime())) continue;
        items.push({
            kind: 'exam',
            title: e.title,
            dueAt,
            href: '/activities',
            meta: `${e.submitted_parts}/${e.parts_count} parts · ${e.duration_minutes}m`,
            isCompleted: e.is_completed,
            isOverdue: dueAt.getTime() < Date.now() && !e.is_completed,
        });
    }

    return items;
});

const todaySummary = computed(() => {
    const start = new Date();
    start.setHours(0, 0, 0, 0);
    const endOfDay = start.getTime() + 86_400_000;
    const in24h = Date.now() + 86_400_000;

    let dueTodayCount = 0;
    let overdueCount = 0;
    let upcoming24hCount = 0;

    for (const item of dueItems.value) {
        if (item.isCompleted) continue;
        const t = item.dueAt.getTime();
        if (t < Date.now()) {
            overdueCount += 1;
            continue;
        }
        if (t >= start.getTime() && t < endOfDay) dueTodayCount += 1;
        if (t < in24h) upcoming24hCount += 1;
    }

    return { dueTodayCount, overdueCount, upcoming24hCount };
});

// Shared section selection for the dashboard's two leaderboard instances
// (Top-3 band + full rankings card). Kept here so picking a section in the
// rankings immediately updates the band's Top 3 as well — on desktop and (via
// MobileDashboard) on mobile. Initialized from the same localStorage key the
// standalone /leaderboard page uses, so the choice persists across visits.
const LEADERBOARD_SECTION_STORAGE_KEY = 'leaderboard_active_section_id';

const readStoredLeaderboardSectionId = (): number | null => {
    if (typeof window === 'undefined') return null;
    try {
        const raw = window.localStorage.getItem(
            LEADERBOARD_SECTION_STORAGE_KEY,
        );
        if (!raw) return null;
        const id = Number.parseInt(raw, 10);
        return Number.isFinite(id) ? id : null;
    } catch {
        return null;
    }
};

const storedLeaderboardSectionId = readStoredLeaderboardSectionId();

const leaderboardSectionId = ref<number | null>(
    sectionLeaderboards.value.some(
        (s) => s.sectionId === storedLeaderboardSectionId,
    )
        ? storedLeaderboardSectionId
        : null,
);

const primaryLeaderboard = computed(
    () =>
        sectionLeaderboards.value.find(
            (s) => s.sectionId === leaderboardSectionId.value,
        ) ??
        sectionLeaderboards.value[0] ??
        null,
);

// Serializable task list for the TodayPanel (both compositions).
const todayTasks = computed<TodayTask[]>(() =>
    dueItems.value.map((item) => ({
        kind: item.kind,
        title: item.title,
        dueAtIso: item.dueAt.toISOString(),
        href: item.href,
        meta: item.meta,
        isCompleted: item.isCompleted,
        isOverdue: item.isOverdue,
    })),
);

const isLeaderboardExpanded = ref(false);
const showStreakCalendar = ref(false);

watch(
    () => props.sectionName,
    (newSection) => {
        if (newSection) {
            showSectionModal.value = false;
            claimPromptReady.value = true;
            sectionFlowResolved.value = true;
        }
    },
    { immediate: true },
);

watch(
    [
        isBooted,
        isBanned,
        sectionFlowResolved,
        showSectionModal,
        studySetupNeeded,
        showCreatorWelcomeChat,
    ],
    () => {
        if (
            isBooted.value &&
            !isBanned.value &&
            sectionFlowResolved.value &&
            !showSectionModal.value &&
            studySetupNeeded.value &&
            !showStudySetupModal.value &&
            !showCreatorWelcomeChat.value
        ) {
            showStudySetupModal.value = true;
        }
    },
    { immediate: true },
);

watch(
    [
        isBooted,
        isBanned,
        sectionFlowResolved,
        showSectionModal,
        studySetupNeeded,
        creatorChatPending,
        showStudySetupModal,
        showCreatorWelcomeChat,
    ],
    () => {
        if (
            isBooted.value &&
            !isBanned.value &&
            sectionFlowResolved.value &&
            !showSectionModal.value &&
            !studySetupNeeded.value &&
            creatorChatPending.value &&
            !showStudySetupModal.value &&
            !showCreatorWelcomeChat.value
        ) {
            showCreatorWelcomeChat.value = true;
        }
    },
    { immediate: true },
);

watch(
    [
        isBooted,
        isBanned,
        sectionFlowResolved,
        showSectionModal,
        showStudySetupModal,
        showCreatorWelcomeChat,
        studySetupNeeded,
        creatorChatPending,
        shsOptInPending,
    ],
    () => {
        if (
            isBooted.value &&
            !isBanned.value &&
            sectionFlowResolved.value &&
            !showSectionModal.value &&
            !showStudySetupModal.value &&
            !showCreatorWelcomeChat.value &&
            !studySetupNeeded.value &&
            !creatorChatPending.value &&
            shsOptInPending.value &&
            !showShsCourseOptIn.value
        ) {
            showShsCourseOptIn.value = true;
        }
    },
    { immediate: true },
);

watch(
    showOnboardingBlankCanvas,
    (active) => {
        if (typeof document === 'undefined') return;
        const overflow = active ? 'hidden' : '';
        document.documentElement.style.overflow = overflow;
        document.body.style.overflow = overflow;
    },
    { immediate: true },
);

watch(
    [isBooted, isBanned],
    () => {
        if (isBooted.value && !isBanned.value && creatorReplayArmed) {
            showCreatorWelcomeChat.value = true;
        }
    },
    { immediate: true },
);

watch(
    [isBooted, isBanned, claimPromptReady, showSectionModal, welcomeV2Pending],
    () => {
        if (
            isBooted.value &&
            !isBanned.value &&
            claimPromptReady.value &&
            !showSectionModal.value &&
            welcomeV2Pending.value &&
            !showWelcomeV2Modal.value
        ) {
            if (welcomeReplayArmed) {
                resetTourStatus(
                    'welcome-v2',
                    page.props.auth.user?.public_id ?? '',
                );
            }
            showWelcomeV2Modal.value = true;
        }
    },
    { immediate: true },
);

watch(
    [
        isBooted,
        welcomeV2Pending,
        showWelcomeV2Modal,
        dashboardTourPending,
        isTourActive,
        claimPromptReady,
        showSectionModal,
        isClaimModalOpen,
        claimPromptResolved,
        needsClaimFirst,
    ],
    scheduleFoxWelcome,
    { immediate: true },
);

watch(
    [
        isBooted,
        isBanned,
        yearWrapAvailable,
        yearWrapDismissedInSession,
        showSectionModal,
        showStudySetupModal,
        showCreatorWelcomeChat,
        showShsCourseOptIn,
        showWelcomeV2Modal,
        showPaymentConfirmation,
        studySetupNeeded,
        creatorChatPending,
        shsOptInPending,
        welcomeV2Pending,
    ],
    () => {
        if (
            !isBooted.value ||
            isBanned.value ||
            !yearWrapAvailable.value ||
            yearWrapDismissedInSession.value ||
            showYearWrapModal.value
        ) {
            return;
        }

        if (
            showSectionModal.value ||
            showStudySetupModal.value ||
            showCreatorWelcomeChat.value ||
            showShsCourseOptIn.value ||
            showWelcomeV2Modal.value ||
            showPaymentConfirmation.value ||
            Boolean(
                (page.props as { paymentConfirmation?: unknown })
                    .paymentConfirmation,
            ) ||
            studySetupNeeded.value ||
            creatorChatPending.value ||
            shsOptInPending.value ||
            welcomeV2Pending.value
        ) {
            return;
        }

        const scope = page.props.auth.user?.public_id ?? '';
        const onboarding =
            (page.props as { onboarding?: { tours?: Record<string, string> } })
                .onboarding ?? null;
        const alreadySeen =
            Boolean(props.yearWrap?.seen) ||
            getTourStatus(yearWrapTourId.value, scope, onboarding) !== null;

        if (wrapReplayArmed || !alreadySeen) {
            showYearWrapModal.value = true;
        }
    },
    { immediate: true },
);

const handleVisibilityChange = () => {
    if (document.hidden) {
        pausePolling();
    } else if (!showBanModal.value) {
        resumePolling();
        // Fire an immediate sync so stale data updates right away
        manualRefresh();
    }
};

onMounted(() => {
    document.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener(
        'lsi:replay-creator-tour',
        onReplayCreatorTourEvent,
    );

    // Sync isBooted with global loader
    if (!isLoaderVisible.value) {
        isBooted.value = true;
    }

    watch(
        isLoaderVisible,
        (visible) => {
            if (!visible) {
                isBooted.value = true;
            }
        },
        { immediate: true },
    );

    // Kick off polling (respect current tab visibility)
    if (!document.hidden) {
        resumePolling();
    }

    // Skip the refresh on the session's very first mount: the server just
    // rendered fresh props, so a reload would be a wasted request. Every
    // later remount may be a stale restore (sidebar prefetch cache / history
    // state / back-nav) — e.g. after submitting an exam the upcoming-exam
    // cards would keep showing the pre-submission state — so sync immediately
    // instead of waiting for the next poll tick. Skipped while the tab is
    // hidden — the visibility handler refreshes as soon as it becomes visible.
    if (hasPageMountedBefore('dashboard') && !document.hidden) {
        manualRefresh();
    }

    // New students with no section already open SectionSelectionModal immediately
    // over the blank onboarding canvas — no delayed dashboard flash.
    if (isBanned.value) {
        pausePolling();
        setTimeout(() => {
            showBanModal.value = true;
        }, 450);
    }
});

// Pause/resume polling in response to ban modal
watch(showBanModal, (open) => {
    if (open) {
        pausePolling();
    } else if (!document.hidden) {
        resumePolling();
    }
});

onBeforeUnmount(() => {
    window.removeEventListener(
        'lsi:replay-creator-tour',
        onReplayCreatorTourEvent,
    );
    if (typeof document !== 'undefined') {
        document.documentElement.style.overflow = '';
        document.body.style.overflow = '';
    }
    document.removeEventListener('visibilitychange', handleVisibilityChange);
    pausePolling();
    if (foxWelcomeTimer !== null) {
        window.clearTimeout(foxWelcomeTimer);
    }
    if (dailyReminderTimer !== null) {
        window.clearTimeout(dailyReminderTimer);
    }
});

const handleLogout = () => {
    sessionStorage.setItem('logged_out', 'true');
    router.post(logout());
};
</script>

<template>
    <Head title="Dashboard" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            ref="dashboardContainer"
            class="dashboard-ui mobile-ui-page relative flex h-full w-full max-w-full min-w-0 flex-1 flex-col gap-4 overflow-hidden bg-background p-3 sm:gap-5 sm:p-6 md:gap-7 md:p-8"
            :class="{
                'pointer-events-none blur-sm select-none': showBanModal,
            }"
        >
            <!-- Skeleton loader (shown while booting) -->
            <DashboardSkeleton v-if="!isBooted" />

            <!-- Dedicated mobile composition. Gated on isMdUp (not just
                 CSS) so the desktop tree below never mounts on phones —
                 previously both compositions were always mounted and only
                 hidden with `hidden md:block` / `md:hidden`, which meant
                 phones paid full render/reactivity/GSAP cost for a second,
                 invisible desktop dashboard on every poll tick. isMdUp is
                 seeded synchronously (before mount), so this doesn't
                 introduce a first-paint flash. -->
            <MobileDashboard
                v-if="isBooted && !isMdUp"
                :user-name="userName"
                :user-avatar="userAvatar"
                :profile-href="userProfileHref"
                :user-stats="userStats"
                :announcements="announcements"
                :time-based-greeting="personalizedGreeting"
                :greeting-theme="greetingTheme"
                :is-refreshing="isRefreshing"
                :today-tasks="todayTasks"
                :study-today="props.studyToday"
                :daily-goal="props.dailyGoal ?? null"
                :course-catalog="props.courseCatalog ?? []"
                :certificate-summary="props.certificateSummary ?? null"
                :pricing="props.pricing ?? null"
                :can-add-shs-courses="Boolean(props.shsCourseOptIn?.canOptIn)"
                :resume-learning="props.resumeLearning ?? undefined"
                @open-shs-optin="openShsCoursePicker"
                @open-paywall="openDashboardPaywall"
                @view-receipt="openLatestReceipt"
                :claim-xp="claimXpForPrompt"
                :bonus-xp="props.bonusXp"
                :stats-breakdown="props.statsBreakdown"
                :xp-history="props.xpHistory"
                :login-dates="streak.loginDates"
                :streak-restore="props.streakRestore ?? null"
                :section-leaderboards="sectionLeaderboards"
                :active-season="activeSeason"
                :available-seasons="props.availableSeasons ?? []"
                :primary-leaderboard="primaryLeaderboard"
                :leaderboard-expanded="isLeaderboardExpanded"
                :leaderboard-section-id="leaderboardSectionId"
                :show-year-wrap="yearWrapAvailable"
                @update:leaderboard-section-id="leaderboardSectionId = $event"
                @close-announcement="dismissAnnouncement"
                @refresh="manualRefresh"
                @open-section-modal="showSectionModal = true"
                @open-year-wrap="openYearWrap"
                @claimed="manualRefresh"
                @toggle-leaderboard="
                    isLeaderboardExpanded = !isLeaderboardExpanded
                "
            />

            <!-- Desktop composition. Real v-if="isMdUp" (see the
                 MobileDashboard block above) instead of `hidden md:block` —
                 isMdUp/!isMdUp are exact complements, so exactly one of the
                 two compositions is ever mounted, with no dual-mount or gap
                 window at any width. Content renders statically — no entrance
                 animations; the boot skeleton covers the loading state. -->
            <div
                v-if="isMdUp && isBooted"
                class="dashboard-desktop-composition flex w-full min-w-0 flex-col gap-3 pb-20 sm:gap-4"
            >
                <!-- Celebratory unlock banner when a self-study student joins a class section -->
                <div
                    v-if="unlockedSectionName"
                    data-testid="section-unlocked-banner"
                    class="surface-card flex flex-wrap items-center justify-between gap-3 border border-emerald-500/25 bg-emerald-500/[0.06] px-4 py-3 dark:border-emerald-400/25 dark:bg-emerald-400/[0.08]"
                >
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-300"
                        >
                            <Sparkles class="h-4 w-4" />
                        </span>
                        <p class="text-[13.5px] leading-snug text-foreground">
                            Welcome to
                            <span class="font-semibold">{{
                                unlockedSectionName
                            }}</span
                            >! Activity Hub, Calendar, Library Hub, and Grades
                            are now unlocked.
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            data-testid="section-unlocked-tour-cta"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-foreground px-3.5 py-1.5 text-[12.5px] font-medium text-background transition-opacity hover:opacity-90"
                            @click="openUnlockedPagesTour"
                        >
                            Tour new pages
                            <ArrowRight class="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="button"
                            aria-label="Dismiss notice"
                            class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            @click="unlockedSectionName = null"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>

                <!-- Command bar: greeting, level chip, announcements, claim, refresh -->
                <CommandBar
                    data-tour="dashboard-hero"
                    class="dashboard-hero"
                    :user-name="userName"
                    :user-avatar="userAvatar"
                    :profile-href="userProfileHref"
                    :level="userStats.level"
                    :current-xp="userStats.currentXP"
                    :max-xp-for-level="userStats.maxXPForLevel"
                    :greeting="personalizedGreeting"
                    :status-line="smarterStatus"
                    :announcements="announcements"
                    :is-refreshing="isRefreshing"
                    :claim-xp="claimXpForPrompt"
                    :streak="userStats.streak"
                    :show-year-wrap="yearWrapAvailable"
                    @close-announcement="dismissAnnouncement"
                    @refresh="manualRefresh"
                    @open-section-modal="showSectionModal = true"
                    @open-year-wrap="openYearWrap"
                    @claimed="manualRefresh"
                    @prompt-open="handleClaimPromptOpen"
                    @prompt-close="handleClaimPromptClose"
                />

                <!-- Top Obsidian Bento Row: 3 clean columns on xl, 2 on lg, 1 on tablet portrait -->
                <div
                    class="grid min-w-0 grid-cols-1 items-stretch gap-3 sm:gap-4 lg:grid-cols-12"
                >
                    <!-- Left Column: XP Quick Hero (with popup triggers) + Resume Learning -->
                    <div
                        class="flex min-w-0 flex-col gap-3 sm:gap-4 lg:col-span-7 xl:col-span-5"
                    >
                        <DashboardQuickHero
                            data-tour="dashboard-progress"
                            :total-xp="userStats.totalXP"
                            :level="userStats.level"
                            :current-xp="userStats.currentXP"
                            :max-xp-for-level="userStats.maxXPForLevel"
                            :streak="userStats.streak"
                            :season-name="activeSeason?.name ?? null"
                            :can-claim-xp="claimXpForPrompt.canClaim"
                            :claim-amount="claimXpForPrompt.amount"
                            :primary-course-url="
                                props.resumeLearning?.lesson?.url ??
                                props.courseCatalog?.[0]?.url ??
                                '/study'
                            "
                            @claim="openDailyClaimModal"
                            @open-daily-goal="showDailyGoalModal = true"
                            @open-streak-map="showStreakMapModal = true"
                            @open-activity="showActivityModal = true"
                            @open-calendar="showStreakCalendar = true"
                        />

                        <ResumeLearningCard
                            v-if="props.resumeLearning"
                            data-testid="resume-learning-card"
                            :resume="props.resumeLearning"
                        />
                        <section
                            v-else
                            data-testid="resume-learning-empty"
                            class="surface-card relative flex w-full min-w-0 flex-1 flex-col justify-between gap-4 overflow-hidden rounded-[24px] border border-border/80 bg-card p-5 shadow-sm sm:p-6 dark:border-white/[0.08] dark:bg-[#111113]"
                        >
                            <div
                                class="pointer-events-none absolute -top-20 -right-16 h-52 w-52 rounded-full bg-brand/[0.08] blur-3xl dark:bg-white/[0.04]"
                                aria-hidden="true"
                            />
                            <div class="relative space-y-1.5">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold tracking-[0.04em] text-brand uppercase"
                                >
                                    <BookOpen class="h-3 w-3" />
                                    {{
                                        props.shsCourseOptIn?.canOptIn
                                            ? 'IT & tech courses'
                                            : 'Learning hub'
                                    }}
                                </span>
                                <h2
                                    class="text-[20px] font-semibold tracking-tight text-foreground sm:text-[22px]"
                                >
                                    {{
                                        props.shsCourseOptIn?.canOptIn
                                            ? props.pricing?.hasPaidCourseAccess
                                                ? 'Explore courses'
                                                : 'Explore IT & tech courses'
                                            : 'Ready for your next session'
                                    }}
                                </h2>
                                <p
                                    class="max-w-xl text-[13.5px] leading-relaxed text-muted-foreground"
                                >
                                    {{
                                        props.shsCourseOptIn?.canOptIn
                                            ? props.pricing?.hasPaidCourseAccess
                                                ? 'Pick courses to add to your dashboard and earn verified certificates.'
                                                : 'Want to learn real-world IT skills alongside your Senior High classes? Pick courses anytime and earn verified certificates.'
                                            : 'Explore guided courses, daily flashcard recall, and earn verified certificates as you finish each track.'
                                    }}
                                </p>
                            </div>
                            <div
                                class="relative flex flex-wrap items-center gap-2.5"
                            >
                                <button
                                    v-if="props.shsCourseOptIn?.canOptIn"
                                    type="button"
                                    data-testid="shs-reoptin-cta"
                                    class="inline-flex min-h-[42px] cursor-pointer items-center justify-center gap-2 rounded-full bg-primary px-5 py-2 text-[13.5px] font-semibold text-primary-foreground shadow-sm transition-all hover:bg-primary/90"
                                    @click="openShsCoursePicker"
                                >
                                    <Sparkles class="h-4 w-4" />
                                    {{
                                        props.pricing?.hasPaidCourseAccess
                                            ? 'Add courses'
                                            : 'Explore IT courses'
                                    }}
                                    <ArrowRight class="h-4 w-4" />
                                </button>
                                <Link
                                    v-else
                                    :href="
                                        props.courseCatalog?.[0]?.url ??
                                        '/study'
                                    "
                                    class="inline-flex min-h-[42px] items-center justify-center gap-2 rounded-full bg-primary px-5 py-2 text-[13.5px] font-semibold text-primary-foreground shadow-sm transition-all hover:bg-primary/90"
                                >
                                    <BookOpen class="h-4 w-4" />
                                    {{
                                        props.courseCatalog?.[0]
                                            ? 'Open course'
                                            : 'Browse study hub'
                                    }}
                                    <ArrowRight class="h-4 w-4" />
                                </Link>
                                <button
                                    v-if="!props.sectionName"
                                    type="button"
                                    class="inline-flex min-h-[42px] cursor-pointer items-center justify-center rounded-full border border-border/70 bg-background/60 px-4 py-2 text-[13px] font-medium text-foreground transition-colors hover:bg-muted dark:border-white/10 dark:bg-white/[0.04] dark:hover:bg-white/10"
                                    @click="showSectionModal = true"
                                >
                                    Join class section
                                </button>
                            </div>
                        </section>
                    </div>

                    <!-- Center Column: Metallic LSI Pro Member Card -->
                    <div
                        class="flex min-w-0 flex-col lg:col-span-5 xl:col-span-4"
                    >
                        <DashboardPricingCard
                            v-if="props.pricing"
                            class="h-full"
                            :pricing="props.pricing"
                            :section-name="props.sectionName || null"
                            @open-paywall="openDashboardPaywall"
                            @view-receipt="openLatestReceipt"
                        />
                    </div>

                    <!-- Right Column: Compact Activity Ledger + Up Next Tasks -->
                    <div
                        class="flex min-w-0 flex-col gap-3 sm:gap-4 lg:col-span-12 xl:col-span-3"
                    >
                        <DashboardActivityLedger
                            data-tour="dashboard-activity-header"
                            class="h-full"
                            :items="props.xpHistory ?? []"
                            @open-calendar="showStreakCalendar = true"
                        />
                    </div>
                </div>

                <!-- Today / Up Next Tasks (only shown inline when tasks exist) -->
                <div
                    v-if="todayTasks.length > 0"
                    class="min-w-0"
                    data-tour="dashboard-today"
                >
                    <TodayPanel :tasks="todayTasks" />
                </div>

                <!-- Full-width Courses Shelf -->
                <CoursesShelfCard
                    :courses="props.courseCatalog ?? []"
                    :certificate-summary="props.certificateSummary ?? null"
                    :can-add-courses="Boolean(props.shsCourseOptIn?.canOptIn)"
                    @add-courses="openShsCoursePicker"
                />

                <!-- Full-width Leaderboard (no longer squeezed!) -->
                <div
                    id="dashboard-leaderboard-card"
                    class="surface-card w-full min-w-0 rounded-[24px] p-3 sm:p-4 dark:border-white/[0.08] dark:bg-[#111113]"
                    data-tour="dashboard-leaderboard"
                >
                    <div
                        class="min-w-0"
                        data-tour="dashboard-leaderboard-podium"
                    >
                        <ImprovedLeaderboard
                            :section-leaderboards="sectionLeaderboards"
                            :active-season-name="activeSeason?.name"
                            :available-seasons="props.availableSeasons ?? []"
                            :active-section-id="leaderboardSectionId"
                            @update:active-section-id="
                                leaderboardSectionId = $event
                            "
                            show-view-button
                            show-join-button
                            @open-section-modal="showSectionModal = true"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- Blank opaque canvas during initial onboarding (Section → Study Setup → Creator Chat) so the dashboard stays hidden until finished -->
        <div
            v-if="showOnboardingBlankCanvas"
            data-testid="onboarding-blank-canvas"
            class="fixed inset-0 z-40 bg-[#F7F6F3] dark:bg-black"
            aria-hidden="true"
        />

        <SectionSelectionModal
            :show="showSectionModal"
            :stay-on-page="true"
            :continue-label="studySetupNeeded ? 'Continue' : 'Enter Dashboard'"
            @joined="onSectionJoined"
            @close="onSectionModalClose"
        />

        <StudySetupFlow
            :open="showStudySetupModal"
            :subjects="props.studySetup?.subjects ?? []"
            :prefs="props.studySetup?.prefs ?? null"
            @finish="onStudySetupFinished"
        />

        <CreatorWelcomeChat
            :open="showCreatorWelcomeChat"
            :user-name="userName"
            :daily-minutes="creatorChatDailyMinutes"
            :selected-subjects="creatorChatSubjects"
            :has-section="Boolean(props.sectionName)"
            :section-name="props.sectionName ?? null"
            :start-at-tour="creatorChatStartAtTour"
            @section-joined="onSectionJoinedFromChat"
            @finish="onCreatorWelcomeFinish"
        />

        <ShsCourseOptInChat
            :open="showShsCourseOptIn"
            :user-name="userName"
            :courses="props.shsCourseOptIn?.courses ?? []"
            :start-at-pick="shsOptInStartAtPick"
            @finish="onShsOptInFinish"
            @close="onShsOptInFinish"
        />

        <ResponsiveModal
            :open="showFoxWelcomeModal"
            title="Introducing Echo"
            description="Your learning companion is here."
            content-class="max-w-md overflow-hidden"
            @close="dismissFoxWelcome"
        >
            <div
                data-testid="fox-welcome-modal"
                class="flex flex-col items-center gap-5 px-2 pb-2 text-center"
            >
                <FoxCompanion
                    mascot="welcome"
                    :size="150"
                    :show-message="false"
                    label="Echo, your learning companion"
                />
                <p class="max-w-sm text-sm leading-6 text-muted-foreground">
                    Meet Echo, your learning companion. Echo will celebrate your
                    progress, point out what to do next, and help keep your
                    learning streak moving.
                </p>
            </div>

            <template #footer>
                <div
                    class="flex w-full flex-col-reverse gap-2 sm:flex-row sm:justify-end"
                >
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center rounded-xl px-4 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        @click="dismissFoxWelcome"
                    >
                        Maybe later
                    </button>
                    <button
                        type="button"
                        class="inline-flex min-h-11 items-center justify-center rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                        @click="dismissFoxWelcome"
                    >
                        Let’s go
                    </button>
                </div>
            </template>
        </ResponsiveModal>

        <!-- Once-a-day study-plan reminder (last in the boot chain) -->
        <DailyStudyReminderModal
            :open="showDailyReminderModal"
            :reminder="props.dailyStudyReminder ?? null"
            :user-name="userName"
            @close="dismissDailyReminder"
            @study="markDailyReminderSeen"
        />

        <!-- Streak calendar (opened from the Activity card) -->
        <StreakCalendarModal
            :open="showStreakCalendar"
            :login-dates="streak.loginDates"
            :current-streak="userStats.streak"
            :longest-streak="userStats.longestStreak"
            :user-xp="userStats.totalXP"
            :restore="props.streakRestore ?? null"
            @close="showStreakCalendar = false"
        />

        <!-- LSI v2 visual feature showcase (runs once per account, replayable via ?welcome=replay) -->
        <StudentV2WelcomeModal
            :open="showWelcomeV2Modal"
            :user-name="userName"
            @finish="resolveWelcomeV2('done')"
            @skip="resolveWelcomeV2('skipped')"
            @explore-study="exploreStudyFromWelcome"
        />

        <!-- First-visit walkthrough (per user, per device) -->
        <OnboardingTour
            ref="tourRef"
            tour-id="dashboard"
            :steps="dashboardTourSteps"
            :can-start="tourCanStart"
            :start-delay="900"
            @start="isTourActive = true"
            @step="onDashboardTourStep"
            @finish="onTourResolved"
            @skip="onTourResolved"
        />

        <!-- LSI Pro Lifetime Checkout Modal -->
        <CoursePaywallModal
            v-if="props.pricing"
            :open="showPaywallModal"
            :paywall="dashboardPaywallState"
            course-name="all LSI courses"
            @close="showPaywallModal = false"
            @unlocked="handlePaywallUnlocked"
        />

        <!-- Apple HIG Payment Confirmation Sheet -->
        <PaymentConfirmationModal
            :open="showPaymentConfirmation"
            :confirmation="activePaymentConfirmation"
            @close="closePaymentConfirmation"
        />

        <!-- Focused Quick-Action Modals opened from DashboardQuickHero -->
        <DashboardQuickModal
            :open="showDailyGoalModal"
            title="Daily Goal"
            subtitle="Track your daily study progress and keep your streak alive."
            test-id="daily-goal-modal"
            @close="showDailyGoalModal = false"
        >
            <DailyGoalCard
                :goal="props.dailyGoal ?? null"
                :study="props.studyToday ?? null"
                :streak="userStats.streak"
                :needs-course-first="shsNeedsCourseFirst"
                @choose-course="
                    showDailyGoalModal = false;
                    openShsCoursePicker();
                "
            />
        </DashboardQuickModal>

        <DashboardQuickModal
            :open="showStreakMapModal"
            title="Streak Map & Progress"
            subtitle="Your last 4 weeks of consistency and season progress."
            test-id="streak-map-modal"
            max-width-class="max-w-md"
            @close="showStreakMapModal = false"
        >
            <div class="space-y-3.5">
                <div
                    class="rounded-2xl border border-border/70 bg-muted/25 p-3.5 dark:border-white/[0.08] dark:bg-white/[0.03]"
                >
                    <StreakHeatmap :login-dates="streak.loginDates" compact />
                </div>
                <ProgressCard
                    ref="progressCardRef"
                    class="dashboard-progress"
                    :user-stats="userStats"
                    :breakdown="props.statsBreakdown?.xp ?? []"
                    :xp-history="props.xpHistory ?? []"
                    :claim-xp="claimXpForPrompt"
                    :bonus-xp="props.bonusXp"
                    :login-dates="streak.loginDates"
                    :streak-restore="props.streakRestore ?? null"
                    :season-name="activeSeason?.name ?? null"
                    :season-start-date="activeSeason?.startDate ?? null"
                    :season-end-date="activeSeason?.endDate ?? null"
                />
            </div>
        </DashboardQuickModal>

        <DashboardQuickModal
            :open="showActivityModal"
            title="Activity Ledger"
            subtitle="Filter your recent XP claims and earned rewards."
            test-id="activity-modal"
            @close="showActivityModal = false"
        >
            <DashboardActivityLedger
                :items="props.xpHistory ?? []"
                @open-calendar="
                    showActivityModal = false;
                    showStreakCalendar = true;
                "
            />
        </DashboardQuickModal>

        <DashboardQuickModal
            :open="showDailyClaimModal"
            title="Daily XP Reward"
            subtitle="Check in once a day to grow your XP and keep your streak alive."
            test-id="daily-claim-modal"
            max-width-class="max-w-sm"
            @close="showDailyClaimModal = false"
        >
            <div class="space-y-4 text-center">
                <template
                    v-if="claimXpForPrompt.canClaim && !dailyClaimSuccess"
                >
                    <div
                        class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-500/15 text-amber-500 ring-1 ring-amber-500/25"
                    >
                        <Gift class="h-7 w-7" />
                    </div>
                    <div class="space-y-1">
                        <p
                            class="text-3xl font-bold tracking-tight text-foreground tabular-nums"
                        >
                            +{{ claimXpForPrompt.amount }} XP
                        </p>
                        <p class="text-xs text-muted-foreground">
                            <template
                                v-if="
                                    (claimXpForPrompt.amount ?? 1) >
                                    (claimXpForPrompt.baseXp ?? 1)
                                "
                            >
                                {{ claimXpForPrompt.baseXp ?? 1 }} base +
                                {{
                                    claimXpForPrompt.amount -
                                    (claimXpForPrompt.baseXp ?? 1)
                                }}
                                streak bonus
                            </template>
                            <template v-else>
                                Ready to claim for your {{ userStats.streak }}d
                                streak
                            </template>
                        </p>
                    </div>
                    <p
                        v-if="dailyClaimError"
                        class="rounded-xl border border-destructive/25 bg-destructive/10 px-3 py-2 text-xs text-destructive"
                    >
                        {{ dailyClaimError }}
                    </p>
                    <button
                        type="button"
                        data-testid="daily-claim-confirm-btn"
                        :disabled="isClaimingDailyXp"
                        class="inline-flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-foreground px-4 text-sm font-semibold text-background shadow-sm transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                        @click="submitDailyClaim"
                    >
                        <Gift class="h-4 w-4" />
                        {{
                            isClaimingDailyXp
                                ? 'Claiming…'
                                : `Claim +${claimXpForPrompt.amount} XP`
                        }}
                    </button>
                </template>
                <template v-else>
                    <div
                        class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-500/15 text-emerald-500 ring-1 ring-emerald-500/25"
                    >
                        <Check class="h-7 w-7 stroke-[2.5]" />
                    </div>
                    <div class="space-y-1">
                        <p class="text-lg font-semibold text-foreground">
                            {{
                                dailyClaimSuccess
                                    ? 'Reward claimed!'
                                    : 'Already claimed today'
                            }}
                        </p>
                        <p
                            class="text-xs leading-relaxed text-muted-foreground"
                        >
                            {{
                                dailyClaimSuccess ??
                                'You already picked up today’s daily XP reward. Come back tomorrow to keep your streak growing.'
                            }}
                        </p>
                    </div>
                    <div
                        v-if="dailyClaimCountdown"
                        class="inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-muted/40 px-3 py-1.5 text-xs font-medium text-muted-foreground tabular-nums"
                    >
                        <Clock class="h-3.5 w-3.5" />
                        Next claim in {{ dailyClaimCountdown }}
                    </div>
                    <button
                        type="button"
                        class="inline-flex h-10 w-full cursor-pointer items-center justify-center rounded-2xl border border-border/70 bg-muted/40 px-4 text-sm font-medium text-foreground transition hover:bg-muted"
                        @click="showDailyClaimModal = false"
                    >
                        Done
                    </button>
                </template>
            </div>
        </DashboardQuickModal>

        <!-- Personalized Year in Review -->
        <YearWrapModal
            :open="showYearWrapModal"
            :year="props.yearWrap?.year ?? 2026"
            @close="handleYearWrapClose"
        />

        <div
            v-if="showBanModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/65 p-4 backdrop-blur-md"
        >
            <div
                class="relative w-full max-w-lg overflow-hidden rounded-[1.75rem] border border-border/60 bg-card shadow-2xl"
            >
                <div class="p-6 sm:p-8">
                    <div>
                        <p class="text-[13px] font-medium text-[#CB7676]">
                            Access restricted
                        </p>
                        <h2
                            class="mt-1 text-[28px] font-semibold tracking-tight text-foreground"
                        >
                            Account suspended
                        </h2>
                        <p
                            class="mt-3 max-w-3xl text-sm leading-6 text-muted-foreground sm:text-base"
                        >
                            Your account is currently banned from using this
                            system. Please contact your administrator to request
                            a review.
                        </p>
                    </div>

                    <div class="mt-6 space-y-3">
                        <div
                            v-if="banReason"
                            class="rounded-xl border border-border/80 bg-gradient-to-br from-muted/60 to-muted/30 p-4"
                        >
                            <p
                                class="text-[13px] font-medium text-muted-foreground"
                            >
                                Ban reason
                            </p>
                            <p class="mt-1 text-sm text-foreground">
                                {{ banReason }}
                            </p>
                        </div>
                        <div
                            v-if="bannedAt"
                            class="inline-flex items-center rounded-full border border-border/80 bg-muted/40 px-3 py-1 text-xs text-muted-foreground"
                        >
                            Banned on: {{ bannedAt }}
                        </div>
                    </div>
                </div>

                <div
                    class="flex items-center justify-end border-t border-border/70 bg-muted/20 p-4 sm:p-5"
                >
                    <button
                        type="button"
                        class="dash-btn inline-flex items-center justify-center bg-destructive px-5 text-[15px] text-destructive-foreground transition-colors hover:bg-destructive/90"
                        @click="handleLogout"
                    >
                        Log out
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
