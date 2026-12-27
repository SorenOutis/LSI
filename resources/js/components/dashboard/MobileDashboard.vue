<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    ChevronDown,
    Megaphone,
    Plus,
    RefreshCw,
    Sparkles,
    Trophy,
    Users,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

import CurtainWipeOverlay from '@/components/common/CurtainWipeOverlay.vue';
import ClaimXpButton from '@/components/dashboard/ClaimXpButton.vue';
import CoursesShelfCard from '@/components/dashboard/CoursesShelfCard.vue';
import type {
    CertificateSummaryData,
    DashboardCourseItem,
} from '@/components/dashboard/CoursesShelfCard.vue';
import DailyGoalCard from '@/components/dashboard/DailyGoalCard.vue';
import type { DailyGoalData } from '@/components/dashboard/DailyGoalCard.vue';
import DashboardPricingCard from '@/components/dashboard/DashboardPricingCard.vue';
import type { DashboardPricingData } from '@/components/dashboard/DashboardPricingCard.vue';
import LevelProgressCard from '@/components/dashboard/LevelProgressCard.vue';
import ResumeLearningCard from '@/components/dashboard/ResumeLearningCard.vue';
import StreakCard from '@/components/dashboard/StreakCard.vue';
import TodayPanel from '@/components/dashboard/TodayPanel.vue';
import type { TodayTask } from '@/components/dashboard/TodayPanel.vue';
import FoxCompanion from '@/components/FoxCompanion.vue';
import ImprovedLeaderboard from '@/components/ImprovedLeaderboard.vue';
import ProBadge from '@/components/ProBadge.vue';
import StreakHeatmap from '@/components/StreakHeatmap.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';

interface Announcement {
    id: number;
    title: string;
    description: string;
    link?: string;
    sectionName?: string | null;
    createdAt?: string | null;
}

interface UserStats {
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
}

interface Season {
    id: number;
    name: string;
    startDate?: string | null;
    endDate?: string | null;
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
    workspaceId?: number | null;
    workspaceName?: string | null;
    users: LeaderboardUser[];
    userRank: number;
    totalPlayers: number;
}

interface ClaimXp {
    enabled?: boolean;
    canClaim: boolean;
    amount: number;
    baseXp?: number;
    nextClaimAt: string | null;
    lastClaimedAt?: string | null;
    showPrompt?: boolean;
}

const props = withDefaults(
    defineProps<{
        userName: string;
        userAvatar?: string;
        profileHref?: string;
        userStats: UserStats;
        announcements: Announcement[];
        timeBasedGreeting: string;
        greetingTheme: string;
        isRefreshing: boolean;
        todayTasks: TodayTask[];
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
        canAddShsCourses?: boolean;
        resumeLearning?: {
            course: { id: number; name: string };
            lesson: { id: number; title: string; url: string };
            item: { title: string; type_label: string } | null;
            completed_lessons: number;
            total_lessons: number;
        } | null;
        claimXp: ClaimXp;
        bonusXp?: ClaimXp;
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
        } | null;
        sectionLeaderboards: LeaderboardData[];
        activeSeason?: Season | null;
        availableSeasons?: Season[];
        primaryLeaderboard?: {
            sectionName: string;
            totalPlayers: number;
            userRank: number;
        } | null;
        leaderboardExpanded: boolean;
        /** Shared section selection (owned by Dashboard) for the Top-3 band + rankings. */
        leaderboardSectionId?: number | null;
        showYearWrap?: boolean;
    }>(),
    {
        userAvatar: undefined,
        profileHref: undefined,
        bonusXp: undefined,
        studyToday: undefined,
        dailyGoal: null,
        courseCatalog: () => [],
        certificateSummary: null,
        pricing: null,
        canAddShsCourses: false,
        resumeLearning: undefined,
        statsBreakdown: undefined,
        xpHistory: undefined,
        loginDates: () => [],
        streakRestore: null,
        activeSeason: null,
        availableSeasons: () => [],
        primaryLeaderboard: null,
        todayTasks: () => [],
        leaderboardSectionId: null,
        showYearWrap: false,
    },
);

