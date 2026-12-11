<script setup lang="ts">
import { Check, GraduationCap, Layers, ShieldCheck, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useDemoLoop } from '@/composables/useDemoLoop';
import { useMobile } from '@/composables/useMobile';

type SlideId =
    | 'welcome-cover'
    | 'study-overview'
    | 'exams-grades'
    | 'study-flow'
    | 'spaced-review'
    | 'practice-drills';

interface WelcomeSlide {
    id: SlideId;
    title: string;
    body: string;
}

interface CursorScript {
    rest: [number, number];
    a: [number, number];
    b: [number, number];
}

interface StudyFlowStage {
    key: 'hub' | 'deck' | 'review' | 'practice';
    label: string;
    caption: string;
    image: string;
    alt: string;
    target: [number, number];
}

const props = withDefaults(
    defineProps<{
        open: boolean;
        mode?: 'welcome' | 'study';
        studyHref?: string;
        userName?: string;
    }>(),
    {
        mode: 'welcome',
        studyHref: '/study',
        userName: '',
    },
);

const emit = defineEmits<{
    finish: [];
    skip: [];
    exploreStudy: [];
}>();

const { isMobile, prefersReducedMotion, isLowEndDevice } = useMobile();
const instant = computed(() => prefersReducedMotion.value);
const reducedChrome = computed(
    () => prefersReducedMotion.value || isLowEndDevice.value,
);

const firstName = computed(() => {
    const raw = props.userName?.trim() ?? '';
    if (!raw || raw.toLowerCase() === 'user') return '';
    const token = raw.split(/\s+/)[0] ?? '';
    return token ? token.charAt(0).toUpperCase() + token.slice(1) : '';
});

const coverMascotWebpFailed = ref(false);

const slides = computed<WelcomeSlide[]>(() => {
    if (props.mode === 'study') {
        return [
            {
                id: 'study-flow',
                title: 'How Study works, step by step',
                body: 'Open a course from Study Hub, complete its lessons, and pass the graded course test at the end of each deck to unlock the next lesson. Finish every lesson to earn your certificate.',
            },
            {
                id: 'spaced-review',
                title: 'Flashcards that adapt to you',
                body: 'Rate each card by how well you remembered it. Reviewing earns Study XP, keeps your daily streak alive, and links back to class lessons.',
            },
            {
                id: 'practice-drills',
                title: 'Practice without schedule risk',
                body: 'Course tests are auto-graded and one-shot: pass it to complete the lesson. Review the missed questions it shows you, then keep reviewing your flashcards to stay sharp.',
            },
        ];
    }

    return [
        {
            id: 'welcome-cover',
            title: firstName.value
                ? `Welcome to LSI, ${firstName.value}`
                : 'Welcome to LSI',
            body: 'Version 2 · What’s new for students',
        },
        {
            id: 'study-overview',
            title: 'Your new daily Study Hub',
            body: 'Open Study anytime to see cards due today, check your 7-day review forecast, and build long-term recall before exams.',
        },
        {
            id: 'exams-grades',
            title: 'Richer exams, live grades',
            body: 'Fill-in-the-blanks, step sequencing, and matching questions in a refreshed Exam Hub — synced directly with your Activity Record.',
        },
    ];
});

const studyFlowStages: StudyFlowStage[] = [
    {
        key: 'hub',
        label: 'Hub',
        caption: '1. Pick a course & start what’s due today',
        image: '/images/onboarding/study-hub.png',
        alt: 'Study Hub screen',
        target: [60, 66],
    },
    {
        key: 'deck',
        label: 'Deck',
        caption: '2. Choose Review your cards or Practice',
        image: '/images/onboarding/study-deck.png',
        alt: 'Study Deck overview screen',
        target: [56, 54],
    },
    {
        key: 'review',
        label: 'Review',
        caption: '3. Flip each card & rate your recall',
        image: '/images/onboarding/study-session.png',
        alt: 'Spaced Review flashcard session screen',
        target: [50, 74],
    },
    {
        key: 'practice',
        label: 'Practice',
        caption: '4. Pass the graded course test to complete the lesson',
        image: '/images/onboarding/study-practice.png',
        alt: 'Practice Mode quiz screen',
        target: [44, 62],
    },
];

const coverFeatures = [
    {
        slideIndex: 1,
        icon: Layers,
        title: 'New Study Hub',
        description: 'Spaced-repetition flashcards, due queues & practice.',
    },
    {
        slideIndex: 1,
        icon: ShieldCheck,
        title: 'Daily Streaks & Study XP',
        description: 'Earn XP from card reviews and keep your streak alive.',
    },
    {
        slideIndex: 2,
        icon: GraduationCap,
        title: 'Exams & Live Grades',
        description: 'New question formats synced to your Activity Record.',
    },
];

const ratingOptions = [
    { key: 'again', label: 'Again', interval: '1m' },
    { key: 'hard', label: 'Hard', interval: '1d' },
    { key: 'good', label: 'Good', interval: '4d' },
    { key: 'easy', label: 'Easy', interval: '9d' },
] as const;

