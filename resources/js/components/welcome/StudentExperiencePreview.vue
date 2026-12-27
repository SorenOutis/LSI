<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Award,
    BookOpen,
    Check,
    CheckCircle2,
    Clock,
    ClipboardCheck,
    Layers,
    Lock,
    QrCode,
    RotateCw,
    Sparkles,
    Unlock,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import RevealGroup from '@/components/welcome/RevealGroup.vue';

export interface WelcomeCoursePreview {
    id: number;
    name: string;
    description: string | null;
    modulesCount: number;
    lessonsCount: number;
    firstModuleTitle: string | null;
    certificateEnabled: boolean;
}

type PreviewTabId = 'courses' | 'exam' | 'recall';

interface ExamQuestionPreview {
    id: string;
    title: string;
    progressLabel: string;
    prompt: string;
    options: Array<{ id: string; label: string; detail: string }>;
    correctId: string;
    hint: string;
    explanation: string;
}

const FALLBACK_COURSES: WelcomeCoursePreview[] = [
    {
        id: -1,
        name: 'SQL & Relational Database Engineering',
        description:
            'Design normalized schemas, write clear joins, and query real datasets with confidence.',
        modulesCount: 5,
        lessonsCount: 18,
        firstModuleTitle: 'Relational Models & Core SQL',
        certificateEnabled: true,
    },
    {
        id: -2,
        name: 'Python Automation & Scripting',
        description:
            'Build practical scripts for files, APIs, and everyday workflows from scratch.',
        modulesCount: 6,
        lessonsCount: 22,
        firstModuleTitle: 'Variables, Flow & Functions',
        certificateEnabled: true,
    },
    {
        id: -3,
        name: 'Git, GitHub & Collaborative Engineering',
        description:
            'Master branches, pull requests, code reviews, and conflict resolution on team projects.',
        modulesCount: 4,
        lessonsCount: 14,
        firstModuleTitle: 'Commits, Branches & History',
        certificateEnabled: true,
    },
    {
        id: -4,
        name: 'Computer Networking Essentials',
        description:
            'Understand IP addressing, subnetting, DNS, and HTTP routing step by step.',
        modulesCount: 5,
        lessonsCount: 16,
        firstModuleTitle: 'Network Layers & Addressing',
        certificateEnabled: true,
    },
];

const EXAM_QUESTIONS: ExamQuestionPreview[] = [
    {
        id: 'normalization',
        title: 'Database Normalization Quiz',
        progressLabel: 'Question 2 of 10',
        prompt: 'Which normal form removes transitive dependencies between non-key attributes?',
        options: [
            {
                id: '1nf',
                label: 'First Normal Form (1NF)',
                detail: 'Ensures atomic column values',
            },
            {
                id: '2nf',
                label: 'Second Normal Form (2NF)',
                detail: 'Removes partial key dependencies',
            },
            {
                id: '3nf',
                label: 'Third Normal Form (3NF)',
                detail: 'Non-key attributes depend only on the key',
            },
            {
                id: 'bcnf',
                label: 'Denormalized Schema',
                detail: 'Stores pre-joined copies for read speed',
            },
        ],
        correctId: '3nf',
        hint: 'Look for the rule where non-key columns depend strictly on the primary key, with no chain through another non-key column.',
        explanation:
            '3NF requires every non-key attribute to depend directly on the primary key, eliminating transitive dependencies.',
    },
    {
        id: 'git',
        title: 'Git Workflow Check',
        progressLabel: 'Question 3 of 10',
        prompt: 'Which command safely creates a new branch and switches your working tree to it?',
        options: [
            {
                id: 'commit',
                label: 'git commit -m "feature"',
                detail: 'Records staged changes on the current branch',
            },
            {
                id: 'switch',
                label: 'git switch -c feature',
                detail: 'Creates and activates a new branch in one step',
            },
            {
                id: 'reset',
                label: 'git reset --hard HEAD',
                detail: 'Discards uncommitted local edits',
            },
            {
                id: 'stash',
                label: 'git stash pop',
                detail: 'Reapplies saved working changes',
            },
        ],
        correctId: 'switch',
        hint: 'Think about the modern Git command designed specifically for creating and switching branches.',
        explanation:
            'git switch -c creates the branch and moves HEAD to it without touching existing commits.',
    },
];

