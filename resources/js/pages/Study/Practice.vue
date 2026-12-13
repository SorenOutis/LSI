<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    GraduationCap,
    Loader2,
    RotateCcw,
    Sparkles,
    XCircle,
} from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import type { StudyXpSummary } from '@/components/study/StudyXpSummaryModal.vue';
import StudyXpSummaryModal from '@/components/study/StudyXpSummaryModal.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import { explain as studyExplain, index as studyIndex } from '@/routes/study';
import {
    retry as studyPracticeRetry,
    start as studyPracticeStart,
    submit as studyPracticeSubmit,
} from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface Question {
    id: number;
    type: string;
    type_label: string;
    front: string;
    image_url?: string | null;
    image_alt?: string | null;
    options: { text: string }[] | null;
}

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
}

const props = defineProps<{
    session: {
        id: number;
        status: string;
        deck: { id: number | null; title: string };
        explain_with_echo?: boolean;
        total: number;
    };
    questions: Question[];
    results: Results | null;
}>();

const page = usePage();
const index = ref(0);
const answers = ref<Record<number, string | number>>({});
const submitting = ref(false);
const xpModalOpen = ref(false);
const studyError = computed(() => page.props.errors?.study ?? null);
const canExplainWithEcho = computed(
    () =>
        page.props.studentPageControls?.pages?.chats?.mode !== 'disabled' &&
        props.session.explain_with_echo !== false,
);

const storageKey = computed(() => `study-practice-${props.session.id}`);
const xpModalSeenKey = computed(
    () => `study-xp-modal-seen-practice-${props.session.id}`,
);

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
        // Ignore storage quota / private mode errors.
    }
};

const missedCount = computed(
    () => props.results?.items.filter((item) => !item.is_correct).length ?? 0,
);

function saveDraft(): void {
    if (typeof window === 'undefined' || props.results) {
        return;
    }

    try {
        window.sessionStorage.setItem(
            storageKey.value,
            JSON.stringify(answers.value),
        );
    } catch {
        // Private browsing or a full storage quota; answers still work in memory.
    }
}

function loadDraft(): void {
    if (typeof window === 'undefined' || props.results) {
        return;
    }

    try {
        const raw = window.sessionStorage.getItem(storageKey.value);

        if (!raw) {
            return;
        }

        const parsed = JSON.parse(raw) as Record<string, string | number>;
        const restored: Record<number, string | number> = {};

        for (const question of props.questions) {
            if (parsed[question.id] !== undefined) {
                restored[question.id] = parsed[question.id];
            }
        }

        answers.value = restored;
    } catch {
        window.sessionStorage.removeItem(storageKey.value);
    }
}

const current = computed<Question | null>(
    () => props.questions[index.value] ?? null,
);

const answeredCount = computed(
    () =>
        props.questions.filter((question) => {
            const answer = answers.value[question.id];

            return answer !== undefined && answer !== '';
        }).length,
);

const allAnswered = computed(
    () =>
        props.questions.length > 0 &&
        answeredCount.value === props.questions.length,
);

const isLast = computed(() => index.value === props.questions.length - 1);

const progress = computed(() =>
    props.questions.length > 0
        ? Math.round((answeredCount.value / props.questions.length) * 100)
        : 0,
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex() },
    { title: 'Practice', href: '#' },
];

const optionLetters = ['A', 'B', 'C', 'D', 'E', 'F'];

const goToQuestion = (targetIndex: number): void => {
    if (targetIndex >= 0 && targetIndex < props.questions.length) {
        index.value = targetIndex;
    }
};

const isAnswered = (questionId: number): boolean => {
    const value = answers.value[questionId];

    return value !== undefined && value !== '';
};

const select = (questionId: number, value: string | number): void => {
    answers.value[questionId] = value;
};

const next = (): void => {
    if (index.value < props.questions.length - 1) {
        index.value += 1;
    }
};

const previous = (): void => {
    if (index.value > 0) {
        index.value -= 1;
    }
};

