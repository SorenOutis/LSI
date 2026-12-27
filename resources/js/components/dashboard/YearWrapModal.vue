<script setup lang="ts">
import {
    Award,
    BookOpen,
    Brain,
    CalendarDays,
    Check,
    ChevronLeft,
    ChevronRight,
    Clock,
    Copy,
    Flame,
    GraduationCap,
    MessageSquare,
    RotateCcw,
    Sparkles,
    Trophy,
    Users,
    X,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';
import ProBadge from '@/components/ProBadge.vue';

type SlideId =
    | 'cover'
    | 'rhythm'
    | 'learning'
    | 'assessments'
    | 'study'
    | 'educator'
    | 'community'
    | 'summary';

interface YearWrapPayload {
    year: number;
    tourId: string;
    hasActivity: boolean;
    persona: {
        title: string;
        subtitle: string;
        accent: 'blue' | 'indigo' | 'emerald' | 'amber' | 'rose' | 'violet';
    };
    slides: SlideId[];
    user: {
        name: string;
        firstName: string;
        isPro: boolean;
        proUnlockedInYear: boolean;
        joinedLabel: string | null;
        roleLabel: string;
    };
    activity: {
        activeDays: number;
        longestStreak: number;
        monthlyBreakdown: { month: string; count: number }[];
        busiestMonth: { label: string; count: number } | null;
        peakTimeOfDay: { label: string; window: string } | null;
    };
    learning: {
        lessonsCompleted: number;
        coursesTouched: number;
        topCourseName: string | null;
        certificatesEarned: number;
        certificateTitles: string[];
    };
    assessments: {
        examsTaken: number;
        averageScore: number | null;
        highestScore: { score: number; examTitle: string } | null;
        assignmentsSubmitted: number;
    };
    study: {
        cardsReviewed: number;
        studySessionsCompleted: number;
        studyMinutes: number;
        accuracyRate: number | null;
    };
    gamification: {
        xpEarned: number;
        pointsEarned: number;
        currentLevel: number;
        badgesEarned: number;
        badgeNames: string[];
    };
    community: {
        postsCount: number;
        commentsCount: number;
        aiChatsCount: number;
        aiMessagesCount: number;
    };
    educator: {
        examsCreated: number;
        assignmentsCreated: number;
        submissionsGraded: number;
        gradesRecorded: number;
        studentsReached: number;
        hasEducatorActivity: boolean;
    };
    highlights: { label: string; value: string }[];
}

const props = withDefaults(
    defineProps<{
        open: boolean;
        year?: number;
    }>(),
    {
        year: 2026,
    },
);

const emit = defineEmits<{
    close: [completed: boolean];
}>();

const dialogRef = ref<HTMLDialogElement | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const data = ref<YearWrapPayload | null>(null);
const currentIndex = ref(0);
const direction = ref<'next' | 'prev'>('next');
const copied = ref(false);
const isClosing = ref(false);
const prefersReducedMotion = ref(false);
const canTilt = ref(false);

const summaryTilt = reactive({
    rotateX: 0,
    rotateY: 0,
    glareX: 50,
    glareY: 50,
    active: false,
});

const animatedNumbers = reactive<Record<string, number>>({});
let counterRafId: number | null = null;
let reducedMotionQuery: MediaQueryList | null = null;
let pointerQuery: MediaQueryList | null = null;

const updateMotionPrefs = (): void => {
    prefersReducedMotion.value = Boolean(reducedMotionQuery?.matches);
    canTilt.value =
        Boolean(pointerQuery?.matches) && !prefersReducedMotion.value;
    if (!canTilt.value) {
        resetSummaryTilt();
    }
};

const cancelCounterAnimation = (): void => {
    if (counterRafId !== null && typeof window !== 'undefined') {
        window.cancelAnimationFrame(counterRafId);
        counterRafId = null;
    }
};

const targetsForSlide = (
    payload: YearWrapPayload,
    slide: SlideId,
): Record<string, number> => {
    switch (slide) {
        case 'rhythm':
            return {
                activeDays: payload.activity.activeDays,
                longestStreak: payload.activity.longestStreak,
            };
        case 'learning':
            return {
                lessonsCompleted: payload.learning.lessonsCompleted,
                certificatesEarned: payload.learning.certificatesEarned,
                xpEarned: payload.gamification.xpEarned,
            };
        case 'assessments':
            return {
                examsTaken: payload.assessments.examsTaken,
                assignmentsSubmitted: payload.assessments.assignmentsSubmitted,
            };
        case 'study':
            return {
                cardsReviewed: payload.study.cardsReviewed,
                studySessionsCompleted: payload.study.studySessionsCompleted,
                studyMinutes: payload.study.studyMinutes,
            };
        case 'educator':
            return {
                studentsReached: payload.educator.studentsReached,
                examsCreated: payload.educator.examsCreated,
                assignmentsCreated: payload.educator.assignmentsCreated,
                submissionsGraded: payload.educator.submissionsGraded,
                gradesRecorded: payload.educator.gradesRecorded,
            };
        case 'community':
            return {
                postsCount: payload.community.postsCount,
                commentsCount: payload.community.commentsCount,
                aiChatsCount: payload.community.aiChatsCount,
                aiMessagesCount: payload.community.aiMessagesCount,
            };
        default:
            return {};
    }
};

const animateCountersForSlide = (slide: SlideId): void => {
    cancelCounterAnimation();
    const payload = data.value;
    if (!payload) return;

    const targets = targetsForSlide(payload, slide);
    const entries = Object.entries(targets);
    if (entries.length === 0) return;

    if (prefersReducedMotion.value || typeof window === 'undefined') {
        for (const [key, value] of entries) {
            animatedNumbers[key] = value;
        }
        return;
    }

    for (const [key] of entries) {
        animatedNumbers[key] = 0;
    }

    const duration = 500;
    const startTime = window.performance.now();

    const tick = (now: number): void => {
        const progress = Math.min(1, (now - startTime) / duration);
        const eased = 1 - Math.pow(1 - progress, 3);

        for (const [key, target] of entries) {
            animatedNumbers[key] =
                progress >= 1 ? target : Math.round(target * eased);
        }

        if (progress < 1) {
            counterRafId = window.requestAnimationFrame(tick);
        } else {
            counterRafId = null;
        }
    };

    counterRafId = window.requestAnimationFrame(tick);
};

const displayNum = (key: string, target: number): string => {
    const val =
        prefersReducedMotion.value || !(key in animatedNumbers)
            ? target
            : animatedNumbers[key];
    return val.toLocaleString();
};

const handleSummaryPointerMove = (event: PointerEvent): void => {
    if (!canTilt.value) return;
    const el = event.currentTarget as HTMLElement | null;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    if (rect.width === 0 || rect.height === 0) return;

    const px = Math.max(
        0,
        Math.min(1, (event.clientX - rect.left) / rect.width),
    );
    const py = Math.max(
        0,
        Math.min(1, (event.clientY - rect.top) / rect.height),
    );
    summaryTilt.rotateY = Number(((px - 0.5) * 5).toFixed(2));
    summaryTilt.rotateX = Number(((0.5 - py) * 5).toFixed(2));
    summaryTilt.glareX = Math.round(px * 100);
    summaryTilt.glareY = Math.round(py * 100);
    summaryTilt.active = true;
};

const resetSummaryTilt = (): void => {
    summaryTilt.rotateX = 0;
    summaryTilt.rotateY = 0;
    summaryTilt.glareX = 50;
    summaryTilt.glareY = 50;
    summaryTilt.active = false;
};

const summaryTiltStyle = computed(() => {
    if (!canTilt.value) {
        return {};
    }
    return {
        transform: `perspective(900px) rotateX(${summaryTilt.rotateX}deg) rotateY(${summaryTilt.rotateY}deg)`,
        '--glare-x': `${summaryTilt.glareX}%`,
        '--glare-y': `${summaryTilt.glareY}%`,
    };
});

let copyTimer: number | null = null;
let pointerStartX: number | null = null;
let supportsDisplayTransitionCache: boolean | undefined;

const canTransitionDisplay = (): boolean => {
    if (supportsDisplayTransitionCache !== undefined) {
        return supportsDisplayTransitionCache;
    }
    if (
        typeof window === 'undefined' ||
        !window.CSS?.supports?.('transition-behavior', 'allow-discrete') ||
        !document.body
    ) {
        return false;
    }
    const probe = document.createElement('div');
    probe.style.cssText =
        'transition: display 1s allow-discrete !important; display: block;';
    document.body.appendChild(probe);
    void window.getComputedStyle(probe).display;
    probe.style.display = 'none';
    supportsDisplayTransitionCache =
        window.getComputedStyle(probe).display === 'block';
    probe.remove();
    return supportsDisplayTransitionCache;
};

const supportsTopLayerExit = (): boolean =>
    typeof window !== 'undefined' &&
    Boolean(window.CSS?.supports?.('overlay', 'auto')) &&
    canTransitionDisplay();

const slides = computed<SlideId[]>(() => data.value?.slides ?? ['cover']);
const currentSlide = computed<SlideId>(
    () => slides.value[currentIndex.value] ?? 'cover',
);
const isFirstSlide = computed(() => currentIndex.value <= 0);
const isLastSlide = computed(
    () => currentIndex.value >= slides.value.length - 1,
);

const maxMonthlyCount = computed(() => {
    const counts =
        data.value?.activity.monthlyBreakdown.map((item) => item.count) ?? [];
    return Math.max(1, ...counts);
});

const accentGradientClass = computed(() => {
    const accent = data.value?.persona.accent ?? 'blue';
    switch (currentSlide.value) {
        case 'rhythm':
            return 'from-amber-500/18 via-orange-400/8 to-transparent dark:from-amber-400/20 dark:via-orange-500/10';
        case 'learning':
            return 'from-blue-600/20 via-sky-500/10 to-transparent dark:from-sky-400/22 dark:via-blue-500/10';
        case 'assessments':
            return 'from-emerald-500/18 via-teal-400/8 to-transparent dark:from-emerald-400/20 dark:via-teal-500/10';
        case 'study':
            return 'from-violet-500/18 via-purple-400/8 to-transparent dark:from-violet-400/20 dark:via-purple-500/10';
        case 'educator':
            return 'from-indigo-500/20 via-blue-400/10 to-transparent dark:from-indigo-400/22 dark:via-blue-500/10';
        case 'community':
            return 'from-rose-500/18 via-pink-400/8 to-transparent dark:from-rose-400/20 dark:via-pink-500/10';
        default:
            if (accent === 'indigo') {
                return 'from-indigo-500/22 via-blue-500/10 to-transparent dark:from-indigo-400/24 dark:via-blue-500/10';
            }
            if (accent === 'emerald') {
                return 'from-emerald-500/20 via-teal-500/10 to-transparent dark:from-emerald-400/22 dark:via-teal-500/10';
            }
            if (accent === 'amber') {
                return 'from-amber-500/20 via-orange-400/10 to-transparent dark:from-amber-400/22 dark:via-orange-500/10';
            }
            if (accent === 'violet') {
                return 'from-violet-500/20 via-indigo-400/10 to-transparent dark:from-violet-400/22 dark:via-indigo-500/10';
            }
            if (accent === 'rose') {
                return 'from-rose-500/20 via-pink-400/10 to-transparent dark:from-rose-400/22 dark:via-pink-500/10';
            }
            return 'from-blue-600/22 via-sky-500/10 to-transparent dark:from-sky-400/24 dark:via-blue-500/10';
    }
});

const fetchWrapData = async (): Promise<void> => {
    loading.value = true;
    error.value = null;

    try {
        const response = await fetch(`/api/year-wrap/${props.year}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Request failed (${response.status})`);
        }

        const payload = (await response.json()) as YearWrapPayload;
        data.value = payload;
        currentIndex.value = 0;
        direction.value = 'next';
    } catch {
        error.value = 'We could not load your 2026 Wrap right now.';
    } finally {
        loading.value = false;
    }
};

