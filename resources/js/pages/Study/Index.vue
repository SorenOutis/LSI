<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    CheckCircle2,
    Clock,
    Compass,
    Flame,
    GraduationCap,
    Layers,
    Play,
    Search,
    Sparkles,
    X,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import FoxCompanion from '@/components/FoxCompanion.vue';
import StudentV2WelcomeModal from '@/components/onboarding/StudentV2WelcomeModal.vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    getTourStatus,
    resetTourStatus,
    setTourStatus,
} from '@/lib/onboarding';
import type { TourStep } from '@/lib/onboarding';
import { dashboard } from '@/routes';
import { show as courseShow } from '@/routes/courses';
import {
    index as studyIndex,
    session as studySession,
    show as studyShow,
    start as studyStart,
} from '@/routes/study';
import { start as studyLearnStart } from '@/routes/study/learn';
import type { BreadcrumbItem } from '@/types';

interface Deck {
    id: number;
    title: string;
    slug?: string;
    description?: string | null;
    subject?: string | null;
    estimated_minutes?: number;
    category?: { id: number; name: string; slug: string } | null;
    cards_count: number;
    practice_count?: number;
    due_count: number;
    new_count: number;
    available_count: number;
    daily_limit_reached: boolean;
    active_session_id: number | null;
}

interface Course {
    id: number;
    name: string;
    description?: string | null;
    cover_photo?: string | null;
    totalLessons: number;
    completedLessons: number;
    progress: number;
    xpEarned?: number;
    modulesCount?: number;
    estimatedMinutes?: number;
    nextLesson?: { id: number; title: string; url: string } | null;
}

interface ResumeCourse {
    course: { id: number; name: string };
    lesson: { id: number; title: string; url: string };
    item: { title: string; type_label: string } | null;
    completed_lessons: number;
    total_lessons: number;
}

interface ForecastDay {
    label: string;
    date: string;
    count: number;
}

interface StudyCategory {
    id: number;
    name: string;
    slug: string;
    decks_count: number;
}

const props = withDefaults(
    defineProps<{
        courses: Course[];
        resume?: ResumeCourse | null;
        decks: Deck[];
        subjects?: string[];
        categories?: StudyCategory[];
        filters?: { search: string; subject: string; category: string };
        totals: { decks: number; due: number; new: number; limited: boolean };
        forecast?: ForecastDay[];
        mastery?: {
            total: number;
            seen: number;
            mastered: number;
            percent: number;
        };
        streak?: number;
    }>(),
    {
        resume: null,
        subjects: () => [],
        categories: () => [],
        filters: () => ({ search: '', subject: '', category: '' }),
        forecast: () => [],
        mastery: () => ({ total: 0, seen: 0, mastered: 0, percent: 0 }),
        streak: 0,
    },
);

const page = usePage();
const showWelcomeShowcase = ref(false);
const studyTourRef = ref<InstanceType<typeof OnboardingTour> | null>(null);

const searchQuery = ref(props.filters?.search ?? '');
const selectedCategory = ref(props.filters?.category ?? '');

const studyTourSteps: TourStep[] = [
    {
        id: 'study-welcome',
        title: '1. Start in Study Hub',
        body: 'Follow structured courses and review flashcards a few minutes a day so knowledge sticks before exams.',
        visual: {
            kind: 'study-hub',
            image: '/images/onboarding/study-hub.png',
        },
    },
    {
        id: 'study-today',
        target: 'study-today',
        title: '2. Start with what is due',
        body: 'Your reviews come first. Once they are clear, learn a few new cards while they are fresh.',
        visual: {
            kind: 'study-hub',
            image: '/images/onboarding/study-deck.png',
        },
    },
    {
        id: 'study-decks',
        target: 'study-decks',
        title: '3. Start with any deck',
        body: 'Every deck holds review cards and a practice drill. Pick one to jump straight in or explore its full path.',
        visual: {
            kind: 'practice-drill',
            image: '/images/onboarding/study-practice.png',
        },
    },
];

const tourReplayInit =
    typeof window !== 'undefined' &&
    new URLSearchParams(window.location.search).get('tour') === 'replay';
