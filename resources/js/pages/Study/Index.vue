<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowRight,
    Award,
    CheckCircle2,
    Clock,
    Flame,
    Info,
    Play,
    X,
} from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import type { PaymentNoticeData } from '@/components/courses/CoursePaywallModal.vue';
import FoxCompanion from '@/components/FoxCompanion.vue';
import StudySetupFlow from '@/components/study/StudySetupFlow.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { setTourStatus } from '@/lib/onboarding';
import { dashboard } from '@/routes';
import { show as courseShow } from '@/routes/courses';
import {
    certificates as studyCertificates,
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
    uuid?: string;
    name: string;
    description?: string | null;
    cover_photo?: string | null;
    totalLessons: number;
    completedLessons: number;
    progress: number;
    xpEarned?: number;
    modulesCount?: number;
    estimatedMinutes?: number;
    certificateStatus?: 'enabled' | 'coming_soon' | 'disabled';
    certificateId?: number | null;
    learnerBadgeName?: string | null;
    learnerBadgeImageUrl?: string | null;
    nextLesson?: {
        id: number;
        uuid?: string;
        title: string;
        url: string;
    } | null;
}

interface ResumeCourse {
    course: { id: number; uuid?: string; name: string };
    lesson: { id: number; uuid?: string; title: string; url: string };
    item: { title: string; type_label: string } | null;
    completed_lessons: number;
    total_lessons: number;
}

interface ForecastDay {
    label: string;
    date: string;
    count: number;
}

interface SetupPrefs {
    goals: string[];
    subjects: string[];
    level: string | null;
    daily_minutes: number | null;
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
        certificates_count?: number;
        setup?: { needed: boolean; prefs: SetupPrefs | null };
    }>(),
    {
        resume: null,
        subjects: () => [],
        categories: () => [],
        filters: () => ({ search: '', subject: '', category: '' }),
        forecast: () => [],
        mastery: () => ({ total: 0, seen: 0, mastered: 0, percent: 0 }),
        streak: 0,
        certificates_count: 0,
        setup: () => ({ needed: false, prefs: null }),
    },
);

const page = usePage();
const paymentNotice = computed(
    (): PaymentNoticeData | null =>
        (page.props.paymentNotice as PaymentNoticeData | null | undefined) ??
        null,
);
const noticeDismissed = ref(false);

watch(paymentNotice, () => {
    noticeDismissed.value = false;
});

const setupNeededInit = props.setup?.needed ?? false;
const setupOpen = ref(false);

const openSetup = (): void => {
    setupOpen.value = true;
};

const onSetupFinished = (): void => {
    setupOpen.value = false;
    // The setup already covers what the welcome showcase says, so retire it.
    setTourStatus(
        'study-welcome',
        'done',
        page.props.auth.user?.public_id ?? '',
    );
};

onMounted(() => {
    if (setupNeededInit) {
        setupOpen.value = true;
    }
});

