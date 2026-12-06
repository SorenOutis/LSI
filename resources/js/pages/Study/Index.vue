<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpenCheck,
    CalendarClock,
    Clock,
    Compass,
    Flame,
    Layers,
    Search,
    Sparkles,
    Target,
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

interface DeckSection {
    id: number;
    name: string;
}

interface DeckCategory {
    id: number;
    name: string;
    slug: string;
}

interface DeckCategoryOption extends DeckCategory {
    decks_count: number;
}

interface Deck {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    subject: string | null;
    estimated_minutes: number;
    category: DeckCategory | null;
    cards_count: number;
    new_count: number;
    due_count: number;
    total_new: number;
    total_due: number;
    new_remaining: number;
    reviews_remaining: number;
    available_count: number;
    daily_limit_reached: boolean;
    sections: DeckSection[];
    active_session_id: number | null;
}

interface Course {
    id: number;
    name: string;
    description: string | null;
    cover_photo: string | null;
    totalLessons: number;
    completedLessons: number;
    progress: number;
    xpEarned: number;
    modulesCount: number;
}

interface ForecastDay {
    label: string;
    date: string;
    count: number;
}

interface Mastery {
    total: number;
    seen: number;
    mastered: number;
    percent: number;
}

const props = defineProps<{
    courses: Course[];
    decks: Deck[];
    subjects: string[];
    categories: DeckCategoryOption[];
    filters: { search: string; subject: string; category: string };
    totals: { decks: number; due: number; new: number; limited: boolean };
    forecast: ForecastDay[];
    mastery: Mastery;
    streak: number;
}>();

const page = usePage();
const search = ref(props.filters.search);
const subject = ref(props.filters.subject);
const category = ref(props.filters.category ?? '');
const showWelcomeShowcase = ref(false);
const studyTourRef = ref<InstanceType<typeof OnboardingTour> | null>(null);