const submit = (): void => {
    if (!allAnswered.value || submitting.value) {
        return;
    }

    submitting.value = true;

    router.post(
        studyPracticeSubmit(props.session.id).url,
        { answers: { ...answers.value } },
        {
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

const resultsNextStep = computed(() => props.results?.next_step ?? null);
const retakeLocked = computed(() => props.results?.retake_locked === true);
const courseFinish = computed(() => props.results?.next_step?.finish ?? null);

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

watch(
    () => props.session.id,
    () => {
        index.value = 0;
        answers.value = {};
        loadDraft();
    },
);

watch(answers, saveDraft, { deep: true });

watch(
    () => props.results,
    (results) => {
        if (results && typeof window !== 'undefined') {
            window.sessionStorage.removeItem(storageKey.value);
            maybeOpenXpModal();
        }
    },
);

onMounted(() => {
    loadDraft();
    maybeOpenXpModal();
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

/**
 * Explain one missed answer in place, keyed by study card so a retried drill
 * keeps whatever Echo already said.
 */
const toggleEchoExplain = async (cardId: number): Promise<void> => {
    const current = echoStateFor(cardId);

    if (current.open) {
        echoExplain.value = {
            ...echoExplain.value,
            [cardId]: { ...current, open: false },
        };

        return;
    }

    if (current.loading) {
        return;
    }

    echoExplain.value = {
        ...echoExplain.value,
        [cardId]: { ...current, open: true, error: '', loading: !current.text },
    };

    if (current.text) {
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

// A new attempt starts with a clean slate.
watch(
    () => props.results?.items,
    () => {
        echoExplain.value = {};
    },
);
</script>

<template>
    <Head :title="`Practice · ${props.session.deck.title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="w-full pb-24 sm:pb-0">
                <Link
                    v-if="props.session.deck.id"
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
                                    class="text-[10px] font-bold tracking-widest text-muted-foreground uppercase"
                                >
                                    Practice complete
                                </p>
                                <h1
                                    class="mt-0.5 text-base font-black tracking-tight sm:text-xl"
                                >
                                    {{ props.session.deck.title }}
                                </h1>
                                <div
                                    class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
                                >
                                    <span>
                                        <strong
                                            class="font-black text-foreground"
                                            >{{ props.results.correct }}/{{
                                                props.results.total
                                            }}</strong
                                        >
                                        correct
                                    </span>
                                    <span
                                        class="h-1 w-1 rounded-full bg-border"
                                        aria-hidden="true"
                                    ></span>
                                    <span>
                                        <strong
                                            class="font-black text-foreground"
                                            >{{
                                                props.results.accuracy
                                            }}%</strong
                                        >
                                        score
                                    </span>
                                    <span
                                        class="h-1 w-1 rounded-full bg-border"
                                        aria-hidden="true"
                                    ></span>
                                    <span>
                                        <strong
                                            class="font-black text-foreground"
                                            >{{ props.session.total }}</strong
                                        >
                                        questions
                                    </span>
                                    <button
                                        v-if="props.results.xp_summary"
                                        type="button"
                                        data-testid="study-xp-modal-trigger"
                                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 font-semibold tabular-nums transition-transform duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] active:scale-[0.97]"
                                        :class="
                                            props.results.xp_earned > 0
                                                ? 'bg-emerald-500/12 text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300'
                                                : 'bg-muted text-muted-foreground hover:bg-muted/80 hover:text-foreground'
                                        "
                                        @click="xpModalOpen = true"
                                    >
                                        <Sparkles
                                            v-if="props.results.xp_earned > 0"
                                            class="h-3 w-3"
                                        />
                                        <CheckCircle2
                                            v-else
                                            class="h-3 w-3 text-emerald-600 dark:text-emerald-400"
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
                                    </button>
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
                                        class="mt-1 text-xs"
                                        :class="
                                            item.is_correct
                                                ? 'text-muted-foreground'
                                                : 'text-rose-600 dark:text-rose-400'
                                        "
                                    >
                                        Your answer:
                                        <span
                                            class="font-semibold"
                                            :class="
                                                item.is_correct
                                                    ? 'text-foreground'
                                                    : 'text-rose-700 dark:text-rose-300'
                                            "
                                        >
                                            {{ item.your_answer }}
                                        </span>
                                    </p>
                                    <p
                                        v-if="!item.is_correct"
                                        class="mt-0.5 text-xs text-emerald-700 dark:text-emerald-300"
                                    >
                                        Correct answer:
                                        <span
                                            class="rounded bg-emerald-500/15 px-1.5 py-0.5 font-semibold"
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
                                            :aria-controls="`study-echo-${item.id}`"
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
                                            <Loader2
                                                v-if="
                                                    echoStateFor(
                                                        item.study_card_id,
                                                    ).loading
                                                "
                                                class="h-3 w-3 animate-spin"
                                                aria-hidden="true"
                                            />
                                        </button>
                                        <div
                                            v-if="
                                                echoStateFor(item.study_card_id)
                                                    .open
                                            "
                                            :id="`study-echo-${item.id}`"
                                            class="mt-2 rounded-lg border border-primary/20 bg-primary/5 px-3 py-2 text-left"
                                            aria-live="polite"
                                        >
                                            <p
                                                class="text-[10px] font-black tracking-[0.25em] text-primary/70 uppercase"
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
                            class="text-[10px] font-bold tracking-widest text-emerald-700 uppercase dark:text-emerald-300"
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
                            v-if="resultsNextStep?.kind === 'continue_course'"
                            :href="resultsNextStep.url"
                            data-testid="practice-next-step"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground transition-[transform,background-color,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-primary/90 active:scale-[0.98] sm:order-first sm:w-auto"
                        >
                            {{ resultsNextStep.label }}
                            <ArrowRight class="h-4 w-4" />
                        </Link>
                        <button
                            v-if="missedCount > 0 && !retakeLocked"
                            type="button"
                            :disabled="submitting"
                            :class="
                                resultsNextStep?.kind === 'continue_course'
                                    ? 'border border-border bg-card hover:bg-muted'
                                    : 'bg-primary text-primary-foreground hover:bg-primary/90'
                            "
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl px-4 text-sm font-bold transition-[transform,background-color,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] active:scale-[0.98] disabled:opacity-50 sm:w-auto"
                            @click="retryMissed"
                        >
                            <RotateCcw class="h-4 w-4" />
                            Retry missed ({{ missedCount }})
                        </button>
                        <button
                            v-if="!retakeLocked"
                            type="button"
                            :class="
                                missedCount === 0 && !resultsNextStep
                                    ? 'bg-primary text-primary-foreground hover:bg-primary/90'
                                    : 'border border-border bg-card hover:bg-muted'
                            "
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl px-4 text-sm font-bold transition-[transform,background-color,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] active:scale-[0.98] sm:w-auto"
                            @click="practiceAgain"
                        >
                            <RotateCcw class="h-4 w-4" />
                            Practice again
                        </button>
                    </div>

                    <p
                        v-if="retakeLocked"
                        class="mt-3 flex items-start gap-2 rounded-xl border border-emerald-500/25 bg-emerald-500/10 px-3 py-2.5 text-xs leading-relaxed text-emerald-800 dark:text-emerald-200"
                    >
                        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
                        <span>
                            Test complete. This attempt is saved and this lesson
                            is unlocked — review the cards anytime.
                        </span>
                    </p>

                    <nav
                        class="mt-3 flex items-center justify-center gap-3 sm:justify-start"
                        aria-label="Practice navigation"
                    >
                        <Link
                            :href="studyIndex().url"
                            class="inline-flex min-h-11 items-center text-sm font-bold text-muted-foreground hover:text-foreground"
                        >
                            Study hub
                        </Link>
                    </nav>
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

                <template v-else>
                    <header class="mt-4">
                        <p
                            class="text-xs font-bold tracking-widest text-muted-foreground uppercase"
                        >
                            Practice
                        </p>
                        <h1 class="mt-1 text-xl font-black tracking-tight">
                            {{ props.session.deck.title }}
                        </h1>
                        <div class="mt-3 flex items-center gap-3">
                            <div
                                class="h-1.5 flex-1 rounded-full bg-muted"
                                role="progressbar"
                                :aria-valuenow="progress"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-label="Practice progress"
                            >
                                <div
                                    class="h-1.5 rounded-full bg-emerald-500 transition-all motion-reduce:transition-none"
                                    :style="{ width: `${progress}%` }"
                                />
                            </div>
                            <p
                                class="shrink-0 text-xs font-semibold text-muted-foreground"
                            >
                                {{ answeredCount }}/{{ props.questions.length }}
                            </p>
                        </div>
                        <p class="mt-2 text-[11px] text-muted-foreground">
                            Answers save automatically on this device, so a
                            refresh will not lose your progress.
                        </p>

                        <!-- Clickable Question Navigator Pills -->
                        <div
                            v-if="props.questions.length > 1"
                            class="mt-3 flex flex-wrap items-center gap-1.5"
                            role="navigation"
                            aria-label="Practice questions"
                        >
                            <button
                                v-for="(q, qIdx) in props.questions"
                                :key="q.id"
                                type="button"
                                class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-lg px-2 text-xs font-bold tabular-nums transition-[transform,background-color,color] duration-150 active:scale-[0.95] sm:h-8 sm:min-h-0 sm:min-w-8"
                                :class="
                                    qIdx === index
                                        ? 'bg-foreground text-background shadow-xs'
                                        : isAnswered(q.id)
                                          ? 'bg-emerald-500/15 text-emerald-700 hover:bg-emerald-500/25 dark:text-emerald-300'
                                          : 'border border-border/70 bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                                "
                                :aria-current="
                                    qIdx === index ? 'step' : undefined
                                "
                                @click="goToQuestion(qIdx)"
                            >
                                {{ qIdx + 1 }}
                            </button>
                        </div>
                    </header>

                    <section
                        v-if="current"
                        :key="current.id"
                        class="surface-card mt-4 p-4 sm:p-5"
                    >
                        <div class="flex items-center justify-between gap-3">
                            <span
                                class="rounded-full bg-muted px-2.5 py-1 text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                            >
                                {{ current.type_label }}
                            </span>
                            <p
                                class="text-xs font-semibold text-muted-foreground"
                            >
                                Question {{ index + 1 }} of
                                {{ props.questions.length }}
                            </p>
                        </div>

                        <p
                            class="mt-4 text-base leading-snug font-bold sm:text-lg"
                        >
                            {{ current.front }}
                        </p>

                        <img
                            v-if="current.image_url"
                            :src="current.image_url"
                            :alt="current.image_alt || 'Practice card diagram'"
                            loading="lazy"
                            class="mx-auto mt-4 max-h-64 w-auto max-w-full rounded-xl border border-border/50 bg-white/95 object-contain"
                            data-testid="practice-card-image"
                        />

                        <div
                            v-if="current.options && current.options.length"
                            class="mt-4 space-y-2"
                        >
                            <label
                                v-for="(option, optionIndex) in current.options"
                                :key="optionIndex"
                                class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border px-4 py-3 text-sm font-semibold transition-[transform,border-color,background-color] duration-150 active:scale-[0.99]"
                                :class="
                                    answers[current.id] === optionIndex
                                        ? 'border-emerald-500/60 bg-emerald-500/10'
                                        : 'border-border/70 bg-card hover:bg-muted/60'
                                "
                            >
                                <input
                                    type="radio"
                                    class="sr-only"
                                    :name="`question-${current.id}`"
                                    :checked="
                                        answers[current.id] === optionIndex
                                    "
                                    @change="select(current.id, optionIndex)"
                                />
                                <span
                                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-bold transition-colors"
                                    :class="
                                        answers[current.id] === optionIndex
                                            ? 'bg-emerald-600 text-white'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    {{
                                        optionLetters[optionIndex] ??
                                        optionIndex + 1
                                    }}
                                </span>
                                <span>{{ option.text }}</span>
                            </label>
                        </div>

                        <div
                            v-else-if="
                                current.type === 'identification' ||
                                current.type === 'cloze'
                            "
                            class="mt-4"
                        >
                            <label
                                class="text-xs font-semibold text-muted-foreground"
                                :for="`answer-${current.id}`"
                            >
                                Your answer
                            </label>
                            <input
                                :id="`answer-${current.id}`"
                                type="text"
                                autocomplete="off"
                                class="mt-1 min-h-11 w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm font-semibold outline-none focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20"
                                :value="answers[current.id] ?? ''"
                                @input="
                                    select(
                                        current.id,
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    )
                                "
                            />
                        </div>
                    </section>

                    <div class="mt-5 flex items-center justify-between gap-2">
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-border px-4 text-sm font-bold disabled:opacity-40"
                            :disabled="index === 0"
                            @click="previous"
                        >
                            <ArrowLeft class="h-4 w-4" />
                            Back
                        </button>

                        <button
                            v-if="!isLast"
                            type="button"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-40"
                            :disabled="answers[current?.id ?? -1] === undefined"
                            @click="next"
                        >
                            Next
                            <ArrowRight class="h-4 w-4" />
                        </button>

                        <button
                            v-else
                            type="button"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-emerald-600 px-4 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-40"
                            :disabled="!allAnswered || submitting"
                            @click="submit"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                            {{ submitting ? 'Grading…' : 'Submit practice' }}
                        </button>
                    </div>

                    <p
                        v-if="!allAnswered && isLast"
                        class="mt-2 text-right text-xs text-muted-foreground"
                    >
                        Answer all questions to submit. Use Back to fill the
                        rest.
                    </p>
                </template>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
/* Motion tokens (rise) live in `resources/css/app.css`. */
</style>