const emit = defineEmits<{
    closeAnnouncement: [id: number];
    refresh: [];
    openSectionModal: [];
    claimed: [];
    toggleLeaderboard: [];
    'update:leaderboardSectionId': [id: number];
    'open-community': [];
    'open-shs-optin': [];
    'open-paywall': [];
    'view-receipt': [];
    'open-year-wrap': [];
}>();

const page = usePage();
const curtainRef = ref<InstanceType<typeof CurtainWipeOverlay> | null>(null);
const isPro = computed(() => Boolean(page.props.auth?.user?.is_pro));

const isCommunityDisabled = computed(() => {
    const controls = (page.props as any).studentPageControls?.pages;
    return controls?.community?.mode === 'disabled';
});

const handleOpenCommunity = () => {
    emit('open-community');
    if (curtainRef.value) {
        curtainRef.value.wipeTo('/community', 'to_community');
    } else {
        router.visit('/community', { preserveScroll: false });
    }
};

const firstAnnouncement = computed(() => props.announcements[0] ?? null);
const initials = computed(() => getInitials(props.userName));
const xpProgress = computed(() => {
    if (props.userStats.maxXPForLevel <= 0) return 0;

    return Math.min(
        100,
        Math.round(
            (props.userStats.currentXP / props.userStats.maxXPForLevel) * 100,
        ),
    );
});

const seasonProgress = computed(() => {
    const start = props.activeSeason?.startDate
        ? new Date(props.activeSeason.startDate).getTime()
        : Number.NaN;
    const end = props.activeSeason?.endDate
        ? new Date(props.activeSeason.endDate).getTime()
        : Number.NaN;

    if (!Number.isFinite(start) || !Number.isFinite(end) || end <= start) {
        return null;
    }

    return Math.min(
        100,
        Math.max(0, Math.round(((Date.now() - start) / (end - start)) * 100)),
    );
});

const seasonDaysLeft = computed(() => {
    const end = props.activeSeason?.endDate
        ? new Date(props.activeSeason.endDate).getTime()
        : Number.NaN;

    if (!Number.isFinite(end)) return null;

    return Math.max(0, Math.ceil((end - Date.now()) / 86_400_000));
});

const seasonDateLabel = computed(() => {
    const start = props.activeSeason?.startDate
        ? new Date(props.activeSeason.startDate)
        : null;
    const end = props.activeSeason?.endDate
        ? new Date(props.activeSeason.endDate)
        : null;

    if (
        !start ||
        !end ||
        Number.isNaN(start.getTime()) ||
        Number.isNaN(end.getTime())
    ) {
        return '';
    }

    const format = new Intl.DateTimeFormat(undefined, {
        month: 'short',
        day: 'numeric',
    });

    return `${format.format(start)} – ${format.format(end)}`;
});
</script>

