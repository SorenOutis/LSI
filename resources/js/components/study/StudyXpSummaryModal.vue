<script lang="ts">
export interface StudyXpSummary {
    session_xp: number;
    total_xp: number;
    level: number;
    prev_level: number;
    leveled_up: boolean;
    level_xp: number;
    prev_level_xp: number;
    level_target_xp: number;
    xp_to_next_level: number;
    today_xp: number;
    review_xp_today: number;
    review_xp_cap: number;
    practice_xp_today: number;
    practice_xp_reward: number;
    deck_xp_claimed: boolean;
}
</script>

<script setup lang="ts">
import { CheckCircle2, Sparkles, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        open: boolean;
        xp: StudyXpSummary;
        mode?: 'practice' | 'review';
        deckTitle?: string;
        scoreSummary?: string;
        xpAlreadyClaimed?: boolean;
        xpCapReached?: boolean;
        primaryLabel?: string;
    }>(),
    {
        mode: 'practice',
        deckTitle: '',
        scoreSummary: '',
        xpAlreadyClaimed: false,
        xpCapReached: false,
        primaryLabel: 'Continue',
    },
);

const emit = defineEmits<{
    close: [];
}>();

const RING_RADIUS = 23;
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS;

const clampPercent = (value: number, target: number): number => {
    if (target <= 0) {
        return 0;
    }

    return Math.min(100, Math.max(0, Math.round((value / target) * 100)));
};

const isReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const reducedMotion = ref(isReducedMotion());

const targetBarPercent = computed(() =>
    clampPercent(props.xp.level_xp, props.xp.level_target_xp),
);
const startBarPercent = computed(() =>
    clampPercent(props.xp.prev_level_xp, props.xp.level_target_xp),
);

const displaySessionXp = ref(reducedMotion.value ? props.xp.session_xp : 0);
const barPercent = ref(
    reducedMotion.value ? targetBarPercent.value : startBarPercent.value,
);

const ringDashOffset = computed(
    () => RING_CIRCUMFERENCE * (1 - barPercent.value / 100),
);

const isPracticeAlreadyClaimed = computed(
    () =>
        props.mode === 'practice' &&
        props.xp.session_xp === 0 &&
        (props.xpAlreadyClaimed || props.xp.deck_xp_claimed),
);

const isPracticeXpDisabled = computed(
    () =>
        props.mode === 'practice' &&
        props.xp.session_xp === 0 &&
        !isPracticeAlreadyClaimed.value &&
        props.xp.practice_xp_reward === 0,
);

const isReviewCapReached = computed(
    () =>
        props.mode === 'review' &&
        props.xp.session_xp === 0 &&
        props.xpCapReached,
);

const eyebrowText = computed(() => {
    const base =
        props.mode === 'practice' ? 'Practice complete' : 'Session complete';

    return props.scoreSummary ? `${base} · ${props.scoreSummary}` : base;
});

let countFrameId: number | null = null;
let barFrameId: number | null = null;

const cancelAnimations = (): void => {
    if (typeof window === 'undefined') {
        return;
    }

    if (countFrameId !== null) {
        window.cancelAnimationFrame(countFrameId);
        countFrameId = null;
    }

    if (barFrameId !== null) {
        window.cancelAnimationFrame(barFrameId);
        barFrameId = null;
    }
};

const runEntryAnimation = (): void => {
    cancelAnimations();
    reducedMotion.value = isReducedMotion();

    const targetXp = Math.max(0, props.xp.session_xp);
    const nextBar = targetBarPercent.value;

    if (
        !props.open ||
        typeof window === 'undefined' ||
        typeof window.requestAnimationFrame !== 'function' ||
        reducedMotion.value
    ) {
        displaySessionXp.value = targetXp;
        barPercent.value = nextBar;

        return;
    }

    barPercent.value = startBarPercent.value;
    barFrameId = window.requestAnimationFrame(() => {
        barFrameId = window.requestAnimationFrame(() => {
            barPercent.value = nextBar;
            barFrameId = null;
        });
    });

    if (targetXp <= 0) {
        displaySessionXp.value = 0;

        return;
    }

    const durationMs = 380;
    const startedAt = performance.now();

    const tick = (now: number): void => {
        const elapsed = Math.min(1, (now - startedAt) / durationMs);
        const eased = 1 - Math.pow(1 - elapsed, 3);
        displaySessionXp.value = Math.round(targetXp * eased);

        if (elapsed < 1) {
            countFrameId = window.requestAnimationFrame(tick);
        } else {
            displaySessionXp.value = targetXp;
            countFrameId = null;
        }
    };

    displaySessionXp.value = 0;
    countFrameId = window.requestAnimationFrame(tick);
};