const planSummary = computed((): string => {
    const prefs = props.setup?.prefs;

    if (!prefs) {
        return '';
    }

    const subjects = prefs.subjects.join(', ');
    const minutes = prefs.daily_minutes
        ? `${prefs.daily_minutes} min a day`
        : '';

    return [subjects, minutes].filter(Boolean).join(' \u00b7 ');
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

const courseActionLabel = (course: Course): string => {
    if (
        course.progress >= 100 &&
        course.certificateId &&
        (course.certificateStatus ?? 'enabled') === 'enabled'
    ) {
        return 'View certificate';
    }
    if (course.progress >= 100) return 'Review course';
    if (course.progress > 0) return 'Continue';
    return 'Start course';
};

const coursePrimaryHref = (course: Course): string => {
    if (
        course.progress >= 100 &&
        course.certificateId &&
        (course.certificateStatus ?? 'enabled') === 'enabled'
    ) {
        return studyCertificates({
            query: { preview: course.certificateId },
        }).url;
    }

    if (course.progress < 100 && course.nextLesson?.url) {
        return course.nextLesson.url;
    }

    return courseShow(String(course.uuid ?? course.id)).url;
};

const courseInitials = (name: string): string =>
    name
        .split(/\s+/)
        .filter((word) => /^[A-Za-z0-9]/.test(word))
        .slice(0, 3)
        .map((word) => word[0]?.toUpperCase() ?? '')
        .join('') || 'C';

type CourseFilterKey = 'all' | 'in_progress' | 'completed';
const courseFilter = ref<CourseFilterKey>('all');

const filteredCourses = computed(() => {
    if (courseFilter.value === 'in_progress') {
        return props.courses.filter(
            (course) => course.progress > 0 && course.progress < 100,
        );
    }

    if (courseFilter.value === 'completed') {
        return props.courses.filter((course) => course.progress >= 100);
    }

    return props.courses;
});

const hasCourseFilterVariety = computed(
    () => props.courses.length > 1 && props.courses.some((c) => c.progress > 0),
);
</script>

<template>
    <Head title="Study" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="w-full space-y-6 sm:space-y-8">
                <!-- Payment status notice (dismissible Apple HIG banner) -->
                <div
                    v-if="paymentNotice && !noticeDismissed"
                    data-testid="study-payment-notice"
                    class="flex items-start justify-between gap-3 rounded-2xl border px-4 py-3 text-xs leading-relaxed sm:text-sm"
                    :class="
                        paymentNotice.tone === 'warning'
                            ? 'border-amber-500/30 bg-amber-500/10 text-amber-900 dark:text-amber-200'
                            : 'border-border/70 bg-muted/45 text-muted-foreground'
                    "
                >
                    <div class="flex items-start gap-2.5">
                        <AlertCircle
                            v-if="paymentNotice.tone === 'warning'"
                            class="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400"
                        />
                        <Info
                            v-else
                            class="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
                        />
                        <div>
                            <p class="font-semibold text-foreground">
                                {{ paymentNotice.title }}
                            </p>
                            <p class="mt-0.5">{{ paymentNotice.message }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        aria-label="Dismiss payment notice"
                        class="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        @click="noticeDismissed = true"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Header -->
                <header
                    class="ui-enter flex flex-col gap-3 md:flex-row md:items-end md:justify-between md:gap-6"
                >
                    <div
                        class="flex min-w-0 flex-1 flex-wrap items-start gap-x-2.5 gap-y-1.5 sm:gap-x-3.5"
                    >
                        <FoxCompanion
                            mascot="library"
                            :size="64"
                            compact
                            :initially-open="false"
                            message="Ready for your next step?"
                            class="mt-0.5 shrink-0"
                        />
                        <div class="min-w-0 flex-1 pt-0.5 sm:pt-1">
                            <p
                                class="mobile-dashboard-kicker text-[11px] font-semibold tracking-[0.14em] whitespace-nowrap text-muted-foreground"
                            >
                                Learning Hub
                            </p>
                            <h1
                                class="mobile-dashboard-title mt-0.5 text-[1.75rem] leading-none font-semibold tracking-tight sm:text-4xl"
                            >
                                Study
                            </h1>
                            <p
                                class="mt-2 hidden max-w-xl text-sm leading-6 text-muted-foreground md:block"
                            >
                                Structured learning paths, spaced flashcards,
                                and practice drills that build lasting mastery.
                            </p>
                        </div>
                        <Link
                            :href="studyCertificates().url"
                            data-tour="study-certificates"
                            data-testid="study-certificates-button"
                            class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border border-border/80 bg-card px-3 text-[11px] font-semibold text-foreground transition-colors hover:bg-muted md:hidden"
                        >
                            <Award
                                class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400"
                            />
                            Certificates
                            <span
                                v-if="(props.certificates_count ?? 0) > 0"
                                class="rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 tabular-nums dark:text-emerald-300"
                            >
                                {{ props.certificates_count }}
                            </span>
                        </Link>
                    </div>

                    <p
                        class="-mt-1 text-[13px] leading-5 text-muted-foreground md:hidden"
                    >
                        Structured paths, spaced flashcards, and practice
                        drills.
                    </p>

                    <div
                        class="flex w-full flex-col gap-2 md:w-auto md:items-end"
                    >
                        <div
                            class="flex w-full flex-wrap items-center justify-between gap-2 md:w-auto md:justify-end"
                        >
                            <div
                                v-if="
                                    props.streak > 0 || props.mastery.total > 0
                                "
                                class="flex flex-wrap items-center gap-3 text-xs font-medium text-muted-foreground tabular-nums"
                            >
                                <span
                                    v-if="props.streak > 0"
                                    class="inline-flex items-center gap-1.5 text-amber-700 dark:text-amber-300"
                                >
                                    <Flame class="h-3.5 w-3.5" />
                                    {{ props.streak }}d streak
                                </span>
                                <span
                                    v-if="
                                        props.streak > 0 &&
                                        props.mastery.total > 0
                                    "
                                    aria-hidden="true"
                                    class="text-border"
                                    >·</span
                                >
                                <span
                                    v-if="props.mastery.total > 0"
                                    class="inline-flex items-center gap-1.5 text-foreground"
                                >
                                    {{ props.mastery.percent }}% mastered
                                </span>
                            </div>

                            <div class="flex items-center gap-1">
                                <Link
                                    :href="studyCertificates().url"
                                    data-tour="study-certificates"
                                    data-testid="study-certificates-desktop"
                                    class="hidden min-h-10 items-center gap-1.5 rounded-full border border-border/80 bg-card px-3.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted md:inline-flex"
                                >
                                    <Award
                                        class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400"
                                    />
                                    Certificates
                                    <span
                                        v-if="
                                            (props.certificates_count ?? 0) > 0
                                        "
                                        class="rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 tabular-nums dark:text-emerald-300"
                                    >
                                        {{ props.certificates_count }}
                                    </span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </header>

                <div v-if="planSummary" class="mt-1 flex">
                    <p
                        class="inline-flex max-w-full flex-wrap items-center gap-2 rounded-full border border-border/70 bg-card/80 px-3.5 py-1.5 text-xs text-muted-foreground shadow-xs dark:border-white/[0.08] dark:bg-[#111113]"
                    >
                        <span
                            class="font-semibold whitespace-nowrap text-foreground"
                            >Plan</span
                        >
                        <span aria-hidden="true" class="text-border">·</span>
                        <span class="max-w-full min-w-0 truncate">{{
                            planSummary
                        }}</span>
                        <span aria-hidden="true" class="text-border">·</span>
                        <button
                            type="button"
                            class="cursor-pointer font-medium whitespace-nowrap text-foreground underline decoration-border underline-offset-2 hover:text-brand"
                            @click="openSetup"
                        >
                            Change
                        </button>
                    </p>
                </div>

                <!-- Hero Stage: Continue Learning Path + Today's Spaced Recall -->
                <section
                    v-if="props.resume || hasDecks"
                    class="ui-enter ui-enter-1 grid grid-cols-1 gap-3 sm:gap-4 lg:grid-cols-12"
                >
                    <!-- Primary Active Course Resume Card -->
                    <article
                        v-if="props.resume"
                        data-testid="study-resume-hero"
                        class="surface-card relative flex flex-col justify-between gap-4 overflow-hidden p-4 sm:gap-5 sm:p-6"
                        :class="hasDecks ? 'lg:col-span-7' : 'lg:col-span-12'"
                    >
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0 flex-1">
                                <div
                                    class="flex flex-wrap items-center gap-2 text-xs"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5 font-semibold text-brand"
                                    >
                                        <Play class="h-3 w-3" />
                                        Continue learning
                                    </span>
                                    <span aria-hidden="true" class="text-border"
                                        >·</span
                                    >
                                    <span
                                        class="truncate font-medium text-muted-foreground"
                                    >
                                        {{ props.resume.course.name }}
                                    </span>
                                </div>

                                <h2
                                    class="mt-2.5 text-[1.15rem] leading-snug font-semibold tracking-tight text-balance text-foreground sm:mt-3 sm:text-2xl"
                                >
                                    {{ props.resume.lesson.title }}
                                </h2>

                                <p
                                    v-if="props.resume.item"
                                    class="mt-2 flex max-w-full items-center gap-1.5 text-xs text-muted-foreground"
                                >
                                    <span
                                        class="shrink-0 font-medium text-foreground"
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
                                class="grid w-full grid-cols-2 items-center gap-2 sm:flex sm:w-auto sm:flex-wrap"
                            >
                                <Link
                                    :href="
                                        courseShow(
                                            String(
                                                props.resume.course.uuid ??
                                                    props.resume.course.id,
                                            ),
                                        ).url
                                    "
                                    class="inline-flex min-h-11 w-full items-center justify-center rounded-full border border-border/80 bg-card px-4 text-xs font-semibold whitespace-nowrap text-foreground transition-[transform,background-color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-muted active:scale-[0.98] sm:w-auto sm:flex-none sm:px-5 dark:border-white/[0.1] dark:bg-[#111113] dark:hover:bg-white/[0.06]"
                                >
                                    Syllabus
                                </Link>
                                <Link
                                    :href="props.resume.lesson.url"
                                    class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full bg-foreground px-4 text-sm font-semibold whitespace-nowrap text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97] sm:w-auto sm:flex-none sm:px-6"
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
                        class="surface-card flex flex-col justify-between gap-4 p-4 sm:gap-5 sm:p-6"
                        :class="
                            props.resume ? 'lg:col-span-5' : 'lg:col-span-12'
                        "
                    >
                        <div>
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <p
                                    class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground"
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
                                class="mt-4 grid grid-cols-7 gap-1.5 rounded-2xl border border-border/60 bg-muted/35 p-2.5 dark:border-white/[0.06] dark:bg-white/[0.03]"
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
                                class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                            >
                                Continue review
                                <ArrowRight class="h-4 w-4" />
                            </Link>
                            <button
                                v-else-if="focusDeck && focusDeck.due_count > 0"
                                type="button"
                                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                                @click="
                                    router.post(studyStart(focusDeck.id).url)
                                "
                            >
                                Start review
                                <ArrowRight class="h-4 w-4" />
                            </button>
                            <button
                                v-else-if="focusDeck && focusDeck.new_count > 0"
                                type="button"
                                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-full bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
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
                                class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full border border-border/80 bg-card px-5 text-sm font-semibold text-foreground transition-[transform,background-color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-muted active:scale-[0.98] dark:border-white/[0.1] dark:bg-[#111113] dark:hover:bg-white/[0.06]"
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
                    class="ui-enter ui-enter-2 space-y-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-semibold tracking-tight">
                                Courses &amp; Learning Paths
                            </h2>
                            <span
                                class="rounded-full bg-muted px-2 py-0.5 text-xs font-semibold text-muted-foreground tabular-nums"
                            >
                                {{ filteredCourses.length }}
                            </span>
                        </div>

                        <div
                            v-if="hasCourseFilterVariety"
                            class="inline-flex items-center gap-1 rounded-full border border-border/70 bg-muted/40 p-0.5 text-xs"
                            role="tablist"
                            aria-label="Filter courses by progress"
                        >
                            <button
                                v-for="tab in [
                                    { key: 'all', label: 'All' },
                                    {
                                        key: 'in_progress',
                                        label: 'In progress',
                                    },
                                    { key: 'completed', label: 'Completed' },
                                ] as const"
                                :key="tab.key"
                                type="button"
                                role="tab"
                                :aria-selected="courseFilter === tab.key"
                                class="inline-flex min-h-9 cursor-pointer items-center rounded-full px-3.5 text-xs font-medium transition-colors sm:min-h-8"
                                :class="
                                    courseFilter === tab.key
                                        ? 'bg-card text-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="courseFilter = tab.key"
                            >
                                {{ tab.label }}
                            </button>
                        </div>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3"
                    >
                        <article
                            v-for="course in filteredCourses"
                            :key="course.id"
                            class="surface-card group flex flex-col justify-between overflow-hidden transition-[border-color,transform,box-shadow] duration-200 ease-[cubic-bezier(0.23,1,0.32,1)] hover:-translate-y-0.5 hover:border-foreground/20 hover:shadow-[0_12px_32px_-16px_rgb(0_0_0/0.22)] motion-reduce:hover:translate-y-0"
                        >
                            <div>
                                <!-- Google Certifications-style Cover Banner -->
                                <Link
                                    :href="
                                        courseShow(
                                            String(course.uuid ?? course.id),
                                        ).url
                                    "
                                    class="relative block aspect-[16/9] w-full overflow-hidden border-b border-border/50 bg-muted/40"
                                >
                                    <img
                                        v-if="course.cover_photo"
                                        :src="course.cover_photo"
                                        :alt="course.name"
                                        class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.02]"
                                    />
                                    <div
                                        v-else
                                        class="flex h-full w-full items-center justify-between bg-muted px-6"
                                    >
                                        <span
                                            class="flex h-12 min-w-12 items-center justify-center rounded-2xl border border-border/60 bg-card/92 px-2.5 text-sm font-bold tracking-tight text-foreground shadow-xs backdrop-blur-xs"
                                        >
                                            {{ courseInitials(course.name) }}
                                        </span>
                                    </div>
                                    <div
                                        class="pointer-events-none absolute inset-x-3 top-3 flex flex-wrap items-start justify-between gap-1.5"
                                    >
                                        <span
                                            v-if="course.progress >= 100"
                                            class="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-1 text-[10px] font-semibold text-white shadow-xs sm:text-[11px]"
                                        >
                                            <CheckCircle2 class="h-3 w-3" />
                                            {{
                                                (course.certificateStatus ??
                                                    'enabled') === 'enabled'
                                                    ? 'Certified'
                                                    : 'Completed'
                                            }}
                                        </span>
                                        <span
                                            v-else-if="course.progress > 0"
                                            class="inline-flex items-center gap-1 rounded-full bg-card/95 px-2.5 py-1 text-[10px] font-semibold text-brand tabular-nums shadow-xs backdrop-blur-xs sm:text-[11px]"
                                        >
                                            In progress · {{ course.progress }}%
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center rounded-full bg-emerald-500/15 px-2.5 py-1 text-[10px] font-semibold text-emerald-800 backdrop-blur-xs sm:text-[11px] dark:bg-emerald-950/80 dark:text-emerald-300"
                                        >
                                            Available
                                        </span>

                                        <span
                                            v-if="
                                                course.certificateStatus ===
                                                'coming_soon'
                                            "
                                            data-testid="course-card-certificate-badge"
                                            class="ml-auto inline-flex items-center gap-1 rounded-full border border-amber-500/30 bg-amber-500/15 px-2.5 py-1 text-[10px] font-semibold text-amber-800 backdrop-blur-xs sm:text-[11px] dark:bg-amber-950/80 dark:text-amber-300"
                                        >
                                            <Clock class="h-3 w-3" />
                                            Cert · Coming soon
                                        </span>
                                        <span
                                            v-else-if="
                                                course.certificateStatus ===
                                                'disabled'
                                            "
                                            data-testid="course-card-certificate-badge"
                                            class="ml-auto inline-flex items-center rounded-full border border-border/60 bg-card/90 px-2.5 py-1 text-[10px] font-semibold text-muted-foreground backdrop-blur-xs sm:text-[11px]"
                                        >
                                            Cert disabled
                                        </span>
                                        <span
                                            v-else
                                            data-testid="course-card-certificate-badge"
                                            class="ml-auto inline-flex items-center gap-1 rounded-full border border-emerald-500/25 bg-card/90 px-2.5 py-1 text-[10px] font-semibold text-emerald-700 shadow-xs backdrop-blur-xs sm:text-[11px] dark:text-emerald-300"
                                        >
                                            <Award class="h-3 w-3" />
                                            Certificate
                                        </span>
                                    </div>
                                </Link>

                                <div class="p-5">
                                    <p
                                        v-if="
                                            course.certificateStatus ===
                                            'coming_soon'
                                        "
                                        class="text-[10px] font-semibold tracking-[0.14em] text-amber-600 dark:text-amber-400"
                                        data-testid="course-card-certificate-coming-soon"
                                    >
                                        Certificate coming soon
                                    </p>
                                    <p
                                        v-else-if="
                                            (course.certificateStatus ??
                                                'enabled') === 'enabled'
                                        "
                                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground"
                                    >
                                        Course Certificate
                                    </p>
                                    <p
                                        v-else
                                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground"
                                    >
                                        Learning Path
                                    </p>

                                    <Link
                                        :href="
                                            courseShow(
                                                String(
                                                    course.uuid ?? course.id,
                                                ),
                                            ).url
                                        "
                                        class="mt-1.5 block"
                                    >
                                        <h3
                                            class="line-clamp-2 text-lg leading-snug font-semibold tracking-tight text-foreground transition-colors group-hover:text-brand"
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

                                    <p
                                        class="mt-3 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground tabular-nums"
                                    >
                                        <span v-if="course.modulesCount">
                                            {{ course.modulesCount }}
                                            {{
                                                course.modulesCount === 1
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
                                                course.totalLessons === 1
                                                    ? 'lesson'
                                                    : 'lessons'
                                            }}
                                        </span>
                                        <template
                                            v-if="course.estimatedMinutes"
                                        >
                                            <span aria-hidden="true">·</span>
                                            <span
                                                class="inline-flex items-center gap-1"
                                            >
                                                <Clock class="h-3 w-3" />
                                                {{ course.estimatedMinutes }}m
                                            </span>
                                        </template>
                                    </p>

                                    <div class="mt-4">
                                        <div
                                            class="flex items-center justify-between text-xs font-medium text-muted-foreground tabular-nums"
                                        >
                                            <span>
                                                {{ course.completedLessons }} of
                                                {{ course.totalLessons }}
                                                lessons
                                            </span>
                                            <span
                                                class="font-semibold text-foreground"
                                            >
                                                {{ course.progress }}%
                                            </span>
                                        </div>
                                        <div
                                            class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
                                            role="progressbar"
                                            :aria-valuenow="course.progress"
                                            aria-valuemin="0"
                                            aria-valuemax="100"
                                            :aria-label="
                                                course.name + ' progress'
                                            "
                                        >
                                            <div
                                                class="h-full rounded-full transition-[width] duration-500 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
                                                :class="
                                                    course.progress >= 100
                                                        ? 'bg-emerald-500'
                                                        : 'bg-brand'
                                                "
                                                :style="{
                                                    width:
                                                        course.progress + '%',
                                                }"
                                            ></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div
                                class="flex flex-col gap-3 border-t border-border/60 px-5 py-4"
                            >
                                <p
                                    class="truncate text-xs text-muted-foreground"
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

                                <div
                                    class="flex items-center justify-between gap-2"
                                >
                                    <Link
                                        :href="
                                            courseShow(
                                                String(
                                                    course.uuid ?? course.id,
                                                ),
                                            ).url
                                        "
                                        class="inline-flex min-h-10 items-center rounded-full border border-border/80 bg-card px-3.5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground dark:border-white/[0.1] dark:bg-white/[0.03] dark:hover:bg-white/[0.08]"
                                    >
                                        Syllabus
                                    </Link>
                                    <Link
                                        :href="coursePrimaryHref(course)"
                                        class="inline-flex min-h-10 flex-1 items-center justify-center gap-1 rounded-full bg-foreground px-4 text-xs font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                                    >
                                        {{ courseActionLabel(course) }}
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </Link>
                                </div>
                            </div>
                        </article>
                    </div>
                </section>

                <section
                    v-else
                    data-tour="study-courses"
                    class="surface-card px-5 py-10 text-center"
                >
                    <p class="text-sm font-semibold">
                        No courses available yet
                    </p>
                    <p
                        class="mx-auto mt-1 max-w-sm text-sm text-muted-foreground"
                    >
                        When your instructor enrolls you in a course, it will
                        appear here.
                    </p>
                </section>
            </div>
        </div>

        <StudySetupFlow
            :open="setupOpen"
            :subjects="props.subjects"
            :prefs="props.setup?.prefs ?? null"
            :cancelable="!props.setup?.needed"
            @finish="onSetupFinished"
            @close="setupOpen = false"
        />
    </AppLayout>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .ui-enter {
        animation: study-enter 280ms cubic-bezier(0.23, 1, 0.32, 1) backwards;
    }

    .ui-enter-1 {
        animation-delay: 40ms;
    }

    .ui-enter-2 {
        animation-delay: 80ms;
    }
}

@keyframes study-enter {
    from {
        opacity: 0;
        transform: translateY(7px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>