const studyWelcomeReplayInit =
    typeof window !== 'undefined' &&
    new URLSearchParams(window.location.search).get('welcome') === 'replay';

const studyWelcomePending = ref(
    typeof window !== 'undefined' &&
        !tourReplayInit &&
        (studyWelcomeReplayInit ||
            getTourStatus(
                'study-welcome',
                page.props.auth.user?.public_id ?? '',
                page.props.onboarding,
            ) === null),
);

const resolveStudyWelcome = (status: 'done' | 'skipped'): void => {
    showWelcomeShowcase.value = false;
    studyWelcomePending.value = false;
    setTourStatus(
        'study-welcome',
        status,
        page.props.auth.user?.public_id ?? '',
    );
};

const replayStudyTour = (): void => {
    resetTourStatus('study', page.props.auth.user?.public_id ?? '');
    studyTourRef.value?.begin();
};

onMounted(() => {
    if (typeof window === 'undefined') return;

    if (tourReplayInit) {
        const params = new URLSearchParams(window.location.search);
        params.delete('tour');
        const query = params.toString();
        window.history.replaceState(
            null,
            '',
            window.location.pathname +
                (query ? '?' + query : '') +
                window.location.hash,
        );
        replayStudyTour();
        return;
    }

    if (studyWelcomeReplayInit) {
        const params = new URLSearchParams(window.location.search);
        params.delete('welcome');
        const query = params.toString();
        window.history.replaceState(
            null,
            '',
            window.location.pathname +
                (query ? '?' + query : '') +
                window.location.hash,
        );
        resetTourStatus('study-welcome', page.props.auth.user?.public_id ?? '');
    }

    if (studyWelcomePending.value) {
        showWelcomeShowcase.value = true;
    }
});

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex() },
];

const hasDecks = computed(() => props.decks.length > 0);

const focusDeck = computed<Deck | null>(
    () =>
        props.decks.find((deck) => deck.due_count > 0) ??
        props.decks.find((deck) => deck.active_session_id !== null) ??
        props.decks.find((deck) => deck.new_count > 0) ??
        props.decks[0] ??
        null,
);

const todayTitle = computed((): string => {
    if (props.totals.due > 0) {
        return props.totals.due === 1
            ? '1 card due today'
            : props.totals.due + ' cards due today';
    }

    if (props.totals.new > 0) {
        return props.totals.new === 1
            ? '1 new card ready'
            : props.totals.new + ' new cards ready';
    }

    return 'All caught up';
});

const todayDetail = computed((): string => {
    if (props.totals.due > 0) {
        return 'Clear your spaced-repetition queue first. Tough cards return sooner.';
    }

    if (props.totals.new > 0) {
        return 'No overdue reviews. Learn a few fresh cards to grow your mastery.';
    }

    return 'Nothing due right now. Try a practice drill or continue a course path.';
});

const RING_RADIUS = 25;
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS;

const resumePercent = computed(() => {
    if (!props.resume || props.resume.total_lessons <= 0) return 0;

    return Math.min(
        100,
        Math.round(
            (props.resume.completed_lessons / props.resume.total_lessons) * 100,
        ),
    );
});

const resumeRingOffset = computed(
    () => RING_CIRCUMFERENCE * (1 - resumePercent.value / 100),
);

const maxForecastCount = computed(() =>
    Math.max(1, ...props.forecast.map((day) => day.count)),
);

const filterChips = computed(() => {
    if (props.categories.length > 0) {
        return props.categories.map((cat) => ({
            key: cat.slug,
            label: cat.name,
            count: cat.decks_count,
        }));
    }

    return props.subjects.map((subject) => ({
        key: `subject:${subject}`,
        label: subject,
        count: props.decks.filter((deck) => deck.subject === subject).length,
    }));
});

const filteredDecks = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();
    const filter = selectedCategory.value;

    return props.decks.filter((deck) => {
        if (filter !== '') {
            if (filter.startsWith('subject:')) {
                if (deck.subject !== filter.slice(8)) return false;
            } else if (deck.category?.slug !== filter) {
                return false;
            }
        }

        if (query === '') return true;

        return [
            deck.title,
            deck.description ?? '',
            deck.subject ?? '',
            deck.category?.name ?? '',
        ]
            .join(' ')
            .toLowerCase()
            .includes(query);
    });
});