const onKeydown = (event: KeyboardEvent): void => {
    if (props.open && event.key === 'Escape') {
        event.preventDefault();
        emit('close');
    }
};

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            runEntryAnimation();
        } else {
            cancelAnimations();
        }
    },
);

watch(
    () => props.xp,
    () => {
        if (props.open) {
            runEntryAnimation();
        }
    },
    { deep: true },
);

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('keydown', onKeydown);
    }

    if (props.open) {
        runEntryAnimation();
    }
});

onBeforeUnmount(() => {
    cancelAnimations();

    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', onKeydown);
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition name="xp-modal" :css="!reducedMotion">
            <div
                v-if="props.open"
                data-testid="study-xp-summary-modal"
                data-lenis-prevent
                class="fixed inset-0 z-[85] flex items-end justify-center bg-black/60 px-2.5 pt-2.5 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur-[4px] sm:items-center sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-labelledby="study-xp-modal-title"
                @click.self="emit('close')"
            >
                <div
                    @wheel.stop
                    class="xp-modal-card relative flex max-h-[90dvh] w-full max-w-[430px] flex-col overflow-hidden rounded-2xl border border-border/80 bg-card p-5 text-card-foreground shadow-[0_20px_50px_-12px_rgba(0,0,0,0.55)] sm:p-6 dark:border-white/[0.08] dark:bg-[#111113]"
                >
                    <button
                        type="button"
                        aria-label="Close XP summary"
                        class="absolute top-4 right-4 inline-flex h-8 w-8 items-center justify-center rounded-full text-muted-foreground transition-transform duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-muted hover:text-foreground active:scale-[0.95]"
                        @click="emit('close')"
                    >
                        <X class="h-4 w-4" />
                    </button>

                    <!-- Beat 1: Completion Header + Hero XP & Level Ring -->
                    <div :class="{ 'xp-stagger-1': !reducedMotion }">
                        <p
                            class="pr-8 text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase"
                        >
                            {{ eyebrowText }}
                        </p>
                        <h2
                            id="study-xp-modal-title"
                            class="mt-1 pr-8 text-lg font-bold tracking-[-0.02em] text-foreground sm:text-xl"
                        >
                            {{ props.deckTitle || 'Study XP Summary' }}
                        </h2>

                        <div
                            class="mt-4 flex items-center justify-between gap-4 rounded-2xl border p-4"
                            :class="
                                props.xp.session_xp > 0
                                    ? 'border-emerald-500/20 bg-gradient-to-b from-emerald-500/[0.07] to-transparent dark:border-emerald-400/20 dark:from-emerald-400/[0.09]'
                                    : 'border-border/80 bg-muted/35'
                            "
                        >
                            <div class="min-w-0 flex-1">
                                <template v-if="props.xp.session_xp > 0">
                                    <p
                                        data-testid="study-xp-session-gain"
                                        class="text-3xl font-bold tracking-[-0.03em] text-emerald-600 tabular-nums sm:text-4xl dark:text-emerald-400"
                                    >
                                        +{{ displaySessionXp }} XP
                                    </p>
                                    <p
                                        class="mt-1 inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                                    >
                                        <CheckCircle2
                                            class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400"
                                        />
                                        <span>
                                            {{
                                                props.mode === 'practice'
                                                    ? 'One-time deck bonus claimed'
                                                    : 'Earned from card recall'
                                            }}
                                        </span>
                                    </p>
                                </template>

                                <template v-else-if="isPracticeAlreadyClaimed">
                                    <p
                                        data-testid="study-xp-claimed-note"
                                        class="inline-flex items-center gap-1.5 text-base font-bold tracking-[-0.01em] text-foreground"
                                    >
                                        <CheckCircle2
                                            class="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                        />
                                        Deck XP already claimed
                                    </p>
                                    <p
                                        class="mt-1 text-xs leading-relaxed text-muted-foreground"
                                    >
                                        Practice XP is a one-time reward per
                                        deck. Keep practicing anytime to sharpen
                                        recall.
                                    </p>
                                </template>

                                <template v-else-if="isPracticeXpDisabled">
                                    <p
                                        data-testid="study-xp-disabled-note"
                                        class="inline-flex items-center gap-1.5 text-base font-bold tracking-[-0.01em] text-foreground"
                                    >
                                        <CheckCircle2
                                            class="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                        />
                                        Free practice mode
                                    </p>
                                    <p
                                        class="mt-1 text-xs leading-relaxed text-muted-foreground"
                                    >
                                        Practice XP is turned off for this deck.
                                        Keep practicing anytime to sharpen
                                        recall.
                                    </p>
                                </template>

                                <template v-else-if="isReviewCapReached">
                                    <p
                                        data-testid="study-xp-cap-note"
                                        class="inline-flex items-center gap-1.5 text-base font-bold tracking-[-0.01em] text-foreground"
                                    >
                                        <CheckCircle2
                                            class="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                        />
                                        Daily review XP cap reached
                                    </p>
                                    <p
                                        class="mt-1 text-xs leading-relaxed text-muted-foreground"
                                    >
                                        Your card intervals are updated for your
                                        next review.
                                    </p>
                                </template>

                                <template v-else>
                                    <p
                                        data-testid="study-xp-session-gain"
                                        class="text-2xl font-bold tracking-[-0.02em] text-muted-foreground tabular-nums"
                                    >
                                        +0 XP
                                    </p>
                                </template>

                                <span
                                    v-if="props.xp.leveled_up"
                                    data-testid="study-xp-level-up"
                                    class="mt-2 inline-flex items-center gap-1 rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300"
                                    :class="{ 'xp-level-pop': !reducedMotion }"
                                >
                                    <Sparkles class="h-3 w-3" />
                                    Level {{ props.xp.prev_level }} → Level
                                    {{ props.xp.level }}
                                </span>
                            </div>

                            <!-- Apple Fitness-inspired Circular Level Ring -->
                            <div
                                class="relative flex shrink-0 flex-col items-center"
                            >
                                <div
                                    v-if="props.xp.leveled_up"
                                    class="pointer-events-none absolute -inset-2 rounded-full bg-emerald-500/15 blur-md"
                                    :class="{ 'xp-glow-in': !reducedMotion }"
                                    aria-hidden="true"
                                ></div>
                                <div
                                    class="relative flex h-14 w-14 items-center justify-center"
                                >
                                    <svg
                                        viewBox="0 0 56 56"
                                        class="h-14 w-14 -rotate-90"
                                        aria-hidden="true"
                                    >
                                        <circle
                                            cx="28"
                                            cy="28"
                                            :r="RING_RADIUS"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="3.5"
                                            class="text-black/[0.08] dark:text-white/[0.1]"
                                        />
                                        <circle
                                            cx="28"
                                            cy="28"
                                            :r="RING_RADIUS"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="3.5"
                                            stroke-linecap="round"
                                            class="text-emerald-500 dark:text-emerald-400"
                                            :class="{
                                                'xp-ring-arc': !reducedMotion,
                                            }"
                                            :stroke-dasharray="
                                                RING_CIRCUMFERENCE
                                            "
                                            :stroke-dashoffset="ringDashOffset"
                                        />
                                    </svg>
                                    <span
                                        class="absolute text-xs font-bold tracking-tight text-foreground tabular-nums"
                                    >
                                        Lv {{ props.xp.level }}
                                    </span>
                                </div>
                                <p
                                    data-testid="study-xp-total"
                                    class="mt-1 text-[11px] font-semibold text-muted-foreground tabular-nums"
                                >
                                    {{ props.xp.total_xp.toLocaleString() }} XP
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Beat 2: GPU-accelerated Level Progress Bar -->
                    <div
                        class="mt-4"
                        :class="{ 'xp-stagger-2': !reducedMotion }"
                    >
                        <div
                            class="relative h-2 w-full overflow-hidden rounded-full bg-black/[0.06] dark:bg-white/[0.08]"
                            role="progressbar"
                            :aria-valuenow="barPercent"
                            aria-valuemin="0"
                            :aria-valuemax="props.xp.level_target_xp"
                            :aria-label="`Level ${props.xp.level} XP progress`"
                        >
                            <div
                                class="h-full w-full rounded-full bg-emerald-500 dark:bg-emerald-400"
                                :class="{ 'xp-bar-fill': !reducedMotion }"
                                :style="{
                                    clipPath: `inset(0 ${100 - barPercent}% 0 0 round 9999px)`,
                                }"
                            ></div>
                        </div>
                        <div
                            class="mt-1.5 flex items-center justify-between gap-2 text-[11.5px] text-muted-foreground tabular-nums"
                        >
                            <span>
                                {{ props.xp.level_xp }} /
                                {{ props.xp.level_target_xp }} XP in Level
                                {{ props.xp.level }}
                            </span>
                            <span>
                                {{ props.xp.xp_to_next_level }} XP to Level
                                {{ props.xp.level + 1 }}
                            </span>
                        </div>
                    </div>

                    <!-- Beat 3: Today's Study XP Breakdown + Primary Action -->
                    <div
                        class="mt-4 space-y-3"
                        :class="{ 'xp-stagger-3': !reducedMotion }"
                    >
                        <div
                            data-testid="study-xp-today"
                            class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-xl bg-muted/45 px-3.5 py-2.5 text-xs tabular-nums"
                        >
                            <span class="text-muted-foreground">
                                Today’s Study XP
                                <strong
                                    class="ml-1 font-semibold text-foreground"
                                >
                                    +{{ props.xp.today_xp }} XP
                                </strong>
                            </span>
                            <span class="text-muted-foreground">
                                Reviews {{ props.xp.review_xp_today }}/{{
                                    props.xp.review_xp_cap
                                }}
                                <template v-if="props.xp.practice_xp_today > 0">
                                    <span
                                        class="mx-1 opacity-50"
                                        aria-hidden="true"
                                        >·</span
                                    >
                                    Deck bonus +{{ props.xp.practice_xp_today }}
                                </template>
                            </span>
                        </div>

                        <button
                            type="button"
                            data-testid="study-xp-modal-continue"
                            class="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-foreground px-5 text-sm font-semibold text-background transition-transform duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-95 active:scale-[0.97]"
                            @click="emit('close')"
                        >
                            {{ props.primaryLabel }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.xp-modal-enter-active {
    transition: opacity 240ms cubic-bezier(0.23, 1, 0.32, 1);
}
.xp-modal-leave-active {
    transition: opacity 180ms cubic-bezier(0.23, 1, 0.32, 1);
}
.xp-modal-enter-active .xp-modal-card {
    transition:
        opacity 240ms cubic-bezier(0.23, 1, 0.32, 1),
        transform 240ms cubic-bezier(0.23, 1, 0.32, 1);
}
.xp-modal-leave-active .xp-modal-card {
    transition:
        opacity 180ms cubic-bezier(0.23, 1, 0.32, 1),
        transform 180ms cubic-bezier(0.23, 1, 0.32, 1);
}
.xp-modal-enter-from,
.xp-modal-leave-to {
    opacity: 0;
}
.xp-modal-enter-from .xp-modal-card,
.xp-modal-leave-to .xp-modal-card {
    opacity: 0;
    transform: translateY(10px) scale(0.96);
}

.xp-stagger-1 {
    animation: xpReveal 260ms cubic-bezier(0.23, 1, 0.32, 1) 0ms backwards;
}
.xp-stagger-2 {
    animation: xpReveal 260ms cubic-bezier(0.23, 1, 0.32, 1) 50ms backwards;
}
.xp-stagger-3 {
    animation: xpReveal 260ms cubic-bezier(0.23, 1, 0.32, 1) 100ms backwards;
}

.xp-level-pop {
    animation: xpPop 260ms cubic-bezier(0.23, 1, 0.32, 1) 150ms backwards;
}
.xp-glow-in {
    animation: xpGlow 420ms cubic-bezier(0.23, 1, 0.32, 1) 120ms backwards;
}
.xp-ring-arc {
    transition: stroke-dashoffset 650ms cubic-bezier(0.23, 1, 0.32, 1);
}
.xp-bar-fill {
    transition: clip-path 650ms cubic-bezier(0.23, 1, 0.32, 1);
}

@keyframes xpReveal {
    from {
        opacity: 0;
        transform: translateY(6px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes xpPop {
    from {
        opacity: 0;
        transform: scale(0.94);
    }
    to {
        opacity: 1;
        transform: scale(1);
    }
}

@keyframes xpGlow {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}

@media (prefers-reduced-motion: reduce) {
    .xp-stagger-1,
    .xp-stagger-2,
    .xp-stagger-3,
    .xp-level-pop,
    .xp-glow-in {
        animation: none;
    }
    .xp-ring-arc,
    .xp-bar-fill {
        transition: none;
    }
}
</style>
