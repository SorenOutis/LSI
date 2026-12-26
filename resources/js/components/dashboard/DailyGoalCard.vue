<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    CheckCircle2,
    Flame,
    Layers,
    Sparkles,
} from 'lucide-vue-next';
import { computed } from 'vue';

export interface DailyGoalData {
    targetMinutes: number;
    targetCards: number;
    completedCards: number;
    progressPercent: number;
    met: boolean;
}

export interface StudyTodayData {
    due: number;
    new: number;
    limited: boolean;
    reviews_today: number;
    xp_today: number;
    practice_today: number;
}

const props = withDefaults(
    defineProps<{
        goal?: DailyGoalData | null;
        study?: StudyTodayData | null;
        streak?: number;
        compact?: boolean;
        needsCourseFirst?: boolean;
    }>(),
    {
        goal: null,
        study: null,
        streak: 0,
        compact: false,
        needsCourseFirst: false,
    },
);

const emit = defineEmits<{
    'choose-course': [];
}>();

const RING_SIZE = 72;
const RING_STROKE = 6;
const RING_RADIUS = (RING_SIZE - RING_STROKE) / 2;
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS;

const percent = computed(() => {
    const raw = props.goal?.progressPercent ?? 0;
    return Math.min(100, Math.max(0, raw));
});

const dashOffset = computed(
    () => RING_CIRCUMFERENCE * (1 - percent.value / 100),
);

const targetCards = computed(() => props.goal?.targetCards ?? 10);
const targetMinutes = computed(() => props.goal?.targetMinutes ?? 10);
const completedCards = computed(
    () => props.goal?.completedCards ?? props.study?.reviews_today ?? 0,
);
const isMet = computed(() => Boolean(props.goal?.met));
const dueCount = computed(() => props.study?.due ?? 0);
const newCount = computed(() => props.study?.new ?? 0);
const xpToday = computed(() => props.study?.xp_today ?? 0);
const hasPendingCards = computed(() => dueCount.value + newCount.value > 0);
</script>