const hasActiveFilters = computed(
    () => searchQuery.value.trim() !== '' || selectedCategory.value !== '',
);

const clearFilters = (): void => {
    searchQuery.value = '';
    selectedCategory.value = '';
};

const deckMeta = (deck: Deck): string => {
    const parts: string[] = [
        deck.cards_count === 1 ? '1 card' : deck.cards_count + ' cards',
    ];

    if (deck.estimated_minutes && deck.estimated_minutes > 0) {
        parts.push(`≈ ${deck.estimated_minutes} min`);
    }

    if (deck.due_count > 0) {
        parts.push(deck.due_count + ' due');
    } else if (deck.new_count > 0) {
        parts.push(deck.new_count + ' new');
    } else if (deck.daily_limit_reached) {
        parts.push('Daily limit reached');
    } else {
        parts.push('All caught up');
    }

    return parts.join(' · ');
};

const courseActionLabel = (course: Course): string => {
    if (course.progress >= 100) return 'Review course';
    if (course.progress > 0) return 'Continue';
    return 'Start course';
};

const coursePrimaryHref = (course: Course): string => {
    if (course.progress < 100 && course.nextLesson?.url) {
        return course.nextLesson.url;
    }

    return courseShow(course.id).url;
};

const courseInitials = (name: string): string =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase() ?? '')
        .join('') || 'C';
</script>