const openDialog = async (): Promise<void> => {
    await nextTick();
    const el = dialogRef.value;
    if (!el) return;

    el.removeAttribute('data-closing');
    isClosing.value = false;
    if (!el.open) {
        el.showModal();
    }

    if (!data.value || data.value.year !== props.year) {
        await fetchWrapData();
    } else {
        currentIndex.value = 0;
        direction.value = 'next';
    }
};

const closeTopLayer = async (completed: boolean): Promise<void> => {
    const el = dialogRef.value;
    if (!el || !el.open || isClosing.value) {
        return;
    }
    isClosing.value = true;

    if (!supportsTopLayerExit()) {
        el.setAttribute('data-closing', '');
        const animations = el.getAnimations?.({ subtree: true }) ?? [];
        if (animations.length > 0) {
            await Promise.race([
                Promise.allSettled(animations.map((a) => a.finished)),
                new Promise((resolve) => window.setTimeout(resolve, 600)),
            ]);
        }
        el.removeAttribute('data-closing');
    }

    if (el.open) {
        el.close(completed ? 'completed' : 'dismissed');
    }
    isClosing.value = false;
    emit('close', completed);
};

const handleNativeCancel = (event: Event): void => {
    event.preventDefault();
    void closeTopLayer(isLastSlide.value);
};

const handleBackdropPointer = (event: PointerEvent): void => {
    const el = dialogRef.value;
    if (!el) return;
    if (event.target === el) {
        const rect = el.getBoundingClientRect();
        const outside =
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom;
        if (outside) {
            void closeTopLayer(isLastSlide.value);
        }
    }
};

