<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    CheckCircle2,
    Clock,
    Flame,
    GraduationCap,
    Lightbulb,
    Sparkles,
    X,
    XCircle,
} from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import type { StudyXpSummary } from '@/components/study/StudyXpSummaryModal.vue';
import StudyXpSummaryModal from '@/components/study/StudyXpSummaryModal.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    bestStreak,
    checkVerdict,
    formatCheckDuration,
    streakTail,
    summarizeCheck,
} from '@/lib/checkSession';
import type { CheckPick, CheckQuestion } from '@/lib/checkSession';
import { dashboard } from '@/routes';
import { explain as studyExplain, index as studyIndex } from '@/routes/study';
import {
    check as studyPracticeCheck,
    hint as studyPracticeHint,
    retry as studyPracticeRetry,
    start as studyPracticeStart,
    submit as studyPracticeSubmit,
} from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface ResultItem {
    id: number;
    type: string;
    type_label: string;
    front: string;
    is_correct: boolean;
    your_answer: string;
    correct_answer: string;
    study_card_id: number;
    explanation: string | null;
}

interface Results {
    correct: number;
    total: number;
    accuracy: number;
    xp_earned: number;
    xp_already_claimed?: boolean;
    xp_cap_reached: boolean;
    xp_summary?: StudyXpSummary;
    best_streak?: number;
    duration_seconds?: number;
    hints_used?: number;
    items: ResultItem[];
    next_step?: {
        kind: string;
        label: string;
        url: string;
        finish?: {
            course_complete: boolean;
            certificate_url: string | null;
        } | null;
    } | null;
    retake_locked?: boolean;
    passed?: boolean;
    passing_score?: number;
}

const props = defineProps<{
    session: {
        id: number;
        status: string;
        deck: { id: number | null; title: string };
        explain_with_echo?: boolean;
        total: number;
        hints_used?: number;
        hints_limit?: number;
    };
    questions: CheckQuestion[];
    results: Results | null;
}>();

const page = usePage();
const index = ref(0);
const picked = ref<number | null>(null);
const feedback = ref<CheckPick | null>(null);
const checking = ref(false);
const submitting = ref(false);
const struck = ref<number[]>([]);
const hintsUsed = ref(props.session.hints_used ?? 0);
const hintsLimit = computed(() => props.session.hints_limit ?? 2);
const hintsRemaining = computed(() =>
    Math.max(0, hintsLimit.value - hintsUsed.value),
);
const picks = ref<boolean[]>([]);
const startedAt = ref<number | null>(null);
const elapsedSeconds = ref(0);
let clockTimer: number | null = null;
const xpModalOpen = ref(false);
const xpModalSeenKey = computed(
    () => `study-xp-modal-seen-check-${props.session.id}`,
);

const studyError = computed(() => page.props.errors?.study ?? null);
const canExplainWithEcho = computed(
    () =>
        page.props.studentPageControls?.pages?.chats?.mode !== 'disabled' &&
        props.session.explain_with_echo !== false,
);

const current = computed<CheckQuestion | null>(
    () => props.questions[index.value] ?? null,
);
const isChoice = computed(
    () => current.value !== null && (current.value.options?.length ?? 0) > 0,
);
const totalQuestions = computed(() => props.questions.length);
const isLast = computed(() => index.value >= totalQuestions.value - 1);
const optionLetters = ['A', 'B', 'C', 'D', 'E', 'F'];

