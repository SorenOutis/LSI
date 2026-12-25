<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Eye,
    LayoutGrid,
    Loader2,
    LogOut,
    RotateCcw,
    Sparkles,
    Trophy,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { StudyXpSummary } from '@/components/study/StudyXpSummaryModal.vue';
import StudyXpSummaryModal from '@/components/study/StudyXpSummaryModal.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import {
    abandon as studyAbandon,
    answer as studyAnswer,
    explain as studyExplain,
    index as studyIndex,
} from '@/routes/study';
import type { BreadcrumbItem } from '@/types';

interface StudyCard {
    id: number;
    item_id: number;
    type: string;
    type_label: string;
    front: string;
    image_url?: string | null;
    image_alt?: string | null;
    options: { label: string; text: string }[] | null;
    back: string | null;
    explanation: string | null;
    position: number;
    intervals: {
        again: string;
        hard: string;
        good: string;
        easy: string;
    } | null;
}

interface Summary {
    completed: number;
    reviewed: number;
    correct: number;
    accuracy: number;
    minutes: number;
    xp_earned: number;
    xp_cap_reached: boolean;
    xp_summary?: StudyXpSummary;
    ratings: Record<string, number>;
    hardest?: { id: number; front: string; again_count: number }[];
    next_step?: { kind: string; label: string; url: string } | null;
    course_return?: { label: string; url: string } | null;
}

const props = defineProps<{
    session: {
        id: number;
        deck_id: number;
        deck_title: string;
        explain_with_echo?: boolean;
        mode?: string;
        status: string;
        progress: { total: number; completed: number; remaining: number };
        xp_awarded?: number;
    };
    card: StudyCard | null;
    summary: Summary | null;
}>();

const page = usePage();
const revealed = ref(false);
const submitting = ref(false);
const xpModalOpen = ref(false);
const shownAt = ref(Date.now());
const prefersReducedMotion = ((): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches)();
const animatedCounts = ref<Record<string, number>>({});
let countAnimationFrame = 0;

const animateRatingCounts = (ratings: Record<string, number>): void => {
    if (prefersReducedMotion) {
        animatedCounts.value = { ...ratings };
        return;
    }

    cancelAnimationFrame(countAnimationFrame);
    const targets = { ...ratings };
    animatedCounts.value = Object.fromEntries(
        Object.keys(targets).map((key) => [key, 0]),
    );
    const startedAt = performance.now();
    const durationMs = 700;

    const tick = (now: number): void => {
        const progress = Math.min(1, (now - startedAt) / durationMs);
        const eased = 1 - Math.pow(1 - progress, 3);
        animatedCounts.value = Object.fromEntries(
            Object.entries(targets).map(([key, target]) => [
                key,
                Math.round(target * eased),
            ]),
        );

        if (progress < 1) {
            countAnimationFrame = requestAnimationFrame(tick);
        }
    };

    countAnimationFrame = requestAnimationFrame(tick);
};
const studyError = computed(() => page.props.errors?.study ?? null);
const isLearn = computed(() => props.session.mode === 'learn');
const canExplainWithEcho = computed(
    () =>
        page.props.studentPageControls?.pages?.chats?.mode !== 'disabled' &&
        props.session.explain_with_echo !== false,
);
const xpModalSeenKey = computed(
    () => `study-xp-modal-seen-review-${props.session.id}`,
);

const maybeOpenXpModal = (): void => {
    if (!props.summary?.xp_summary || typeof window === 'undefined') {
        return;
    }

    try {
        if (window.sessionStorage.getItem(xpModalSeenKey.value) !== '1') {
            xpModalOpen.value = true;
        }
    } catch {
        xpModalOpen.value = true;
    }
};

const closeXpModal = (): void => {
    xpModalOpen.value = false;

    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.sessionStorage.setItem(xpModalSeenKey.value, '1');
    } catch {
        // Ignore storage quota / private mode errors.
    }
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex() },
];

const progressPercent = (): number => {
    if (props.session.progress.total === 0) {
        return 0;
    }

    return Math.min(
        100,
        Math.round(
            (props.session.progress.completed / props.session.progress.total) *
                100,
        ),
    );
};

const reveal = (): void => {
    if (props.card) {
        shownAt.value = Date.now();
        revealed.value = true;
    }
};