// Scripted cursor waypoints (% of stage width/height) for 2-beat slides.
const CURSOR_SCRIPTS: Record<Exclude<SlideId, 'study-flow'>, CursorScript> = {
    'welcome-cover': { rest: [26, 68], a: [50, 48], b: [76, 52] },
    'study-overview': { rest: [74, 72], a: [50, 52], b: [22, 46] },
    'spaced-review': { rest: [78, 54], a: [50, 36], b: [56, 82] },
    'practice-drills': { rest: [78, 66], a: [48, 48], b: [74, 79] },
    'exams-grades': { rest: [44, 76], a: [72, 32], b: [32, 64] },
};

const DEFAULT_LOOP_DURATIONS = [650, 850, 260, 1700, 850, 260, 1700];
// 12-phase loop for the 4-step Study Flow: 4 × [hold, glide, click]
const STUDY_FLOW_LOOP_DURATIONS = [
    900, 760, 260, 900, 760, 260, 900, 760, 260, 900, 760, 260,
];

const slideIndex = ref(0);
const currentSlide = computed(
    () => slides.value[slideIndex.value] ?? slides.value[0],
);
const isLastSlide = computed(() => slideIndex.value >= slides.value.length - 1);

// Interactive & scripted slide states
const userTookControl = ref(false);
const coverFocus = ref<'study' | 'exams'>('study');
const studyOverviewZoomed = ref(false);
const studyFlowIndex = ref(0);
const demoFlipped = ref(false);
const demoSelectedRating = ref<'again' | 'hard' | 'good' | 'easy' | null>(null);
const practiceAnswered = ref(false);
const practiceRetryFocus = ref(false);
const activeWindow = ref<'exams' | 'grades'>('exams');
let touchStartX = 0;

const activeStudyFlowStage = computed(
    () => studyFlowStages[studyFlowIndex.value] ?? studyFlowStages[0],
);

const loopDurations = computed(() =>
    currentSlide.value.id === 'study-flow'
        ? STUDY_FLOW_LOOP_DURATIONS
        : DEFAULT_LOOP_DURATIONS,
);

const demoLoop = useDemoLoop(loopDurations);

const showDemoCursor = computed(
    () => props.open && !instant.value && !userTookControl.value,
);

const cursorState = computed(() => {
    const id = currentSlide.value.id;
    const p = demoLoop.phase.value;

    if (id === 'study-flow') {
        const stepIdx = Math.min(Math.floor(p / 3), studyFlowStages.length - 1);
        const sub = p % 3;
        const stage = studyFlowStages[stepIdx] ?? studyFlowStages[0];

        if (sub === 0) {
            return { x: 24, y: 34, pressing: false };
        }
        return {
            x: stage.target[0],
            y: stage.target[1],
            pressing: sub === 2,
        };
    }

    const script = CURSOR_SCRIPTS[id];

    if (p === 0) {
        return { x: script.rest[0], y: script.rest[1], pressing: false };
    }
    if (p === 1 || p === 2 || p === 3) {
        return { x: script.a[0], y: script.a[1], pressing: p === 2 };
    }
    return { x: script.b[0], y: script.b[1], pressing: p === 5 };
});

const resetSlideVisualState = (parkCompleted: boolean): void => {
    coverFocus.value = 'study';
    studyOverviewZoomed.value = false;
    studyFlowIndex.value = 0;
    demoFlipped.value = parkCompleted;
    demoSelectedRating.value = parkCompleted ? 'good' : null;
    practiceAnswered.value = parkCompleted;
    practiceRetryFocus.value = false;
    activeWindow.value = 'exams';
};

const syncDemoLoop = (): void => {
    if (!props.open) {
        demoLoop.stop();
        return;
    }

    if (instant.value) {
        demoLoop.stop();
        resetSlideVisualState(true);
        return;
    }

    userTookControl.value = false;
    resetSlideVisualState(false);
    demoLoop.reset();
    demoLoop.start();
};

const yieldCursorToUser = (): void => {
    if (!userTookControl.value) {
        userTookControl.value = true;
        demoLoop.stop();
    }
};

// Apply causal UI state transitions right when the scripted cursor clicks
watch(
    () => demoLoop.phase.value,
    (p) => {
        if (!showDemoCursor.value) return;
        const id = currentSlide.value.id;

        if (id === 'study-flow') {
            studyFlowIndex.value = Math.min(
                Math.floor(p / 3),
                studyFlowStages.length - 1,
            );
            return;
        }

        if (p === 0) {
            resetSlideVisualState(false);
            return;
        }

        if (id === 'welcome-cover') {
            if (p === 2) coverFocus.value = 'study';
            if (p === 5) coverFocus.value = 'exams';
        } else if (id === 'study-overview') {
            if (p === 2) studyOverviewZoomed.value = true;
            if (p === 5) studyOverviewZoomed.value = false;
        } else if (id === 'spaced-review') {
            if (p === 2) demoFlipped.value = true;
            if (p === 5) {
                demoFlipped.value = true;
                demoSelectedRating.value = 'good';
            }
        } else if (id === 'practice-drills') {
            if (p === 2) practiceAnswered.value = true;
            if (p === 5) practiceRetryFocus.value = true;
        } else if (id === 'exams-grades') {
            if (p === 2) activeWindow.value = 'grades';
            if (p === 5) activeWindow.value = 'exams';
        }
    },
);

