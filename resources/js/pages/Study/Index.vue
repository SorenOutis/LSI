<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, Compass } from 'lucide-vue-next';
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
    cards_count: number;
    due_count: number;
    new_count: number;
    available_count: number;
    daily_limit_reached: boolean;
    active_session_id: number | null;
}

interface Course {
    id: number;
    name: string;
    totalLessons: number;
    completedLessons: number;
    progress: number;
}

const props = defineProps<{
    courses: Course[];
    decks: Deck[];
    totals: { decks: number; due: number; new: number; limited: boolean };
}>();

const page = usePage();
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
        title: '3. Open any deck',
        body: 'Every deck holds review cards and a practice drill. Open a deck to see its cards and begin.',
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
            ? 'One card due'
            : props.totals.due + ' cards due';
    }

    if (props.totals.new > 0) {
        return props.totals.new === 1
            ? 'One new card ready'
            : props.totals.new + ' new cards ready';
    }

    return 'All caught up';
});

const todayDetail = computed((): string => {
    if (props.totals.due > 0) {
        return 'Start with a short review. Difficult cards return sooner.';
    }

    if (props.totals.new > 0) {
        return 'Nothing due. Learn a few cards while they are fresh.';
    }

    return 'Nothing due today. Come back tomorrow.';
});

const deckMeta = (deck: Deck): string => {
    const parts: string[] = [
        deck.cards_count === 1 ? '1 card' : deck.cards_count + ' cards',
    ];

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
</script>

<template>
    <Head title="Study" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="mx-auto w-full max-w-4xl">
                <header
                    class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between"
                >
                    <div class="flex min-w-0 items-start gap-2 sm:gap-3">
                        <FoxCompanion
                            mascot="library"
                            :size="76"
                            compact
                            :initially-open="false"
                            message="Ready for a few cards?"
                            class="mt-0.5 shrink-0"
                        />
                        <div class="min-w-0 pt-1">
                            <h1
                                class="text-3xl font-semibold tracking-tight sm:text-4xl"
                            >
                                Study
                            </h1>
                            <p
                                class="mt-2 max-w-lg text-sm leading-6 text-muted-foreground"
                            >
                                A few cards a day. Difficult cards come back
                                sooner.
                            </p>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <button
                            type="button"
                            data-testid="study-open-whats-new"
                            class="inline-flex min-h-11 cursor-pointer items-center rounded-lg px-2.5 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
                            @click="showWelcomeShowcase = true"
                        >
                            How it works
                        </button>
                        <button
                            v-if="hasDecks"
                            type="button"
                            data-testid="study-replay-tour"
                            class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-lg px-2.5 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
                            @click="replayStudyTour"
                        >
                            <Compass class="h-3.5 w-3.5" />
                            Tour
                        </button>
                    </div>
                </header>

                <section v-if="hasDecks" data-tour="study-today" class="mt-8">
                    <div class="surface-card p-5 sm:p-6">
                        <div
                            class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div class="min-w-0">
                                <p
                                    class="text-xs font-medium text-muted-foreground"
                                >
                                    Today
                                </p>
                                <p
                                    class="mt-1 text-2xl font-semibold tracking-tight"
                                >
                                    {{ todayTitle }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ todayDetail }}
                                </p>
                            </div>

                            <div class="w-full shrink-0 sm:w-auto">
                                <Link
                                    v-if="focusDeck?.active_session_id"
                                    :href="
                                        studySession(
                                            focusDeck.active_session_id,
                                        ).url
                                    "
                                    class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background hover:bg-foreground/90 sm:w-auto"
                                >
                                    Continue
                                    <ArrowRight class="h-4 w-4" />
                                </Link>
                                <button
                                    v-else-if="
                                        focusDeck && focusDeck.due_count > 0
                                    "
                                    type="button"
                                    class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background hover:bg-foreground/90 sm:w-auto"
                                    @click="
                                        router.post(
                                            studyStart(focusDeck.id).url,
                                        )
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
                                    class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background hover:bg-foreground/90 sm:w-auto"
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
                                    class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background hover:bg-foreground/90 sm:w-auto"
                                >
                                    Open deck
                                    <ArrowRight class="h-4 w-4" />
                                </Link>
                            </div>
                        </div>
                    </div>
                </section>

                <section
                    v-if="props.courses.length"
                    data-tour="study-courses"
                    class="mt-8"
                >
                    <div
                        class="surface-card divide-y divide-border/70 overflow-hidden"
                    >
                        <article
                            v-for="course in props.courses"
                            :key="course.id"
                            class="flex items-center gap-4 px-4 py-4 sm:px-5"
                        >
                            <div class="min-w-0 flex-1">
                                <h2
                                    class="line-clamp-2 text-sm leading-snug font-semibold"
                                >
                                    {{ course.name }}
                                </h2>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ course.completedLessons }} of
                                    {{ course.totalLessons }} lessons
                                </p>
                                <div
                                    class="mt-2 h-1 overflow-hidden rounded-full bg-muted"
                                    role="progressbar"
                                    :aria-valuenow="course.progress"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="course.name + ' progress'"
                                >
                                    <div
                                        class="h-full rounded-full bg-foreground"
                                        :style="{
                                            width: course.progress + '%',
                                        }"
                                    ></div>
                                </div>
                            </div>
                            <Link
                                :href="courseShow(course.id).url"
                                class="inline-flex min-h-11 shrink-0 items-center gap-1 rounded-lg px-2.5 text-sm font-semibold text-foreground hover:bg-muted"
                            >
                                {{ courseActionLabel(course) }}
                                <ArrowRight class="h-4 w-4" />
                            </Link>
                        </article>
                    </div>
                </section>

                <section data-tour="study-decks" class="mt-8">
                    <template v-if="hasDecks">
                        <div class="mb-3 flex items-baseline justify-between">
                            <h2 class="text-sm font-semibold">Decks</h2>
                            <span class="text-xs text-muted-foreground">
                                {{ props.decks.length }}
                            </span>
                        </div>

                        <div
                            class="surface-card divide-y divide-border/70 overflow-hidden"
                        >
                            <article
                                v-for="deck in props.decks"
                                :key="deck.id"
                                class="flex items-center gap-3 px-4 py-2 sm:px-5"
                            >
                                <div class="min-w-0 flex-1 py-2">
                                    <h3
                                        class="line-clamp-2 text-sm leading-snug font-medium"
                                    >
                                        {{ deck.title }}
                                    </h3>
                                    <p
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{ deckMeta(deck) }}
                                    </p>
                                </div>

                                <Link
                                    v-if="deck.active_session_id"
                                    :href="
                                        studySession(deck.active_session_id).url
                                    "
                                    class="inline-flex min-h-11 shrink-0 items-center gap-0.5 rounded-lg px-2 text-sm font-semibold text-foreground hover:bg-muted"
                                >
                                    Continue
                                    <ArrowRight class="h-4 w-4" />
                                </Link>
                                <button
                                    v-else-if="deck.due_count > 0"
                                    type="button"
                                    class="inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-0.5 rounded-lg px-2 text-sm font-semibold text-foreground hover:bg-muted"
                                    @click="
                                        router.post(studyStart(deck.id).url)
                                    "
                                >
                                    Review
                                    <ArrowRight class="h-4 w-4" />
                                </button>
                                <button
                                    v-else-if="deck.new_count > 0"
                                    type="button"
                                    class="inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-0.5 rounded-lg px-2 text-sm font-semibold text-foreground hover:bg-muted"
                                    @click="
                                        router.post(
                                            studyLearnStart(deck.id).url,
                                        )
                                    "
                                >
                                    Learn
                                    <ArrowRight class="h-4 w-4" />
                                </button>
                                <Link
                                    v-else
                                    :href="studyShow(deck.id).url"
                                    class="inline-flex min-h-11 shrink-0 items-center gap-0.5 rounded-lg px-2 text-sm font-semibold text-foreground hover:bg-muted"
                                >
                                    Open
                                    <ArrowRight class="h-4 w-4" />
                                </Link>
                            </article>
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