const rate = (rating: string): void => {
    if (!props.card || submitting.value) {
        return;
    }

    submitting.value = true;
    router.post(
        studyAnswer(props.session.id).url,
        {
            item_id: props.card.item_id,
            rating,
            elapsed_ms: Date.now() - shownAt.value,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

const endDialogEl = ref<HTMLDialogElement | null>(null);
const endDialogOpen = ref(false);
const endingSession = ref(false);

const endSession = (): void => {
    endDialogOpen.value = true;
    const dialog = endDialogEl.value;

    if (dialog && !dialog.open) {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    }
};

const closeEndDialog = (): void => {
    endDialogOpen.value = false;
    const dialog = endDialogEl.value;

    if (dialog?.open) {
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }
};

const handleEndBackdropClick = (event: MouseEvent): void => {
    if (event.target === endDialogEl.value && !endingSession.value) {
        closeEndDialog();
    }
};

const confirmEndSession = (): void => {
    if (endingSession.value) {
        return;
    }

    endingSession.value = true;
    closeEndDialog();

    router.post(
        studyAbandon(props.session.id).url,
        {},
        {
            onFinish: () => {
                endingSession.value = false;
            },
        },
    );
};

onBeforeUnmount(() => {
    if (
        endDialogEl.value?.open &&
        typeof endDialogEl.value.close === 'function'
    ) {
        endDialogEl.value.close();
    }
});

const onKeydown = (event: KeyboardEvent): void => {
    if (endDialogOpen.value) {
        return;
    }

    const target = event.target as HTMLElement | null;

    if (target && ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) {
        return;
    }

    if (!props.card) {
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();
        endSession();

        return;
    }

    if (event.key === ' ' && !revealed.value) {
        event.preventDefault();
        reveal();

        return;
    }

    if (!revealed.value) {
        return;
    }

    const ratings: Record<string, string> = isLearn.value
        ? {
              '1': 'again',
              '2': 'good',
          }
        : {
              '1': 'again',
              '2': 'hard',
              '3': 'good',
              '4': 'easy',
          };

    if (ratings[event.key]) {
        event.preventDefault();
        rate(ratings[event.key]);
    }
};

watch(
    () => props.card?.id,
    () => {
        // Keyed on the card id: a fresh card object for the same card must
        // not hide an answer the student already revealed, and a new card
        // resets at once so the old answer never flashes.
        revealed.value = false;
        shownAt.value = Date.now();
    },
);

watch(
    () => props.summary,
    (summary) => {
        maybeOpenXpModal();

        if (summary) {
            animateRatingCounts(summary.ratings);
        }
    },
);

onMounted(() => {
    window.addEventListener('keydown', onKeydown);
    maybeOpenXpModal();

    if (props.summary) {
        animateRatingCounts(props.summary.ratings);
    }
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    cancelAnimationFrame(countAnimationFrame);
});

type RatingKey = 'again' | 'hard' | 'good' | 'easy';

interface RatingOption {
    value: RatingKey;
    label: string;
    hint: string;
    tone: string;
}

const intervals = computed<Record<RatingKey, string>>(
    () =>
        props.card?.intervals ?? {
            again: '—',
            hard: '—',
            good: '—',
            easy: '—',
        },
);

const ratingOptions: RatingOption[] = [
    { value: 'again', label: 'Again', hint: '1', tone: 'again' },
    { value: 'hard', label: 'Hard', hint: '2', tone: 'hard' },
    { value: 'good', label: 'Good', hint: '3', tone: 'good' },
    { value: 'easy', label: 'Easy', hint: '4', tone: 'easy' },
];

const ratingClasses: Record<string, string> = {
    again: 'border-rose-500/30 bg-rose-500/10 text-rose-700 hover:bg-rose-500/20 dark:text-rose-300',
    hard: 'border-amber-500/30 bg-amber-500/10 text-amber-700 hover:bg-amber-500/20 dark:text-amber-300',
    good: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300',
    easy: 'border-sky-500/30 bg-sky-500/10 text-sky-700 hover:bg-sky-500/20 dark:text-sky-300',
};

const summaryRatingLabels = computed<Record<string, string>>(
    (): Record<string, string> => {
        if (isLearn.value) {
            return {
                again: 'Still learning',
                good: 'Got it',
            };
        }

        return {
            again: 'Again',
            hard: 'Hard',
            good: 'Good',
            easy: 'Easy',
        };
    },
);

const visibleSummaryRatings = computed<Array<{ key: string; count: number }>>(
    () => {
        const ratings = props.summary?.ratings ?? {};
        const keys = isLearn.value
            ? ['again', 'good']
            : ['again', 'hard', 'good', 'easy'];

        return keys.map((key) => ({
            key,
            count: ratings[key] ?? 0,
        }));
    },
);

interface EchoExplainState {
    open: boolean;
    loading: boolean;
    text: string;
    error: string;
}

const echoExplain = ref<EchoExplainState>({
    open: false,
    loading: false,
    text: '',
    error: '',
});

const resetEchoExplain = (): void => {
    echoExplain.value = { open: false, loading: false, text: '', error: '' };
};

/**
 * Explain the current card in place. Echo answers through the inline panel
 * instead of bouncing the student out to Chats.
 */
const toggleEchoExplain = async (): Promise<void> => {
    if (!props.card) {
        return;
    }

    if (echoExplain.value.open) {
        echoExplain.value.open = false;

        return;
    }

    echoExplain.value.open = true;

    if (echoExplain.value.text || echoExplain.value.loading) {
        return;
    }

    echoExplain.value.loading = true;
    echoExplain.value.error = '';

    try {
        const { data } = await axios.post<{ explanation: string }>(
            studyExplain.url({ card: props.card.id }),
        );

        echoExplain.value.text = String(data.explanation ?? '');
    } catch (error) {
        echoExplain.value.error = axios.isAxiosError(error)
            ? ((error.response?.data as { message?: string } | undefined)
                  ?.message ??
              'Echo could not explain this card right now. Please try again.')
            : 'Echo could not explain this card right now. Please try again.';
    } finally {
        echoExplain.value.loading = false;
    }
};

// A new card means a new explanation.
watch(
    () => props.card?.id,
    () => resetEchoExplain(),
);
</script>

<template>
    <Head :title="'Study · ' + props.session.deck_title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="w-full">
                <template v-if="props.summary">
                    <div
                        class="grid w-full grid-cols-1 gap-4 pb-24 sm:gap-6 lg:grid-cols-[minmax(0,1.35fr)_minmax(20rem,0.9fr)] lg:items-start lg:pb-0"
                    >
                        <!-- Performance & Breakdown -->
                        <section
                            class="surface-card flex flex-col gap-4 p-4 sm:gap-6 sm:p-8"
                        >
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4"
                            >
                                <div class="flex items-center gap-3.5 sm:gap-4">
                                    <span
                                        class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-emerald-500/12 text-emerald-600 sm:h-14 sm:w-14 dark:text-emerald-400"
                                    >
                                        <Trophy class="h-6 w-6 sm:h-7 sm:w-7" />
                                    </span>
                                    <div class="min-w-0">
                                        <p
                                            class="text-[10px] font-black tracking-[0.22em] text-emerald-600 uppercase sm:text-[11px] dark:text-emerald-400"
                                        >
                                            Session complete
                                        </p>
                                        <h1
                                            class="mt-0.5 text-lg font-black tracking-tight text-foreground sm:text-2xl"
                                        >
                                            {{ props.session.deck_title }}
                                        </h1>
                                    </div>
                                </div>

                                <button
                                    v-if="props.summary.xp_summary"
                                    type="button"
                                    data-testid="study-xp-modal-trigger"
                                    class="inline-flex w-fit items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold tabular-nums transition-transform duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] active:scale-[0.97]"
                                    :class="
                                        props.summary.xp_earned > 0
                                            ? 'bg-emerald-500/12 text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300'
                                            : 'bg-muted text-muted-foreground hover:bg-muted/80 hover:text-foreground'
                                    "
                                    @click="xpModalOpen = true"
                                >
                                    <Sparkles
                                        v-if="props.summary.xp_earned > 0"
                                        class="h-3.5 w-3.5"
                                    />
                                    <Check
                                        v-else
                                        class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400"
                                    />
                                    <span v-if="props.summary.xp_earned > 0">
                                        +{{ props.summary.xp_earned }} XP earned
                                        · Level
                                        {{ props.summary.xp_summary.level }}
                                    </span>
                                    <span
                                        v-else-if="props.summary.xp_cap_reached"
                                    >
                                        Daily review XP cap reached · Level
                                        {{ props.summary.xp_summary.level }}
                                    </span>
                                    <span v-else>
                                        Level
                                        {{ props.summary.xp_summary.level }} ·
                                        {{ props.summary.xp_summary.total_xp }}
                                        XP
                                    </span>
                                </button>
                            </div>

                            <StudyXpSummaryModal
                                v-if="props.summary.xp_summary"
                                :open="xpModalOpen"
                                mode="review"
                                :xp="props.summary.xp_summary"
                                :deck-title="props.session.deck_title"
                                :score-summary="`${props.summary.reviewed} cards · ${props.summary.accuracy}% recall`"
                                :xp-cap-reached="props.summary.xp_cap_reached"
                                primary-label="Done"
                                @close="closeXpModal"
                            />

                            <!-- Core Metrics -->
                            <div class="grid grid-cols-3 gap-2 sm:gap-3">
                                <div
                                    class="rounded-xl border border-border/60 bg-muted/35 px-3 py-2.5 sm:rounded-2xl sm:px-4 sm:py-4"
                                >
                                    <p
                                        class="truncate text-[11px] font-semibold text-muted-foreground sm:text-xs"
                                    >
                                        Cards reviewed
                                    </p>
                                    <p
                                        class="mt-0.5 text-xl font-black tracking-tight text-foreground tabular-nums sm:mt-1 sm:text-3xl"
                                    >
                                        {{ props.summary.reviewed }}
                                    </p>
                                </div>
                                <div
                                    class="rounded-xl border border-border/60 bg-muted/35 px-3 py-2.5 sm:rounded-2xl sm:px-4 sm:py-4"
                                >
                                    <p
                                        class="truncate text-[11px] font-semibold text-muted-foreground sm:text-xs"
                                    >
                                        Recall rate
                                    </p>
                                    <p
                                        class="mt-0.5 text-xl font-black tracking-tight tabular-nums sm:mt-1 sm:text-3xl"
                                        :class="
                                            props.summary.accuracy >= 80
                                                ? 'text-emerald-600 dark:text-emerald-400'
                                                : 'text-foreground'
                                        "
                                    >
                                        {{ props.summary.accuracy }}%
                                    </p>
                                    <div
                                        class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted sm:mt-2"
                                    >
                                        <div
                                            class="h-full rounded-full bg-emerald-500 transition-all duration-500"
                                            :style="{
                                                width: `${Math.min(100, Math.max(0, props.summary.accuracy))}%`,
                                            }"
                                        ></div>
                                    </div>
                                </div>
                                <div
                                    class="rounded-xl border border-border/60 bg-muted/35 px-3 py-2.5 sm:rounded-2xl sm:px-4 sm:py-4"
                                >
                                    <p
                                        class="truncate text-[11px] font-semibold text-muted-foreground sm:text-xs"
                                    >
                                        Time spent
                                    </p>
                                    <p
                                        class="mt-0.5 text-xl font-black tracking-tight text-foreground tabular-nums sm:mt-1 sm:text-3xl"
                                    >
                                        {{ props.summary.minutes }}m
                                    </p>
                                </div>
                            </div>

                            <!-- Mobile next-step actions (desktop uses the side panel) -->
                            <div
                                class="flex flex-col gap-2.5 lg:hidden"
                                data-testid="session-mobile-actions"
                            >
                                <button
                                    v-if="
                                        props.summary.next_step?.kind ===
                                        'practice'
                                    "
                                    type="button"
                                    data-testid="session-next-step-mobile"
                                    class="group relative inline-flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 overflow-visible rounded-xl bg-emerald-600 px-5 text-sm font-bold text-white shadow-lg ring-2 shadow-emerald-600/30 ring-emerald-500/40 ring-offset-2 ring-offset-background transition-all duration-200 active:scale-[0.98]"
                                    @click="
                                        router.post(props.summary.next_step.url)
                                    "
                                >
                                    <span
                                        aria-hidden="true"
                                        class="pointer-events-none absolute -inset-1 -z-10 animate-pulse rounded-2xl bg-emerald-500/25 blur-xs motion-reduce:animate-none"
                                    ></span>
                                    <span
                                        class="relative flex h-2.5 w-2.5"
                                        aria-hidden="true"
                                    >
                                        <span
                                            class="absolute inline-flex h-full w-full animate-ping rounded-full bg-white/80 opacity-75 motion-reduce:animate-none"
                                        ></span>
                                        <span
                                            class="relative inline-flex h-2.5 w-2.5 rounded-full bg-white"
                                        ></span>
                                    </span>
                                    <Sparkles class="h-4 w-4 shrink-0" />
                                    {{ props.summary.next_step.label }}
                                    <ArrowRight class="h-4 w-4 shrink-0" />
                                </button>
                                <Link
                                    v-else-if="
                                        props.summary.next_step?.kind ===
                                        'continue_course'
                                    "
                                    :href="props.summary.next_step.url"
                                    data-testid="session-next-step-mobile"
                                    class="inline-flex min-h-12 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                >
                                    {{ props.summary.next_step.label }}
                                    <ArrowRight class="h-4 w-4" />
                                </Link>

                                <div class="grid grid-cols-2 gap-2">
                                    <Link
                                        v-if="props.summary.course_return"
                                        :href="props.summary.course_return.url"
                                        class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                                    >
                                        {{ props.summary.course_return.label }}
                                        <ArrowRight
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                    </Link>
                                    <Link
                                        v-if="
                                            props.summary.next_step?.url !==
                                            studyIndex().url
                                        "
                                        :href="studyIndex().url"
                                        class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border/70 px-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    >
                                        <LayoutGrid
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        Study hub
                                    </Link>
                                </div>
                            </div>

                            <!-- Confidence Breakdown -->
                            <div
                                class="rounded-2xl border border-border/60 bg-muted/25 p-3.5 sm:p-5"
                            >
                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <p
                                        class="text-[11px] font-bold tracking-wide text-muted-foreground uppercase sm:text-xs"
                                    >
                                        Confidence breakdown
                                    </p>
                                    <span
                                        class="text-xs font-medium text-muted-foreground tabular-nums"
                                    >
                                        {{ props.summary.reviewed }} total
                                    </span>
                                </div>

                                <div
                                    v-if="props.summary.reviewed > 0"
                                    class="mt-2.5 flex h-2 w-full overflow-hidden rounded-full bg-muted sm:mt-3 sm:h-2.5"
                                >
                                    <div
                                        v-if="props.summary.ratings.again > 0"
                                        class="h-full bg-rose-500"
                                        :style="{
                                            width: `${(props.summary.ratings.again / props.summary.reviewed) * 100}%`,
                                        }"
                                    ></div>
                                    <div
                                        v-if="props.summary.ratings.hard > 0"
                                        class="h-full bg-amber-500"
                                        :style="{
                                            width: `${(props.summary.ratings.hard / props.summary.reviewed) * 100}%`,
                                        }"
                                    ></div>
                                    <div
                                        v-if="props.summary.ratings.good > 0"
                                        class="h-full bg-emerald-500"
                                        :style="{
                                            width: `${(props.summary.ratings.good / props.summary.reviewed) * 100}%`,
                                        }"
                                    ></div>
                                    <div
                                        v-if="props.summary.ratings.easy > 0"
                                        class="h-full bg-sky-500"
                                        :style="{
                                            width: `${(props.summary.ratings.easy / props.summary.reviewed) * 100}%`,
                                        }"
                                    ></div>
                                </div>

                                <div
                                    class="mt-2.5 grid gap-1.5 sm:mt-3 sm:gap-2"
                                    :class="
                                        isLearn
                                            ? 'grid-cols-2'
                                            : 'grid-cols-2 sm:grid-cols-4'
                                    "
                                >
                                    <div
                                        v-for="{
                                            key,
                                            count,
                                        } in visibleSummaryRatings"
                                        :key="key"
                                        class="flex items-center justify-between rounded-xl border border-border/50 bg-background/80 px-2.5 py-1.5 text-xs font-semibold sm:px-3 sm:py-2"
                                    >
                                        <span
                                            class="inline-flex items-center gap-1.5 text-muted-foreground"
                                        >
                                            <span
                                                class="h-2 w-2 rounded-full"
                                                :class="
                                                    key === 'again'
                                                        ? 'bg-rose-500'
                                                        : key === 'hard'
                                                          ? 'bg-amber-500'
                                                          : key === 'good'
                                                            ? 'bg-emerald-500'
                                                            : 'bg-sky-500'
                                                "
                                            ></span>
                                            {{
                                                summaryRatingLabels[key] ?? key
                                            }}
                                        </span>
                                        <span
                                            class="font-bold text-foreground tabular-nums"
                                            data-testid="session-rating-count"
                                        >
                                            {{ animatedCounts[key] ?? count }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Cards to Revisit -->
                            <div
                                v-if="props.summary.hardest?.length"
                                class="rounded-2xl border border-rose-500/20 bg-rose-500/[0.04] p-4 sm:p-5"
                                data-testid="session-hardest"
                            >
                                <p
                                    class="text-xs font-bold tracking-wide text-rose-700 uppercase dark:text-rose-300"
                                >
                                    Cards to revisit
                                </p>
                                <ul class="mt-3 space-y-2">
                                    <li
                                        v-for="card in props.summary.hardest"
                                        :key="card.id"
                                        class="flex items-start justify-between gap-3 rounded-xl bg-background/70 px-3.5 py-2.5 text-sm"
                                    >
                                        <span class="min-w-0 leading-6">
                                            {{ card.front }}
                                        </span>
                                        <span
                                            class="shrink-0 rounded-full bg-red-500/10 px-2.5 py-0.5 text-[11px] font-bold text-red-600 dark:text-red-300"
                                        >
                                            Again ×{{ card.again_count }}
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </section>

                        <!-- Next Step Action Panel -->
                        <aside
                            class="surface-card hidden flex-col gap-4 p-4 sm:gap-5 sm:p-7 lg:flex"
                        >
                            <div>
                                <p
                                    class="text-[10px] font-black tracking-[0.2em] text-muted-foreground uppercase sm:text-[11px]"
                                >
                                    What's next
                                </p>
                                <h2
                                    class="mt-1 text-base font-bold tracking-tight text-foreground sm:mt-1.5 sm:text-lg"
                                >
                                    {{
                                        props.summary.next_step?.kind ===
                                        'practice'
                                            ? 'Ready for the test?'
                                            : 'Keep your momentum'
                                    }}
                                </h2>
                                <p
                                    class="mt-0.5 text-xs leading-relaxed text-muted-foreground sm:mt-1 sm:text-sm"
                                >
                                    {{
                                        props.summary.next_step?.kind ===
                                        'practice'
                                            ? `You reviewed ${props.summary.reviewed} ${props.summary.reviewed === 1 ? 'card' : 'cards'}. Take the test now to check your mastery and unlock the next topic.`
                                            : 'Return to your lesson or head back to the Study Hub.'
                                    }}
                                </p>
                            </div>

                            <div class="flex flex-col gap-3">
                                <button
                                    v-if="
                                        props.summary.next_step?.kind ===
                                        'practice'
                                    "
                                    type="button"
                                    data-testid="session-next-step"
                                    class="group relative inline-flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 overflow-visible rounded-xl bg-emerald-600 px-5 text-sm font-bold text-white shadow-lg ring-2 shadow-emerald-600/30 ring-emerald-500/40 ring-offset-2 ring-offset-background transition-all duration-200 hover:-translate-y-0.5 hover:bg-emerald-600/95 hover:shadow-xl hover:shadow-emerald-600/35 active:translate-y-0 active:scale-[0.98]"
                                    @click="
                                        router.post(props.summary.next_step.url)
                                    "
                                >
                                    <span
                                        aria-hidden="true"
                                        class="pointer-events-none absolute -inset-1 -z-10 animate-pulse rounded-2xl bg-emerald-500/25 blur-xs motion-reduce:animate-none"
                                    ></span>
                                    <span
                                        class="relative flex h-2.5 w-2.5"
                                        aria-hidden="true"
                                    >
                                        <span
                                            class="absolute inline-flex h-full w-full animate-ping rounded-full bg-white/80 opacity-75 motion-reduce:animate-none"
                                        ></span>
                                        <span
                                            class="relative inline-flex h-2.5 w-2.5 rounded-full bg-white"
                                        ></span>
                                    </span>
                                    <Sparkles class="h-4 w-4 shrink-0" />
                                    {{ props.summary.next_step.label }}
                                    <ArrowRight
                                        class="h-4 w-4 shrink-0 transition-transform duration-150 group-hover:translate-x-0.5"
                                    />
                                </button>
                                <Link
                                    v-else-if="
                                        props.summary.next_step?.kind ===
                                        'continue_course'
                                    "
                                    :href="props.summary.next_step.url"
                                    data-testid="session-next-step"
                                    class="inline-flex min-h-12 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                >
                                    {{ props.summary.next_step.label }}
                                    <ArrowRight class="h-4 w-4" />
                                </Link>

                                <div
                                    class="grid grid-cols-2 gap-2 border-t border-border/60 pt-3 sm:flex sm:flex-col sm:gap-2.5 sm:pt-4"
                                >
                                    <Link
                                        v-if="props.summary.course_return"
                                        :href="props.summary.course_return.url"
                                        class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted sm:px-4 sm:text-sm"
                                    >
                                        {{ props.summary.course_return.label }}
                                        <ArrowRight
                                            class="h-3.5 w-3.5 shrink-0 sm:h-4 sm:w-4"
                                        />
                                    </Link>
                                    <Link
                                        v-if="
                                            props.summary.next_step?.url !==
                                            studyIndex().url
                                        "
                                        :href="studyIndex().url"
                                        class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border/70 px-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground sm:px-4 sm:text-sm"
                                    >
                                        <LayoutGrid
                                            class="h-3.5 w-3.5 shrink-0 sm:h-4 sm:w-4"
                                        />
                                        Study hub
                                    </Link>
                                </div>
                            </div>
                        </aside>
                    </div>
                </template>

                <template v-else-if="props.card">
                    <div class="flex items-center justify-between gap-3">
                        <Link
                            :href="studyIndex().url"
                            class="-ml-2 inline-flex min-h-11 items-center gap-1.5 px-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                        >
                            <ArrowLeft class="h-4 w-4" />
                            Study
                        </Link>
                        <div class="flex items-center gap-2">
                            <span
                                v-if="(props.session.xp_awarded ?? 0) > 0"
                                data-testid="study-session-live-xp"
                                class="inline-flex items-center rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 tabular-nums dark:text-emerald-300"
                            >
                                +{{ props.session.xp_awarded }} XP
                            </span>
                            <p
                                class="text-xs font-bold text-muted-foreground tabular-nums"
                            >
                                {{ props.session.progress.completed }} /
                                {{ props.session.progress.total }}
                            </p>
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center gap-1 rounded-lg border border-border px-2.5 text-[11px] font-bold text-muted-foreground hover:bg-muted hover:text-foreground sm:min-h-9 sm:px-2"
                                @click="endSession"
                            >
                                <LogOut class="h-3.5 w-3.5" />
                                End
                            </button>
                        </div>
                    </div>

                    <section
                        v-if="studyError"
                        class="mt-3 rounded-2xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-semibold text-rose-700 dark:text-rose-300"
                        role="alert"
                    >
                        {{ studyError }}
                    </section>

                    <div
                        class="mt-3 h-2 w-full overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="progressPercent()"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-label="Review session progress"
                    >
                        <div
                            class="h-full rounded-full bg-primary transition-all duration-300 motion-reduce:transition-none"
                            :style="{ width: progressPercent() + '%' }"
                        ></div>
                    </div>

                    <section
                        class="surface-card mt-3 flex min-h-[16rem] flex-col p-4 sm:mt-5 sm:min-h-[20rem] sm:p-6 md:p-8"
                    >
                        <div
                            class="flex items-center justify-between gap-3 border-b border-border/50 pb-3"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <span
                                    class="shrink-0 rounded-full bg-brand/12 px-2.5 py-1 text-[11px] font-bold text-brand"
                                >
                                    {{ props.card.type_label }}
                                </span>
                                <span
                                    class="hidden truncate text-xs font-medium text-muted-foreground sm:inline"
                                >
                                    {{ props.session.deck_title }}
                                </span>
                            </div>
                            <span
                                class="shrink-0 text-[11px] font-semibold text-muted-foreground tabular-nums"
                            >
                                Card
                                {{ props.session.progress.completed + 1 }} of
                                {{ props.session.progress.total }}
                            </span>
                        </div>

                        <div
                            class="card-flip mt-6 flex flex-1 flex-col items-center justify-center text-center"
                            :class="{ 'is-flipped': revealed }"
                        >
                            <div
                                class="card-flip-face card-face-front flex flex-col items-center justify-center"
                            >
                                <p
                                    class="max-w-xl text-lg leading-relaxed font-bold whitespace-pre-line text-foreground sm:text-xl"
                                >
                                    {{ props.card.front }}
                                </p>

                                <img
                                    v-if="props.card.image_url"
                                    :src="props.card.image_url"
                                    :alt="
                                        props.card.image_alt ||
                                        'Study card diagram'
                                    "
                                    loading="lazy"
                                    class="mx-auto mt-4 max-h-64 w-auto max-w-full rounded-xl border border-border/50 bg-white/95 object-contain"
                                    data-testid="study-card-image"
                                />

                                <ul
                                    v-if="props.card.options?.length"
                                    class="mt-4 grid w-full max-w-xl gap-2 text-left text-sm"
                                >
                                    <li
                                        v-for="option in props.card.options"
                                        :key="`${option.label}-${option.text}`"
                                        class="flex items-start gap-2.5 rounded-xl border border-border/60 bg-muted/30 px-3.5 py-2.5"
                                    >
                                        <span class="font-black text-primary"
                                            >{{ option.label }}.</span
                                        >
                                        <span
                                            class="font-medium text-foreground"
                                            >{{ option.text }}</span
                                        >
                                    </li>
                                </ul>
                            </div>

                            <Transition
                                enter-active-class="transition-[opacity,transform] duration-200 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
                                enter-from-class="translate-y-1.5 opacity-0"
                                enter-to-class="translate-y-0 opacity-100"
                            >
                                <div
                                    v-if="revealed"
                                    class="card-face-back mt-6 w-full max-w-xl rounded-2xl border border-border/60 bg-muted/35 p-5"
                                    aria-live="polite"
                                >
                                    <p
                                        class="text-[10px] font-black tracking-[0.25em] text-muted-foreground/70 uppercase"
                                    >
                                        Answer
                                    </p>
                                    <p
                                        class="mt-2 text-lg leading-relaxed whitespace-pre-line"
                                    >
                                        {{
                                            props.card.back ||
                                            'No answer saved for this card.'
                                        }}
                                    </p>
                                    <p
                                        v-if="props.card.explanation"
                                        class="mt-3 rounded-xl bg-muted/60 px-3 py-2 text-left text-sm leading-relaxed text-muted-foreground"
                                    >
                                        {{ props.card.explanation }}
                                    </p>
                                    <div
                                        v-if="canExplainWithEcho"
                                        class="mt-4 flex flex-col items-center"
                                    >
                                        <button
                                            type="button"
                                            class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-border px-3.5 py-2 text-xs font-bold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-60 sm:min-h-9 sm:px-3 sm:py-1.5"
                                            :aria-expanded="echoExplain.open"
                                            aria-controls="study-echo-explanation"
                                            :disabled="echoExplain.loading"
                                            @click="toggleEchoExplain"
                                        >
                                            <Sparkles
                                                class="h-3.5 w-3.5 text-primary"
                                            />
                                            {{
                                                echoExplain.open
                                                    ? 'Hide explanation'
                                                    : 'Explain with Echo'
                                            }}
                                            <Loader2
                                                v-if="echoExplain.loading"
                                                class="h-3.5 w-3.5 animate-spin"
                                                aria-hidden="true"
                                            />
                                        </button>
                                        <div
                                            v-if="echoExplain.open"
                                            id="study-echo-explanation"
                                            class="mt-3 w-full max-w-xl rounded-xl border border-primary/20 bg-primary/5 px-4 py-3 text-left"
                                            aria-live="polite"
                                        >
                                            <p
                                                class="text-[10px] font-black tracking-[0.25em] text-primary/70 uppercase"
                                            >
                                                Echo explains
                                            </p>
                                            <p
                                                v-if="echoExplain.loading"
                                                class="mt-2 text-sm leading-relaxed text-muted-foreground"
                                            >
                                                Thinking it through…
                                            </p>
                                            <p
                                                v-else-if="echoExplain.error"
                                                class="mt-2 text-sm leading-relaxed text-rose-600 dark:text-rose-400"
                                            >
                                                {{ echoExplain.error }}
                                            </p>
                                            <p
                                                v-else
                                                class="mt-2 text-sm leading-relaxed whitespace-pre-line text-foreground"
                                            >
                                                {{ echoExplain.text }}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </Transition>
                        </div>

                        <div class="mt-6">
                            <button
                                v-if="!revealed"
                                type="button"
                                class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-foreground px-4 py-3 text-sm font-bold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.98]"
                                @click="reveal"
                            >
                                <Eye class="h-4 w-4" />
                                Show answer
                                <kbd
                                    class="hidden rounded-md bg-background/15 px-1.5 py-0.5 font-mono text-[10px] font-semibold sm:inline-block"
                                    >Space</kbd
                                >
                            </button>

                            <div
                                v-else-if="isLearn"
                                class="grid grid-cols-2 gap-2"
                            >
                                <button
                                    type="button"
                                    :disabled="submitting"
                                    data-testid="learn-still"
                                    class="flex min-h-14 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3 py-3 text-sm font-bold text-amber-700 transition-[transform,background-color] duration-150 hover:bg-amber-500/20 active:scale-[0.97] disabled:opacity-50 dark:text-amber-300"
                                    @click="rate('again')"
                                >
                                    <RotateCcw class="h-4 w-4" />
                                    Still learning
                                    <kbd
                                        class="hidden rounded bg-amber-500/15 px-1.5 py-0.5 font-mono text-[10px] font-semibold sm:inline-block"
                                        >1</kbd
                                    >
                                </button>
                                <button
                                    type="button"
                                    :disabled="submitting"
                                    data-testid="learn-got-it"
                                    class="flex min-h-14 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-3 text-sm font-bold text-emerald-700 transition-[transform,background-color] duration-150 hover:bg-emerald-500/20 active:scale-[0.97] disabled:opacity-50 dark:text-emerald-300"
                                    @click="rate('good')"
                                >
                                    <Check class="h-4 w-4" />
                                    Got it
                                    <kbd
                                        class="hidden rounded bg-emerald-500/15 px-1.5 py-0.5 font-mono text-[10px] font-semibold sm:inline-block"
                                        >2</kbd
                                    >
                                </button>
                            </div>

                            <div
                                v-else
                                class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                            >
                                <button
                                    v-for="option in ratingOptions"
                                    :key="option.value"
                                    type="button"
                                    :disabled="submitting"
                                    :class="[
                                        'flex min-h-14 cursor-pointer flex-col items-center justify-center rounded-xl border px-3 py-3 text-sm font-bold transition-[transform,background-color] duration-150 active:scale-[0.97] disabled:opacity-50',
                                        ratingClasses[option.tone],
                                    ]"
                                    @click="rate(option.value)"
                                >
                                    <span class="flex items-center gap-1.5">
                                        <Check
                                            v-if="option.value === 'good'"
                                            class="h-4 w-4"
                                        />
                                        <Sparkles
                                            v-else-if="option.value === 'easy'"
                                            class="h-4 w-4"
                                        />
                                        <RotateCcw
                                            v-else-if="option.value === 'again'"
                                            class="h-4 w-4"
                                        />
                                        {{ option.label }}
                                    </span>
                                    <span
                                        class="mt-1 inline-flex items-center gap-1.5 text-[10px] font-semibold tabular-nums opacity-75"
                                    >
                                        <kbd
                                            class="rounded bg-current/10 px-1 py-0.5 font-mono text-[9px]"
                                            >{{ option.hint }}</kbd
                                        >
                                        {{ intervals[option.value] }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </section>

                    <p class="mt-3 text-center text-xs text-muted-foreground">
                        Rate your recall honestly — the schedule adapts to you.
                    </p>
                </template>

                <template v-else>
                    <section
                        class="surface-card flex flex-col items-center gap-3 px-4 py-10 text-center"
                    >
                        <p class="text-base font-bold">
                            This session is closed
                        </p>
                        <p class="max-w-sm text-sm text-muted-foreground">
                            It either expired or was ended. Start a fresh review
                            from the deck whenever you are ready.
                        </p>
                        <Link
                            :href="studyIndex().url"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                        >
                            Back to Study
                        </Link>
                    </section>
                </template>
            </div>
        </div>

        <dialog
            ref="endDialogEl"
            data-testid="end-session-dialog"
            class="end-session-dialog m-auto w-[min(calc(100vw-2rem),22rem)] overflow-hidden rounded-[24px] border border-border/70 bg-card p-0 text-foreground shadow-[0_24px_64px_-16px_rgb(0_0_0/0.4)]"
            aria-labelledby="end-session-title"
            aria-describedby="end-session-desc"
            @cancel.prevent="!endingSession && closeEndDialog()"
            @click="handleEndBackdropClick"
            @close="endDialogOpen = false"
        >
            <div class="p-6 text-center">
                <span
                    class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-rose-500/12 text-rose-600 dark:text-rose-400"
                >
                    <LogOut class="h-5 w-5" />
                </span>
                <h2
                    id="end-session-title"
                    class="mt-3.5 text-base font-semibold tracking-tight text-foreground"
                >
                    End study session?
                </h2>
                <p
                    id="end-session-desc"
                    class="mt-1.5 text-xs leading-relaxed text-muted-foreground"
                >
                    Cards you already answered stay scheduled, and the remaining
                    cards return to your queue.
                </p>

                <div class="mt-5 flex flex-col gap-2">
                    <button
                        type="button"
                        autofocus
                        data-testid="end-session-cancel"
                        class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-2xl bg-muted px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted/80 focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                        @click="closeEndDialog"
                    >
                        Keep Studying
                    </button>
                    <button
                        type="button"
                        :disabled="endingSession"
                        data-testid="end-session-confirm"
                        class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-rose-600 px-4 text-sm font-semibold text-white transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-rose-500/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                        @click="confirmEndSession"
                    >
                        <Loader2
                            v-if="endingSession"
                            class="h-4 w-4 animate-spin"
                        />
                        <span>End Session</span>
                    </button>
                </div>
            </div>
        </dialog>
    </AppLayout>
</template>

<style>
.end-session-dialog:modal {
    overscroll-behavior: contain;
}

.end-session-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
    background: rgb(0 0 0 / 0.45);
    backdrop-filter: blur(10px);
}