const goToSlide = (index: number): void => {
    const bounded = Math.max(0, Math.min(slides.value.length - 1, index));
    if (bounded === currentIndex.value) return;
    direction.value = bounded > currentIndex.value ? 'next' : 'prev';
    currentIndex.value = bounded;
};

const nextSlide = (): void => {
    if (isLastSlide.value) {
        void closeTopLayer(true);
        return;
    }
    goToSlide(currentIndex.value + 1);
};

const prevSlide = (): void => {
    if (!isFirstSlide.value) {
        goToSlide(currentIndex.value - 1);
    }
};

const handleKeydown = (event: KeyboardEvent): void => {
    const target = event.target as HTMLElement | null;
    if (
        target &&
        (target.tagName === 'INPUT' ||
            target.tagName === 'TEXTAREA' ||
            target.isContentEditable)
    ) {
        return;
    }

    if (event.key === 'ArrowRight') {
        event.preventDefault();
        nextSlide();
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        prevSlide();
    } else if (event.key === ' ' && target?.tagName !== 'BUTTON') {
        event.preventDefault();
        nextSlide();
    }
};

const handlePointerDown = (event: PointerEvent): void => {
    pointerStartX = event.clientX;
};

const handlePointerUp = (event: PointerEvent): void => {
    if (pointerStartX === null) return;
    const delta = event.clientX - pointerStartX;
    pointerStartX = null;

    if (Math.abs(delta) < 56) return;
    if (delta < 0) {
        nextSlide();
    } else {
        prevSlide();
    }
};

const copyHighlights = async (): Promise<void> => {
    if (!data.value) return;

    const lines = [
        `My ${data.value.year} LSI Wrap — ${data.value.persona.title}`,
        ...data.value.highlights.map(
            (item) => `• ${item.label}: ${item.value}`,
        ),
    ];

    try {
        await navigator.clipboard.writeText(lines.join('\n'));
        copied.value = true;
        if (copyTimer !== null) {
            window.clearTimeout(copyTimer);
        }
        copyTimer = window.setTimeout(() => {
            copied.value = false;
        }, 2200);
    } catch {
        copied.value = false;
    }
};

const formatScore = (score: number): string =>
    Number.isInteger(score) ? `${score}` : score.toFixed(1);

watch(
    () => props.open,
    (open) => {
        if (open) {
            void openDialog();
        } else if (dialogRef.value?.open && !isClosing.value) {
            void closeTopLayer(false);
        }
    },
    { immediate: true },
);

watch([() => props.open, currentSlide, data], ([open, slide, payload]) => {
    if (open && payload) {
        animateCountersForSlide(slide);
    } else if (!open) {
        cancelCounterAnimation();
        resetSummaryTilt();
    }
});

onMounted(() => {
    if (typeof window === 'undefined' || !window.matchMedia) return;
    reducedMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
    pointerQuery = window.matchMedia('(pointer: fine)');
    updateMotionPrefs();
    reducedMotionQuery.addEventListener?.('change', updateMotionPrefs);
    pointerQuery.addEventListener?.('change', updateMotionPrefs);
});

onBeforeUnmount(() => {
    cancelCounterAnimation();
    reducedMotionQuery?.removeEventListener?.('change', updateMotionPrefs);
    pointerQuery?.removeEventListener?.('change', updateMotionPrefs);
    if (copyTimer !== null) {
        window.clearTimeout(copyTimer);
    }
});
</script>

