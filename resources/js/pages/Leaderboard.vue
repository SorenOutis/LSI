<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Trophy } from 'lucide-vue-next';
import FoxCompanion from '@/components/FoxCompanion.vue';
import ImprovedLeaderboard from '@/components/ImprovedLeaderboard.vue';
import AppLayout from '@/layouts/AppLayout.vue';

interface LeaderboardUser {
    id: number;
    name: string;
    xp: number;
    avatar?: string;
    xpProgress: number;
    streak: number;
    joinedAt: string;
    weeklyXp: number;
    trend: 'up' | 'down' | 'stable';
    isCurrentUser?: boolean;
    blurred?: boolean;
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
}

defineProps<{
    sectionLeaderboards: LeaderboardData[];
    activeSeasonName?: string;
    availableSeasons: Season[];
}>();
</script>

<template>
    <Head title="Leaderboard" />

    <AppLayout :breadcrumbs="[{ title: 'Leaderboard', href: '/leaderboard' }]">
        <div
            class="student-ui mobile-ui-page w-full space-y-6 p-4 sm:p-6 lg:p-8"
        >
            <section
                class="mobile-leaderboard-intro md:hidden"
                aria-label="Leaderboard summary"
            >
                <div class="mobile-leaderboard-intro__topline">
                    <FoxCompanion
                        class="min-w-0 flex-1"
                        mascot="activities"
                        :size="68"
                        message="Your rank is one clean number. It moves when you do."
                        label="Show leaderboard fox message"
                        compact
                        :initially-open="false"
                    >
                        <div class="min-w-0">
                            <h1 class="mobile-dashboard-title">Leaderboard</h1>
                        </div>
                    </FoxCompanion>
                    <Trophy class="h-6 w-6 text-muted-foreground" />
                </div>
                <p class="mobile-leaderboard-intro__copy">
                    Your rank, and everyone else's, in one list. Pick a section
                    to compare.
                </p>
                <div
                    v-if="sectionLeaderboards[0]"
                    class="mobile-leaderboard-rank-card"
                >
                    <span class="mobile-leaderboard-rank-card__icon"
                        ><Trophy class="h-4 w-4"
                    /></span>
                    <span class="min-w-0 flex-1">
                        <span class="mobile-dashboard-card-kicker">{{
                            sectionLeaderboards[0].sectionName
                        }}</span>
                        <strong
                            >Ranked #{{
                                sectionLeaderboards[0].userRank
                            }}</strong
                        >
                        <span
                            >{{ sectionLeaderboards[0].totalPlayers }} students
                            in this section</span
                        >
                    </span>
                </div>
            </section>
            <div
                class="mobile-existing-header leaderboard-desktop-header flex hidden flex-col justify-between gap-4 sm:flex-row sm:items-end md:flex"
            >
                <FoxCompanion
                    class="min-w-0"
                    mascot="activities"
                    :size="104"
                    message="Your rank is one clean number. It moves when you do."
                    label="Show leaderboard fox message"
                    compact
                    :initially-open="false"
                >
                    <div class="min-w-0">
                        <Link
                            href="/dashboard"
                            class="mb-4 inline-flex items-center gap-2 text-sm font-semibold text-muted-foreground transition hover:text-foreground"
                        >
                            <ArrowLeft class="h-4 w-4" />
                            Back to dashboard
                        </Link>
                        <div class="flex items-center gap-3">
                            <div
                                class="flex h-11 w-11 items-center justify-center rounded-2xl border border-border/80 bg-card text-foreground dark:border-white/[0.08] dark:bg-[#111113]"
                            >
                                <Trophy class="h-5 w-5" />
                            </div>
                            <div>
                                <h1
                                    class="text-3xl font-semibold tracking-tight sm:text-4xl"
                                >
                                    Leaderboard
                                </h1>
                            </div>
                        </div>
                        <p
                            class="mt-3 max-w-2xl text-sm leading-relaxed text-muted-foreground"
                        >
                            See how you rank in each section, track XP progress,
                            and see who is leading the season.
                        </p>
                    </div>
                </FoxCompanion>
            </div>

            <section
                class="surface-card w-full min-w-0 rounded-[24px] border border-border/80 bg-card p-3 sm:p-5 dark:border-white/[0.08] dark:bg-[#111113]"
                aria-label="Section rankings"
            >
                <ImprovedLeaderboard
                    :section-leaderboards="sectionLeaderboards"
                    :active-season-name="activeSeasonName"
                    :available-seasons="availableSeasons"
                />
            </section>
        </div>
    </AppLayout>
</template>