@media (prefers-reduced-motion: no-preference) {
    .end-session-dialog[open] {
        animation: end-session-in 200ms cubic-bezier(0.22, 1, 0.36, 1);
    }

    @keyframes end-session-in {
        from {
            opacity: 0;
            transform: scale(0.96);
        }
        to {
            opacity: 1;
            transform: scale(1);
        }
    }
}
</style>

<style scoped>
/* Review card flip (Phase 6). The front face turns away as the answer
   rises in; both faces stay in flow so the card keeps one height. Motion
   stops under reduced-motion and on low-end devices (the guard already
   collapses durations). */
.card-flip {
    perspective: 1200px;
}

.card-face-front {
    transform-origin: center;
    transition:
        opacity 220ms cubic-bezier(0.23, 1, 0.32, 1),
        transform 220ms cubic-bezier(0.23, 1, 0.32, 1);
    backface-visibility: hidden;
}

.is-flipped .card-face-front {
    opacity: 0.88;
    transform: scale(0.985);
}

.card-face-back {
    transform-origin: center;
    transition: transform 220ms cubic-bezier(0.23, 1, 0.32, 1);
}

@media (prefers-reduced-motion: reduce) {
    .card-face-front,
    .card-face-back {
        transition: none;
        transform: none;
    }
}
</style>