<template>
    <dialog
        ref="dialogRef"
        class="year-wrap-dialog m-auto w-[calc(100%-1.5rem)] max-w-[460px] overflow-visible rounded-[1.75rem] border-0 bg-transparent p-0 text-foreground"
        aria-labelledby="year-wrap-title"
        data-testid="year-wrap-modal"
        @cancel="handleNativeCancel"
        @click="handleBackdropPointer"
        @keydown="handleKeydown"
    >
        <div
            class="relative flex max-h-[min(88dvh,720px)] min-h-[540px] flex-col overflow-hidden rounded-[1.75rem] border border-border/70 bg-card/95 shadow-[0_32px_80px_-24px_rgba(15,23,42,0.45)] backdrop-blur-2xl dark:border-white/12 dark:bg-neutral-950/92 dark:shadow-[0_32px_90px_-20px_rgba(0,0,0,0.85)]"
            @pointerdown="handlePointerDown"
            @pointerup="handlePointerUp"
        >
            <!-- Subtle breathing ambient light wash tuned to the active slide -->
            <div
                class="wrap-ambient-wash pointer-events-none absolute -top-20 -left-16 h-80 w-[calc(100%+8rem)] rounded-full bg-gradient-to-b transition-colors duration-700"
                :class="accentGradientClass"
                aria-hidden="true"
            />

            <!-- Header: Segmented progress + Close button -->
            <header
                class="relative z-10 flex items-center gap-3 px-5 pt-4 pb-2"
            >
                <div
                    v-if="!loading && !error && data"
                    class="flex flex-1 items-center gap-1.5"
                    role="tablist"
                    aria-label="Wrap slides"
                >
                    <button
                        v-for="(slide, idx) in slides"
                        :key="slide"
                        type="button"
                        role="tab"
                        :aria-selected="idx === currentIndex"
                        :aria-label="`Go to slide ${idx + 1} of ${slides.length}`"
                        class="group flex h-5 flex-1 cursor-pointer items-center focus-visible:outline-none"
                        @click="goToSlide(idx)"
                    >
                        <span
                            class="block h-[3px] w-full overflow-hidden rounded-full bg-foreground/15 transition-colors group-hover:bg-foreground/25 dark:bg-white/18 dark:group-hover:bg-white/30"
                        >
                            <span
                                class="block h-full rounded-full bg-foreground transition-all duration-300 dark:bg-white"
                                :style="{
                                    width: idx <= currentIndex ? '100%' : '0%',
                                }"
                            />
                        </span>
                    </button>
                </div>
                <div v-else class="flex-1">
                    <span
                        class="text-[12px] font-medium tracking-wide text-muted-foreground"
                    >
                        {{ year }} Wrap
                    </span>
                </div>

                <span
                    v-if="!loading && !error && data"
                    class="shrink-0 font-mono text-[11px] font-medium text-muted-foreground tabular-nums"
                >
                    {{ currentIndex + 1 }}/{{ slides.length }}
                </span>

                <button
                    type="button"
                    data-testid="year-wrap-close"
                    class="-mr-2 flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-[colors,transform] hover:bg-foreground/8 hover:text-foreground focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none active:scale-[0.94] dark:hover:bg-white/10"
                    aria-label="Close 2026 Wrap"
                    @click="closeTopLayer(isLastSlide)"
                >
                    <X class="h-5 w-5" />
                </button>
            </header>

            <!-- Body -->
            <div
                class="relative z-10 flex flex-1 flex-col overflow-y-auto px-6 pt-3 pb-5"
            >
                <!-- Loading State -->
                <div
                    v-if="loading"
                    class="flex flex-1 flex-col items-center justify-center gap-4 text-center"
                    role="status"
                    aria-live="polite"
                >
                    <div
                        class="h-14 w-14 animate-pulse rounded-2xl bg-foreground/8 dark:bg-white/10"
                    />
                    <div class="space-y-2">
                        <h1
                            id="year-wrap-title"
                            class="text-[22px] font-semibold tracking-tight text-foreground"
                        >
                            Preparing your {{ year }} Wrap
                        </h1>
                        <p class="text-[14px] text-muted-foreground">
                            Gathering your milestones from the year…
                        </p>
                    </div>
                </div>

                <!-- Error State -->
                <div
                    v-else-if="error"
                    class="flex flex-1 flex-col items-center justify-center gap-4 text-center"
                >
                    <div
                        class="flex h-12 w-12 items-center justify-center rounded-2xl bg-destructive/10 text-destructive"
                    >
                        <RotateCcw class="h-5 w-5" />
                    </div>
                    <div class="space-y-1.5">
                        <h1
                            id="year-wrap-title"
                            class="text-[21px] font-semibold tracking-tight text-foreground"
                        >
                            Unable to load Wrap
                        </h1>
                        <p class="max-w-xs text-[14px] text-muted-foreground">
                            {{ error }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex h-10 cursor-pointer items-center justify-center gap-2 rounded-full bg-foreground px-5 text-[14px] font-medium text-background transition-opacity hover:opacity-90"
                        @click="fetchWrapData"
                    >
                        Try again
                    </button>
                </div>

                <!-- Slides -->
                <Transition
                    v-else-if="data"
                    :name="
                        direction === 'next'
                            ? 'wrap-slide-next'
                            : 'wrap-slide-prev'
                    "
                    mode="out-in"
                >
                    <!-- Cover -->
                    <section
                        v-if="currentSlide === 'cover'"
                        key="cover"
                        class="flex flex-1 flex-col justify-between py-2"
                        data-testid="year-wrap-slide-cover"
                    >
                        <div class="space-y-4">
                            <div
                                class="wrap-stagger-item inline-flex items-center gap-2 rounded-full border border-border/70 bg-background/70 px-3 py-1 text-[12px] font-medium text-foreground/85 backdrop-blur-sm dark:border-white/12 dark:bg-white/6"
                                style="--stagger: 0"
                            >
                                <Sparkles class="h-3.5 w-3.5 text-blue-500" />
                                <span>LSI · {{ data.year }} Wrap</span>
                            </div>

                            <div class="space-y-2.5 pt-2">
                                <h1
                                    id="year-wrap-title"
                                    class="text-[36px] leading-[1.06] font-semibold tracking-[-0.03em] text-foreground sm:text-[40px]"
                                >
                                    <span class="block overflow-hidden">
                                        <span
                                            class="wrap-line-reveal block"
                                            style="--line-idx: 0"
                                        >
                                            Your {{ data.year }},
                                        </span>
                                    </span>
                                    <span class="block overflow-hidden">
                                        <span
                                            class="wrap-line-reveal block"
                                            style="--line-idx: 1"
                                            :class="
                                                data.user.isPro
                                                    ? 'text-blue-600 dark:text-sky-400'
                                                    : 'text-foreground'
                                            "
                                        >
                                            {{ data.user.firstName }}.
                                        </span>
                                    </span>
                                </h1>
                                <p
                                    class="wrap-stagger-item max-w-[34ch] text-[15px] leading-relaxed text-muted-foreground"
                                    style="--stagger: 2"
                                >
                                    {{
                                        data.hasActivity
                                            ? `A quiet look back at what you built, learned, and finished across ${data.year}.`
                                            : `Welcome to LSI. You haven't logged activity in ${data.year} yet — here is your starting line.`
                                    }}
                                </p>
                            </div>
                        </div>

                        <div class="space-y-3 pt-8">
                            <div
                                class="wrap-stagger-item flex items-center justify-between gap-3 rounded-2xl border border-border/60 bg-background/65 px-4 py-3.5 backdrop-blur-sm dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 3"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                                    >
                                        {{ data.year }} Archetype
                                    </p>
                                    <p
                                        class="truncate text-[17px] font-semibold tracking-tight text-foreground"
                                    >
                                        {{ data.persona.title }}
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <ProBadge
                                        v-if="data.user.isPro"
                                        size="sm"
                                        data-testid="year-wrap-pro-badge"
                                    />
                                    <span
                                        v-else
                                        class="rounded-full bg-muted px-2.5 py-1 text-[11px] font-medium text-muted-foreground"
                                    >
                                        {{ data.user.roleLabel }}
                                    </span>
                                </div>
                            </div>

                            <p
                                v-if="data.user.joinedLabel"
                                class="text-center text-[12px] text-muted-foreground"
                            >
                                Member since {{ data.user.joinedLabel }}
                                <span v-if="data.user.proUnlockedInYear">
                                    · Unlocked LSI Pro in {{ data.year }}
                                </span>
                            </p>
                        </div>
                    </section>

                    <!-- Rhythm -->
                    <section
                        v-else-if="currentSlide === 'rhythm'"
                        key="rhythm"
                        class="flex flex-1 flex-col justify-between py-2"
                        data-testid="year-wrap-slide-rhythm"
                    >
                        <div class="space-y-2">
                            <div
                                class="inline-flex items-center gap-1.5 text-[12px] font-medium text-amber-600 dark:text-amber-400"
                            >
                                <CalendarDays class="h-3.5 w-3.5" />
                                <span>Your rhythm</span>
                            </div>
                            <h1
                                id="year-wrap-title"
                                class="text-[28px] leading-[1.12] font-semibold tracking-[-0.025em] text-foreground"
                            >
                                You showed up on
                                <span class="tabular-nums">{{
                                    displayNum(
                                        'activeDays',
                                        data.activity.activeDays,
                                    )
                                }}</span>
                                {{
                                    data.activity.activeDays === 1
                                        ? 'day'
                                        : 'days'
                                }}.
                            </h1>
                            <p class="text-[14px] text-muted-foreground">
                                <template v-if="data.activity.busiestMonth">
                                    {{ data.activity.busiestMonth.label }} was
                                    your peak month with
                                    <span
                                        class="font-medium text-foreground tabular-nums"
                                        >{{
                                            data.activity.busiestMonth.count
                                        }}</span
                                    >
                                    logged moments.
                                </template>
                                <template v-else>
                                    Every check-in adds up to lasting momentum.
                                </template>
                            </p>
                        </div>

                        <!-- 12-month minimal bar chart -->
                        <div
                            class="my-5 rounded-2xl border border-border/60 bg-background/60 p-4 dark:border-white/10 dark:bg-white/4"
                        >
                            <div
                                class="flex h-28 items-end justify-between gap-1.5"
                                role="img"
                                aria-label="Monthly activity distribution across 2026"
                            >
                                <div
                                    v-for="(item, barIdx) in data.activity
                                        .monthlyBreakdown"
                                    :key="item.month"
                                    class="flex flex-1 flex-col items-center justify-end gap-1.5"
                                >
                                    <div
                                        class="wrap-bar-grow w-full rounded-t-md"
                                        :class="
                                            item.count > 0 &&
                                            data.activity.busiestMonth?.label
                                                .toLowerCase()
                                                .startsWith(
                                                    item.month.toLowerCase(),
                                                )
                                                ? 'bg-amber-500 dark:bg-amber-400'
                                                : item.count > 0
                                                  ? 'bg-foreground/70 dark:bg-white/70'
                                                  : 'bg-foreground/10 dark:bg-white/10'
                                        "
                                        :style="{
                                            height:
                                                item.count > 0
                                                    ? `${Math.max(12, Math.round((item.count / maxMonthlyCount) * 88))}px`
                                                    : '6px',
                                            '--bar-idx': barIdx,
                                        }"
                                        :title="`${item.month}: ${item.count}`"
                                    />
                                    <span
                                        class="text-[9.5px] font-medium text-muted-foreground"
                                    >
                                        {{ item.month.slice(0, 1) }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5">
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-3.5 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 1"
                            >
                                <div
                                    class="flex items-center gap-1.5 text-[11.5px] text-muted-foreground"
                                >
                                    <Flame class="h-3.5 w-3.5 text-amber-500" />
                                    <span>Longest streak</span>
                                </div>
                                <p
                                    class="mt-1 text-[24px] font-semibold tracking-tight text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'longestStreak',
                                            data.activity.longestStreak,
                                        )
                                    }}d
                                </p>
                            </div>

                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-3.5 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 2"
                            >
                                <div
                                    class="flex items-center gap-1.5 text-[11.5px] text-muted-foreground"
                                >
                                    <Clock class="h-3.5 w-3.5 text-blue-500" />
                                    <span>Peak focus</span>
                                </div>
                                <p
                                    class="mt-1 text-[17px] leading-tight font-semibold tracking-tight text-foreground"
                                >
                                    {{
                                        data.activity.peakTimeOfDay?.label ??
                                        'Steady Pace'
                                    }}
                                </p>
                                <p
                                    v-if="data.activity.peakTimeOfDay"
                                    class="text-[11px] text-muted-foreground"
                                >
                                    {{ data.activity.peakTimeOfDay.window }}
                                </p>
                            </div>
                        </div>
                    </section>

                    <!-- Learning & Certificates -->
                    <section
                        v-else-if="currentSlide === 'learning'"
                        key="learning"
                        class="flex flex-1 flex-col justify-between py-2"
                        data-testid="year-wrap-slide-learning"
                    >
                        <div class="space-y-2">
                            <div
                                class="inline-flex items-center gap-1.5 text-[12px] font-medium text-blue-600 dark:text-sky-400"
                            >
                                <BookOpen class="h-3.5 w-3.5" />
                                <span>Courses & Mastery</span>
                            </div>
                            <h1
                                id="year-wrap-title"
                                class="text-[28px] leading-[1.12] font-semibold tracking-[-0.025em] text-foreground"
                            >
                                <template
                                    v-if="
                                        data.learning.lessonsCompleted === 0 &&
                                        data.learning.certificatesEarned > 0
                                    "
                                >
                                    <span class="tabular-nums">{{
                                        displayNum(
                                            'certificatesEarned',
                                            data.learning.certificatesEarned,
                                        )
                                    }}</span>
                                    {{
                                        data.learning.certificatesEarned === 1
                                            ? 'certificate'
                                            : 'certificates'
                                    }}
                                    earned.
                                </template>
                                <template v-else>
                                    <span class="tabular-nums">{{
                                        displayNum(
                                            'lessonsCompleted',
                                            data.learning.lessonsCompleted,
                                        )
                                    }}</span>
                                    {{
                                        data.learning.lessonsCompleted === 1
                                            ? 'lesson'
                                            : 'lessons'
                                    }}
                                    completed.
                                </template>
                            </h1>
                            <p class="text-[14px] text-muted-foreground">
                                <template
                                    v-if="
                                        data.learning.lessonsCompleted === 0 &&
                                        data.learning.certificatesEarned > 0
                                    "
                                >
                                    Verified mastery unlocked in
                                    {{ data.year }}.
                                </template>
                                <template v-else>
                                    Across
                                    <span
                                        class="font-medium text-foreground tabular-nums"
                                        >{{
                                            data.learning.coursesTouched
                                        }}</span
                                    >
                                    {{
                                        data.learning.coursesTouched === 1
                                            ? 'course'
                                            : 'courses'
                                    }}
                                    in {{ data.year }}.
                                </template>
                            </p>
                        </div>

                        <div class="space-y-3 py-4">
                            <div
                                v-if="data.learning.topCourseName"
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 1"
                            >
                                <p
                                    class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                                >
                                    Top course
                                </p>
                                <p
                                    class="mt-1 text-[18px] font-semibold tracking-tight text-foreground"
                                >
                                    {{ data.learning.topCourseName }}
                                </p>
                            </div>

                            <div
                                v-if="data.learning.certificatesEarned > 0"
                                class="wrap-stagger-item rounded-2xl border border-blue-500/25 bg-blue-500/8 p-4 dark:border-sky-400/25 dark:bg-sky-400/10"
                                style="--stagger: 2"
                            >
                                <div
                                    class="flex items-center gap-2 text-blue-700 dark:text-sky-300"
                                >
                                    <Award class="h-4 w-4 shrink-0" />
                                    <span class="text-[13px] font-semibold">
                                        {{ data.learning.certificatesEarned }}
                                        {{
                                            data.learning.certificatesEarned ===
                                            1
                                                ? 'verified certificate'
                                                : 'verified certificates'
                                        }}
                                        earned
                                    </span>
                                </div>
                                <ul
                                    v-if="
                                        data.learning.certificateTitles.length >
                                        0
                                    "
                                    class="mt-2 space-y-1 text-[13px] text-foreground/85"
                                >
                                    <li
                                        v-for="title in data.learning
                                            .certificateTitles"
                                        :key="title"
                                        class="truncate"
                                    >
                                        {{ title }}
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <div
                            v-if="data.gamification.xpEarned > 0"
                            class="wrap-stagger-item flex items-center justify-between rounded-2xl border border-border/60 bg-background/65 px-4 py-3 dark:border-white/10 dark:bg-white/5"
                            style="--stagger: 3"
                        >
                            <div
                                class="flex items-center gap-2 text-[13px] text-muted-foreground"
                            >
                                <Trophy class="h-4 w-4 text-amber-500" />
                                <span>XP gained in {{ data.year }}</span>
                            </div>
                            <span
                                class="text-[18px] font-semibold text-foreground tabular-nums"
                            >
                                +{{
                                    displayNum(
                                        'xpEarned',
                                        data.gamification.xpEarned,
                                    )
                                }}
                            </span>
                        </div>
                    </section>

                    <!-- Assessments -->
                    <section
                        v-else-if="currentSlide === 'assessments'"
                        key="assessments"
                        class="flex flex-1 flex-col justify-between py-2"
                        data-testid="year-wrap-slide-assessments"
                    >
                        <div class="space-y-2">
                            <div
                                class="inline-flex items-center gap-1.5 text-[12px] font-medium text-emerald-600 dark:text-emerald-400"
                            >
                                <GraduationCap class="h-3.5 w-3.5" />
                                <span>Exams & Assignments</span>
                            </div>
                            <h1
                                id="year-wrap-title"
                                class="text-[28px] leading-[1.12] font-semibold tracking-[-0.025em] text-foreground"
                            >
                                <span class="tabular-nums">{{
                                    displayNum(
                                        'examsTaken',
                                        data.assessments.examsTaken,
                                    )
                                }}</span>
                                {{
                                    data.assessments.examsTaken === 1
                                        ? 'exam'
                                        : 'exams'
                                }}
                                completed.
                            </h1>
                            <p class="text-[14px] text-muted-foreground">
                                Plus
                                <span
                                    class="font-medium text-foreground tabular-nums"
                                    >{{
                                        displayNum(
                                            'assignmentsSubmitted',
                                            data.assessments
                                                .assignmentsSubmitted,
                                        )
                                    }}</span
                                >
                                {{
                                    data.assessments.assignmentsSubmitted === 1
                                        ? 'assignment'
                                        : 'assignments'
                                }}
                                turned in.
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 py-6">
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 1"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Average score
                                </p>
                                <p
                                    class="mt-1 text-[30px] font-semibold tracking-tight text-foreground tabular-nums"
                                >
                                    {{
                                        data.assessments.averageScore !== null
                                            ? formatScore(
                                                  data.assessments.averageScore,
                                              )
                                            : '—'
                                    }}
                                </p>
                            </div>

                            <div
                                class="wrap-stagger-item rounded-2xl border border-emerald-500/25 bg-emerald-500/8 p-4 dark:border-emerald-400/25 dark:bg-emerald-400/10"
                                style="--stagger: 2"
                            >
                                <p
                                    class="text-[11.5px] text-emerald-700 dark:text-emerald-300"
                                >
                                    Highest score
                                </p>
                                <p
                                    class="mt-1 text-[30px] font-semibold tracking-tight text-foreground tabular-nums"
                                >
                                    {{
                                        data.assessments.highestScore
                                            ? formatScore(
                                                  data.assessments.highestScore
                                                      .score,
                                              )
                                            : '—'
                                    }}
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="data.assessments.highestScore"
                            class="rounded-2xl border border-border/60 bg-background/65 px-4 py-3 dark:border-white/10 dark:bg-white/5"
                        >
                            <p
                                class="text-[11px] font-medium tracking-wider text-muted-foreground uppercase"
                            >
                                Standout exam
                            </p>
                            <p
                                class="mt-0.5 truncate text-[15px] font-semibold text-foreground"
                            >
                                {{ data.assessments.highestScore.examTitle }}
                            </p>
                        </div>
                    </section>

                    <!-- Study & Recall -->
                    <section
                        v-else-if="currentSlide === 'study'"
                        key="study"
                        class="flex flex-1 flex-col justify-between py-2"
                        data-testid="year-wrap-slide-study"
                    >
                        <div class="space-y-2">
                            <div
                                class="inline-flex items-center gap-1.5 text-[12px] font-medium text-violet-600 dark:text-violet-400"
                            >
                                <Brain class="h-3.5 w-3.5" />
                                <span>Memory & Practice</span>
                            </div>
                            <h1
                                id="year-wrap-title"
                                class="text-[28px] leading-[1.12] font-semibold tracking-[-0.025em] text-foreground"
                            >
                                <span class="tabular-nums">{{
                                    displayNum(
                                        'cardsReviewed',
                                        data.study.cardsReviewed,
                                    )
                                }}</span>
                                cards reviewed.
                            </h1>
                            <p class="text-[14px] text-muted-foreground">
                                About
                                <span
                                    class="font-medium text-foreground tabular-nums"
                                    >{{
                                        displayNum(
                                            'studyMinutes',
                                            data.study.studyMinutes,
                                        )
                                    }}
                                    min</span
                                >
                                invested in active recall.
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 py-6">
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 1"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Sessions done
                                </p>
                                <p
                                    class="mt-1 text-[30px] font-semibold tracking-tight text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'studySessionsCompleted',
                                            data.study.studySessionsCompleted,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="wrap-stagger-item rounded-2xl border border-violet-500/25 bg-violet-500/8 p-4 dark:border-violet-400/25 dark:bg-violet-400/10"
                                style="--stagger: 2"
                            >
                                <p
                                    class="text-[11.5px] text-violet-700 dark:text-violet-300"
                                >
                                    Accuracy
                                </p>
                                <p
                                    class="mt-1 text-[30px] font-semibold tracking-tight text-foreground tabular-nums"
                                >
                                    {{
                                        data.study.accuracyRate !== null
                                            ? `${data.study.accuracyRate}%`
                                            : '—'
                                    }}
                                </p>
                            </div>
                        </div>

                        <p class="text-[13px] text-muted-foreground">
                            Every spaced repetition session locks concepts
                            deeper into memory.
                        </p>
                    </section>

                    <!-- Educator Impact -->
                    <section
                        v-else-if="currentSlide === 'educator'"
                        key="educator"
                        class="flex flex-1 flex-col justify-between py-2"
                        data-testid="year-wrap-slide-educator"
                    >
                        <div class="space-y-2">
                            <div
                                class="inline-flex items-center gap-1.5 text-[12px] font-medium text-indigo-600 dark:text-indigo-400"
                            >
                                <Users class="h-3.5 w-3.5" />
                                <span>Educator Impact</span>
                            </div>
                            <h1
                                id="year-wrap-title"
                                class="text-[28px] leading-[1.12] font-semibold tracking-[-0.025em] text-foreground"
                            >
                                You guided
                                <span class="tabular-nums">{{
                                    displayNum(
                                        'studentsReached',
                                        data.educator.studentsReached,
                                    )
                                }}</span>
                                {{
                                    data.educator.studentsReached === 1
                                        ? 'student'
                                        : 'students'
                                }}.
                            </h1>
                            <p class="text-[14px] text-muted-foreground">
                                Thank you for teaching and supporting learners
                                throughout {{ data.year }}.
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 py-6">
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 1"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Exams created
                                </p>
                                <p
                                    class="mt-1 text-[28px] font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'examsCreated',
                                            data.educator.examsCreated,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 2"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Assignments
                                </p>
                                <p
                                    class="mt-1 text-[28px] font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'assignmentsCreated',
                                            data.educator.assignmentsCreated,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 3"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Submissions graded
                                </p>
                                <p
                                    class="mt-1 text-[28px] font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'submissionsGraded',
                                            data.educator.submissionsGraded,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 4"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Grades recorded
                                </p>
                                <p
                                    class="mt-1 text-[28px] font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'gradesRecorded',
                                            data.educator.gradesRecorded,
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                    </section>

                    <!-- Community & Echo AI -->
                    <section
                        v-else-if="currentSlide === 'community'"
                        key="community"
                        class="flex flex-1 flex-col justify-between py-2"
                        data-testid="year-wrap-slide-community"
                    >
                        <div class="space-y-2">
                            <div
                                class="inline-flex items-center gap-1.5 text-[12px] font-medium text-rose-600 dark:text-rose-400"
                            >
                                <MessageSquare class="h-3.5 w-3.5" />
                                <span>Community & Echo AI</span>
                            </div>
                            <h1
                                id="year-wrap-title"
                                class="text-[28px] leading-[1.12] font-semibold tracking-[-0.025em] text-foreground"
                            >
                                Learned out loud.
                            </h1>
                            <p class="text-[14px] text-muted-foreground">
                                Conversations, shared ideas, and curiosity
                                across LSI in {{ data.year }}.
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 py-6">
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 1"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Posts shared
                                </p>
                                <p
                                    class="mt-1 text-[28px] font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'postsCount',
                                            data.community.postsCount,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 2"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Comments
                                </p>
                                <p
                                    class="mt-1 text-[28px] font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'commentsCount',
                                            data.community.commentsCount,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 3"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Echo AI chats
                                </p>
                                <p
                                    class="mt-1 text-[28px] font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'aiChatsCount',
                                            data.community.aiChatsCount,
                                        )
                                    }}
                                </p>
                            </div>
                            <div
                                class="wrap-stagger-item rounded-2xl border border-border/60 bg-background/65 p-4 dark:border-white/10 dark:bg-white/5"
                                style="--stagger: 4"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    Prompts sent
                                </p>
                                <p
                                    class="mt-1 text-[28px] font-semibold text-foreground tabular-nums"
                                >
                                    {{
                                        displayNum(
                                            'aiMessagesCount',
                                            data.community.aiMessagesCount,
                                        )
                                    }}
                                </p>
                            </div>
                        </div>
                    </section>

                    <!-- Summary -->
                    <section
                        v-else
                        key="summary"
                        class="flex flex-1 flex-col justify-between py-2"
                        data-testid="year-wrap-slide-summary"
                    >
                        <div class="space-y-3">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <span
                                    class="text-[12px] font-medium tracking-wider text-muted-foreground uppercase"
                                >
                                    {{ data.year }} Wrap Summary
                                </span>
                                <ProBadge v-if="data.user.isPro" size="sm" />
                            </div>

                            <div>
                                <h1
                                    id="year-wrap-title"
                                    class="text-[29px] leading-[1.1] font-semibold tracking-[-0.025em] text-foreground"
                                >
                                    {{ data.persona.title }}
                                </h1>
                                <p
                                    class="mt-1.5 text-[14px] leading-relaxed text-muted-foreground"
                                >
                                    {{ data.persona.subtitle }}
                                </p>
                            </div>
                        </div>

                        <div
                            v-if="data.highlights.length > 0"
                            class="wrap-summary-deck my-4 grid grid-cols-2 gap-2.5 rounded-2xl"
                            :class="summaryTilt.active && 'is-tilting'"
                            :style="summaryTiltStyle"
                            @pointermove="handleSummaryPointerMove"
                            @pointerleave="resetSummaryTilt"
                        >
                            <div
                                v-for="(item, idx) in data.highlights"
                                :key="item.label"
                                class="wrap-stagger-item wrap-tilt-tile relative overflow-hidden rounded-2xl border border-border/60 bg-background/70 p-3.5 dark:border-white/10 dark:bg-white/5"
                                :class="
                                    data.highlights.length === 1 && 'col-span-2'
                                "
                                :style="{ '--stagger': idx + 1 }"
                            >
                                <p class="text-[11.5px] text-muted-foreground">
                                    {{ item.label }}
                                </p>
                                <p
                                    class="mt-0.5 text-[24px] font-semibold tracking-tight text-foreground tabular-nums"
                                >
                                    {{ item.value }}
                                </p>
                            </div>
                        </div>
                        <div
                            v-else
                            class="my-4 rounded-2xl border border-border/60 bg-background/70 p-4 text-[14px] leading-relaxed text-muted-foreground dark:border-white/10 dark:bg-white/5"
                        >
                            Open a course, review flashcards, or join a class
                            section to start building your 2027 story.
                        </div>

                        <div class="space-y-2.5 pt-2">
                            <div
                                v-if="data.gamification.badgesEarned > 0"
                                class="flex items-center gap-2 rounded-xl bg-foreground/5 px-3 py-2 text-[12.5px] text-foreground/85 dark:bg-white/6"
                            >
                                <Award class="h-4 w-4 shrink-0 text-blue-500" />
                                <span class="truncate">
                                    {{ data.gamification.badgesEarned }}
                                    {{
                                        data.gamification.badgesEarned === 1
                                            ? 'badge'
                                            : 'badges'
                                    }}
                                    unlocked
                                    <template
                                        v-if="
                                            data.gamification.badgeNames
                                                .length > 0
                                        "
                                    >
                                        ·
                                        {{
                                            data.gamification.badgeNames.join(
                                                ', ',
                                            )
                                        }}
                                    </template>
                                </span>
                            </div>

                            <button
                                v-if="data.highlights.length > 0"
                                type="button"
                                data-testid="year-wrap-copy"
                                class="flex h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-full border border-border/80 bg-background/80 text-[14px] font-medium text-foreground transition-[colors,transform] hover:bg-muted focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none active:scale-[0.98] dark:border-white/14 dark:bg-white/6 dark:hover:bg-white/12"
                                @click="copyHighlights"
                            >
                                <Check
                                    v-if="copied"
                                    class="h-4 w-4 text-emerald-500"
                                />
                                <Copy v-else class="h-4 w-4" />
                                <span>{{
                                    copied ? 'Copied' : 'Copy Highlights'
                                }}</span>
                            </button>
                        </div>
                    </section>
                </Transition>
            </div>

            <!-- Footer Navigation -->
            <footer
                v-if="!loading && !error && data"
                class="relative z-10 flex items-center justify-between gap-3 border-t border-border/50 px-5 py-3.5 dark:border-white/10"
            >
                <button
                    type="button"
                    data-testid="year-wrap-prev"
                    :disabled="isFirstSlide"
                    class="inline-flex h-11 items-center gap-1 rounded-full px-3 text-[14px] font-medium text-muted-foreground transition-[colors,transform] hover:bg-foreground/6 hover:text-foreground active:scale-[0.97] disabled:pointer-events-none disabled:opacity-30 dark:hover:bg-white/10"
                    :class="!isFirstSlide && 'cursor-pointer'"
                    @click="prevSlide"
                >
                    <ChevronLeft class="h-4 w-4" />
                    <span>Back</span>
                </button>

                <button
                    type="button"
                    data-testid="year-wrap-next"
                    class="inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full bg-foreground px-5 text-[14px] font-semibold text-background transition-[opacity,transform] hover:opacity-90 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97] dark:bg-white dark:text-neutral-950"
                    @click="nextSlide"
                >
                    <span>{{
                        isLastSlide ? 'Continue to Dashboard' : 'Next'
                    }}</span>
                    <ChevronRight v-if="!isLastSlide" class="h-4 w-4" />
                </button>
            </footer>
        </div>
    </dialog>
