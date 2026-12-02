<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BookOpen,
    CheckCircle2,
    ExternalLink,
    GraduationCap,
    Layers,
    Play,
    RotateCcw,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { resetTourStatus } from '@/lib/onboarding';
import type { TourStep } from '@/lib/onboarding';
import { dashboard } from '@/routes';
import {
    index as studyIndex,
    session as studySession,
    show as studyShow,
    start as studyStart,
} from '@/routes/study';
import { start as studyPracticeStart } from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface DeckSource {
    kind: string;
    label: string;
    url: string | null;
}

interface Deck {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    subject: string | null;
    source: DeckSource | null;
    cards_count: number;
    sections: { id: number; name: string }[];
}

const props = defineProps<{
    deck: Deck;
    counts: {
        new: number;
        due: number;
        total_new: number;
        total_due: number;
        new_remaining: number;
        reviews_remaining: number;
        daily_limit_reached: boolean;
    };
    active_session_id: number | null;
    practice_count: number;
    expired: boolean;
    empty: boolean;
}>();

const page = usePage();
const emptyNotice = computed(() => props.empty || page.url.includes('empty=1'));
const emptyPracticeNotice = computed(() => page.url.includes('practice=empty'));
const queueSize = computed(() => props.counts.new + props.counts.due);
const limitReached = computed(
    () => queueSize.value === 0 && props.counts.daily_limit_reached,
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex() },
    { title: props.deck.title, href: studyShow(props.deck.id) },
];

const startReview = (): void => {
    router.post(studyStart(props.deck.id).url);
};

const startPractice = (): void => {
    router.post(studyPracticeStart(props.deck.id).url);
};

const studyDeckTourRef = ref<InstanceType<typeof OnboardingTour> | null>(null);

const studyDeckTourSteps: TourStep[] = [
    {
        id: 'deck-review',
        target: 'study-deck-review',
        title: 'Spaced-Repetition Review',
        body: 'Flip through flashcards and rate Again, Hard, Good, or Easy. The scheduler brings back tough cards sooner and earns +1 XP per card.',
        visual: {
            kind: 'review-flip',
            badge: 'SM-2+ Review',
        },
    },
    {
        id: 'deck-practice',
        target: 'study-deck-practice',
        title: 'Zero-Risk Practice Drill',
        body: 'Test yourself with auto-graded quiz questions ordered weakest-first. Wrong answers never hurt your review schedule, and you can retry missed items in 1 click.',
        visual: {
            kind: 'practice-drill',
            badge: 'Schedule-safe',
        },
    },
];

onMounted(() => {
    if (
        typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).get('tour') === 'replay'
    ) {
        const params = new URLSearchParams(window.location.search);
        params.delete('tour');
        const query = params.toString();
        window.history.replaceState(
            null,
            '',
            `${window.location.pathname}${query ? `?${query}` : ''}${window.location.hash}`,
        );
        resetTourStatus('study-deck', page.props.auth.user?.public_id ?? '');
        window.setTimeout(() => {
            studyDeckTourRef.value?.begin();
        }, 350);
    }
});
</script>

