<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BookOpen,
    ClipboardCheck,
    Flame,
    Gift,
    GraduationCap,
    Sparkles,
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

const actionTiles = computed(() => [
    {
        key: 'study',
        label: 'Study',
        href: '/study',
        icon: BookOpen,
    },
    {
        key: 'courses',
        label: 'Courses',
        href: props.primaryCourseUrl || '/study',
        icon: GraduationCap,
    },
    {
        key: 'exams',
        label: 'Exams',
        href: '/activities?tab=exams',
        icon: ClipboardCheck,
    },
    {
        key: 'grades',
        label: 'Grades',
        href: '/grades',
        icon: Sparkles,
    },
]);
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

            <span
                class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-amber-500/25 bg-amber-500/10 px-3 py-1 text-xs font-semibold text-amber-700 tabular-nums dark:border-amber-400/20 dark:bg-amber-400/10 dark:text-amber-300"
            >
                <Flame class="h-3.5 w-3.5" />
                {{ props.streak }}d streak
            </span>
        </div>

        <!-- 5 Quick Action Squircle Row (inspired by Image 1) -->
        <div class="grid grid-cols-5 gap-2">
            <Link
                v-for="tile in actionTiles"
                :key="tile.key"
                :href="tile.href"
                class="group flex flex-col items-center gap-1.5 text-center"
            >
                <span
                    class="flex h-11 w-full items-center justify-center rounded-2xl border border-border/70 bg-muted/45 text-foreground transition-all group-hover:-translate-y-0.5 group-hover:bg-muted motion-reduce:transform-none dark:border-white/[0.08] dark:bg-white/[0.06] dark:group-hover:bg-white/[0.11]"
                >
                    <component :is="tile.icon" class="h-4.5 w-4.5" />
                </span>
                <span
                    class="truncate text-[11px] font-medium text-muted-foreground group-hover:text-foreground"
                >
                    {{ tile.label }}
                </span>
            </Link>

            <!-- Primary high-contrast action tile -->
            <button
                v-if="props.canClaimXp"
                type="button"
                data-testid="quick-hero-claim-btn"
                class="group flex cursor-pointer flex-col items-center gap-1.5 text-center"
                @click="emit('claim')"
            >
                <span
                    class="flex h-11 w-full items-center justify-center rounded-2xl bg-foreground text-background shadow-sm transition-all group-hover:-translate-y-0.5 group-hover:opacity-90 motion-reduce:transform-none"
                >
                    <Gift class="h-4.5 w-4.5" />
                </span>
                <span
                    class="truncate text-[11px] font-semibold text-foreground"
                >
                    +{{ props.claimAmount ?? 1 }} XP
                </span>
            </button>
            <Link
                v-else
                href="/study"
                class="group flex flex-col items-center gap-1.5 text-center"
            >
                <span
                    class="flex h-11 w-full items-center justify-center rounded-2xl bg-foreground text-background shadow-sm transition-all group-hover:-translate-y-0.5 group-hover:opacity-90 motion-reduce:transform-none"
                >
                    <BookOpen class="h-4.5 w-4.5" />
                </span>
                <span
                    class="truncate text-[11px] font-semibold text-foreground"
                >
                    Resume
                </span>
            </Link>
        </div>

        <!-- Dual-tone Level Progress Split Bar (inspired by Image 1 "Spendings") -->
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