const selectStudyFlowStep = (idx: number): void => {
    if (idx < 0 || idx >= studyFlowStages.length) return;
    yieldCursorToUser();
    studyFlowIndex.value = idx;
};

const toggleDemoFlip = (): void => {
    yieldCursorToUser();
    demoFlipped.value = !demoFlipped.value;
    if (!demoFlipped.value) {
        demoSelectedRating.value = null;
    }
};

const pickDemoRating = (rating: 'again' | 'hard' | 'good' | 'easy'): void => {
    yieldCursorToUser();
    demoFlipped.value = true;
    demoSelectedRating.value = rating;
};

const selectPracticeAnswer = (): void => {
    yieldCursorToUser();
    practiceAnswered.value = true;
    practiceRetryFocus.value = false;
};

const focusExamWindow = (target: 'exams' | 'grades'): void => {
    yieldCursorToUser();
    activeWindow.value = target;
};

const goToSlide = (idx: number): void => {
    if (idx < 0 || idx >= slides.value.length) return;
    slideIndex.value = idx;
};

const nextSlide = (): void => {
    if (isLastSlide.value) {
        emit('finish');
        return;
    }
    slideIndex.value += 1;
};

const prevSlide = (): void => {
    if (slideIndex.value > 0) {
        slideIndex.value -= 1;
    }
};

const onKeydown = (event: KeyboardEvent): void => {
    if (!props.open) return;
    if (event.key === 'Escape') {
        event.preventDefault();
        emit('skip');
    } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        nextSlide();
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        prevSlide();
    }
};

const onTouchStart = (event: TouchEvent): void => {
    touchStartX = event.changedTouches[0]?.clientX ?? 0;
};

const onTouchEnd = (event: TouchEvent): void => {
    const delta = (event.changedTouches[0]?.clientX ?? 0) - touchStartX;
    if (Math.abs(delta) < 48) return;
    if (delta < 0 && !isLastSlide.value) {
        nextSlide();
    } else if (delta > 0 && slideIndex.value > 0) {
        prevSlide();
    }
};

watch(
    () => props.open,
    (isOpen) => {
        if (typeof window === 'undefined') return;
        if (isOpen) {
            slideIndex.value = 0;
            window.addEventListener('keydown', onKeydown);
            syncDemoLoop();
        } else {
            window.removeEventListener('keydown', onKeydown);
            demoLoop.stop();
        }
    },
    { immediate: true },
);

watch([slideIndex, () => props.mode], () => {
    if (props.open) {
        if (slideIndex.value >= slides.value.length) {
            slideIndex.value = 0;
        }
        syncDemoLoop();
    }
});

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', onKeydown);
    }
    demoLoop.stop();
});
</script>