</template>

<style>
dialog.year-wrap-dialog:modal {
    overscroll-behavior: contain;
}

dialog.year-wrap-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
    background-color: rgb(15 23 42 / 0);
    backdrop-filter: blur(0px);
    transition-property: background-color, backdrop-filter, display, overlay;
    transition-duration: 0.28s;
    transition-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
    transition-behavior: allow-discrete;
}

dialog.year-wrap-dialog {
    opacity: 0;
    transition-property: opacity, transform, display, overlay;
    transition-duration: 0.28s;
    transition-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
    transition-behavior: allow-discrete;
}

@media (prefers-reduced-motion: no-preference) {
    dialog.year-wrap-dialog {
        transform: translateY(14px) scale(0.96);
    }
}

dialog.year-wrap-dialog[open]:where(:not([data-closing])) {
    opacity: 1;

    @starting-style {
        opacity: 0;
    }

    @media (prefers-reduced-motion: no-preference) {
        transform: translateY(0) scale(1);

        @starting-style {
            transform: translateY(14px) scale(0.96);
        }
    }
}

dialog.year-wrap-dialog[open]:where(:not([data-closing]))::backdrop {
    background-color: rgb(15 23 42 / 0.56);
    backdrop-filter: blur(10px);

    @starting-style {
        background-color: rgb(15 23 42 / 0);
        backdrop-filter: blur(0px);
    }
}

