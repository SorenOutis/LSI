<script setup lang="ts">
import {
    CalendarDays,
    Check,
    Flame,
    Gift,
    Target,
    TrendingUp,
} from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    totalXp: number;
    level: number;
    currentXp: number;
    maxXpForLevel: number;
    streak: number;
    seasonName?: string | null;
    canClaimXp?: boolean;
    claimAmount?: number;
    primaryCourseUrl?: string;
}>();

const emit = defineEmits<{
    claim: [];
    'open-daily-goal': [];
    'open-streak-map': [];
    'open-progress': [];
    'open-calendar': [];
}>();

const levelPercent = computed(() => {
    const max = Math.max(1, props.maxXpForLevel);
    return Math.max(
        4,
        Math.min(100, Math.round((props.currentXp / max) * 100)),
    );
});

const remainingXp = computed(() =>
    Math.max(0, Math.round(props.maxXpForLevel - props.currentXp)),
);

const formattedTotalXp = computed(() =>
    new Intl.NumberFormat('en-US').format(Math.round(props.totalXp)),
);

const quickButtons = [
    {
        key: 'daily-goal',
        label: 'Daily Goal',
        icon: Target,
        testId: 'quick-hero-daily-goal',
        event: 'open-daily-goal' as const,
    },
    {
        key: 'streak-map',
        label: 'Streak Map',
        icon: Flame,
        testId: 'quick-hero-streak-map',
        event: 'open-streak-map' as const,
    },
    {
        key: 'progress',
        label: 'Progress',
        icon: TrendingUp,
        testId: 'quick-hero-progress',
        event: 'open-progress' as const,
    },
    {
        key: 'calendar',
        label: 'Calendar',
        icon: CalendarDays,
        testId: 'quick-hero-calendar',
        event: 'open-calendar' as const,
    },
];

const handleQuickAction = (
    eventName:
        | 'open-daily-goal'
        | 'open-streak-map'
        | 'open-progress'
        | 'open-calendar',
): void => {
    if (eventName === 'open-daily-goal') {
        emit('open-daily-goal');
    } else if (eventName === 'open-streak-map') {
        emit('open-streak-map');
    } else if (eventName === 'open-progress') {
        emit('open-progress');
    } else {
        emit('open-calendar');
    }
};
</script>

<template>
    <section
        data-testid="dashboard-quick-hero"
        class="surface-card flex w-full min-w-0 flex-col gap-5 rounded-[24px] border border-border/80 bg-card p-5 shadow-sm sm:p-6 dark:border-white/[0.08] dark:bg-[#111113]"
        aria-label="XP balance and quick actions"
    >
        <!-- Header & Big XP Balance -->
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0 space-y-1">
                <p class="text-[12px] font-medium text-muted-foreground">
                    {{ props.seasonName || 'Current Season' }} &middot; Level
                    {{ props.level }}
                </p>
                <div class="flex items-baseline gap-2">
                    <span
                        class="text-[34px] leading-none font-bold tracking-[-0.03em] text-foreground tabular-nums sm:text-[40px]"
                    >
                        {{ formattedTotalXp }}
                    </span>
                    <span
                        class="text-[13px] font-semibold tracking-wider text-muted-foreground uppercase"
                    >
                        XP
                    </span>
                </div>
            </div>

            <button
                type="button"
                data-testid="quick-hero-streak-pill"
                class="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-full border border-amber-500/25 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-700 tabular-nums transition hover:bg-amber-500/15 dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-300"
                @click="emit('open-calendar')"
            >
                <Flame class="h-3.5 w-3.5" />
                {{ props.streak }}d streak
            </button>
        </div>

        <!-- 5 Quick Action Squircle Buttons (Daily Goal, Streak Map, Activity, Calendar + Primary) -->
        <div class="grid grid-cols-5 gap-2">
            <button
                v-for="btn in quickButtons"
                :key="btn.key"
                type="button"
                :data-testid="btn.testId"
                class="group flex cursor-pointer flex-col items-center gap-1.5 text-center"
                @click="handleQuickAction(btn.event)"
            >
                <span
                    class="flex h-11 w-full items-center justify-center rounded-2xl border border-border/70 bg-muted/45 text-foreground transition-all group-hover:-translate-y-0.5 group-hover:bg-muted motion-reduce:transform-none dark:border-white/[0.08] dark:bg-white/[0.06] dark:group-hover:bg-white/[0.11]"
                >
                    <component :is="btn.icon" class="h-4.5 w-4.5" />
                </span>
                <span
                    class="truncate text-[10.5px] font-medium text-muted-foreground group-hover:text-foreground sm:text-[11px]"
                >
                    {{ btn.label }}
                </span>
            </button>

            <!-- Primary high-contrast Daily XP Gift Box tile (always clickable) -->
            <button
                type="button"
                data-testid="quick-hero-claim-btn"
                class="group flex cursor-pointer flex-col items-center gap-1.5 text-center"
                :aria-label="
                    props.canClaimXp
                        ? `Claim daily +${props.claimAmount ?? 1} XP reward`
                        : 'Daily XP already claimed today — view details'
                "
                @click="emit('claim')"
            >
                <span
                    class="relative flex h-11 w-full items-center justify-center rounded-2xl shadow-sm transition-all group-hover:-translate-y-0.5 motion-reduce:transform-none"
                    :class="
                        props.canClaimXp
                            ? 'bg-foreground text-background group-hover:opacity-90'
                            : 'border border-emerald-500/30 bg-emerald-500/12 text-emerald-600 group-hover:bg-emerald-500/20 dark:border-emerald-400/25 dark:bg-emerald-400/12 dark:text-emerald-300'
                    "
                >
                    <Gift class="h-4.5 w-4.5" />
                    <span
                        v-if="!props.canClaimXp"
                        class="absolute -top-1 -right-1 flex h-4 w-4 items-center justify-center rounded-full bg-emerald-500 text-white shadow-xs dark:bg-emerald-400 dark:text-zinc-950"
                        aria-hidden="true"
                    >
                        <Check class="h-2.5 w-2.5 stroke-[3]" />
                    </span>
                </span>
                <span
                    class="truncate text-[10.5px] font-semibold sm:text-[11px]"
                    :class="
                        props.canClaimXp
                            ? 'text-foreground'
                            : 'text-emerald-600 dark:text-emerald-400'
                    "
                >
                    {{
                        props.canClaimXp
                            ? `+${props.claimAmount ?? 1} XP`
                            : 'Claimed'
                    }}
                </span>
            </button>
        </div>

        <!-- Dual-tone Level Progress Split Bar -->
        <div
            class="space-y-2 border-t border-border/60 pt-4 dark:border-white/[0.07]"
        >
            <div class="flex items-center justify-between text-xs">
                <span class="font-medium text-muted-foreground">
                    Level {{ props.level }} progress
                </span>
                <span class="font-semibold text-foreground tabular-nums">
                    {{ levelPercent }}%
                </span>
            </div>
            <div
                class="flex h-2 w-full overflow-hidden rounded-full bg-muted dark:bg-white/[0.08]"
                role="progressbar"
                :aria-valuenow="levelPercent"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div
                    class="h-full rounded-full bg-emerald-500 transition-all duration-500 motion-reduce:transition-none dark:bg-emerald-400"
                    :style="{ width: `${levelPercent}%` }"
                />
            </div>
            <div
                class="flex items-center justify-between text-[11px] text-muted-foreground tabular-nums"
            >
                <span>{{ Math.round(props.currentXp) }} earned</span>
                <span>{{ remainingXp }} XP to Lv {{ props.level + 1 }}</span>
            </div>
        </div>
    </section>
</template>