const studyTourSteps: TourStep[] = [
    {
        id: 'study-welcome',
        title: '1. Start in Study Hub',
        body: 'Review flashcards a few minutes a day so knowledge sticks before exams. Pick any assigned deck to begin.',
        visual: {
            kind: 'study-hub',
            image: '/images/onboarding/study-hub.png',
        },
    },
    {
        id: 'study-stats',
        target: 'study-stats',
        mobileTarget: 'study-mobile-header',
        title: '2. Open a deck & pick your mode',
        body: 'See cards due now, your Study Streak, and mastery %. Inside each deck you can choose Spaced Review or Practice Mode.',
        visual: {
            kind: 'study-hub',
            image: '/images/onboarding/study-deck.png',
        },
    },
    {
        id: 'study-forecast',
        target: 'study-forecast',
        title: '3. Flip & rate recall in Spaced Review',
        body: 'Reveal each answer and rate Again, Hard, Good, or Easy. Your 7-day forecast adjusts automatically as you master cards.',
        visual: {
            kind: 'review-flip',
            image: '/images/onboarding/study-session.png',
        },
    },
    {
        id: 'study-decks',
        target: 'study-decks',
        title: '4. Drill weak spots in Practice Mode',
        body: 'Take auto-graded Practice quizzes ordered weakest-cards-first with one-click retry on missed items and zero schedule risk.',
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
            `${window.location.pathname}${query ? `?${query}` : ''}${window.location.hash}`,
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
            `${window.location.pathname}${query ? `?${query}` : ''}${window.location.hash}`,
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

const hasCards = (deck: Deck): boolean => deck.available_count > 0;
const hasForecastReviews = computed(() =>
    props.forecast.some((day) => day.count > 0),
);
const forecastMax = computed(() =>
    Math.max(1, ...props.forecast.map((day) => day.count)),
);
const isFiltered = computed(
    () =>
        search.value.trim() !== '' ||
        subject.value !== '' ||
        category.value !== '',
);
const hasDecks = computed(() => props.decks.length > 0);

const applyFilters = (): void => {
    router.get(
        studyIndex().url,
        {
            search: search.value.trim() || undefined,
            subject: subject.value || undefined,
            category: category.value || undefined,
        },
        { preserveState: true, replace: true },
    );
};

const selectCategory = (slug: string): void => {
    category.value = slug;
    applyFilters();
};

const clearFilters = (): void => {
    search.value = '';
    subject.value = '';
    category.value = '';
    applyFilters();
};

const barHeight = (count: number): string =>
    `${Math.max(12, Math.round((count / forecastMax.value) * 100))}%`;
</script>

<template>
    <Head title="Study" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="mx-auto w-full max-w-6xl">
                <section data-tour="study-mobile-header" class="md:hidden">
                    <FoxCompanion
                        class="min-w-0 flex-1"
                        mascot="library"
                        :size="68"
                        message="Small steps, stronger recall."
                        label="Show study fox message"
                        compact
                        :initially-open="false"
                    >
                        <div>
                            <p class="mobile-dashboard-kicker">Spaced review</p>
                            <h1 class="mobile-dashboard-title">Study</h1>
                        </div>
                    </FoxCompanion>
                    <p class="mt-1.5 text-sm leading-6 text-muted-foreground">
                        Review a few cards a day. Cards you find hard come back
                        sooner, cards you know wait longer.
                    </p>
                    <div class="mt-2.5 flex items-center gap-2">
                        <button
                            type="button"
                            data-testid="study-mobile-open-whats-new"
                            class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-full border border-border/80 bg-card/80 px-3.5 text-xs font-medium text-foreground transition-[background-color,transform] duration-150 ease-out hover:bg-muted active:scale-[0.97]"
                            @click="showWelcomeShowcase = true"
                        >
                            How it works
                        </button>
                        <button
                            v-if="hasDecks"
                            type="button"
                            data-testid="study-mobile-replay-tour"
                            class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-full border border-border/80 bg-card/80 px-3.5 text-xs font-medium text-muted-foreground transition-[background-color,color,transform] duration-150 ease-out hover:bg-muted hover:text-foreground active:scale-[0.97]"
                            @click="replayStudyTour"
                        >
                            <Compass class="h-3.5 w-3.5" />
                            Tour
                        </button>
                    </div>
                </section>

                <header
                    class="relative hidden overflow-hidden rounded-[1.25rem] border border-border/60 bg-gradient-to-br from-primary/[0.07] via-card to-card p-4 sm:p-6 md:block md:p-8"
                >
                    <div
                        class="pointer-events-none absolute -top-24 -right-16 h-48 w-48 rounded-full bg-primary/10 blur-3xl"
                    ></div>
                    <div class="relative flex flex-col gap-3">
                        <div
                            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
                        >
                            <FoxCompanion
                                class="min-w-0"
                                mascot="library"
                                :size="120"
                                message="Small steps, stronger recall."
                                label="Show study fox message"
                                compact
                                :initially-open="false"
                            >
                                <div class="min-w-0">
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                                        >
                                            <Layers class="h-5 w-5" />
                                        </span>
                                        <span
                                            class="text-[10px] font-black tracking-[0.3em] text-primary/60 uppercase"
                                            >Spaced review</span
                                        >
                                    </div>
                                    <h1
                                        class="text-xl font-black tracking-tight sm:text-2xl md:text-3xl"
                                    >
                                        Study
                                    </h1>
                                    <p
                                        class="max-w-2xl text-sm leading-relaxed text-muted-foreground"
                                    >
                                        Review a few cards a day. Cards you find
                                        hard come back sooner, cards you know
                                        wait longer.
                                    </p>
                                </div>
                            </FoxCompanion>

                            <div class="flex shrink-0 items-center gap-2">
                                <button
                                    type="button"
                                    data-testid="study-open-whats-new"
                                    class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-full border border-border/80 bg-card/80 px-3.5 text-xs font-medium text-foreground transition-[background-color,transform] duration-150 ease-out hover:bg-muted active:scale-[0.97]"
                                    @click="showWelcomeShowcase = true"
                                >
                                    How it works
                                </button>
                                <button
                                    v-if="hasDecks"
                                    type="button"
                                    data-testid="study-replay-tour"
                                    class="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-full border border-border/80 bg-card/80 px-3.5 text-xs font-medium text-muted-foreground transition-[background-color,color,transform] duration-150 ease-out hover:bg-muted hover:text-foreground active:scale-[0.97]"
                                    @click="replayStudyTour"
                                >
                                    <Compass class="h-3.5 w-3.5" />
                                    Tour
                                </button>
                            </div>
                        </div>
                    </div>
                </header>

                <section
                    v-if="props.courses.length"
                    data-tour="study-courses"
                    class="mt-3 sm:mt-5"
                >
                    <div class="flex items-end justify-between gap-3">
                        <div>
                            <p
                                class="text-[10px] font-black tracking-[0.2em] text-muted-foreground uppercase"
                            >
                                Your courses
                            </p>
                            <h2 class="mt-0.5 text-sm font-bold">
                                Learn the lesson, then drill it
                            </h2>
                        </div>
                        <span
                            class="text-xs font-semibold text-muted-foreground"
                        >
                            {{ props.courses.length }} enrolled
                        </span>
                    </div>

                    <div
                        class="mt-3 grid grid-cols-1 gap-3 sm:gap-4 md:grid-cols-2"
                    >
                        <article
                            v-for="course in props.courses"
                            :key="course.id"
                            class="surface-card flex flex-col gap-3 p-4 transition hover:border-primary/40 sm:p-5"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <h3
                                        class="line-clamp-2 text-base font-bold"
                                    >
                                        {{ course.name }}
                                    </h3>
                                    <p
                                        v-if="course.description"
                                        class="mt-0.5 line-clamp-2 text-xs leading-relaxed text-muted-foreground"
                                    >
                                        {{ course.description }}
                                    </p>
                                </div>
                                <span
                                    class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-[11px] font-bold text-muted-foreground"
                                >
                                    {{ course.completedLessons }}/{{
                                        course.totalLessons
                                    }}
                                    lessons
                                </span>
                            </div>

                            <div>
                                <div
                                    class="flex items-center justify-between text-[11px] font-bold text-muted-foreground"
                                >
                                    <span
                                        >{{ course.modulesCount }}
                                        {{
                                            course.modulesCount === 1
                                                ? 'module'
                                                : 'modules'
                                        }}</span
                                    >
                                    <span>{{ course.progress }}%</span>
                                </div>
                                <div
                                    class="mt-1.5 h-2 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    :aria-valuenow="course.progress"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="`${course.name} progress`"
                                >
                                    <div
                                        class="h-full rounded-full bg-primary transition-[width] motion-reduce:transition-none"
                                        :style="{
                                            width: `${course.progress}%`,
                                        }"
                                    ></div>
                                </div>
                            </div>

                            <div
                                class="mt-auto flex items-center justify-between gap-2 pt-1"
                            >
                                <span
                                    class="text-[11px] font-bold text-muted-foreground"
                                >
                                    {{ course.xpEarned }} XP
                                </span>
                                <Link
                                    :href="courseShow(course.id).url"
                                    class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-3.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                >
                                    {{
                                        course.progress >= 100
                                            ? 'Review course'
                                            : course.progress > 0
                                              ? 'Continue'
                                              : 'Start course'
                                    }}
                                    <ArrowRight class="h-4 w-4" />
                                </Link>
                            </div>
                        </article>
                    </div>
                </section>

                <section
                    v-if="hasDecks"
                    data-tour="study-stats"
                    class="mt-3 hidden grid-cols-2 gap-2 sm:mt-5 sm:gap-3 md:grid lg:grid-cols-4"
                >
                    <div
                        class="surface-card flex min-w-0 items-center gap-2 px-3 py-3 sm:gap-3 sm:px-4 sm:py-3.5"
                    >
                        <span
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-500/10 text-amber-500 sm:h-10 sm:w-10"
                        >
                            <CalendarClock class="h-4 w-4 sm:h-5 sm:w-5" />
                        </span>
                        <div class="min-w-0">
                            <p
                                class="text-xl leading-none font-black sm:text-2xl"
                            >
                                {{ props.totals.due }}
                            </p>
                            <p
                                class="truncate text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                            >
                                Due now
                            </p>
                        </div>
                    </div>
                    <div
                        class="surface-card flex min-w-0 items-center gap-2 px-3 py-3 sm:gap-3 sm:px-4 sm:py-3.5"
                    >
                        <span
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-500 sm:h-10 sm:w-10"
                        >
                            <Sparkles class="h-4 w-4 sm:h-5 sm:w-5" />
                        </span>
                        <div class="min-w-0">
                            <p
                                class="text-xl leading-none font-black sm:text-2xl"
                            >
                                {{ props.totals.new }}
                            </p>
                            <p
                                class="truncate text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                            >
                                New today
                            </p>
                        </div>
                    </div>
                    <div
                        class="surface-card flex min-w-0 items-center gap-2 px-3 py-3 sm:gap-3 sm:px-4 sm:py-3.5"
                    >
                        <span
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-orange-500/10 text-orange-500 sm:h-10 sm:w-10"
                        >
                            <Flame class="h-4 w-4 sm:h-5 sm:w-5" />
                        </span>
                        <div class="min-w-0">
                            <p
                                class="text-xl leading-none font-black sm:text-2xl"
                            >
                                {{ props.streak }}
                            </p>
                            <p
                                class="truncate text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                            >
                                Study streak
                            </p>
                        </div>
                    </div>
                    <div
                        class="surface-card flex min-w-0 items-center gap-2 px-3 py-3 sm:gap-3 sm:px-4 sm:py-3.5"
                    >
                        <span
                            class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary/10 text-primary sm:h-10 sm:w-10"
                        >
                            <Target class="h-4 w-4 sm:h-5 sm:w-5" />
                        </span>
                        <div class="min-w-0">
                            <p
                                class="text-xl leading-none font-black sm:text-2xl"
                            >
                                {{ props.mastery.percent }}%
                            </p>
                            <p
                                class="truncate text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                            >
                                Mastered
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    v-if="hasDecks"
                    data-tour="study-forecast"
                    class="mt-3 grid gap-3 sm:mt-5 lg:grid-cols-[1.6fr_1fr]"
                >
                    <div class="surface-card p-4 sm:p-5">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p
                                    class="text-[10px] font-black tracking-[0.2em] text-muted-foreground uppercase"
                                >
                                    Next 7 days
                                </p>
                                <h2 class="mt-0.5 text-sm font-bold">
                                    Review forecast
                                </h2>
                            </div>
                            <span
                                class="text-xs font-semibold text-muted-foreground"
                            >
                                {{ props.totals.decks }} decks
                            </span>
                        </div>

                        <div
                            v-if="hasForecastReviews"
                            class="mt-4 grid grid-cols-7 gap-1.5"
                            role="group"
                            aria-label="Review cards due over the next seven days"
                        >
                            <div
                                v-for="day in props.forecast"
                                :key="day.date"
                                class="flex min-w-0 flex-col items-center gap-1.5"
                                :title="`${day.count} card${day.count === 1 ? '' : 's'} due ${day.label.toLowerCase()}`"
                            >
                                <span
                                    class="text-[10px] font-bold text-muted-foreground"
                                    >{{ day.count }}</span
                                >
                                <div
                                    class="flex h-20 w-full items-end overflow-hidden rounded-lg bg-muted/50"
                                >
                                    <div
                                        v-if="day.count > 0"
                                        class="w-full rounded-lg bg-primary/70 transition-[height] motion-reduce:transition-none"
                                        :style="{
                                            height: barHeight(day.count),
                                        }"
                                    ></div>
                                </div>
                                <span
                                    class="w-full truncate text-center text-[10px] font-semibold text-muted-foreground"
                                    >{{ day.label }}</span
                                >
                            </div>
                        </div>
                        <div
                            v-else
                            class="mt-4 flex min-h-20 items-center rounded-xl bg-muted/40 px-4 py-3"
                            role="status"
                        >
                            <div>
                                <p class="text-sm font-semibold">
                                    No reviews scheduled yet
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    Start learning a deck to build your review
                                    forecast.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div
                        class="surface-card hidden flex-col justify-between p-4 sm:p-5 md:flex"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p
                                    class="text-[10px] font-black tracking-[0.2em] text-muted-foreground uppercase"
                                >
                                    Deck mastery
                                </p>
                                <h2 class="mt-0.5 text-sm font-bold">
                                    Long-term recall
                                </h2>
                            </div>
                            <BookOpenCheck class="h-5 w-5 text-primary" />
                        </div>

                        <div class="mt-4">
                            <div class="flex items-end justify-between gap-3">
                                <p class="text-3xl leading-none font-black">
                                    {{ props.mastery.percent }}%
                                </p>
                                <p
                                    class="text-xs font-semibold text-muted-foreground"
                                >
                                    {{ props.mastery.mastered }} of
                                    {{ props.mastery.total }} cards
                                </p>
                            </div>
                            <div
                                class="mt-3 h-2.5 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-primary transition-[width] motion-reduce:transition-none"
                                    :style="{
                                        width: `${props.mastery.percent}%`,
                                    }"
                                ></div>
                            </div>
                            <p class="mt-2 text-[11px] text-muted-foreground">
                                {{ props.mastery.seen }} cards seen · mastery
                                starts at 21-day intervals
                            </p>
                        </div>
                    </div>
                </section>

                <section
                    v-if="hasDecks || isFiltered"
                    class="mt-5 flex items-end justify-between gap-3"
                >
                    <div>
                        <p
                            class="text-[10px] font-black tracking-[0.2em] text-muted-foreground uppercase"
                        >
                            Practice decks
                        </p>
                        <h2 class="mt-0.5 text-sm font-bold">
                            Flashcards and drills
                        </h2>
                    </div>
                    <span class="text-xs font-semibold text-muted-foreground">
                        {{ props.totals.decks }} decks
                    </span>
                </section>

                <div
                    v-if="props.categories.length"
                    data-tour="study-categories"
                    class="-mx-1 mt-3 flex gap-2 overflow-x-auto px-1 pb-1 sm:mt-5"
                >
                    <button
                        type="button"
                        class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border px-3 text-xs font-bold transition"
                        :class="
                            category === ''
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-card text-muted-foreground hover:bg-muted'
                        "
                        :aria-pressed="category === ''"
                        @click="selectCategory('')"
                    >
                        All categories
                    </button>
                    <button
                        v-for="item in props.categories"
                        :key="item.id"
                        type="button"
                        class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border px-3 text-xs font-bold transition"
                        :class="
                            category === item.slug
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-card text-muted-foreground hover:bg-muted'
                        "
                        :aria-pressed="category === item.slug"
                        @click="selectCategory(item.slug)"
                    >
                        {{ item.name }}
                        <span
                            class="rounded-full px-1.5 text-[10px] font-black"
                            :class="
                                category === item.slug
                                    ? 'bg-primary-foreground/20'
                                    : 'bg-muted'
                            "
                            >{{ item.decks_count }}</span
                        >
                    </button>
                </div>

                <form
                    v-if="hasDecks || isFiltered"
                    class="mt-3 flex flex-col gap-2 sm:mt-5 sm:flex-row sm:items-center"
                    @submit.prevent="applyFilters"
                >
                    <div class="flex min-w-0 flex-1 items-center gap-2">
                        <label class="relative min-w-0 flex-1">
                            <span class="sr-only">Search decks</span>
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <input
                                v-model="search"
                                type="search"
                                placeholder="Search decks or subjects"
                                class="h-11 w-full rounded-xl border border-border bg-card pr-3 pl-9 text-sm outline-none focus:border-primary/60 focus:ring-2 focus:ring-primary/20"
                            />
                        </label>
                        <button
                            type="submit"
                            class="h-11 shrink-0 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                        >
                            Filter
                        </button>
                    </div>
                    <label v-if="props.subjects.length" class="sm:w-52">
                        <span class="sr-only">Filter by subject</span>
                        <select
                            v-model="subject"
                            class="h-11 w-full rounded-xl border border-border bg-card px-3 text-sm outline-none focus:border-primary/60 focus:ring-2 focus:ring-primary/20"
                        >
                            <option value="">All subjects</option>
                            <option
                                v-for="item in props.subjects"
                                :key="item"
                                :value="item"
                            >
                                {{ item }}
                            </option>
                        </select>
                    </label>
                    <button
                        v-if="isFiltered"
                        type="button"
                        class="h-11 shrink-0 rounded-xl border border-border px-4 text-sm font-bold hover:bg-muted"
                        @click="clearFilters"
                    >
                        Clear
                    </button>
                </form>

                <section v-if="props.decks.length === 0" class="mt-3 sm:mt-5">
                    <div
                        class="flex flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-border bg-card/40 px-6 py-14 text-center"
                    >
                        <span
                            class="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/10 text-primary"
                        >
                            <Layers class="h-7 w-7" />
                        </span>
                        <p class="text-base font-bold">
                            {{
                                isFiltered
                                    ? 'No matching decks'
                                    : 'No study decks available yet'
                            }}
                        </p>
                        <p class="max-w-sm text-sm text-muted-foreground">
                            {{
                                isFiltered
                                    ? 'Try a different search or subject.'
                                    : 'When your instructor shares a study deck with your section, it will appear here.'
                            }}
                        </p>
                        <button
                            v-if="isFiltered"
                            type="button"
                            class="mt-1 rounded-xl border border-border px-4 py-2 text-sm font-bold hover:bg-muted"
                            @click="clearFilters"
                        >
                            Clear filters
                        </button>
                    </div>
                </section>

                <section
                    v-else
                    data-tour="study-decks"
                    class="mt-4 grid grid-cols-1 gap-3 sm:mt-5 sm:gap-4 md:grid-cols-2"
                >
                    <article
                        v-for="deck in props.decks"
                        :key="deck.id"
                        class="surface-card flex flex-col gap-3 p-4 transition hover:border-primary/40 sm:p-5"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div
                                    class="flex flex-wrap items-center gap-1.5"
                                >
                                    <h2
                                        class="line-clamp-2 text-base font-bold"
                                    >
                                        {{ deck.title }}
                                    </h2>
                                    <span
                                        v-if="deck.subject"
                                        class="rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-bold text-primary"
                                    >
                                        {{ deck.subject }}
                                    </span>
                                    <span
                                        v-if="deck.category"
                                        class="rounded-full border border-border bg-card px-2 py-0.5 text-[10px] font-bold text-muted-foreground"
                                    >
                                        {{ deck.category.name }}
                                    </span>
                                </div>
                                <p
                                    v-if="deck.sections.length"
                                    class="mt-0.5 truncate text-xs text-muted-foreground"
                                >
                                    {{
                                        deck.sections
                                            .map((s) => s.name)
                                            .join(' · ')
                                    }}
                                </p>
                                <p
                                    v-else
                                    class="mt-0.5 text-xs text-muted-foreground"
                                >
                                    Open to everyone
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                <span
                                    class="rounded-full bg-muted px-2.5 py-1 text-[11px] font-bold text-muted-foreground"
                                >
                                    {{ deck.cards_count }} cards
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border border-border px-2 py-0.5 text-[10px] font-bold text-muted-foreground"
                                >
                                    <Clock class="h-3 w-3" />
                                    {{ deck.estimated_minutes }} min
                                </span>
                            </div>
                        </div>

                        <p
                            v-if="deck.description"
                            class="line-clamp-2 text-sm leading-relaxed text-muted-foreground"
                        >
                            {{ deck.description }}
                        </p>

                        <div
                            class="flex flex-wrap items-center gap-2 text-[11px] font-bold"
                        >
                            <span
                                v-if="deck.due_count"
                                class="rounded-full bg-amber-500/10 px-2.5 py-1 text-amber-600 dark:text-amber-400"
                            >
                                {{ deck.due_count }} due
                            </span>
                            <span
                                v-if="deck.new_count"
                                class="rounded-full bg-emerald-500/10 px-2.5 py-1 text-emerald-600 dark:text-emerald-400"
                            >
                                {{ deck.new_count }} new
                            </span>
                            <span
                                v-if="deck.daily_limit_reached"
                                class="rounded-full bg-orange-500/10 px-2.5 py-1 text-orange-600 dark:text-orange-400"
                            >
                                Daily limit reached
                            </span>
                            <span
                                v-else-if="!hasCards(deck)"
                                class="rounded-full bg-muted px-2.5 py-1 text-muted-foreground"
                            >
                                All caught up
                            </span>
                        </div>

                        <div
                            class="mt-auto flex flex-wrap items-center justify-end gap-2 pt-1"
                        >
                            <Link
                                v-if="deck.active_session_id"
                                :href="studySession(deck.active_session_id).url"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-3.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                            >
                                Continue
                                <ArrowRight class="h-4 w-4" />
                            </Link>
                            <button
                                v-else-if="deck.new_count > 0"
                                type="button"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-3.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                @click="
                                    router.post(studyLearnStart(deck.id).url)
                                "
                            >
                                Start learning
                                <ArrowRight class="h-4 w-4" />
                            </button>
                            <button
                                v-else-if="deck.due_count > 0"
                                type="button"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-3.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                @click="router.post(studyStart(deck.id).url)"
                            >
                                Start review
                                <ArrowRight class="h-4 w-4" />
                            </button>
                            <Link
                                v-else
                                :href="studyShow(deck.id).url"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-3.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                            >
                                Open deck
                                <ArrowRight class="h-4 w-4" />
                            </Link>
                            <Link
                                v-if="
                                    deck.active_session_id ||
                                    deck.new_count > 0 ||
                                    deck.due_count > 0
                                "
                                :href="studyShow(deck.id).url"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-border px-3.5 text-sm font-bold hover:bg-muted"
                            >
                                Overview
                            </Link>
                        </div>
                    </article>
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