@media (prefers-reduced-motion: reduce) {
    dialog.year-wrap-dialog,
    dialog.year-wrap-dialog::backdrop {
        transition-duration: 0.1s;
    }
}

.wrap-ambient-wash {
    opacity: 0.9;
    will-change: transform;
}

@media (prefers-reduced-motion: no-preference) {
    .wrap-ambient-wash {
        animation: wrap-ambient-drift 16s ease-in-out infinite alternate;
    }

    .wrap-line-reveal {
        animation: wrap-line-up 0.36s cubic-bezier(0.22, 1, 0.36, 1) both;
        animation-delay: calc(var(--line-idx, 0) * 65ms);
    }

    .wrap-stagger-item {
        animation: wrap-fade-up 0.3s cubic-bezier(0.22, 1, 0.36, 1) both;
        animation-delay: calc(var(--stagger, 0) * 48ms);
    }

    .wrap-bar-grow {
        transform-origin: bottom;
        animation: wrap-bar-scale 0.42s cubic-bezier(0.22, 1, 0.36, 1) both;
        animation-delay: calc(var(--bar-idx, 0) * 22ms);
    }
}

.wrap-summary-deck {
    transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    transform-style: preserve-3d;
}

.wrap-summary-deck.is-tilting {
    transition-duration: 0.08s;
}