const streak = computed(() => streakTail(picks.value));
const summary = computed(() =>
    summarizeCheck(picks.value, hintsUsed.value, elapsedSeconds.value),
);
const checkVerdictLabel = computed(() =>
    props.results
        ? checkVerdict(props.results.correct, props.results.total)
        : summary.value.verdict,
);
const resultBestStreak = computed(() => {
    if (props.results?.best_streak !== undefined) {
        return props.results.best_streak;
    }

    return bestStreak(
        (props.results?.items ?? []).map((item) => item.is_correct),
    );
});
const resultDuration = computed(() =>
    formatCheckDuration(props.results?.duration_seconds ?? 0),
);
const resultHintsUsed = computed(() => props.results?.hints_used ?? 0);
const canUseHint = computed(
    () =>
        isChoice.value &&
        !feedback.value &&
        !checking.value &&
        hintsRemaining.value > 0 &&
        (current.value?.options?.length ?? 0) > struck.value.length + 1,
);
const optionClasses = (optionIndex: number): string => {
    if (feedback.value) {
        if (feedback.value.correctIndex === optionIndex) {
            return 'border-emerald-500/60 bg-emerald-500/10 text-emerald-900 dark:text-emerald-100';
        }

        if (picked.value === optionIndex) {
            return 'border-rose-500/60 bg-rose-500/10 text-rose-900 dark:text-rose-100';
        }

        return 'border-border/70 bg-card opacity-70';
    }

    if (struck.value.includes(optionIndex)) {
        return 'border-border/50 bg-muted/40 text-muted-foreground';
    }

    return picked.value === optionIndex
        ? 'border-emerald-500/60 bg-emerald-500/10'
        : 'border-border/70 bg-card hover:bg-muted/60';
};
const optionBadgeClass = (optionIndex: number): string => {
    if (feedback.value && feedback.value.correctIndex === optionIndex) {
        return 'bg-emerald-600 text-white';
    }

    if (feedback.value && picked.value === optionIndex) {
        return 'bg-rose-600 text-white';
    }

    return picked.value === optionIndex && !feedback.value
        ? 'bg-emerald-600 text-white'
        : 'bg-muted text-muted-foreground';
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex() },
    { title: 'Check', href: '#' },
];

const resetQuestion = (): void => {
    picked.value = null;
    feedback.value = null;
    struck.value = [];
    checking.value = false;
};

watch(
    () => props.session.id,
    () => {
        index.value = 0;
        resetQuestion();
        submitting.value = false;
        hintsUsed.value = props.session.hints_used ?? 0;
        picks.value = [];
        recordedPicks.value = [];
        elapsedSeconds.value = 0;
        startedAt.value = props.results === null ? Date.now() : null;
        xpModalOpen.value = false;
    },
);

const pick = (optionIndex: number): void => {
    if (feedback.value || optionIndex === null || optionIndex === undefined) {
        return;
    }

    if (struck.value.includes(optionIndex)) {
        return;
    }

    picked.value = optionIndex;
};

const useHintBeforeCheck = async (): Promise<void> => {
    if (
        !current.value?.options ||
        feedback.value ||
        checking.value ||
        hintsRemaining.value <= 0
    ) {
        return;
    }

    const excluded = [
        ...struck.value,
        ...(picked.value !== null ? [picked.value] : []),
    ];

    checking.value = true;

    try {
        const { data } = await axios.post<{
            strike_index: number;
            hints_used?: number;
            hints_remaining?: number;
        }>(studyPracticeHint(props.session.id).url, {
            item_id: current.value.id,
            excluded,
        });

        struck.value = [...struck.value, data.strike_index];
        hintsUsed.value =
            typeof data.hints_used === 'number'
                ? data.hints_used
                : hintsUsed.value + 1;
    } catch {
        // No hint for this question; the student can still check.
    } finally {
        checking.value = false;
    }
};

const checkCurrent = async (): Promise<void> => {
    if (
        picked.value === null ||
        feedback.value ||
        checking.value ||
        !current.value
    ) {
        return;
    }

    checking.value = true;

    try {
        const { data } = await axios.post<
            CheckPick & { correct_index?: number }
        >(studyPracticeCheck(props.session.id).url, {
            item_id: current.value.id,
            picked: picked.value,
        });

        feedback.value = {
            picked: data.picked,
            correct: data.correct,
            correctIndex:
                typeof data.correct_index === 'number'
                    ? data.correct_index
                    : data.correctIndex,
            explanation: data.explanation ?? null,
        };
        picks.value = [...picks.value, data.correct];
        recordedPicks.value[index.value] = picked.value;
    } catch {
        feedback.value = null;
    } finally {
        checking.value = false;
    }
};

/** Option index picked for each finished question, in order. */
const recordedPicks = ref<number[]>([]);