const RECALL_CARDS = [
    {
        topic: 'Active Recall · SQL',
        front: 'What is the difference between WHERE and HAVING in a SQL query?',
        back: 'WHERE filters individual rows before grouping. HAVING filters aggregated groups after GROUP BY runs.',
    },
    {
        topic: 'Active Recall · Networking',
        front: 'Why does HTTPS use both asymmetric and symmetric encryption?',
        back: 'Asymmetric keys safely exchange a session key during the handshake. Symmetric encryption then secures traffic quickly.',
    },
];

const props = withDefaults(
    defineProps<{
        courses?: WelcomeCoursePreview[];
        auth?: { user?: unknown };
        dashboard: () => string;
        register: () => string;
        courseAccessPriceLabel?: string;
        prefersReducedMotion?: boolean;
    }>(),
    {
        courses: () => [],
        auth: undefined,
        courseAccessPriceLabel: '₱499',
        prefersReducedMotion: false,
    },
);

const tabs: Array<{
    id: PreviewTabId;
    label: string;
    icon: typeof BookOpen;
}> = [
    { id: 'courses', label: 'Courses & Modules', icon: BookOpen },
    { id: 'exam', label: 'Exam Preview', icon: ClipboardCheck },
    { id: 'recall', label: 'Recall & Certificates', icon: Layers },
];

const activeTab = ref<PreviewTabId>('courses');
const tabButtonRefs = ref<Array<HTMLButtonElement | null>>([]);

const resolvedCourses = computed<WelcomeCoursePreview[]>(() =>
    props.courses && props.courses.length > 0
        ? props.courses.slice(0, 6)
        : FALLBACK_COURSES,
);

const selectedCourseId = ref<number | null>(null);
const selectedCourse = computed<WelcomeCoursePreview>(() => {
    const match = resolvedCourses.value.find(
        (course) => course.id === selectedCourseId.value,
    );
    return match ?? resolvedCourses.value[0];
});

const questionIndex = ref(0);
const selectedOptionId = ref<string | null>(null);
const currentQuestion = computed(() => EXAM_QUESTIONS[questionIndex.value]);
const isAnswerCorrect = computed(
    () =>
        selectedOptionId.value !== null &&
        selectedOptionId.value === currentQuestion.value.correctId,
);

const recallIndex = ref(0);
const isCardFlipped = ref(false);
const reviewedCount = ref(0);
const currentRecallCard = computed(() => RECALL_CARDS[recallIndex.value]);

const primaryHref = computed(() =>
    props.auth?.user ? props.dashboard() : props.register(),
);

const setTab = (id: PreviewTabId, focusTab = false) => {
    activeTab.value = id;
    if (focusTab) {
        const index = tabs.findIndex((tab) => tab.id === id);
        const button = tabButtonRefs.value[index];
        button?.focus();
        button?.scrollIntoView({
            block: 'nearest',
            inline: 'nearest',
        });
    }
};

const onTabKeydown = (event: KeyboardEvent, index: number) => {
    const lastIndex = tabs.length - 1;
    let nextIndex: number | null = null;

    if (event.key === 'ArrowRight') {
        nextIndex = index === lastIndex ? 0 : index + 1;
    } else if (event.key === 'ArrowLeft') {
        nextIndex = index === 0 ? lastIndex : index - 1;
    } else if (event.key === 'Home') {
        nextIndex = 0;
    } else if (event.key === 'End') {
        nextIndex = lastIndex;
    }

    if (nextIndex !== null) {
        event.preventDefault();
        setTab(tabs[nextIndex].id, true);
    }
};

const nextQuestion = () => {
    questionIndex.value = (questionIndex.value + 1) % EXAM_QUESTIONS.length;
    selectedOptionId.value = null;
};