<template>
    <Head :title="props.deck.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="mx-auto w-full max-w-4xl">
                <Link
                    :href="studyIndex().url"
                    class="-ml-2 inline-flex min-h-11 items-center gap-1.5 px-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="h-4 w-4" />
                    All decks
                </Link>

                <section class="mt-1 md:hidden">
                    <p class="mobile-dashboard-kicker">Study deck</p>
                    <h1 class="mobile-dashboard-title">
                        {{ props.deck.title }}
                    </h1>
                    <p
                        class="mt-1 text-xs leading-tight font-semibold text-muted-foreground"
                    >
                        {{ props.deck.cards_count }} cards
                        <template v-if="props.deck.subject">
                            · {{ props.deck.subject }}
                        </template>
                        <template v-if="props.deck.sections.length">
                            ·
                            {{
                                props.deck.sections
                                    .map((s) => s.name)
                                    .join(' · ')
                            }}
                        </template>
                        <template v-else> · Open to everyone</template>
                    </p>
                    <p
                        v-if="props.deck.description"
                        class="mt-1.5 text-sm leading-6 text-muted-foreground"
                    >
                        {{ props.deck.description }}
                    </p>
                    <div v-if="props.deck.source" class="mt-2">
                        <Link
                            v-if="
                                props.deck.source.url &&
                                props.deck.source.kind === 'lesson'
                            "
                            :href="props.deck.source.url"
                            class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary hover:bg-primary/15"
                        >
                            <BookOpen class="h-3.5 w-3.5" />
                            {{ props.deck.source.label }}
                        </Link>
                        <a
                            v-else-if="props.deck.source.url"
                            :href="props.deck.source.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-semibold text-primary hover:bg-primary/15"
                        >
                            <BookOpen class="h-3.5 w-3.5" />
                            {{ props.deck.source.label }}
                            <ExternalLink class="h-3 w-3" />
                        </a>
                        <span
                            v-else
                            class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground"
                        >
                            <BookOpen class="h-3.5 w-3.5" />
                            {{ props.deck.source.label }}
                        </span>
                    </div>
                </section>

                <header
                    class="surface-card mt-3 hidden flex-col gap-3 p-4 sm:mt-4 sm:p-6 md:flex"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        >
                            <Layers class="h-5 w-5" />
                        </span>
                        <div>
                            <h1
                                class="text-xl font-black tracking-tight sm:text-2xl md:text-3xl"
                            >
                                {{ props.deck.title }}
                            </h1>
                            <p
                                class="text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                            >
                                {{ props.deck.cards_count }} cards
                                <template v-if="props.deck.subject">
                                    · {{ props.deck.subject }}
                                </template>
                                <template v-if="props.deck.sections.length">
                                    ·
                                    {{
                                        props.deck.sections
                                            .map((s) => s.name)
                                            .join(' · ')
                                    }}
                                </template>
                                <template v-else> · Open to everyone</template>
                            </p>
                        </div>
                    </div>
                    <p
                        v-if="props.deck.description"
                        class="max-w-2xl text-sm leading-relaxed text-muted-foreground"
                    >
                        {{ props.deck.description }}
                    </p>
                    <div v-if="props.deck.source">
                        <Link
                            v-if="
                                props.deck.source.url &&
                                props.deck.source.kind === 'lesson'
                            "
                            :href="props.deck.source.url"
                            class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary hover:bg-primary/15"
                        >
                            <BookOpen class="h-3.5 w-3.5" />
                            {{ props.deck.source.label }}
                        </Link>
                        <a
                            v-else-if="props.deck.source.url"
                            :href="props.deck.source.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-3 py-1 text-xs font-semibold text-primary hover:bg-primary/15"
                        >
                            <BookOpen class="h-3.5 w-3.5" />
                            {{ props.deck.source.label }}
                            <ExternalLink class="h-3 w-3" />
                        </a>
                        <span
                            v-else
                            class="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-xs font-semibold text-muted-foreground"
                        >
                            <BookOpen class="h-3.5 w-3.5" />
                            {{ props.deck.source.label }}
                        </span>
                    </div>
                </header>

                <section
                    v-if="props.expired"
                    class="mt-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 sm:mt-5 dark:text-amber-300"
                >
                    Your previous review session expired to keep your queue
                    fresh. Start a new one below.
                </section>

                <section
                    v-if="emptyNotice"
                    class="mt-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 sm:mt-5 dark:text-amber-300"
                >
                    <template v-if="limitReached">
                        You have reached today's review limit for this deck.
                        Come back tomorrow for the next batch.
                    </template>
                    <template v-else>
                        Nothing is due in this deck right now. Come back later.
                    </template>
                </section>

                <section
                    v-if="emptyPracticeNotice"
                    class="mt-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 sm:mt-5 dark:text-amber-300"
                >
                    Practice needs at least one multiple-choice, true / false or
                    identification card.
                </section>

                <section
                    class="mt-3 hidden grid-cols-3 gap-2 sm:mt-5 sm:gap-3 md:grid"
                >
                    <div
                        class="surface-card min-w-0 px-3 py-3 sm:px-4 sm:py-3.5"
                    >
                        <p class="text-xl leading-none font-black sm:text-2xl">
                            {{ props.counts.due }}
                        </p>
                        <p
                            class="text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                        >
                            Due now
                        </p>
                    </div>
                    <div
                        class="surface-card min-w-0 px-3 py-3 sm:px-4 sm:py-3.5"
                    >
                        <p class="text-xl leading-none font-black sm:text-2xl">
                            {{ props.counts.new }}
                        </p>
                        <p
                            class="text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                        >
                            New cards today
                        </p>
                    </div>
                    <div
                        class="surface-card min-w-0 px-3 py-3 sm:px-4 sm:py-3.5"
                    >
                        <p class="text-xl leading-none font-black sm:text-2xl">
                            {{ props.deck.cards_count }}
                        </p>
                        <p
                            class="text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                        >
                            Cards in deck
                        </p>
                    </div>
                </section>

                <section
                    data-tour="study-deck-review"
                    class="surface-card mt-3 flex flex-col gap-4 p-4 sm:mt-5 sm:flex-row sm:items-center sm:justify-between sm:p-5"
                >
                    <div class="flex items-start gap-3">
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                        >
                            <RotateCcw class="h-5 w-5" />
                        </span>
                        <div>
                            <p class="text-sm font-bold">
                                {{
                                    queueSize > 0
                                        ? 'Ready to review'
                                        : limitReached
                                          ? 'Daily limit reached'
                                          : 'You are all caught up'
                                }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="queueSize > 0">
                                    {{ props.counts.due }} due and
                                    {{ props.counts.new }} new cards in this
                                    queue.
                                </template>
                                <template v-else-if="limitReached">
                                    You reviewed
                                    {{
                                        props.counts.reviews_remaining === 0
                                            ? 'your daily review limit'
                                            : 'today’s available cards'
                                    }}
                                    and introduced
                                    {{
                                        props.counts.new_remaining === 0
                                            ? 'your daily new-card limit'
                                            : 'today’s new cards'
                                    }}. Come back tomorrow.
                                </template>
                                <template v-else>
                                    No cards are due today. New cards reset with
                                    your deck limits.
                                </template>
                            </p>
                        </div>
                    </div>

                    <div
                        class="flex w-full shrink-0 items-center gap-2 sm:w-auto"
                        :class="{
                            'max-sm:hidden':
                                queueSize === 0 && !props.active_session_id,
                        }"
                    >
                        <Link
                            v-if="props.active_session_id"
                            :href="studySession(props.active_session_id).url"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90 sm:w-auto"
                        >
                            <Play class="h-4 w-4" />
                            Continue session
                        </Link>
                        <button
                            v-else-if="queueSize > 0"
                            type="button"
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90 sm:w-auto"
                            @click="startReview"
                        >
                            <Play class="h-4 w-4" />
                            Start review
                        </button>
                        <span
                            v-else
                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-muted px-4 text-sm font-bold text-muted-foreground sm:w-auto"
                        >
                            <CheckCircle2 class="h-4 w-4" />
                            {{ limitReached ? 'Limit reached' : 'Nothing due' }}
                        </span>
                    </div>
                </section>

                <section
                    v-if="props.practice_count > 0"
                    data-tour="study-deck-practice"
                    class="surface-card mt-3 flex flex-col gap-4 p-4 sm:mt-5 sm:flex-row sm:items-center sm:justify-between sm:p-5"
                >
                    <div class="flex items-start gap-3">
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
                        >
                            <GraduationCap class="h-5 w-5" />
                        </span>
                        <div>
                            <p class="text-sm font-bold">Practice</p>
                            <p class="text-xs text-muted-foreground">
                                {{ props.practice_count }} questions graded
                                instantly. Practice does not change your review
                                schedule.
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="inline-flex min-h-11 w-full shrink-0 items-center justify-center gap-1.5 rounded-xl border border-emerald-600/30 bg-emerald-500/10 px-4 text-sm font-bold text-emerald-700 hover:bg-emerald-500/20 sm:w-auto dark:text-emerald-300"
                        @click="startPractice"
                    >
                        <GraduationCap class="h-4 w-4" />
                        Practice ({{ props.practice_count }})
                    </button>
                </section>

                <section
                    class="surface-card mt-3 hidden p-4 sm:mt-5 sm:p-5 md:block"
                >
                    <h2 class="text-sm font-bold">How review works</h2>
                    <ul class="mt-2 space-y-1.5 text-sm text-muted-foreground">
                        <li>
                            Each card asks you to recall the answer, then rates
                            your recall.
                        </li>
                        <li>
                            Again brings the card back in this session; Easy
                            pushes it out furthest.
                        </li>
                        <li>
                            Due dates are set by the scheduler, so the deck
                            stays small on busy days.
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <OnboardingTour
            ref="studyDeckTourRef"
            tour-id="study-deck"
            :steps="studyDeckTourSteps"
        />
    </AppLayout>
</template>