<template>
    <div class="mobile-dashboard-composition">
        <section class="mobile-dashboard-greeting" data-tour="dashboard-hero">
            <div class="mobile-dashboard-greeting__topline">
                <span class="mobile-dashboard-kicker">Your learning space</span>
                <span
                    class="mobile-dashboard-kicker mobile-dashboard-kicker--short"
                    >My space</span
                >
                <div class="mobile-dashboard-greeting__actions">
                    <button
                        v-if="showYearWrap"
                        type="button"
                        data-testid="open-year-wrap-button"
                        class="inline-flex h-9 shrink-0 cursor-pointer items-center justify-center rounded-full border border-border/60 bg-card px-2.5 text-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                        aria-label="Open 2026 Wrap"
                        title="Open your 2026 Wrap"
                        @click="emit('open-year-wrap')"
                    >
                        <span
                            class="font-mono text-[11px] font-semibold tabular-nums"
                            >2026</span
                        >
                    </button>
                    <button
                        v-if="!isCommunityDisabled"
                        type="button"
                        data-test="community-lounge-button"
                        class="mobile-dashboard-icon-button cursor-pointer transition-all duration-200 hover:border-[var(--color-border)] hover:bg-muted hover:text-foreground"
                        aria-label="Community Lounge"
                        title="Open Community Lounge"
                        @click="handleOpenCommunity"
                    >
                        <Users class="h-4 w-4 shrink-0 text-brand" />
                    </button>
                    <button
                        type="button"
                        class="mobile-dashboard-join"
                        aria-label="Join section"
                        title="Join section"
                        @click="emit('openSectionModal')"
                    >
                        <Plus class="h-5 w-5" />
                    </button>
                    <button
                        type="button"
                        class="mobile-dashboard-icon-button"
                        aria-label="Refresh dashboard"
                        :disabled="isRefreshing"
                        @click="emit('refresh')"
                    >
                        <RefreshCw
                            class="h-4 w-4"
                            :class="{ 'animate-spin': isRefreshing }"
                        />
                    </button>
                </div>
            </div>
            <div class="mobile-dashboard-greeting__body">
                <component
                    :is="profileHref ? Link : 'div'"
                    :href="profileHref"
                    class="mobile-dashboard-greeting__identity rounded-2xl transition-colors"
                    :class="profileHref && 'active:bg-muted/40'"
                >
                    <Avatar
                        class="h-11 w-11 shrink-0 ring-1 ring-border/60 dark:ring-white/10"
                    >
                        <AvatarImage
                            v-if="userAvatar"
                            :src="userAvatar"
                            :alt="`${userName} avatar`"
                        />
                        <AvatarFallback
                            class="bg-brand/15 text-sm font-semibold text-brand"
                        >
                            {{ initials }}
                        </AvatarFallback>
                    </Avatar>
                    <div class="min-w-0 flex-1">
                        <p class="mobile-dashboard-eyebrow truncate">
                            {{ timeBasedGreeting }}
                        </p>
                        <h1
                            class="mobile-dashboard-title line-clamp-2 break-words"
                            :class="
                                isPro ? 'text-blue-600 dark:text-sky-400' : ''
                            "
                        >
                            {{ userName }}
                        </h1>
                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                            <span
                                class="mobile-dashboard-level-pill inline-flex items-center gap-1.5 rounded-full bg-brand/12 px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap text-brand"
                                :title="`Level ${userStats.level} · ${userStats.currentXP.toLocaleString()} / ${userStats.maxXPForLevel.toLocaleString()} XP`"
                            >
                                Lv {{ userStats.level }}
                                <span
                                    class="mobile-dashboard-level-track h-1 w-10 shrink-0 overflow-hidden rounded-full bg-brand/20"
                                >
                                    <span
                                        class="block h-full rounded-full bg-brand"
                                        :style="{ width: `${xpProgress}%` }"
                                    ></span>
                                </span>
                            </span>
                            <ProBadge
                                v-if="isPro"
                                size="sm"
                                data-testid="mobile-dashboard-pro-badge"
                            />
                        </div>
                    </div>
                </component>
                <FoxCompanion
                    class="mobile-dashboard-greeting__fox"
                    mascot="welcome"
                    :size="68"
                    :show-message="false"
                    label="Dashboard fox"
                />
            </div>
        </section>

        <section
            v-if="firstAnnouncement"
            class="mobile-dashboard-announcement"
            aria-label="Announcement"
        >
            <div class="mobile-dashboard-announcement__icon">
                <Megaphone class="h-4 w-4" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="mobile-dashboard-card-kicker">
                    {{ firstAnnouncement.sectionName || 'Notice' }}
                </p>
                <h2
                    class="mobile-dashboard-card-title line-clamp-2 break-words"
                >
                    {{ firstAnnouncement.title }}
                </h2>
                <p class="mobile-dashboard-card-copy line-clamp-2">
                    {{ firstAnnouncement.description }}
                </p>
                <a
                    v-if="firstAnnouncement.link"
                    :href="firstAnnouncement.link"
                    class="mobile-dashboard-inline-link"
                >
                    Read announcement <ArrowRight class="h-3.5 w-3.5" />
                </a>
            </div>
            <button
                type="button"
                class="mobile-dashboard-dismiss"
                aria-label="Dismiss announcement"
                @click="emit('closeAnnouncement', firstAnnouncement.id)"
            >
                <X class="h-4 w-4" />
            </button>
        </section>

        <ResumeLearningCard
            v-if="resumeLearning"
            class="mobile-dashboard-study"
            data-testid="resume-learning-card"
            :resume="resumeLearning"
            compact
            dismissible
        />

        <section
            v-if="claimXp.canClaim"
            class="mobile-dashboard-reward-grid"
            aria-label="Daily reward"
        >
            <div
                class="mobile-dashboard-reward"
                data-tour="dashboard-daily-reward"
            >
                <ClaimXpButton
                    :can-claim="claimXp.canClaim"
                    :amount="claimXp.amount"
                    :base-xp="claimXp.baseXp"
                    :next-claim-at="claimXp.nextClaimAt"
                    :streak="userStats.streak"
                    :show-prompt="false"
                    compact
                    @claimed="emit('claimed')"
                />
            </div>
        </section>

        <section
            class="mobile-dashboard-progress-band"
            aria-label="Streak and season progress"
        >
            <StreakCard
                class="mobile-dashboard-streak-summary mobile-dashboard-progress-band__streak"
                data-tour="dashboard-streak-card"
                :current-streak="userStats.streak"
                :longest-streak="userStats.longestStreak"
                :login-dates="loginDates ?? []"
                :user-xp="userStats.totalXP"
                :restore="streakRestore ?? null"
                compact
            />
            <span class="mobile-dashboard-progress-band__divider" />
            <div class="mobile-dashboard-progress-band__season">
                <div class="mobile-dashboard-progress-band__icon">
                    <Trophy class="h-4 w-4" />
                </div>
                <div class="mobile-dashboard-progress-band__content">
                    <span class="mobile-dashboard-card-kicker"
                        >Season progress</span
                    >
                    <strong>{{
                        seasonProgress === null ? '—' : `${seasonProgress}%`
                    }}</strong>
                    <span v-if="activeSeason"
                        >{{ seasonDaysLeft }} days left</span
                    >
                    <span v-else>No active season</span>
                    <small v-if="seasonDateLabel">{{ seasonDateLabel }}</small>
                </div>
            </div>
        </section>

        <details class="mobile-dashboard-progress-details" open>
            <summary>
                <span>XP history, claims, and details</span>
                <ChevronDown class="h-4 w-4" />
            </summary>
            <div class="mobile-dashboard-progress-card">
                <LevelProgressCard
                    data-tour="dashboard-level-card"
                    :user-stats="userStats"
                    :breakdown="statsBreakdown?.xp ?? []"
                    :xp-history="xpHistory ?? []"
                    :claim-xp="claimXp"
                    :bonus-xp="bonusXp"
                />
            </div>
        </details>

        <DailyGoalCard
            v-if="dailyGoal || studyToday"
            data-tour="dashboard-study"
            :goal="dailyGoal ?? null"
            :study="studyToday ?? null"
            :streak="userStats.streak"
            :needs-course-first="
                Boolean(canAddShsCourses) && (courseCatalog?.length ?? 0) === 0
            "
            compact
            @choose-course="emit('open-shs-optin')"
        />

        <CoursesShelfCard
            :courses="props.courseCatalog ?? []"
            :certificate-summary="certificateSummary ?? null"
            :can-add-courses="canAddShsCourses"
            compact
            @add-courses="emit('open-shs-optin')"
        />

        <DashboardPricingCard
            v-if="props.pricing"
            :pricing="props.pricing"
            compact
            @open-paywall="emit('open-paywall')"
            @view-receipt="emit('view-receipt')"
        />

        <section
            v-if="canAddShsCourses && (courseCatalog?.length ?? 0) === 0"
            class="surface-card relative flex flex-col gap-3 overflow-hidden border border-border/80 bg-card p-4 shadow-sm dark:border-white/[0.11] dark:bg-[#111111]"
        >
            <div
                class="pointer-events-none absolute -top-12 -right-12 h-32 w-32 rounded-full bg-brand/[0.08] blur-2xl dark:bg-white/[0.04]"
                aria-hidden="true"
            />
            <div class="relative">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-brand/12 px-2.5 py-0.5 text-[10.5px] font-semibold tracking-[0.06em] text-brand uppercase"
                >
                    <Sparkles class="h-3 w-3" />
                    {{
                        props.pricing?.hasPaidCourseAccess
                            ? 'LSI Pro catalog'
                            : 'IT & tech courses'
                    }}
                </span>
                <p class="mt-2 text-[15px] font-semibold text-foreground">
                    {{
                        props.pricing?.hasPaidCourseAccess
                            ? 'Explore courses'
                            : 'Explore IT & tech courses'
                    }}
                </p>
                <p
                    class="mt-0.5 text-[12.5px] leading-snug text-muted-foreground"
                >
                    {{
                        props.pricing?.hasPaidCourseAccess
                            ? 'Pick courses to add to your dashboard and earn verified certificates.'
                            : 'Want to learn real-world IT skills alongside your Senior High classes?'
                    }}
                </p>
            </div>
            <button
                type="button"
                data-testid="shs-reoptin-cta"
                class="relative inline-flex min-h-[42px] w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-foreground px-4 py-2 text-[13.5px] font-semibold text-background transition-opacity hover:opacity-90"
                @click="emit('open-shs-optin')"
            >
                Explore IT courses
                <ArrowRight class="h-3.5 w-3.5" />
            </button>
        </section>

        <!-- Podium band: top 3 of the active section -->
        <section
            class="surface-card w-full min-w-0 p-3 dark:border-white/[0.09] dark:bg-[#0c0c0c]"
            aria-label="Top 3 leaderboard"
            data-tour="dashboard-leaderboard-podium"
        >
            <ImprovedLeaderboard
                podium-only
                compact
                :section-leaderboards="sectionLeaderboards"
                :active-season-name="activeSeason?.name"
                :available-seasons="availableSeasons ?? []"
                :active-section-id="leaderboardSectionId"
                @update:active-section-id="
                    emit('update:leaderboardSectionId', $event)
                "
            >
                <template #band-action>
                    <button
                        type="button"
                        class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-full px-2 py-1 text-[13px] font-semibold text-brand transition-colors hover:bg-brand/10"
                        @click="emit('toggleLeaderboard')"
                    >
                        Full rankings
                    </button>
                </template>
            </ImprovedLeaderboard>
        </section>

        <section class="mobile-dashboard-today" data-tour="dashboard-today">
            <TodayPanel :tasks="todayTasks" compact />
        </section>

        <section
            class="mobile-dashboard-leaderboard"
            data-tour="dashboard-leaderboard"
        >
            <button
                type="button"
                class="mobile-dashboard-section-trigger"
                :aria-expanded="leaderboardExpanded"
                aria-controls="mobile-dashboard-leaderboard-panel"
                @click="emit('toggleLeaderboard')"
            >
                <span class="mobile-dashboard-section-trigger__icon"
                    ><Trophy class="h-4 w-4"
                /></span>
                <span class="min-w-0 flex-1 text-left">
                    <strong>Class leaderboard</strong>
                    <small v-if="primaryLeaderboard">
                        {{ primaryLeaderboard.sectionName }} ·
                        {{ primaryLeaderboard.totalPlayers }} students
                    </small>
                </span>
                <span
                    v-if="primaryLeaderboard"
                    class="mobile-dashboard-section-trigger__rank"
                >
                    #{{ primaryLeaderboard.userRank }}
                </span>
                <ChevronDown
                    class="h-4 w-4 shrink-0 transition-transform"
                    :class="{ 'rotate-180': leaderboardExpanded }"
                />
            </button>
            <div
                v-show="leaderboardExpanded"
                id="mobile-dashboard-leaderboard-panel"
                class="mobile-dashboard-leaderboard__panel"
            >
                <ImprovedLeaderboard
                    class="dashboard-leaderboard"
                    hide-podium
                    :section-leaderboards="sectionLeaderboards"
                    :active-season-name="activeSeason?.name"
                    :available-seasons="availableSeasons ?? []"
                    :active-section-id="leaderboardSectionId"
                    @update:active-section-id="
                        emit('update:leaderboardSectionId', $event)
                    "
                    show-view-button
                />
            </div>
        </section>

        <section
            class="mobile-dashboard-activity"
            aria-label="Activity"
            data-tour="dashboard-activity"
        >
            <div class="mobile-dashboard-section-heading">
                <div>
                    <span class="mobile-dashboard-kicker"
                        >Your consistency</span
                    >
                    <h2 class="mobile-dashboard-section-title">Activity</h2>
                </div>
                <span class="mobile-dashboard-activity-badge"
                    >Last 4 weeks</span
                >
            </div>
            <StreakHeatmap :login-dates="loginDates ?? []" />
        </section>

        <CurtainWipeOverlay
            ref="curtainRef"
            title="Community Lounge"
            subtitle="Entering workspace lounge..."
            expected-mount-direction="to_dashboard"
        />
    </div>
</template>