.wrap-summary-deck.is-tilting .wrap-tilt-tile::after {
    content: '';
    position: absolute;
    inset: 0;
    pointer-events: none;
    background: radial-gradient(
        circle at var(--glare-x, 50%) var(--glare-y, 50%),
        rgb(255 255 255 / 0.24),
        transparent 62%
    );
    opacity: 0.5;
}

:is(.dark) .wrap-summary-deck.is-tilting .wrap-tilt-tile::after {
    background: radial-gradient(
        circle at var(--glare-x, 50%) var(--glare-y, 50%),
        rgb(255 255 255 / 0.08),
        transparent 62%
    );
    opacity: 1;
}

@keyframes wrap-ambient-drift {
    from {
        transform: translate3d(-2%, -2%, 0) scale(1);
    }
    to {
        transform: translate3d(2%, 3%, 0) scale(1.04);
    }
}

@keyframes wrap-line-up {
    from {
        opacity: 0;
        transform: translate3d(0, 100%, 0);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0);
    }
}

@keyframes wrap-fade-up {
    from {
        opacity: 0;
        transform: translate3d(0, 8px, 0);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0);
    }
}

@keyframes wrap-bar-scale {
    from {
        opacity: 0.25;
        transform: scaleY(0);
    }
    to {
        opacity: 1;
        transform: scaleY(1);
    }
}