<template>
    <section
        data-testid="daily-goal-card"
        class="surface-card flex h-full w-full min-w-0 flex-col justify-between gap-4 border border-border/70 bg-card dark:border-white/[0.09] dark:bg-[#0c0c0c]"
        :class="compact ? 'p-3.5' : 'p-4 sm:p-5'"
        aria-label="Daily goal"
    >
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p
                    class="text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
                >
                    Daily goal
                </p>
                <h2
                    class="mt-0.5 text-[16px] font-semibold tracking-tight text-foreground"
                >
                    <template v-if="needsCourseFirst">
                        Choose a course first
                    </template>
                    <template v-else-if="isMet">Goal reached</template>
                    <template v-else>{{ targetMinutes }} min today</template>
                </h2>
            </div>

            <div class="flex shrink-0 items-center gap-1.5">
                <span
                    v-if="!needsCourseFirst && xpToday > 0"
                    class="inline-flex items-center gap-1 rounded-full bg-brand/12 px-2 py-0.5 text-[11px] font-semibold text-brand tabular-nums"
                >
                    <Sparkles class="h-3 w-3" />
                    +{{ xpToday }}
                </span>
                <span
                    v-if="streak > 0"
                    class="inline-flex items-center gap-1 rounded-full bg-amber-500/12 px-2 py-0.5 text-[11px] font-semibold text-amber-700 tabular-nums dark:text-amber-300"
                >
                    <Flame class="h-3 w-3" />
                    {{ streak }}d
                </span>
            </div>
        </div>

        <template v-if="needsCourseFirst">
            <div class="flex items-center gap-4">
                <div
                    class="relative shrink-0"
                    :style="{
                        width: `${RING_SIZE}px`,
                        height: `${RING_SIZE}px`,
                    }"
                >
                    <svg
                        :width="RING_SIZE"
                        :height="RING_SIZE"
                        :viewBox="`0 0 ${RING_SIZE} ${RING_SIZE}`"
                        aria-hidden="true"
                    >
                        <circle
                            :cx="RING_SIZE / 2"
                            :cy="RING_SIZE / 2"
                            :r="RING_RADIUS"
                            fill="none"
                            stroke="currentColor"
                            :stroke-width="RING_STROKE"
                            stroke-dasharray="4 4"
                            class="text-muted-foreground/30 dark:text-white/15"
                        />
                    </svg>
                    <div
                        class="absolute inset-0 flex items-center justify-center text-muted-foreground"
                    >
                        <BookOpen class="h-5 w-5" />
                    </div>
                </div>

                <div class="min-w-0 flex-1 space-y-1">
                    <p class="text-[14px] font-semibold text-foreground">
                        No courses selected yet
                    </p>
                    <p class="text-[12px] leading-snug text-muted-foreground">
                        Pick an IT course to unlock daily flashcard goals and
                        streaks.
                    </p>
                </div>
            </div>

            <button
                type="button"
                data-testid="daily-goal-choose-course"
                class="inline-flex min-h-[40px] w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-foreground px-4 py-2 text-[13px] font-semibold text-background transition-opacity hover:opacity-90"
                @click="emit('choose-course')"
            >
                <BookOpen class="h-3.5 w-3.5" />
                Choose a course
                <ArrowRight class="h-3.5 w-3.5" />
            </button>
        </template>

        <template v-else>
            <div class="flex items-center gap-4">
                <div
                    class="relative shrink-0"
                    :style="{
                        width: `${RING_SIZE}px`,
                        height: `${RING_SIZE}px`,
                    }"
                >
                    <svg
                        :width="RING_SIZE"
                        :height="RING_SIZE"
                        :viewBox="`0 0 ${RING_SIZE} ${RING_SIZE}`"
                        class="-rotate-90"
                        aria-hidden="true"
                    >
                        <circle
                            :cx="RING_SIZE / 2"
                            :cy="RING_SIZE / 2"
                            :r="RING_RADIUS"
                            fill="none"
                            stroke="currentColor"
                            :stroke-width="RING_STROKE"
                            class="text-muted/70 dark:text-white/10"
                        />
                        <circle
                            :cx="RING_SIZE / 2"
                            :cy="RING_SIZE / 2"
                            :r="RING_RADIUS"
                            fill="none"
                            stroke="currentColor"
                            :stroke-width="RING_STROKE"
                            stroke-linecap="round"
                            :stroke-dasharray="RING_CIRCUMFERENCE"
                            :stroke-dashoffset="dashOffset"
                            class="transition-[stroke-dashoffset] duration-500 ease-out"
                            :class="isMet ? 'text-emerald-500' : 'text-brand'"
                        />
                    </svg>
                    <div
                        class="absolute inset-0 flex flex-col items-center justify-center text-center"
                    >
                        <CheckCircle2
                            v-if="isMet"
                            class="h-5 w-5 text-emerald-500"
                        />
                        <span
                            v-else
                            class="text-[15px] leading-none font-bold text-foreground tabular-nums"
                        >
                            {{ percent }}%
                        </span>
                    </div>
                </div>

                <div class="min-w-0 flex-1 space-y-1">
                    <p
                        class="text-[14px] font-semibold text-foreground tabular-nums"
                    >
                        {{ completedCards }} / {{ targetCards }} cards
                    </p>
                    <p class="text-[12px] leading-snug text-muted-foreground">
                        <template v-if="hasPendingCards">
                            {{ dueCount }} due · {{ newCount }} new
                            {{ newCount === 1 ? 'card' : 'cards' }}
                        </template>
                        <template v-else-if="study?.limited">
                            Daily limit reached for today.
                        </template>
                        <template v-else>
                            All caught up — no cards due.
                        </template>
                    </p>
                </div>
            </div>

            <Link
                href="/study"
                class="inline-flex min-h-[40px] w-full items-center justify-center gap-1.5 rounded-full px-4 py-2 text-[13px] font-semibold transition-colors"
                :class="
                    hasPendingCards
                        ? 'bg-foreground text-background hover:opacity-90'
                        : 'border border-border/70 bg-muted/40 text-foreground hover:bg-muted dark:border-white/10 dark:bg-white/[0.06] dark:hover:bg-white/10'
                "
            >
                <Layers class="h-3.5 w-3.5" />
                {{ hasPendingCards ? 'Start review' : 'Study hub' }}
                <ArrowRight class="h-3.5 w-3.5" />
            </Link>
        </template>
    </section>
</template>