<template>
    <Head title="Study" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="mx-auto w-full max-w-6xl space-y-8">
                <!-- Header -->
                <header
                    class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between"
                >
                    <div class="flex min-w-0 items-start gap-2.5 sm:gap-3.5">
                        <FoxCompanion
                            mascot="library"
                            :size="76"
                            compact
                            :initially-open="false"
                            message="Ready for your next step?"
                            class="mt-0.5 shrink-0"
                        />
                        <div class="min-w-0 pt-1">
                            <p
                                class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Learning Hub
                            </p>
                            <h1
                                class="mt-0.5 text-3xl font-semibold tracking-tight sm:text-4xl"
                            >
                                Study
                            </h1>
                            <p
                                class="mt-1.5 max-w-xl text-sm leading-6 text-muted-foreground"
                            >
                                Structured learning paths, spaced flashcards,
                                and practice drills that build lasting mastery.
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex flex-wrap items-center gap-2 md:justify-end"
                    >
                        <span
                            v-if="props.streak > 0"
                            class="inline-flex items-center gap-1.5 rounded-full border border-amber-500/25 bg-amber-500/10 px-3 py-1.5 text-xs font-semibold text-amber-700 tabular-nums dark:text-amber-300"
                        >
                            <Flame class="h-3.5 w-3.5" />
                            {{ props.streak }}d streak
                        </span>
                        <span
                            v-if="props.mastery.total > 0"
                            class="inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-card px-3 py-1.5 text-xs font-semibold text-foreground tabular-nums"
                        >
                            <Sparkles class="h-3.5 w-3.5 text-brand" />
                            {{ props.mastery.percent }}% mastered
                        </span>
                        <button
                            type="button"
                            data-testid="study-open-whats-new"
                            class="inline-flex min-h-11 cursor-pointer items-center rounded-xl px-3 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            @click="showWelcomeShowcase = true"
                        >
                            How it works
                        </button>
                        <button
                            v-if="hasDecks"
                            type="button"
                            data-testid="study-replay-tour"
                            class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-xl px-3 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            @click="replayStudyTour"
                        >
                            <Compass class="h-3.5 w-3.5" />
                            Tour
                        </button>
                    </div>
                </header>

                <!-- Hero Stage: Continue Learning Path + Today's Spaced Recall -->
                <section
                    v-if="props.resume || hasDecks"
                    class="grid grid-cols-1 gap-4 lg:grid-cols-12"
                >
                    <!-- Primary Active Course Resume Card -->
                    <article
                        v-if="props.resume"
                        data-testid="study-resume-hero"
                        class="surface-card relative flex flex-col justify-between gap-5 overflow-hidden p-5 sm:p-6"
                        :class="hasDecks ? 'lg:col-span-7' : 'lg:col-span-12'"
                    >
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold text-brand"
                                    >
                                        <Play class="h-3 w-3" />
                                        Continue learning
                                    </span>
                                    <span
                                        class="truncate text-xs font-medium text-muted-foreground"
                                    >
                                        {{ props.resume.course.name }}
                                    </span>
                                </div>

                                <h2
                                    class="mt-3 text-xl font-semibold tracking-tight text-balance text-foreground sm:text-2xl"
                                >
                                    {{ props.resume.lesson.title }}
                                </h2>

                                <p
                                    v-if="props.resume.item"
                                    class="mt-2 inline-flex max-w-full items-center gap-1.5 rounded-lg bg-muted/70 px-2.5 py-1 text-xs font-medium text-muted-foreground"
                                >
                                    <span
                                        class="shrink-0 font-semibold text-foreground"
                                    >
                                        Up next:
                                    </span>
                                    <span class="truncate">
                                        {{ props.resume.item.type_label }} ·
                                        {{ props.resume.item.title }}
                                    </span>
                                </p>
                                <p
                                    v-else
                                    class="mt-1.5 text-sm text-muted-foreground"
                                >
                                    {{ props.resume.completed_lessons }} of
                                    {{ props.resume.total_lessons }} lessons
                                    completed in this course.
                                </p>
                            </div>

                            <!-- Circular Progress Ring -->
                            <div
                                class="relative flex h-16 w-16 shrink-0 items-center justify-center"
                                :aria-label="`${resumePercent}% course progress`"
                            >
                                <svg
                                    viewBox="0 0 64 64"
                                    class="h-16 w-16 -rotate-90"
                                    aria-hidden="true"
                                >
                                    <circle
                                        cx="32"
                                        cy="32"
                                        :r="RING_RADIUS"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="4.5"
                                        class="text-muted"
                                    />
                                    <circle
                                        cx="32"
                                        cy="32"
                                        :r="RING_RADIUS"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="4.5"
                                        stroke-linecap="round"
                                        class="text-brand transition-[stroke-dashoffset] duration-500 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
                                        :stroke-dasharray="RING_CIRCUMFERENCE"
                                        :stroke-dashoffset="resumeRingOffset"
                                    />
                                </svg>
                                <span
                                    class="absolute text-xs font-bold tracking-tight tabular-nums"
                                >
                                    {{ resumePercent }}%
                                </span>
                            </div>
                        </div>

                        <div
                            class="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-4"
                        >
                            <span
                                class="text-xs font-medium text-muted-foreground tabular-nums"
                            >
                                {{ props.resume.completed_lessons }}/{{
                                    props.resume.total_lessons
                                }}
                                lessons completed
                            </span>
                            <div
                                class="flex w-full flex-wrap items-center gap-2 sm:w-auto"
                            >
                                <Link
                                    :href="courseShow(props.resume.course.id).url"
                                    class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl border border-border bg-card px-3.5 text-xs font-semibold whitespace-nowrap text-foreground transition-[transform,background-color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-muted active:scale-[0.98] sm:flex-none sm:px-4"
                                >
                                    Syllabus
                                </Link>
                                <Link
                                    :href="props.resume.lesson.url"
                                    class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-foreground px-4 text-sm font-semibold whitespace-nowrap text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97] sm:flex-none sm:px-5"
                                >
                                    Continue lesson
                                    <ArrowRight class="h-4 w-4 shrink-0" />
                                </Link>
                            </div>
                        </div>
                    </article>

                    <!-- Daily Spaced Recall Card -->
                    <article
                        v-if="hasDecks"
                        data-tour="study-today"
                        class="surface-card flex flex-col justify-between gap-5 p-5 sm:p-6"
                        :class="
                            props.resume ? 'lg:col-span-5' : 'lg:col-span-12'
                        "
                    >
                        <div>
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <p
                                    class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                >
                                    Today's recall
                                </p>
                                <span
                                    v-if="focusDeck"
                                    class="max-w-[12rem] truncate rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground"
                                >
                                    {{ focusDeck.title }}
                                </span>
                            </div>

                            <p
                                class="mt-2 text-2xl font-semibold tracking-tight tabular-nums"
                            >
                                {{ todayTitle }}
                            </p>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ todayDetail }}
                            </p>

                            <!-- Compact 7-day spaced-repetition rhythm strip -->
                            <div
                                v-if="props.forecast.length > 0"
                                class="mt-4 grid grid-cols-7 gap-1.5 rounded-xl bg-muted/45 p-2.5"
                                aria-label="7-day upcoming card forecast"
                            >
                                <div
                                    v-for="(day, idx) in props.forecast"
                                    :key="day.date"
                                    class="flex flex-col items-center gap-1"
                                >
                                    <span
                                        class="text-[10px] font-semibold tabular-nums"
                                        :class="
                                            idx === 0 && day.count > 0
                                                ? 'text-brand'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        {{ day.count }}
                                    </span>
                                    <div
                                        class="flex h-7 w-full items-end justify-center rounded bg-muted/80 p-0.5"
                                    >
                                        <div
                                            class="w-full rounded-sm transition-[height] duration-300"
                                            :class="
                                                idx === 0 && day.count > 0
                                                    ? 'bg-brand'
                                                    : day.count > 0
                                                      ? 'bg-foreground/45'
                                                      : 'bg-transparent'
                                            "
                                            :style="{
                                                height:
                                                    day.count > 0
                                                        ? Math.max(
                                                              20,
                                                              Math.round(
                                                                  (day.count /
                                                                      maxForecastCount) *
                                                                      100,
                                                              ),
                                                          ) + '%'
                                                        : '0%',
                                            }"
                                        ></div>
                                    </div>
                                    <span
                                        class="text-[10px] font-medium text-muted-foreground"
                                    >
                                        {{
                                            idx === 0
                                                ? 'Now'
                                                : idx === 1
                                                  ? 'Tmrw'
                                                  : day.label
                                        }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="w-full">
                            <Link
                                v-if="focusDeck?.active_session_id"
                                :href="
                                    studySession(focusDeck.active_session_id)
                                        .url
                                "
                                class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                            >
                                Continue review
                                <ArrowRight class="h-4 w-4" />
                            </Link>
                            <button
                                v-else-if="
                                    focusDeck && focusDeck.due_count > 0
                                "
                                type="button"
                                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                                @click="
                                    router.post(studyStart(focusDeck.id).url)
                                "
                            >
                                Start review
                                <ArrowRight class="h-4 w-4" />
                            </button>
                            <button
                                v-else-if="
                                    focusDeck && focusDeck.new_count > 0
                                "
                                type="button"
                                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                                @click="
                                    router.post(
                                        studyLearnStart(focusDeck.id).url,
                                    )
                                "
                            >
                                Start learning
                                <ArrowRight class="h-4 w-4" />
                            </button>
                            <Link
                                v-else-if="focusDeck"
                                :href="studyShow(focusDeck.id).url"
                                class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-5 text-sm font-semibold text-foreground transition-[transform,background-color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-muted active:scale-[0.98]"
                            >
                                Explore deck &amp; practice
                                <ArrowRight class="h-4 w-4" />
                            </Link>
                        </div>
                    </article>
                </section>

                <!-- Courses & Learning Paths -->
                <section
                    v-if="props.courses.length"
                    data-tour="study-courses"
                    class="space-y-4"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <GraduationCap
                                class="h-4 w-4 text-muted-foreground"
                            />
                            <h2 class="text-base font-semibold tracking-tight">
                                Courses &amp; Learning Paths
                            </h2>
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground tabular-nums"
                            >
                                {{ props.courses.length }}
                            </span>
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-4"
                        :class="
                            props.courses.length > 1 ? 'md:grid-cols-2' : ''
                        "
                    >
                        <article
                            v-for="course in props.courses"
                            :key="course.id"
                            class="surface-card group flex flex-col justify-between gap-5 p-5 transition-[border-color,transform] duration-200 ease-[cubic-bezier(0.23,1,0.32,1)] hover:border-foreground/20"
                        >
                            <div>
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="flex items-center gap-3">
                                        <img
                                            v-if="course.cover_photo"
                                            :src="course.cover_photo"
                                            :alt="course.name"
                                            class="h-11 w-11 shrink-0 rounded-xl border border-border/60 object-cover"
                                        />
                                        <span
                                            v-else
                                            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-muted text-sm font-bold tracking-tight text-foreground"
                                        >
                                            {{ courseInitials(course.name) }}
                                        </span>
                                        <div class="min-w-0">
                                            <span
                                                v-if="course.progress >= 100"
                                                class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300"
                                            >
                                                <CheckCircle2 class="h-3 w-3" />
                                                Completed
                                            </span>
                                            <span
                                                v-else-if="course.progress > 0"
                                                class="inline-flex items-center gap-1 rounded-full bg-brand/12 px-2 py-0.5 text-[11px] font-semibold text-brand tabular-nums"
                                            >
                                                In progress ·
                                                {{ course.progress }}%
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground"
                                            >
                                                Course path
                                            </span>
                                            <p
                                                class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground tabular-nums"
                                            >
                                                <span
                                                    v-if="course.modulesCount"
                                                >
                                                    {{ course.modulesCount }}
                                                    {{
                                                        course.modulesCount ===
                                                        1
                                                            ? 'module'
                                                            : 'modules'
                                                    }}
                                                </span>
                                                <span
                                                    v-if="course.modulesCount"
                                                    aria-hidden="true"
                                                    >·</span
                                                >
                                                <span>
                                                    {{ course.totalLessons }}
                                                    {{
                                                        course.totalLessons ===
                                                        1
                                                            ? 'lesson'
                                                            : 'lessons'
                                                    }}
                                                </span>
                                                <template
                                                    v-if="
                                                        course.estimatedMinutes
                                                    "
                                                >
                                                    <span aria-hidden="true"
                                                        >·</span
                                                    >
                                                    <span
                                                        class="inline-flex items-center gap-1"
                                                    >
                                                        <Clock
                                                            class="h-3 w-3"
                                                        />
                                                        {{
                                                            course.estimatedMinutes
                                                        }}m
                                                    </span>
                                                </template>
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <Link
                                    :href="courseShow(course.id).url"
                                    class="mt-3.5 block"
                                >
                                    <h3
                                        class="line-clamp-2 text-base leading-snug font-semibold tracking-tight text-foreground transition-colors group-hover:text-brand"
                                    >
                                        {{ course.name }}
                                    </h3>
                                </Link>

                                <p
                                    v-if="course.description"
                                    class="mt-1.5 line-clamp-2 text-sm leading-relaxed text-muted-foreground"
                                >
                                    {{ course.description }}
                                </p>

                                <div class="mt-4">
                                    <div
                                        class="flex items-center justify-between text-xs font-medium text-muted-foreground tabular-nums"
                                    >
                                        <span>
                                            {{ course.completedLessons }} of
                                            {{ course.totalLessons }} lessons
                                        </span>
                                        <span class="font-semibold text-foreground">
                                            {{ course.progress }}%
                                        </span>
                                    </div>
                                    <div
                                        class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
                                        role="progressbar"
                                        :aria-valuenow="course.progress"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        :aria-label="course.name + ' progress'"
                                    >
                                        <div
                                            class="h-full rounded-full transition-[width] duration-500 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
                                            :class="
                                                course.progress >= 100
                                                    ? 'bg-emerald-500'
                                                    : 'bg-brand'
                                            "
                                            :style="{
                                                width: course.progress + '%',
                                            }"
                                        ></div>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-4"
                            >
                                <p
                                    class="min-w-0 flex-1 truncate text-xs text-muted-foreground"
                                >
                                    <template
                                        v-if="
                                            course.progress < 100 &&
                                            course.nextLesson
                                        "
                                    >
                                        Next:
                                        <span
                                            class="font-medium text-foreground"
                                        >
                                            {{ course.nextLesson.title }}
                                        </span>
                                    </template>
                                    <template v-else>
                                        All lessons complete
                                    </template>
                                </p>

                                <div class="flex shrink-0 items-center gap-1.5">
                                    <Link
                                        :href="courseShow(course.id).url"
                                        class="inline-flex min-h-10 items-center rounded-xl px-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    >
                                        Syllabus
                                    </Link>
                                    <Link
                                        :href="coursePrimaryHref(course)"
                                        class="inline-flex min-h-10 items-center gap-1 rounded-xl bg-foreground px-3.5 text-xs font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                                    >
                                        {{ courseActionLabel(course) }}
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </div>
                        </article>
                    </div>
                </section>

                <!-- Study Decks & Practice -->
                <section data-tour="study-decks" class="space-y-4">
                    <template v-if="hasDecks">
                        <div
                            class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="flex items-center gap-2">
                                <Layers class="h-4 w-4 text-muted-foreground" />
                                <h2
                                    class="text-base font-semibold tracking-tight"
                                >
                                    Study Decks
                                </h2>
                                <span
                                    class="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground tabular-nums"
                                >
                                    {{ filteredDecks.length }}
                                </span>
                            </div>

                            <div class="relative w-full sm:w-64">
                                <Search
                                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <input
                                    v-model="searchQuery"
                                    type="search"
                                    placeholder="Search decks…"
                                    aria-label="Search decks"
                                    class="h-10 w-full rounded-xl border border-border bg-card pr-8 pl-9 text-sm text-foreground placeholder:text-muted-foreground focus:border-foreground/40 focus:outline-none"
                                />
                                <button
                                    v-if="searchQuery"
                                    type="button"
                                    aria-label="Clear search"
                                    class="absolute top-1/2 right-2.5 -translate-y-1/2 rounded-md p-0.5 text-muted-foreground hover:text-foreground"
                                    @click="searchQuery = ''"
                                >
                                    <X class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>

                        <!-- Category / Subject filter pills -->
                        <div
                            v-if="filterChips.length > 0"
                            class="flex flex-wrap items-center gap-1.5"
                            role="group"
                            aria-label="Filter decks by category"
                        >
                            <button
                                type="button"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full px-3.5 text-xs font-semibold transition-[transform,background-color,color] duration-150 active:scale-[0.97] sm:min-h-9 sm:px-3"
                                :class="
                                    selectedCategory === ''
                                        ? 'bg-foreground text-background'
                                        : 'border border-border/70 bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                                "
                                @click="selectedCategory = ''"
                            >
                                All
                                <span class="opacity-70 tabular-nums">
                                    {{ props.decks.length }}
                                </span>
                            </button>
                            <button
                                v-for="chip in filterChips"
                                :key="chip.key"
                                type="button"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-full px-3.5 text-xs font-semibold transition-[transform,background-color,color] duration-150 active:scale-[0.97] sm:min-h-9 sm:px-3"
                                :class="
                                    selectedCategory === chip.key
                                        ? 'bg-foreground text-background'
                                        : 'border border-border/70 bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                                "
                                @click="selectedCategory = chip.key"
                            >
                                {{ chip.label }}
                                <span class="opacity-70 tabular-nums">
                                    {{ chip.count }}
                                </span>
                            </button>
                        </div>

                        <!-- Deck Grid -->
                        <div
                            v-if="filteredDecks.length > 0"
                            class="grid grid-cols-1 gap-3.5 md:grid-cols-2"
                        >
                            <article
                                v-for="deck in filteredDecks"
                                :key="deck.id"
                                class="surface-card group flex flex-col justify-between gap-4 p-4 transition-[border-color] duration-150 hover:border-foreground/20 sm:p-5"
                            >
                                <div>
                                    <div
                                        class="flex items-start justify-between gap-3"
                                    >
                                        <div
                                            class="flex flex-wrap items-center gap-1.5"
                                        >
                                            <span
                                                v-if="
                                                    deck.category?.name ||
                                                    deck.subject
                                                "
                                                class="rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-semibold text-muted-foreground"
                                            >
                                                {{
                                                    deck.category?.name ??
                                                    deck.subject
                                                }}
                                            </span>
                                            <span
                                                v-if="deck.due_count > 0"
                                                class="rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold text-brand tabular-nums"
                                            >
                                                {{ deck.due_count }} due
                                            </span>
                                            <span
                                                v-else-if="deck.new_count > 0"
                                                class="rounded-full bg-sky-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-sky-700 tabular-nums dark:text-sky-300"
                                            >
                                                {{ deck.new_count }} new
                                            </span>
                                            <span
                                                v-else-if="
                                                    deck.daily_limit_reached
                                                "
                                                class="rounded-full bg-amber-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700 dark:text-amber-300"
                                            >
                                                Limit reached
                                            </span>
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300"
                                            >
                                                <CheckCircle2 class="h-3 w-3" />
                                                Caught up
                                            </span>
                                        </div>

                                        <span
                                            v-if="(deck.practice_count ?? 0) > 0"
                                            class="shrink-0 text-[11px] font-medium text-muted-foreground tabular-nums"
                                        >
                                            {{ deck.practice_count }} practice
                                        </span>
                                    </div>

                                    <Link
                                        :href="studyShow(deck.id).url"
                                        class="mt-2.5 block"
                                    >
                                        <h3
                                            class="line-clamp-2 text-base leading-snug font-semibold tracking-tight text-foreground transition-colors group-hover:text-brand"
                                        >
                                            {{ deck.title }}
                                        </h3>
                                    </Link>

                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ deckMeta(deck) }}
                                    </p>
                                </div>

                                <div
                                    class="flex items-center justify-between gap-2 border-t border-border/60 pt-3"
                                >
                                    <Link
                                        :href="studyShow(deck.id).url"
                                        class="inline-flex min-h-10 items-center gap-1 rounded-xl px-2.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    >
                                        <BookOpen class="h-3.5 w-3.5" />
                                        Deck path
                                    </Link>

                                    <Link
                                        v-if="deck.active_session_id"
                                        :href="studySession(deck.active_session_id).url"
                                        class="inline-flex min-h-10 shrink-0 items-center gap-1 rounded-xl bg-foreground px-3.5 text-xs font-semibold text-background transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97]"
                                    >
                                        Continue
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </Link>
                                    <button
                                        v-else-if="deck.due_count > 0"
                                        type="button"
                                        class="inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-1 rounded-xl bg-foreground px-3.5 text-xs font-semibold text-background transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97]"
                                        @click="
                                            router.post(studyStart(deck.id).url)
                                        "
                                    >
                                        Review
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        v-else-if="deck.new_count > 0"
                                        type="button"
                                        class="inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-1 rounded-xl bg-foreground px-3.5 text-xs font-semibold text-background transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97]"
                                        @click="
                                            router.post(
                                                studyLearnStart(deck.id).url,
                                            )
                                        "
                                    >
                                        Learn
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </button>
                                    <Link
                                        v-else
                                        :href="studyShow(deck.id).url"
                                        class="inline-flex min-h-10 shrink-0 items-center gap-1 rounded-xl border border-border bg-card px-3.5 text-xs font-semibold text-foreground transition-[transform,background-color] duration-150 hover:bg-muted active:scale-[0.98]"
                                    >
                                        Open deck
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </article>
                        </div>

                        <div
                            v-else-if="hasActiveFilters"
                            class="surface-card px-5 py-10 text-center"
                        >
                            <p class="text-sm font-semibold">
                                No matching decks found
                            </p>
                            <p
                                class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground"
                            >
                                Try another search term or clear the category
                                filter.
                            </p>
                            <button
                                type="button"
                                class="mt-4 inline-flex min-h-10 cursor-pointer items-center rounded-xl border border-border bg-card px-4 text-xs font-semibold text-foreground hover:bg-muted"
                                @click="clearFilters"
                            >
                                Clear filters
                            </button>
                        </div>
                    </template>

                    <div v-else class="surface-card px-5 py-10 text-center">
                        <p class="text-sm font-semibold">
                            No study decks available yet
                        </p>
                        <p
                            class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground"
                        >
                            When your instructor shares a study deck with your
                            section, it will appear here.
                        </p>
                    </div>
                </section>
            </div>
        </div>

        <StudentV2WelcomeModal
            mode="study"
            :open="showWelcomeShowcase"
            :user-name="page.props.auth.user?.name"
            @finish="resolveStudyWelcome('done')"
            @skip="resolveStudyWelcome('skipped')"
        />

        <OnboardingTour
            ref="studyTourRef"
            tour-id="study"
            :steps="studyTourSteps"
            :can-start="!showWelcomeShowcase && !studyWelcomePending"
        />
    </AppLayout>
</template>