.wrap-slide-next-enter-active,
.wrap-slide-prev-enter-active {
    transition:
        opacity 0.24s cubic-bezier(0.22, 1, 0.36, 1),
        transform 0.24s cubic-bezier(0.22, 1, 0.36, 1);
}

.wrap-slide-next-leave-active,
.wrap-slide-prev-leave-active {
    transition:
        opacity 0.16s cubic-bezier(0.22, 1, 0.36, 1),
        transform 0.16s cubic-bezier(0.22, 1, 0.36, 1);
}

.wrap-slide-next-enter-from {
    opacity: 0;
    transform: translate3d(14px, 0, 0) scale(0.99);
}

.wrap-slide-next-leave-to {
    opacity: 0;
    transform: translate3d(-10px, 0, 0) scale(0.985);
}

.wrap-slide-prev-enter-from {
    opacity: 0;
    transform: translate3d(-14px, 0, 0) scale(0.99);
}

.wrap-slide-prev-leave-to {
    opacity: 0;
    transform: translate3d(10px, 0, 0) scale(0.985);
}

@media (prefers-reduced-motion: reduce) {
    .wrap-slide-next-enter-active,
    .wrap-slide-next-leave-active,
    .wrap-slide-prev-enter-active,
    .wrap-slide-prev-leave-active {
        transition-duration: 0.1s;
    }

    .wrap-slide-next-enter-from,
    .wrap-slide-next-leave-to,
    .wrap-slide-prev-enter-from,
    .wrap-slide-prev-leave-to {
        transform: none;
    }
}
</style>