<template>
    <Teleport to="body">
        <Transition name="v2-modal" :css="!reducedChrome">
            <div
                v-if="open"
                class="fixed inset-0 z-[85] flex items-end justify-center bg-black/45 px-2.5 pt-2.5 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur-md sm:items-center sm:p-6"
                role="dialog"
                aria-modal="true"
                aria-labelledby="v2-welcome-title"
                data-testid="student-v2-welcome-modal"
                @click.self="emit('skip')"
                @touchstart.passive="onTouchStart"
                @touchend.passive="onTouchEnd"
            >
                <div
                    class="v2-modal-card relative flex max-h-[90dvh] w-full max-w-[540px] flex-col overflow-hidden rounded-[24px] border border-black/[0.06] bg-card text-card-foreground shadow-[0_24px_80px_-16px_rgba(0,0,0,0.28)] sm:rounded-[28px] dark:border-white/[0.08]"
                >
                    <!-- Quiet floating close button -->
                    <button
                        type="button"
                        class="absolute top-3.5 right-3.5 z-30 flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-card/80 text-muted-foreground/80 backdrop-blur-xs transition-[background-color,color,transform] duration-150 ease-out hover:bg-muted hover:text-foreground active:scale-[0.95] sm:top-4 sm:right-4"
                        aria-label="Close onboarding showcase"
                        data-testid="v2-welcome-close"
                        @click="emit('skip')"
                    >
                        <X class="h-4 w-4" />
                    </button>

                    <!-- Main Content -->
                    <div
                        class="overflow-y-auto px-5 pt-5 pb-3 sm:px-8 sm:pt-7 sm:pb-4"
                    >
                        <div
                            :key="currentSlide.id"
                            :class="reducedChrome ? '' : 'v2-slide-in'"
                            data-testid="v2-welcome-stage"
                        >
                            <!-- WELCOME MODE SLIDE 1: COVER WITH SCREENSHOT PREVIEW -->
                            <div v-if="currentSlide.id === 'welcome-cover'">
                                <!-- Layered Screenshot Triptych Preview -->
                                <div
                                    class="relative h-36 w-full overflow-hidden rounded-2xl bg-muted/45 p-3 ring-1 ring-black/[0.05] sm:h-40 sm:p-3.5 dark:bg-white/[0.03] dark:ring-white/[0.07]"
                                >
                                    <!-- Left peeking Exam Hub -->
                                    <div
                                        class="absolute bottom-2.5 left-3 h-[76%] w-[44%] overflow-hidden rounded-lg opacity-85 shadow-sm ring-1 ring-black/[0.08] transition-transform duration-500 ease-out dark:ring-white/[0.1]"
                                        :class="
                                            coverFocus === 'exams'
                                                ? 'z-10 translate-y-[-3px] scale-[1.03] opacity-100'
                                                : '-rotate-2'
                                        "
                                    >
                                        <img
                                            :src="'/images/onboarding/exam-hub.png'"
                                            alt="Exam Hub preview"
                                            class="h-full w-full object-cover object-top"
                                        />
                                    </div>

                                    <!-- Right peeking Grades -->
                                    <div
                                        class="absolute right-3 bottom-2.5 h-[76%] w-[44%] overflow-hidden rounded-lg opacity-85 shadow-sm ring-1 ring-black/[0.08] transition-transform duration-500 ease-out dark:ring-white/[0.1]"
                                        :class="
                                            coverFocus === 'exams'
                                                ? 'z-10 translate-y-[-3px] scale-[1.03] opacity-100'
                                                : 'rotate-2'
                                        "
                                    >
                                        <img
                                            :src="'/images/onboarding/grades-sync.png'"
                                            alt="Grades preview"
                                            class="h-full w-full object-cover object-top"
                                        />
                                    </div>

                                    <!-- Center Hero Study Hub Screenshot -->
                                    <div
                                        class="absolute bottom-2.5 left-1/2 h-[84%] w-[62%] -translate-x-1/2 overflow-hidden rounded-xl bg-card shadow-[0_12px_30px_rgba(0,0,0,0.16)] ring-1 ring-black/[0.08] transition-transform duration-500 ease-out dark:ring-white/[0.12]"
                                        :class="
                                            coverFocus === 'study'
                                                ? 'z-10 scale-[1.02]'
                                                : 'z-0 scale-[0.97] opacity-90'
                                        "
                                    >
                                        <img
                                            data-testid="v2-cover-screenshot"
                                            :src="'/images/onboarding/study-hub.png'"
                                            alt="LSI v2 Study Hub preview"
                                            class="h-full w-full object-cover object-top"
                                        />
                                    </div>

                                    <!-- Scripted Realtime Pointer -->
                                    <div
                                        v-if="showDemoCursor"
                                        data-testid="v2-demo-cursor"
                                        class="v2-demo-cursor pointer-events-none absolute inset-0 z-20"
                                        :class="{
                                            'is-pressing': cursorState.pressing,
                                        }"
                                        :style="{
                                            transform: `translate3d(${cursorState.x}%, ${cursorState.y}%, 0)`,
                                        }"
                                        aria-hidden="true"
                                    >
                                        <span
                                            v-if="isMobile"
                                            class="v2-touch-dot block h-5 w-5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-foreground/25 ring-1 ring-white/80 backdrop-blur-[1px]"
                                        />
                                        <svg
                                            v-else
                                            viewBox="0 0 15 21"
                                            class="h-[19px] w-[14px] overflow-visible text-neutral-900 drop-shadow-[0_2px_3px_rgba(0,0,0,0.32)] dark:text-neutral-100"
                                        >
                                            <path
                                                d="M0 0 L0 17 L4.4 12.8 L7 19 L10 17.8 L7.4 11.8 L13.4 11.5 Z"
                                                fill="currentColor"
                                                stroke="white"
                                                stroke-width="1.3"
                                                stroke-linejoin="round"
                                            />
                                        </svg>
                                        <span class="v2-cursor-ripple" />
                                    </div>
                                </div>

                                <!-- Compact Centered Greeting -->
                                <div
                                    class="mt-4 flex flex-col items-center text-center"
                                >
                                    <div class="flex items-center gap-2">
                                        <img
                                            data-testid="v2-cover-mascot"
                                            :src="
                                                coverMascotWebpFailed
                                                    ? '/images/mascots/fox-welcome.png'
                                                    : '/images/mascots/fox-welcome.webp'
                                            "
                                            alt="LSI mascot"
                                            class="h-9 w-9 object-contain select-none sm:h-10 sm:w-10"
                                            draggable="false"
                                            @error="
                                                coverMascotWebpFailed = true
                                            "
                                        />
                                        <h2
                                            id="v2-welcome-title"
                                            class="text-[22px] leading-[1.14] font-semibold tracking-[-0.03em] text-foreground sm:text-[26px]"
                                        >
                                            {{ currentSlide.title }}
                                        </h2>
                                    </div>
                                    <p
                                        class="mt-1 text-[13px] text-muted-foreground sm:text-[14px]"
                                    >
                                        {{ currentSlide.body }}
                                    </p>
                                </div>

                                <!-- Clean Borderless Feature Rows -->
                                <div class="mt-4 space-y-1">
                                    <button
                                        v-for="item in coverFeatures"
                                        :key="item.title"
                                        type="button"
                                        class="flex w-full cursor-pointer items-start gap-3 rounded-2xl px-2.5 py-2 text-left transition-[background-color,transform] duration-150 ease-out hover:bg-muted/55 active:scale-[0.99]"
                                        @click="goToSlide(item.slideIndex)"
                                    >
                                        <span
                                            class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-muted/75 text-foreground/80"
                                        >
                                            <component
                                                :is="item.icon"
                                                class="h-4 w-4"
                                                :stroke-width="1.75"
                                            />
                                        </span>
                                        <span class="min-w-0">
                                            <span
                                                class="block text-[13.5px] leading-snug font-semibold tracking-[-0.01em] text-foreground"
                                            >
                                                {{ item.title }}
                                            </span>
                                            <span
                                                class="mt-0.5 block text-[12px] leading-snug text-muted-foreground"
                                            >
                                                {{ item.description }}
                                            </span>
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <!-- ALL OTHER SLIDES: QUIET CANVAS + REALTIME SCRIPTED CURSOR -->
                            <div v-else>
                                <!-- Minimal Visual Canvas -->
                                <div
                                    class="relative flex h-52 w-full flex-col items-center justify-center overflow-hidden rounded-2xl bg-muted/45 p-3 ring-1 ring-black/[0.05] sm:h-64 sm:p-4 dark:bg-white/[0.03] dark:ring-white/[0.07]"
                                >
                                    <!-- WELCOME MODE SLIDE 2: CLEAN STUDY HUB OVERVIEW -->
                                    <div
                                        v-if="
                                            currentSlide.id === 'study-overview'
                                        "
                                        class="h-full w-full overflow-hidden rounded-xl shadow-[0_10px_30px_rgba(0,0,0,0.12)] ring-1 ring-black/[0.08] dark:ring-white/[0.1]"
                                    >
                                        <img
                                            :src="'/images/onboarding/study-hub.png'"
                                            alt="Study Hub overview"
                                            class="h-full w-full origin-[50%_52%] object-cover object-top transition-transform duration-700 ease-out"
                                            :class="
                                                studyOverviewZoomed
                                                    ? 'scale-[1.06]'
                                                    : 'scale-100'
                                            "
                                        />
                                    </div>

                                    <!-- STUDY MODE SLIDE 1: 4-STEP REALTIME STUDY FLOW -->
                                    <div
                                        v-else-if="
                                            currentSlide.id === 'study-flow'
                                        "
                                        class="flex h-full w-full flex-col items-center gap-2.5"
                                    >
                                        <div
                                            class="relative min-h-0 w-full flex-1 overflow-hidden rounded-xl bg-card shadow-[0_10px_28px_rgba(0,0,0,0.12)] ring-1 ring-black/[0.08] dark:ring-white/[0.1]"
                                        >
                                            <img
                                                :key="activeStudyFlowStage.key"
                                                data-testid="v2-study-flow-image"
                                                :src="
                                                    activeStudyFlowStage.image
                                                "
                                                :alt="activeStudyFlowStage.alt"
                                                class="h-full w-full object-cover object-top"
                                                :class="
                                                    reducedChrome
                                                        ? ''
                                                        : 'v2-slide-in'
                                                "
                                            />
                                        </div>

                                        <!-- Interactive 4-Step Apple Segmented Stepper -->
                                        <div
                                            data-testid="v2-study-flow-steps"
                                            class="relative z-20 inline-flex max-w-full items-center rounded-full bg-muted/90 p-0.5 ring-1 ring-black/[0.05] dark:ring-white/[0.07]"
                                        >
                                            <button
                                                v-for="(
                                                    stage, idx
                                                ) in studyFlowStages"
                                                :key="stage.key"
                                                type="button"
                                                :data-testid="`v2-study-flow-step-${stage.key}`"
                                                class="cursor-pointer rounded-full px-2.5 py-1 text-[11px] font-medium transition-[background-color,color,transform] duration-150 ease-out active:scale-[0.97] sm:px-3 sm:text-[11.5px]"
                                                :class="
                                                    studyFlowIndex === idx
                                                        ? 'bg-card text-foreground shadow-xs'
                                                        : 'text-muted-foreground hover:text-foreground'
                                                "
                                                @click="
                                                    selectStudyFlowStep(idx)
                                                "
                                            >
                                                <span class="mr-1 opacity-55">{{
                                                    idx + 1
                                                }}</span
                                                >{{ stage.label }}
                                            </button>
                                        </div>
                                    </div>

                                    <!-- STUDY MODE SLIDE 2: INTERACTIVE 3D FLASHCARD -->
                                    <div
                                        v-else-if="
                                            currentSlide.id === 'spaced-review'
                                        "
                                        class="flex h-full w-full flex-col items-center justify-center gap-3"
                                    >
                                        <button
                                            type="button"
                                            data-testid="v2-demo-flip-card"
                                            class="v2-flip-scene w-full max-w-[340px] cursor-pointer text-left focus:outline-none"
                                            @click="toggleDemoFlip"
                                        >
                                            <div
                                                class="v2-flip-inner relative h-[112px] w-full sm:h-[120px]"
                                                :class="{
                                                    'is-flipped': demoFlipped,
                                                    'is-instant': instant,
                                                }"
                                            >
                                                <!-- Front -->
                                                <div
                                                    class="v2-flip-face flex flex-col justify-between rounded-2xl bg-card p-3.5 shadow-[0_4px_20px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] sm:p-4 dark:ring-white/[0.08]"
                                                >
                                                    <span
                                                        class="text-[11px] font-medium text-muted-foreground"
                                                    >
                                                        Flashcard · Tap to flip
                                                    </span>
                                                    <p
                                                        class="text-[14px] leading-snug font-medium tracking-[-0.01em] text-foreground sm:text-[14.5px]"
                                                    >
                                                        Which protocol uses port
                                                        80 by default?
                                                    </p>
                                                    <span
                                                        class="text-[11px] text-muted-foreground/75"
                                                    >
                                                        Space to reveal · 1–4 to
                                                        rate
                                                    </span>
                                                </div>

                                                <!-- Back -->
                                                <div
                                                    class="v2-flip-face v2-flip-back flex flex-col justify-between rounded-2xl bg-card p-3.5 shadow-[0_4px_20px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.08] sm:p-4 dark:ring-white/[0.12]"
                                                >
                                                    <span
                                                        class="text-[11px] font-medium text-muted-foreground"
                                                    >
                                                        Answer
                                                    </span>
                                                    <div>
                                                        <p
                                                            class="text-[14.5px] font-semibold tracking-[-0.015em] text-foreground sm:text-[15px]"
                                                        >
                                                            HTTP (Port 80)
                                                        </p>
                                                        <p
                                                            class="mt-0.5 text-[11.5px] text-muted-foreground sm:text-[12px]"
                                                        >
                                                            HTTPS uses port 443
                                                            for encrypted
                                                            traffic.
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        </button>

                                        <!-- Apple-style segmented interval control -->
                                        <div
                                            class="inline-flex max-w-full items-center rounded-full bg-muted/85 p-0.5 ring-1 ring-black/[0.04] sm:p-1 dark:ring-white/[0.06]"
                                        >
                                            <button
                                                v-for="opt in ratingOptions"
                                                :key="opt.key"
                                                type="button"
                                                class="cursor-pointer rounded-full px-2.5 py-1 text-[11px] font-medium transition-[background-color,color,transform] duration-150 ease-out active:scale-[0.97] sm:px-3 sm:text-[11.5px]"
                                                :class="
                                                    demoSelectedRating ===
                                                    opt.key
                                                        ? 'bg-card text-foreground shadow-xs'
                                                        : 'text-muted-foreground hover:text-foreground'
                                                "
                                                @click="pickDemoRating(opt.key)"
                                            >
                                                {{ opt.label }}
                                                <span
                                                    class="ml-0.5 hidden text-[10.5px] opacity-60 sm:inline"
                                                    >{{ opt.interval }}</span
                                                >
                                            </button>
                                        </div>
                                    </div>

                                    <!-- STUDY MODE SLIDE 3: MINIMAL PRACTICE DRILL CARD -->
                                    <div
                                        v-else-if="
                                            currentSlide.id ===
                                            'practice-drills'
                                        "
                                        class="w-full max-w-[340px] rounded-2xl bg-card p-3.5 shadow-[0_4px_20px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] sm:p-4 dark:ring-white/[0.08]"
                                    >
                                        <p
                                            class="text-[13px] leading-snug font-medium tracking-[-0.01em] text-foreground sm:text-[13.5px]"
                                        >
                                            What does SM-2+ adjust after each
                                            review?
                                        </p>

                                        <div class="mt-2.5 space-y-1.5 sm:mt-3">
                                            <button
                                                type="button"
                                                class="flex w-full cursor-pointer items-center justify-between rounded-xl px-3 py-2 text-left text-[12px] transition-[background-color,color,box-shadow] duration-200 sm:text-[12.5px]"
                                                :class="
                                                    practiceAnswered
                                                        ? 'bg-muted/75 font-medium text-foreground ring-1 ring-foreground/20'
                                                        : 'text-foreground/85 ring-1 ring-border/70 hover:bg-muted/40'
                                                "
                                                @click="selectPracticeAnswer"
                                            >
                                                <span>
                                                    Next review interval &amp;
                                                    ease factor
                                                </span>
                                                <Check
                                                    v-if="practiceAnswered"
                                                    class="h-3.5 w-3.5 shrink-0 text-foreground"
                                                />
                                            </button>
                                            <div
                                                class="rounded-xl px-3 py-2 text-[12px] text-muted-foreground ring-1 ring-border/60 sm:text-[12.5px]"
                                            >
                                                Only the card display order
                                            </div>
                                        </div>

                                        <div
                                            class="mt-2.5 flex items-center justify-between text-[11px] text-muted-foreground sm:mt-3 sm:text-[11.5px]"
                                        >
                                            <span>
                                                {{
                                                    practiceAnswered
                                                        ? '90% · +10 XP · Lesson complete'
                                                        : 'Question 4 of 10 · Graded test'
                                                }}
                                            </span>
                                            <span
                                                class="rounded-full px-1.5 py-0.5 font-medium transition-colors duration-200"
                                                :class="
                                                    practiceRetryFocus
                                                        ? 'bg-foreground text-background'
                                                        : 'text-foreground'
                                                "
                                            >
                                                {{
                                                    practiceAnswered
                                                        ? 'Review missed'
                                                        : 'Graded test'
                                                }}
                                            </span>
                                        </div>
                                    </div>

                                    <!-- WELCOME MODE SLIDE 3: LAYERED EXAMS & GRADES -->
                                    <div v-else class="relative h-full w-full">
                                        <button
                                            type="button"
                                            class="absolute top-0 right-0 h-[76%] w-[68%] cursor-pointer overflow-hidden rounded-xl bg-card ring-1 ring-black/[0.08] transition-[transform,opacity,box-shadow] duration-500 ease-out dark:ring-white/[0.1]"
                                            :class="
                                                activeWindow === 'grades'
                                                    ? 'z-10 scale-100 opacity-100 shadow-[0_14px_34px_rgba(0,0,0,0.18)]'
                                                    : 'z-0 scale-[0.97] opacity-85 shadow-[0_6px_22px_rgba(0,0,0,0.08)]'
                                            "
                                            aria-label="Focus Activity Record preview"
                                            @click="focusExamWindow('grades')"
                                        >
                                            <img
                                                :src="'/images/onboarding/grades-sync.png'"
                                                alt="Auto-synced Activity Record"
                                                class="h-full w-full object-cover object-top"
                                            />
                                        </button>
                                        <button
                                            type="button"
                                            class="absolute bottom-0 left-0 h-[78%] w-[70%] cursor-pointer overflow-hidden rounded-xl bg-card ring-1 ring-black/[0.08] transition-[transform,opacity,box-shadow] duration-500 ease-out dark:ring-white/[0.12]"
                                            :class="
                                                activeWindow === 'exams'
                                                    ? 'z-10 scale-100 opacity-100 shadow-[0_14px_34px_rgba(0,0,0,0.18)]'
                                                    : 'z-0 scale-[0.97] opacity-85 shadow-[0_6px_22px_rgba(0,0,0,0.08)]'
                                            "
                                            aria-label="Focus Exam Hub preview"
                                            @click="focusExamWindow('exams')"
                                        >
                                            <img
                                                :src="'/images/onboarding/exam-hub.png'"
                                                alt="Refreshed Student Exam Hub"
                                                class="h-full w-full object-cover object-top"
                                            />
                                        </button>
                                    </div>

                                    <!-- Scripted Realtime Pointer -->
                                    <div
                                        v-if="showDemoCursor"
                                        data-testid="v2-demo-cursor"
                                        class="v2-demo-cursor pointer-events-none absolute inset-0 z-20"
                                        :class="{
                                            'is-pressing': cursorState.pressing,
                                        }"
                                        :style="{
                                            transform: `translate3d(${cursorState.x}%, ${cursorState.y}%, 0)`,
                                        }"
                                        aria-hidden="true"
                                    >
                                        <span
                                            v-if="isMobile"
                                            class="v2-touch-dot block h-5 w-5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-foreground/25 ring-1 ring-white/80 backdrop-blur-[1px]"
                                        />
                                        <svg
                                            v-else
                                            viewBox="0 0 15 21"
                                            class="h-[20px] w-[14px] overflow-visible text-neutral-900 drop-shadow-[0_2px_3px_rgba(0,0,0,0.32)] dark:text-neutral-100"
                                        >
                                            <path
                                                d="M0 0 L0 17 L4.4 12.8 L7 19 L10 17.8 L7.4 11.8 L13.4 11.5 Z"
                                                fill="currentColor"
                                                stroke="white"
                                                stroke-width="1.3"
                                                stroke-linejoin="round"
                                            />
                                        </svg>
                                        <span class="v2-cursor-ripple" />
                                    </div>
                                </div>

                                <!-- Pure Typography Copy -->
                                <div class="mt-4 sm:mt-5">
                                    <h2
                                        id="v2-welcome-title"
                                        class="text-[19px] leading-[1.2] font-semibold tracking-[-0.025em] text-foreground sm:text-[22px]"
                                    >
                                        {{ currentSlide.title }}
                                    </h2>
                                    <p
                                        class="mt-1.5 max-w-[46ch] text-[13.5px] leading-[1.55] text-muted-foreground sm:text-[14.5px]"
                                    >
                                        {{
                                            currentSlide.id === 'study-flow'
                                                ? activeStudyFlowStage.caption
                                                : currentSlide.body
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Open, Borderless Footer -->
                    <div
                        class="flex items-center justify-between gap-3 px-5 pt-2 pb-5 sm:px-8 sm:pb-7"
                    >
                        <!-- Minimal 6px pagination dots -->
                        <div class="flex items-center gap-2">
                            <button
                                v-for="(s, idx) in slides"
                                :key="s.id"
                                type="button"
                                class="h-1.5 w-1.5 cursor-pointer rounded-full transition-[background-color,transform] duration-150 ease-out"
                                :class="
                                    idx === slideIndex
                                        ? 'scale-110 bg-foreground'
                                        : 'bg-foreground/20 hover:bg-foreground/40'
                                "
                                :aria-label="`Go to slide ${idx + 1}: ${s.title}`"
                                @click="goToSlide(idx)"
                            />
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                v-if="slideIndex === 0"
                                type="button"
                                class="h-9 cursor-pointer rounded-full px-3 text-[13px] font-medium text-muted-foreground transition-[color,transform] duration-150 ease-out hover:text-foreground active:scale-[0.97] sm:px-3.5"
                                data-testid="v2-welcome-skip"
                                @click="emit('skip')"
                            >
                                Skip
                            </button>
                            <button
                                v-else
                                type="button"
                                class="h-9 cursor-pointer rounded-full px-3 text-[13px] font-medium text-muted-foreground transition-[color,transform] duration-150 ease-out hover:text-foreground active:scale-[0.97] sm:px-3.5"
                                data-testid="v2-welcome-back"
                                @click="prevSlide"
                            >
                                Back
                            </button>

                            <button
                                v-if="!isLastSlide"
                                type="button"
                                class="inline-flex h-9 cursor-pointer items-center justify-center rounded-full bg-foreground px-5 text-[13px] font-medium text-background transition-[opacity,transform] duration-150 ease-out hover:opacity-90 active:scale-[0.97]"
                                data-testid="v2-welcome-next"
                                @click="nextSlide"
                            >
                                Continue
                            </button>
                            <template v-else>
                                <button
                                    v-if="props.mode === 'welcome'"
                                    type="button"
                                    class="inline-flex h-9 cursor-pointer items-center justify-center rounded-full border border-border/80 bg-card px-3.5 text-[13px] font-medium text-foreground transition-[background-color,transform] duration-150 ease-out hover:bg-muted active:scale-[0.97] sm:px-4"
                                    data-testid="v2-welcome-explore-study"
                                    @click="emit('exploreStudy')"
                                >
                                    Open Study
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex h-9 cursor-pointer items-center justify-center rounded-full bg-foreground px-5 text-[13px] font-medium text-background transition-[opacity,transform] duration-150 ease-out hover:opacity-90 active:scale-[0.97]"
                                    data-testid="v2-welcome-done"
                                    @click="emit('finish')"
                                >
                                    {{
                                        props.mode === 'study'
                                            ? 'Start studying'
                                            : 'Done'
                                    }}
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.v2-modal-enter-active,
.v2-modal-leave-active {
    transition: opacity 220ms cubic-bezier(0.23, 1, 0.32, 1);
}
.v2-modal-enter-active .v2-modal-card,
.v2-modal-leave-active .v2-modal-card {
    transition:
        transform 240ms cubic-bezier(0.23, 1, 0.32, 1),
        opacity 200ms cubic-bezier(0.23, 1, 0.32, 1);
}
.v2-modal-enter-from,
.v2-modal-leave-to {
    opacity: 0;
}
.v2-modal-enter-from .v2-modal-card,
.v2-modal-leave-to .v2-modal-card {
    opacity: 0;
    transform: translateY(8px) scale(0.97);
}

.v2-slide-in {
    animation: v2SlideIn 220ms cubic-bezier(0.23, 1, 0.32, 1) backwards;
}
@keyframes v2SlideIn {
    from {
        opacity: 0;
        transform: translateY(5px);
        filter: blur(2px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
        filter: blur(0);
    }
}

.v2-demo-cursor {
    transition: transform 680ms cubic-bezier(0.22, 1, 0.36, 1);
    will-change: transform;
}
.v2-demo-cursor.is-pressing svg {
    transform-origin: top left;
    animation: v2CursorPress 240ms cubic-bezier(0.23, 1, 0.32, 1);
}
.v2-demo-cursor.is-pressing .v2-touch-dot {
    animation: v2TouchPress 240ms cubic-bezier(0.23, 1, 0.32, 1);
}
.v2-cursor-ripple {
    position: absolute;
    top: 0;
    left: 0;
    height: 22px;
    width: 22px;
    border-radius: 9999px;
    border: 1.5px solid currentColor;
    opacity: 0;
    transform: translate(-50%, -50%) scale(0.4);
}
.v2-demo-cursor.is-pressing .v2-cursor-ripple {
    animation: v2CursorRipple 380ms cubic-bezier(0.23, 1, 0.32, 1);
}

@keyframes v2CursorPress {
    0% {
        transform: scale(1);
    }
    40% {
        transform: scale(0.82);
    }
    100% {
        transform: scale(1);
    }
}
@keyframes v2TouchPress {
    0% {
        transform: translate(-50%, -50%) scale(1);
    }
    40% {
        transform: translate(-50%, -50%) scale(0.84);
    }
    100% {
        transform: translate(-50%, -50%) scale(1);
    }
}
@keyframes v2CursorRipple {
    0% {
        opacity: 0.45;
        transform: translate(-50%, -50%) scale(0.4);
    }
    100% {
        opacity: 0;
        transform: translate(-50%, -50%) scale(1.65);
    }
}

.v2-flip-scene {
    perspective: 1000px;
}
.v2-flip-inner {
    transform-style: preserve-3d;
    transition: transform 480ms cubic-bezier(0.23, 1, 0.32, 1);
}
.v2-flip-inner.is-instant {
    transition: none;
}
.v2-flip-inner.is-flipped {
    transform: rotateY(180deg);
}
.v2-flip-face {
    position: absolute;
    inset: 0;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}
.v2-flip-back {
    transform: rotateY(180deg);
}
</style>