const finishCheck = (): void => {
    if (submitting.value || totalQuestions.value === 0) {
        return;
    }

    submitting.value = true;

    // The server grades the full attempt and awards XP and course credit.
    const answers: Record<number, number> = {};

    props.questions.forEach((question, questionIndex) => {
        if (questionIndex < recordedPicks.value.length) {
            answers[question.id] = recordedPicks.value[questionIndex];
        }
    });

    router.post(
        studyPracticeSubmit(props.session.id).url,
        { answers },
        {
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

const onContinue = (): void => {
    if (!isLast.value) {
        index.value += 1;
        resetQuestion();

        return;
    }

    finishCheck();
};

const retakeLocked = computed(() => props.results?.retake_locked === true);
const didFailCourseTest = computed(() => props.results?.passed === false);
const passingScore = computed(() => props.results?.passing_score ?? 60);
const courseFinish = computed(() => props.results?.next_step?.finish ?? null);
const missedCount = computed(
    () => props.results?.items.filter((item) => !item.is_correct).length ?? 0,
);

const practiceAgain = (): void => {
    if (!props.session.deck.id) {
        return;
    }

    router.post(studyPracticeStart(props.session.deck.id).url);
};

const retryMissed = (): void => {
    if (submitting.value || missedCount.value === 0) {
        return;
    }

    submitting.value = true;

    router.post(
        studyPracticeRetry(props.session.id).url,
        {},
        {
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

const maybeOpenXpModal = (): void => {
    if (!props.results?.xp_summary || typeof window === 'undefined') {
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
        // Ignore storage errors.
    }
};

onMounted(() => {
    if (!props.results) {
        startedAt.value = Date.now();
        clockTimer = window.setInterval(() => {
            if (startedAt.value) {
                elapsedSeconds.value = Math.floor(
                    (Date.now() - startedAt.value) / 1000,
                );
            }
        }, 1000);
    } else {
        maybeOpenXpModal();
    }
});

onUnmounted(() => {
    if (clockTimer !== null) {
        window.clearInterval(clockTimer);
    }
});

interface EchoExplainState {
    open: boolean;
    loading: boolean;
    text: string;
    error: string;
}

const echoExplain = ref<Record<number, EchoExplainState>>({});

const echoStateFor = (cardId: number): EchoExplainState =>
    echoExplain.value[cardId] ??
    ({
        open: false,
        loading: false,
        text: '',
        error: '',
    } satisfies EchoExplainState);

const toggleEchoExplain = async (cardId: number): Promise<void> => {
    const currentState = echoStateFor(cardId);

    if (currentState.open) {
        echoExplain.value = {
            ...echoExplain.value,
            [cardId]: { ...currentState, open: false },
        };

        return;
    }

    if (currentState.loading) {
        return;
    }

    echoExplain.value = {
        ...echoExplain.value,
        [cardId]: {
            ...currentState,
            open: true,
            error: '',
            loading: !currentState.text,
        },
    };

    if (currentState.text) {
        return;
    }

    try {
        const { data } = await axios.post<{ explanation: string }>(
            studyExplain.url({ card: cardId }),
        );

        echoExplain.value = {
            ...echoExplain.value,
            [cardId]: {
                ...echoStateFor(cardId),
                open: true,
                loading: false,
                text: String(data.explanation ?? ''),
            },
        };
    } catch (error) {
        echoExplain.value = {
            ...echoExplain.value,
            [cardId]: {
                ...echoStateFor(cardId),
                open: true,
                loading: false,
                error: axios.isAxiosError(error)
                    ? ((
                          error.response?.data as
                              | { message?: string }
                              | undefined
                      )?.message ??
                      'Echo could not explain this card right now. Please try again.')
                    : 'Echo could not explain this card right now. Please try again.',
            },
        };
    }
};
</script>

<template>
    <Head :title="`Check · ${props.session.deck.title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="w-full pb-24 sm:pb-0">
                <Link
                    :href="studyIndex().url"
                    class="-ml-2 inline-flex min-h-11 items-center gap-1.5 px-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="h-4 w-4" />
                    Study
                </Link>

                <section
                    v-if="studyError"
                    class="mt-3 rounded-2xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-semibold text-rose-700 dark:text-rose-300"
                    role="alert"
                >
                    {{ studyError }}
                </section>

                <template v-if="props.results">
                    <section
                        class="surface-card animate-rise mt-3 p-4 sm:mt-4 sm:p-5"
                    >
                        <div class="flex items-start gap-3">
                            <span
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                                :class="
                                    props.results.accuracy >= 70
                                        ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                        : 'bg-amber-500/10 text-amber-600 dark:text-amber-400'
                                "
                            >
                                <GraduationCap class="h-5 w-5" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground"
                                >
                                    Check complete
                                </p>
                                <div
                                    class="mt-1 flex flex-wrap items-baseline gap-x-3"
                                >
                                    <h1
                                        class="text-3xl font-semibold tracking-tight sm:text-4xl"
                                    >
                                        {{ props.results.accuracy }}%
                                    </h1>
                                    <p class="text-base font-bold">
                                        {{ checkVerdictLabel }}
                                    </p>
                                </div>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ props.results.correct }} of
                                    {{ props.results.total }} correct ·
                                    {{ resultDuration }}
                                </p>
                                <div
                                    class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                                >
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Flame
                                            class="h-3.5 w-3.5 text-amber-500"
                                        />
                                        Best streak {{ resultBestStreak }}
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Clock class="h-3.5 w-3.5" />
                                        Time {{ resultDuration }}
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Lightbulb
                                            class="h-3.5 w-3.5 text-amber-500"
                                        />
                                        {{ resultHintsUsed }}
                                        {{
                                            resultHintsUsed === 1
                                                ? 'hint'
                                                : 'hints'
                                        }}
                                        used
                                    </span>
                                </div>
                                <div
                                    class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                                >
                                    <span
                                        v-if="props.results.xp_summary"
                                        class="inline-flex items-center gap-1"
                                    >
                                        <Sparkles
                                            class="h-3.5 w-3.5 text-primary"
                                        />
                                        <span
                                            v-if="props.results.xp_earned > 0"
                                        >
                                            +{{ props.results.xp_earned }} XP ·
                                            Level
                                            {{ props.results.xp_summary.level }}
                                        </span>
                                        <span
                                            v-else-if="
                                                props.results.xp_already_claimed
                                            "
                                        >
                                            Deck XP claimed · Level
                                            {{ props.results.xp_summary.level }}
                                        </span>
                                        <span v-else>
                                            Level
                                            {{ props.results.xp_summary.level }}
                                            ·
                                            {{
                                                props.results.xp_summary
                                                    .total_xp
                                            }}
                                            XP
                                        </span>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <StudyXpSummaryModal
                            v-if="props.results.xp_summary"
                            :open="xpModalOpen"
                            mode="practice"
                            :xp="props.results.xp_summary"
                            :deck-title="props.session.deck.title"
                            :score-summary="`${props.results.correct}/${props.results.total} correct · ${props.results.accuracy}%`"
                            :xp-already-claimed="
                                props.results.xp_already_claimed
                            "
                            :xp-cap-reached="props.results.xp_cap_reached"
                            primary-label="Review Answers"
                            @close="closeXpModal"
                        />
                    </section>

                    <section class="mt-5 space-y-3">
                        <article
                            v-for="item in props.results.items"
                            :key="item.id"
                            class="rounded-2xl border p-3 sm:p-4"
                            :class="
                                item.is_correct
                                    ? 'border-emerald-500/30 bg-emerald-500/5'
                                    : 'border-rose-500/30 bg-rose-500/5'
                            "
                        >
                            <div class="flex items-start gap-3">
                                <component
                                    :is="
                                        item.is_correct ? CheckCircle2 : XCircle
                                    "
                                    class="mt-0.5 h-5 w-5 shrink-0"
                                    :class="
                                        item.is_correct
                                            ? 'text-emerald-600 dark:text-emerald-400'
                                            : 'text-rose-600 dark:text-rose-400'
                                    "
                                />
                                <div class="min-w-0">
                                    <p class="text-sm font-bold">
                                        {{ item.front }}
                                    </p>
                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        Your answer:
                                        <span
                                            class="font-semibold text-foreground"
                                        >
                                            {{ item.your_answer }}
                                        </span>
                                    </p>
                                    <p
                                        v-if="!item.is_correct"
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        Correct answer:
                                        <span
                                            class="font-semibold text-foreground"
                                        >
                                            {{ item.correct_answer }}
                                        </span>
                                    </p>
                                    <p
                                        v-if="item.explanation"
                                        class="mt-2 text-xs leading-relaxed text-muted-foreground"
                                    >
                                        {{ item.explanation }}
                                    </p>
                                    <div
                                        v-if="canExplainWithEcho"
                                        class="mt-2.5"
                                    >
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-[11px] font-bold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-60"
                                            :aria-expanded="
                                                echoStateFor(item.study_card_id)
                                                    .open
                                            "
                                            :disabled="
                                                echoStateFor(item.study_card_id)
                                                    .loading
                                            "
                                            @click="
                                                toggleEchoExplain(
                                                    item.study_card_id,
                                                )
                                            "
                                        >
                                            <Sparkles
                                                class="h-3 w-3 text-primary"
                                            />
                                            {{
                                                echoStateFor(item.study_card_id)
                                                    .open
                                                    ? 'Hide explanation'
                                                    : 'Explain with Echo'
                                            }}
                                        </button>
                                        <div
                                            v-if="
                                                echoStateFor(item.study_card_id)
                                                    .open
                                            "
                                            class="mt-2 rounded-lg border border-primary/20 bg-primary/5 px-3 py-2 text-left"
                                            aria-live="polite"
                                        >
                                            <p
                                                class="text-[10px] font-semibold tracking-[0.14em] text-primary/70"
                                            >
                                                Echo explains
                                            </p>
                                            <p
                                                v-if="
                                                    echoStateFor(
                                                        item.study_card_id,
                                                    ).loading
                                                "
                                                class="mt-1 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                Thinking it through…
                                            </p>
                                            <p
                                                v-else-if="
                                                    echoStateFor(
                                                        item.study_card_id,
                                                    ).error
                                                "
                                                class="mt-1 text-xs leading-relaxed text-rose-600 dark:text-rose-400"
                                            >
                                                {{
                                                    echoStateFor(
                                                        item.study_card_id,
                                                    ).error
                                                }}
                                            </p>
                                            <p
                                                v-else
                                                class="mt-1 text-xs leading-relaxed whitespace-pre-line text-foreground"
                                            >
                                                {{
                                                    echoStateFor(
                                                        item.study_card_id,
                                                    ).text
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </section>

                    <div
                        v-if="courseFinish"
                        data-testid="course-finish"
                        style="animation-delay: 50ms"
                        class="animate-rise mt-4 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4 sm:p-5"
                    >
                        <p
                            class="text-[10px] font-semibold tracking-[0.14em] text-emerald-700 dark:text-emerald-300"
                        >
                            Course complete
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Step done — you finished every lesson in this
                            course.
                        </p>
                        <Link
                            v-if="courseFinish.certificate_url"
                            :href="courseFinish.certificate_url"
                            data-testid="course-finish-certificate"
                            class="mt-3 inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 text-sm font-bold text-white transition-[transform,background-color,opacity] duration-150 hover:opacity-90 active:scale-[0.98]"
                        >
                            View certificate
                            <ArrowRight class="h-4 w-4" />
                        </Link>
                    </div>

                    <div
                        style="animation-delay: 50ms"
                        class="animate-rise mt-5 flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap"
                    >
                        <Link
                            v-if="
                                props.results.next_step?.kind ===
                                'continue_course'
                            "
                            :href="props.results.next_step.url"
                            data-testid="practice-next-step"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground transition-[transform,background-color,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-primary/90 active:scale-[0.98] sm:order-first sm:w-auto"
                        >
                            {{ props.results.next_step.label }}
                            <ArrowRight class="h-4 w-4" />
                        </Link>
                        <button
                            v-if="
                                missedCount > 0 &&
                                !retakeLocked &&
                                !didFailCourseTest
                            "
                            type="button"
                            :disabled="submitting"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-4 text-sm font-bold text-foreground hover:bg-muted active:scale-[0.98] disabled:opacity-50 sm:w-auto"
                            @click="retryMissed"
                        >
                            Retry missed ({{ missedCount }})
                        </button>
                        <button
                            v-if="!retakeLocked"
                            type="button"
                            data-testid="practice-try-again"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl px-4 text-sm font-bold transition-[transform,opacity] active:scale-[0.98] disabled:opacity-50 sm:w-auto"
                            :class="
                                didFailCourseTest
                                    ? 'bg-primary text-primary-foreground hover:bg-primary/90'
                                    : 'border border-border bg-card text-foreground hover:bg-muted'
                            "
                            @click="practiceAgain"
                        >
                            {{
                                didFailCourseTest
                                    ? 'Try again'
                                    : 'Practice again'
                            }}
                        </button>
                    </div>

                    <p
                        v-if="didFailCourseTest"
                        data-testid="check-failed-notice"
                        class="mt-3 flex items-start gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3 py-2.5 text-xs leading-relaxed text-amber-900 dark:text-amber-200"
                    >
                        <XCircle class="mt-0.5 h-4 w-4 shrink-0" />
                        <span>
                            Score at least {{ passingScore }}% to pass this
                            check and unlock the next lesson. Review the missed
                            answers above, then try again.
                        </span>
                    </p>

                    <p
                        v-else-if="retakeLocked"
                        class="mt-3 flex items-start gap-2 rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3 py-2.5 text-xs leading-relaxed text-emerald-800 dark:text-emerald-200"
                    >
                        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
                        <span>
                            Test complete. This attempt is saved and this lesson
                            is unlocked — review the cards anytime.
                        </span>
                    </p>
                </template>

                <template v-else-if="props.questions.length === 0">
                    <section class="surface-card mt-5 px-5 py-8 text-center">
                        <p class="text-sm font-bold">
                            This attempt has no questions
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            The deck's cards may have been removed.
                        </p>
                    </section>
                </template>

                <template v-else-if="current">
                    <header class="mt-4">
                        <div
                            class="flex items-center gap-2"
                            role="tablist"
                            aria-label="Check progress"
                        >
                            <span
                                v-for="(
                                    question, segmentIndex
                                ) in props.questions"
                                :key="question.id"
                                class="animate-seg h-1.5 flex-1 rounded-full"
                                :class="
                                    segmentIndex < index ||
                                    (segmentIndex === index && feedback)
                                        ? feedback && segmentIndex === index
                                            ? feedback.correct
                                                ? 'bg-emerald-500'
                                                : 'bg-rose-500'
                                            : 'bg-emerald-500'
                                        : 'bg-muted'
                                "
                                :style="{
                                    animationDelay: `${segmentIndex * 40}ms`,
                                }"
                            />
                        </div>
                        <div
                            class="mt-3 flex items-center justify-between gap-3"
                        >
                            <p
                                class="text-xs font-semibold tracking-[0.14em] text-muted-foreground"
                            >
                                {{ index + 1 }}/{{ totalQuestions }} · Pick one
                            </p>
                            <p
                                v-if="streak > 1"
                                class="inline-flex items-center gap-1 text-xs font-semibold text-amber-600 dark:text-amber-400"
                            >
                                <Flame class="h-3.5 w-3.5" />
                                {{ streak }} in a row
                            </p>
                        </div>
                        <h1 class="mt-1 text-xl font-semibold tracking-tight">
                            {{ props.session.deck.title }}
                        </h1>
                    </header>

                    <section
                        :key="current.id"
                        class="surface-card animate-rise mt-4 p-4 sm:p-5"
                    >
                        <p class="text-base leading-snug font-bold sm:text-lg">
                            {{ current.front }}
                        </p>

                        <div
                            v-if="isChoice && current.options"
                            class="mt-4 space-y-2"
                            role="radiogroup"
                            :aria-label="`Question ${index + 1} of ${totalQuestions}`"
                        >
                            <button
                                v-for="(option, optionIndex) in current.options"
                                :key="optionIndex"
                                type="button"
                                role="radio"
                                :aria-checked="picked === optionIndex"
                                :disabled="
                                    Boolean(feedback) ||
                                    struck.includes(optionIndex)
                                "
                                data-testid="check-option"
                                class="flex min-h-12 w-full cursor-pointer items-center gap-3 rounded-xl border px-4 py-3 text-left text-sm font-semibold transition-[transform,border-color,background-color] duration-150 active:scale-[0.99] disabled:cursor-not-allowed"
                                :class="optionClasses(optionIndex)"
                                @click="pick(optionIndex)"
                            >
                                <span
                                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-bold"
                                    :class="optionBadgeClass(optionIndex)"
                                >
                                    {{
                                        optionLetters[optionIndex] ??
                                        optionIndex + 1
                                    }}
                                </span>
                                <span
                                    :class="
                                        struck.includes(optionIndex)
                                            ? 'line-through opacity-50'
                                            : ''
                                    "
                                >
                                    {{ option.text }}
                                </span>
                                <Check
                                    v-if="
                                        feedback &&
                                        feedback.correctIndex === optionIndex
                                    "
                                    class="ml-auto h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                    aria-hidden="true"
                                />
                                <X
                                    v-else-if="
                                        feedback &&
                                        !feedback.correct &&
                                        picked === optionIndex &&
                                        feedback.correctIndex !== optionIndex
                                    "
                                    class="ml-auto h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>

                        <div
                            v-if="feedback"
                            class="animate-pop mt-4 rounded-xl border px-4 py-3"
                            :class="
                                feedback.correct
                                    ? 'border-emerald-500/40 bg-emerald-500/10'
                                    : 'border-rose-500/40 bg-rose-500/10'
                            "
                            role="status"
                        >
                            <p
                                class="inline-flex items-center gap-1.5 text-sm font-semibold"
                                :class="
                                    feedback.correct
                                        ? 'text-emerald-700 dark:text-emerald-300'
                                        : 'text-rose-700 dark:text-rose-300'
                                "
                            >
                                <CheckCircle2
                                    v-if="feedback.correct"
                                    class="h-4 w-4"
                                />
                                <XCircle v-else class="h-4 w-4" />
                                {{ feedback.correct ? 'Correct' : 'Not quite' }}
                                <span
                                    v-if="feedback.correct && streak > 1"
                                    class="inline-flex items-center gap-1 text-amber-600 dark:text-amber-400"
                                >
                                    <Flame class="h-3.5 w-3.5" />
                                    {{ streak }} in a row
                                </span>
                            </p>
                            <p
                                v-if="feedback.explanation"
                                class="mt-1 text-sm leading-relaxed text-foreground/90"
                            >
                                {{ feedback.explanation }}
                            </p>
                            <p
                                v-else-if="!feedback.correct"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                The right answer is highlighted above.
                            </p>
                        </div>

                        <div
                            v-if="!feedback"
                            class="mt-4 flex flex-wrap items-center gap-2"
                        >
                            <button
                                v-if="isChoice"
                                type="button"
                                data-testid="check-hint"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-border/80 bg-card px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted disabled:opacity-40 dark:border-white/[0.1] dark:bg-[#111113] dark:hover:bg-white/[0.06]"
                                :disabled="!canUseHint"
                                @click="useHintBeforeCheck"
                            >
                                <Lightbulb class="h-4 w-4 text-amber-500" />
                                {{
                                    hintsRemaining > 0
                                        ? `Hint · ${hintsRemaining} left`
                                        : 'No hints left'
                                }}
                            </button>
                            <button
                                type="button"
                                data-testid="check-button"
                                class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-40 sm:flex-none sm:px-6"
                                :disabled="picked === null || checking"
                                @click="checkCurrent"
                            >
                                {{ checking ? 'Checking…' : 'Check' }}
                            </button>
                        </div>

                        <div v-else class="mt-4 flex items-center justify-end">
                            <button
                                type="button"
                                data-testid="check-continue"
                                class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90 active:scale-[0.98] sm:px-6"
                                :disabled="submitting"
                                @click="onContinue"
                            >
                                {{
                                    submitting
                                        ? 'Grading…'
                                        : isLast
                                          ? 'See results'
                                          : 'Continue'
                                }}
                                <ArrowRight class="h-4 w-4" />
                            </button>
                        </div>
                    </section>

                    <p
                        class="mt-3 inline-flex items-center gap-1.5 text-[11px] text-muted-foreground"
                    >
                        <Clock class="h-3.5 w-3.5" />
                        {{ formatCheckDuration(elapsedSeconds) }} elapsed
                    </p>
                </template>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
/* Motion tokens (rise/pop/seg) live in `resources/css/app.css`. */
</style>