const revealExplanation = () => {
    selectedOptionId.value = currentQuestion.value.correctId;
};

const rateRecallCard = () => {
    reviewedCount.value = Math.min(10, reviewedCount.value + 1);
    isCardFlipped.value = false;
    recallIndex.value = (recallIndex.value + 1) % RECALL_CARDS.length;
};
</script>

<template>
    <section
        id="students"
        class="welcome-student-preview scroll-mt-32 border-b border-border/60 py-20 sm:py-28"
        aria-labelledby="student-experience-heading"
    >
        <RevealGroup class="mx-auto max-w-3xl px-4 text-center">
            <span
                class="rv inline-flex items-center gap-3 font-mono text-xs font-medium tracking-widest text-muted-foreground uppercase"
                :style="{ '--rv-i': 0 }"
            >
                <span class="text-brand">02</span>
                <span class="h-px w-8 bg-border" aria-hidden="true"></span>
                Inside the Student Experience
            </span>
            <h2
                id="student-experience-heading"
                class="rv mt-4 font-sans text-3xl font-semibold tracking-[-0.035em] text-foreground sm:text-4xl lg:text-5xl"
                :style="{ '--rv-i': 1 }"
            >
                Preview courses, exams, and daily study.
            </h2>
            <p
                class="rv mx-auto mt-4 max-w-2xl text-sm leading-relaxed text-muted-foreground sm:text-base"
                :style="{ '--rv-i': 2 }"
            >
                Try the exact learning flow students use every day, from Module
                1 previews to instant-feedback exams and verified certificates.
            </p>
        </RevealGroup>

        <div class="mx-auto mt-10 max-w-6xl px-4 sm:px-6 xl:max-w-7xl">
            <div class="flex justify-center">
                <div
                    role="tablist"
                    aria-label="Student experience previews"
                    class="student-tablist flex max-w-full items-center gap-1 overflow-x-auto border-b border-border/70 px-1"
                    data-testid="student-preview-tablist"
                >
                    <button
                        v-for="(tab, index) in tabs"
                        :id="`student-tab-${tab.id}`"
                        :key="tab.id"
                        :ref="
                            (el) => {
                                tabButtonRefs[index] =
                                    el as HTMLButtonElement | null;
                            }
                        "
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.id"
                        :tabindex="activeTab === tab.id ? 0 : -1"
                        class="student-tab relative inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-ring"
                        :class="
                            activeTab === tab.id
                                ? 'text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :data-testid="`student-preview-tab-${tab.id}`"
                        @click="setTab(tab.id)"
                        @keydown="onTabKeydown($event, index)"
                    >
                        <component
                            :is="tab.icon"
                            class="h-4 w-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>{{ tab.label }}</span>
                    </button>
                </div>
            </div>

            <div class="student-panels mt-8 grid">
                <!-- Panel 1: Courses & Modules -->
                <div
                    role="tabpanel"
                    aria-labelledby="student-tab-courses"
                    :tabindex="activeTab === 'courses' ? 0 : undefined"
                    :hidden="
                        activeTab !== 'courses' ? 'until-found' : undefined
                    "
                    class="student-panel col-start-1 row-start-1"
                    :class="
                        activeTab === 'courses'
                            ? 'relative z-10'
                            : 'pointer-events-none z-0'
                    "
                    data-testid="student-preview-panel-courses"
                    @beforematch="activeTab = 'courses'"
                >
                    <div class="space-y-6">
                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <article
                                v-for="course in resolvedCourses"
                                :key="course.id"
                                class="student-course-card group flex flex-col rounded-3xl border bg-card p-5 shadow-xs transition-colors sm:p-6"
                                :class="
                                    selectedCourse.id === course.id
                                        ? 'border-foreground/50'
                                        : 'border-border/80 hover:border-foreground/25'
                                "
                            >
                                <header
                                    class="flex items-start justify-between gap-3"
                                >
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300"
                                    >
                                        <Unlock
                                            class="h-3 w-3"
                                            aria-hidden="true"
                                        />
                                        Module 1 Free
                                    </span>
                                    <span
                                        v-if="course.certificateEnabled"
                                        class="inline-flex items-center gap-1 text-[11px] font-medium text-muted-foreground"
                                    >
                                        <Award
                                            class="h-3.5 w-3.5 text-brand"
                                            aria-hidden="true"
                                        />
                                        Certificate
                                    </span>
                                </header>

                                <h3
                                    class="mt-4 font-sans text-lg leading-snug font-semibold tracking-[-0.025em] text-foreground"
                                >
                                    <button
                                        type="button"
                                        class="card-trigger cursor-pointer text-left focus-visible:outline-none"
                                        :aria-pressed="
                                            selectedCourse.id === course.id
                                        "
                                        @click="selectedCourseId = course.id"
                                    >
                                        {{ course.name }}
                                    </button>
                                </h3>

                                <p
                                    class="mt-2 line-clamp-2 text-sm leading-relaxed text-muted-foreground"
                                >
                                    {{
                                        course.description ||
                                        'Structured lessons with hands-on checks and progress tracking.'
                                    }}
                                </p>

                                <footer
                                    class="mt-auto flex items-center justify-between gap-3 border-t border-border/60 pt-4 text-xs text-muted-foreground tabular-nums"
                                >
                                    <span>
                                        {{ course.modulesCount || 4 }} modules ·
                                        {{ course.lessonsCount || 12 }} lessons
                                    </span>
                                    <span
                                        class="font-medium text-foreground"
                                        :class="
                                            selectedCourse.id === course.id
                                                ? 'opacity-100'
                                                : 'opacity-65 group-hover:opacity-100'
                                        "
                                    >
                                        {{
                                            selectedCourse.id === course.id
                                                ? 'Selected'
                                                : 'Preview'
                                        }}
                                    </span>
                                </footer>
                            </article>
                        </div>

                        <div
                            class="flex flex-col justify-between gap-5 rounded-3xl border border-border/80 bg-card p-6 shadow-xs lg:flex-row lg:items-center"
                            data-testid="student-course-selected-bar"
                        >
                            <div class="space-y-3">
                                <p
                                    class="font-mono text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                                >
                                    Selected course · {{ selectedCourse.name }}
                                </p>
                                <div class="flex flex-wrap items-center gap-3">
                                    <span
                                        class="inline-flex items-center gap-2 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-300"
                                    >
                                        <Unlock
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                        Module 1:
                                        {{
                                            selectedCourse.firstModuleTitle ||
                                            'Foundations & Core Concepts'
                                        }}
                                        (Unlocked free)
                                    </span>
                                    <span
                                        class="inline-flex items-center gap-2 rounded-full border border-border/80 bg-muted/50 px-3 py-1.5 text-xs font-medium text-muted-foreground tabular-nums"
                                    >
                                        <Lock
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                        Modules 2+: Included with LSI Pro ({{
                                            props.courseAccessPriceLabel
                                        }})
                                    </span>
                                </div>
                            </div>

                            <Link
                                :href="primaryHref"
                                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-full bg-foreground px-6 text-sm font-medium text-background transition-opacity hover:opacity-90 active:scale-[0.98]"
                            >
                                {{
                                    props.auth?.user
                                        ? 'Open study hub'
                                        : 'Start Module 1 free'
                                }}
                                <ArrowRight
                                    class="h-4 w-4"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- Panel 2: Interactive Exam Preview -->
                <div
                    role="tabpanel"
                    aria-labelledby="student-tab-exam"
                    :tabindex="activeTab === 'exam' ? 0 : undefined"
                    :hidden="activeTab !== 'exam' ? 'until-found' : undefined"
                    class="student-panel col-start-1 row-start-1"
                    :class="
                        activeTab === 'exam'
                            ? 'relative z-10'
                            : 'pointer-events-none z-0'
                    "
                    data-testid="student-preview-panel-exam"
                    @beforematch="activeTab = 'exam'"
                >
                    <div
                        class="mx-auto max-w-3xl overflow-hidden rounded-3xl border border-border/80 bg-card shadow-xs"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 bg-muted/35 px-5 py-4 sm:px-7"
                        >
                            <div>
                                <p
                                    class="text-sm font-semibold text-foreground"
                                >
                                    {{ currentQuestion.title }}
                                </p>
                                <p
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ currentQuestion.progressLabel }} ·
                                    Instant feedback preview
                                </p>
                            </div>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border border-border/80 bg-card px-3 py-1 font-mono text-xs font-medium text-foreground tabular-nums"
                            >
                                <Clock
                                    class="h-3.5 w-3.5 text-brand"
                                    aria-hidden="true"
                                />
                                14:52
                            </span>
                        </div>

                        <div class="p-5 sm:p-7">
                            <h3
                                class="font-sans text-lg leading-snug font-semibold tracking-[-0.02em] text-foreground sm:text-xl"
                            >
                                {{ currentQuestion.prompt }}
                            </h3>

                            <fieldset class="mt-5 grid gap-3 sm:grid-cols-2">
                                <legend class="sr-only">
                                    Select one answer
                                </legend>
                                <label
                                    v-for="option in currentQuestion.options"
                                    :key="option.id"
                                    class="exam-choice-card flex min-h-11 cursor-pointer items-start justify-between gap-3 rounded-2xl border-2 border-border/70 bg-background/60 p-4 transition-colors hover:border-foreground/30"
                                    :data-testid="`exam-option-${option.id}`"
                                >
                                    <input
                                        v-model="selectedOptionId"
                                        type="radio"
                                        name="welcome-exam-preview"
                                        :value="option.id"
                                        class="sr-only"
                                    />
                                    <span>
                                        <span
                                            class="block text-sm font-semibold text-foreground"
                                        >
                                            {{ option.label }}
                                        </span>
                                        <span
                                            class="mt-1 block text-xs text-muted-foreground"
                                        >
                                            {{ option.detail }}
                                        </span>
                                    </span>
                                    <span
                                        class="choice-indicator mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-border/90"
                                        aria-hidden="true"
                                    >
                                        <Check
                                            class="choice-check h-3 w-3 opacity-0"
                                        />
                                    </span>
                                </label>
                            </fieldset>

                            <div
                                v-if="selectedOptionId !== null"
                                class="mt-5 rounded-2xl border px-4 py-3.5 text-sm"
                                :class="
                                    isAnswerCorrect
                                        ? 'border-emerald-500/35 bg-emerald-500/10 text-foreground'
                                        : 'border-amber-500/35 bg-amber-500/10 text-foreground'
                                "
                                role="status"
                                data-testid="exam-feedback-banner"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <span
                                        class="inline-flex items-center gap-2 font-semibold"
                                    >
                                        <CheckCircle2
                                            v-if="isAnswerCorrect"
                                            class="h-4 w-4 text-emerald-600 dark:text-emerald-400"
                                            aria-hidden="true"
                                        />
                                        {{
                                            isAnswerCorrect
                                                ? 'Correct answer.'
                                                : 'Not quite. Try another option.'
                                        }}
                                    </span>
                                    <span
                                        v-if="isAnswerCorrect"
                                        class="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-0.5 text-[11px] font-bold text-white tabular-nums"
                                    >
                                        <Sparkles
                                            class="h-3 w-3"
                                            aria-hidden="true"
                                        />
                                        +25 XP
                                    </span>
                                    <button
                                        v-else
                                        type="button"
                                        class="cursor-pointer text-xs font-semibold underline underline-offset-4"
                                        @click="revealExplanation"
                                    >
                                        Show answer
                                    </button>
                                </div>
                                <p
                                    class="mt-1.5 text-xs leading-relaxed text-muted-foreground sm:text-sm"
                                >
                                    {{
                                        isAnswerCorrect
                                            ? currentQuestion.explanation
                                            : currentQuestion.hint
                                    }}
                                </p>
                                <p
                                    class="mt-2 text-[11px] text-muted-foreground"
                                >
                                    Auto-graded instantly. Essays are reviewed
                                    by your teacher.
                                </p>
                            </div>

                            <div
                                class="mt-6 flex flex-col items-stretch justify-between gap-3 border-t border-border/60 pt-5 sm:flex-row sm:items-center"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-full border border-border/80 bg-card px-5 text-xs font-semibold text-foreground transition-colors hover:border-foreground/30"
                                    @click="nextQuestion"
                                >
                                    <RotateCw
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                    Try another question
                                </button>
                                <Link
                                    :href="primaryHref"
                                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-foreground px-6 text-sm font-medium text-background transition-opacity hover:opacity-90 active:scale-[0.98]"
                                >
                                    {{
                                        props.auth?.user
                                            ? 'Open dashboard'
                                            : 'Take real practice exams free'
                                    }}
                                    <ArrowRight
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Panel 3: Recall & Certificates -->
                <div
                    role="tabpanel"
                    aria-labelledby="student-tab-recall"
                    :tabindex="activeTab === 'recall' ? 0 : undefined"
                    :hidden="activeTab !== 'recall' ? 'until-found' : undefined"
                    class="student-panel col-start-1 row-start-1"
                    :class="
                        activeTab === 'recall'
                            ? 'relative z-10'
                            : 'pointer-events-none z-0'
                    "
                    data-testid="student-preview-panel-recall"
                    @beforematch="activeTab = 'recall'"
                >
                    <div class="grid gap-6 lg:grid-cols-2">
                        <!-- Flashcard Active Recall -->
                        <article
                            class="flex flex-col rounded-3xl border border-border/80 bg-card p-6 shadow-xs sm:p-7"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span
                                    class="font-mono text-[11px] font-medium tracking-wider text-brand uppercase"
                                >
                                    {{ currentRecallCard.topic }}
                                </span>
                                <span
                                    class="rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-semibold text-foreground tabular-nums"
                                    data-testid="recall-progress-pill"
                                >
                                    {{ reviewedCount }} / 10 cards today
                                </span>
                            </div>

                            <button
                                type="button"
                                class="mt-5 flex min-h-48 w-full cursor-pointer flex-col items-start justify-between rounded-2xl border border-border/80 bg-background/70 p-5 text-left transition-colors hover:border-foreground/30"
                                data-testid="recall-flashcard-btn"
                                :aria-pressed="isCardFlipped"
                                @click="isCardFlipped = !isCardFlipped"
                            >
                                <span
                                    class="font-mono text-[10px] tracking-widest text-muted-foreground uppercase"
                                >
                                    {{ isCardFlipped ? 'Answer' : 'Prompt' }}
                                </span>
                                <span
                                    class="my-3 text-base leading-relaxed font-medium text-foreground sm:text-lg"
                                >
                                    {{
                                        isCardFlipped
                                            ? currentRecallCard.back
                                            : currentRecallCard.front
                                    }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground"
                                >
                                    <RotateCw
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                    {{
                                        isCardFlipped
                                            ? 'Tap to see prompt'
                                            : 'Tap to reveal answer'
                                    }}
                                </span>
                            </button>

                            <div class="mt-5 grid grid-cols-3 gap-2">
                                <button
                                    type="button"
                                    class="min-h-11 cursor-pointer rounded-full border border-border/80 bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:border-amber-500/50"
                                    @click="rateRecallCard"
                                >
                                    Again · 1m
                                </button>
                                <button
                                    type="button"
                                    class="min-h-11 cursor-pointer rounded-full border border-border/80 bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:border-emerald-500/50"
                                    data-testid="recall-rate-good"
                                    @click="rateRecallCard"
                                >
                                    Good · 1d
                                </button>
                                <button
                                    type="button"
                                    class="min-h-11 cursor-pointer rounded-full border border-border/80 bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:border-sky-500/50"
                                    @click="rateRecallCard"
                                >
                                    Easy · 4d
                                </button>
                            </div>
                        </article>

                        <!-- Verified Certificate Preview -->
                        <article
                            class="flex flex-col rounded-3xl border border-border/80 bg-card p-6 shadow-xs sm:p-7"
                        >
                            <div class="flex items-center justify-between">
                                <span
                                    class="inline-flex items-center gap-1.5 font-mono text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                                >
                                    <Award
                                        class="h-3.5 w-3.5 text-brand"
                                        aria-hidden="true"
                                    />
                                    Verified Certificate
                                </span>
                                <span
                                    class="rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300"
                                >
                                    QR Verifiable
                                </span>
                            </div>

                            <div
                                class="mt-5 flex flex-1 flex-col justify-between rounded-2xl border border-border/80 bg-[#faf8f2] p-6 text-[#1e2428] shadow-inner dark:border-white/15"
                            >
                                <div>
                                    <p
                                        class="font-mono text-[10px] tracking-[0.18em] text-[#5c656c] uppercase"
                                    >
                                        Certificate of Completion
                                    </p>
                                    <p
                                        class="mt-4 font-sans text-2xl font-semibold tracking-[-0.03em] text-[#17201f]"
                                    >
                                        Sample Learner
                                    </p>
                                    <p class="mt-1 text-xs text-[#4f5961]">
                                        successfully completed
                                    </p>
                                    <p
                                        class="mt-1.5 font-sans text-base font-semibold text-[#17201f]"
                                    >
                                        {{ selectedCourse.name }}
                                    </p>
                                </div>

                                <div
                                    class="mt-8 flex items-end justify-between gap-4 border-t border-[#1e2428]/12 pt-4"
                                >
                                    <div class="font-mono text-[10px]">
                                        <p class="text-[#5c656c] uppercase">
                                            Verify ID
                                        </p>
                                        <p
                                            class="mt-0.5 font-semibold text-[#17201f] tabular-nums"
                                        >
                                            VRF-9X4B2N7Q
                                        </p>
                                    </div>
                                    <div
                                        class="flex h-12 w-12 items-center justify-center rounded-xl border border-[#1e2428]/15 bg-white text-[#17201f]"
                                        aria-hidden="true"
                                    >
                                        <QrCode class="h-7 w-7" />
                                    </div>
                                </div>
                            </div>

                            <div
                                class="mt-5 flex flex-wrap items-center justify-between gap-3 text-xs text-muted-foreground"
                            >
                                <span>
                                    Clean download included with LSI Pro ({{
                                        props.courseAccessPriceLabel
                                    }})
                                </span>
                                <Link
                                    :href="primaryHref"
                                    class="inline-flex min-h-11 items-center gap-1.5 font-semibold text-foreground hover:text-brand"
                                >
                                    {{
                                        props.auth?.user
                                            ? 'View certificates'
                                            : 'Start earning yours'
                                    }}
                                    <ArrowRight
                                        class="h-3.5 w-3.5"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </div>
                        </article>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.student-tablist {
    scrollbar-width: none;
}

.student-tablist::-webkit-scrollbar {
    display: none;
}

.student-tab[aria-selected='true']::after {
    content: '';
    position: absolute;
    inset: auto 0 0;
    border-block-end: 2px solid var(--color-brand);
}

.student-panel[hidden] {
    pointer-events: none;
    visibility: hidden;
}

.student-course-card {
    position: relative;
    container-type: inline-size;
}

.student-course-card .card-trigger::after {
    content: '';
    position: absolute;
    inset: 0;
}

.student-course-card:has(.card-trigger:focus-visible) {
    outline: 2px solid var(--color-ring);
    outline-offset: 2px;
}

.exam-choice-card:has(> input:checked) {
    border-color: var(--color-brand);
    background-color: color-mix(
        in oklab,
        var(--color-brand) 8%,
        var(--color-card)
    );
}

.exam-choice-card:has(> input:checked) .choice-indicator {
    border-color: var(--color-brand);
    background-color: var(--color-brand);
    color: #fff;
}

.exam-choice-card:has(> input:checked) .choice-check {
    opacity: 1;
}

.exam-choice-card:has(> input:focus-visible) {
    outline: 2px solid var(--color-ring);
    outline-offset: 2px;
}
</style>
