<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    BookOpen,
    CheckCircle2,
    ChevronDown,
    ExternalLink,
    GraduationCap,
    Layers,
    Play,
    RotateCcw,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import PathHero from '@/components/study/PathHero.vue';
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
import { start as studyLearnStart } from '@/routes/study/learn';
import { start as studyPracticeStart } from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface DeckSource {
    kind: string;
    label: string;
    title?: string | null;
    url: string | null;
    notes?: string | null;
    lesson_completed?: boolean;
}

interface Deck {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    subject: string | null;
    estimated_minutes: number;
    category: { id: number; name: string; slug: string } | null;
    source: DeckSource | null;
    cards_count: number;
    sections: { id: number; name: string }[];
    course: { id: number; name: string } | null;
}

interface DeckCardPreview {
    id: number;
    type_label: string;
    front: string;
    back: string | null;
    bucket: 'new' | 'learning' | 'young' | 'mature';
    weak: boolean;
}

interface DeckMastery {
    new: number;
    learning: number;
    young: number;
    mature: number;
    total: number;
    seen: number;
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
        next_due_at: string | null;
        next_due_days: number | null;
    };
    mastery: DeckMastery;
    cards: DeckCardPreview[];
    cards_meta: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
    active_session_id: number | null;
    active_learn_session_id?: number | null;
    practice_count: number;
    practice_xp_claimed?: boolean;
    practice_xp_reward?: number;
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
const breadcrumbs: BreadcrumbItem[] = props.deck.course
    ? [
          { title: 'Dashboard', href: dashboard() },
          { title: 'Study', href: studyIndex().url },
          {
              title: props.deck.course.name,
              href: `/courses/${props.deck.course.id}`,
          },
          { title: props.deck.title, href: studyShow(props.deck.id) },
      ]
    : [
          { title: 'Dashboard', href: dashboard() },
          { title: 'Study', href: studyIndex() },
          { title: props.deck.title, href: studyShow(props.deck.id) },
      ];

const masteryBuckets = computed(() => [
    {
        key: 'new',
        label: 'New',
        count: props.mastery.new,
        class: 'bg-muted-foreground/25',
    },
    {
        key: 'learning',
        label: 'Learning',
        count: props.mastery.learning,
        class: 'bg-amber-500/60',
    },
    {
        key: 'young',
        label: 'Young',
        count: props.mastery.young,
        class: 'bg-primary/50',
    },
    {
        key: 'mature',
        label: 'Mature',
        count: props.mastery.mature,
        class: 'bg-emerald-500/70',
    },
]);

const browserOpen = ref(false);

const bucketLabels: Record<string, string> = {
    new: 'New',
    learning: 'Learning',
    young: 'Young',
    mature: 'Mature',
};

const cardPage = (page: number): string =>
    studyShow(props.deck.id, { query: { card_page: page } }).url;

const goToCardPage = (page: number): void => {
    router.visit(cardPage(page), { preserveScroll: true, preserveState: true });
};

const nextDueLabel = computed(() => {
    const days = props.counts.next_due_days;

    if (days === null || days === undefined) {
        return null;
    }

    if (days <= 0) {
        return 'later today';
    }

    if (days === 1) {
        return 'tomorrow';
    }

    return `in ${days} days`;
});

const lessonFirst = computed(
    () =>
        !!props.deck.source?.url &&
        props.deck.source.kind === 'lesson' &&
        !props.deck.source.lesson_completed,
);

const caughtUp = computed(
    () => queueSize.value === 0 && !props.counts.daily_limit_reached,
);

interface PathStep {
    key: string;
    label: string;
    done: boolean;
    current: boolean;
}

const pathSteps = computed<PathStep[]>(() => {
    const steps: PathStep[] = [];

    if (props.deck.source?.kind === 'lesson' && props.deck.source.url) {
        steps.push({
            key: 'lesson',
            label: 'Read lesson',
            done: !!props.deck.source.lesson_completed,
            current: false,
        });
    }

    if (props.counts.total_new > 0) {
        steps.push({
            key: 'learn',
            label: `Learn ${props.counts.total_new}`,
            done: false,
            current: false,
        });
    }

    steps.push({
        key: 'review',
        label: queueSize.value > 0 ? `Review ${queueSize.value}` : 'Review',
        done: caughtUp.value,
        current: false,
    });

    steps.push({
        key: 'practice',
        label: 'Practice',
        done: props.practice_count === 0,
        current: false,
    });

    steps.push({
        key: 'master',
        label: 'Master it',
        done:
            props.mastery.total > 0 &&
            props.mastery.mature === props.mastery.total,
        current: false,
    });

    let settled = true;
    for (const step of steps) {
        step.current = settled && !step.done;
        settled = settled && step.done;
    }

    return steps;
});

type PathAction =
    | { kind: 'lesson' }
    | { kind: 'review' }
    | { kind: 'learn' }
    | { kind: 'practice' }
    | { kind: 'course'; href: string }
    | { kind: 'caught_up' };

const pathAction = computed<PathAction | null>(() => {
    if (lessonFirst.value) {
        return { kind: 'lesson' };
    }

    if (props.active_session_id) {
        return { kind: 'review' };
    }

    if (props.active_learn_session_id || props.counts.total_new > 0) {
        return { kind: 'learn' };
    }

    if (queueSize.value > 0) {
        return { kind: 'review' };
    }

    if (props.practice_count > 0) {
        return { kind: 'practice' };
    }

    if (props.deck.course) {
        return { kind: 'course', href: `/courses/${props.deck.course.id}` };
    }

    return props.counts.daily_limit_reached ? null : { kind: 'caught_up' };
});

const bucketWidth = (count: number): string => {
    if (count === 0) {
        return '0%';
    }

    return `${Math.max(4, Math.round((count / Math.max(1, props.mastery.total)) * 100))}%`;
};

const startReview = (): void => {
    router.post(studyStart(props.deck.id).url);
};

const startLearn = (): void => {
    router.post(studyLearnStart(props.deck.id).url);
};

const startPractice = (): void => {
    router.post(studyPracticeStart(props.deck.id).url);
};

const studyDeckTourRef = ref<InstanceType<typeof OnboardingTour> | null>(null);

const studyDeckTourSteps: TourStep[] = [
    {
        id: 'deck-review',
        target: 'study-deck-review',
        mobileTarget: 'study-deck-review',
        title: 'Review your cards',
        body: 'Flip each flashcard, then rate Again, Hard, Good, or Easy. Tough cards return sooner, and each review earns XP toward your streak.',
        visual: {
            kind: 'review-flip',
            badge: 'Spaced review',
        },
    },
    {
        id: 'deck-practice',
        target: 'study-deck-practice',
        mobileTarget: 'study-deck-practice',
        title: 'Pass the graded course test',
        body: 'Course decks end with an auto-graded test. Pass it to complete the lesson. Wrong answers never hurt your review schedule, and a finished test cannot be retaken.',
        visual: {
            kind: 'practice-drill',
            badge: 'Graded test',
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
            <div class="w-full">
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
                        <div
                            v-if="
                                props.deck.source.kind === 'lesson' &&
                                props.deck.source.url
                            "
                            class="flex flex-wrap items-center gap-2"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-muted-foreground"
                            >
                                <BookOpen class="h-3.5 w-3.5" />
                                {{ props.deck.source.label }}
                            </span>
                            <Link
                                :href="props.deck.source.url"
                                data-testid="study-open-lesson"
                                class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-bold text-primary-foreground transition-colors hover:bg-primary/90"
                            >
                                <BookOpen class="h-4 w-4" />
                                View lesson
                            </Link>
                        </div>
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

                <PathHero>
                    <template #left>
                        <div class="hidden flex-col gap-3 md:flex">
                            <div class="flex items-center gap-3">
                                <span
                                    class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                                >
                                    <Layers class="h-5 w-5" />
                                </span>
                                <div>
                                    <h1
                                        class="text-xl font-semibold tracking-tight sm:text-2xl md:text-3xl"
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
                                        <template v-if="props.deck.category">
                                            · {{ props.deck.category.name }}
                                        </template>
                                        <template
                                            v-if="props.deck.estimated_minutes"
                                        >
                                            · ≈
                                            {{ props.deck.estimated_minutes }}
                                            min
                                        </template>
                                        <template
                                            v-if="props.deck.sections.length"
                                        >
                                            ·
                                            {{
                                                props.deck.sections
                                                    .map((s) => s.name)
                                                    .join(' · ')
                                            }}
                                        </template>
                                        <template v-else>
                                            · Open to everyone</template
                                        >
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
                                <div
                                    v-if="
                                        props.deck.source.kind === 'lesson' &&
                                        props.deck.source.url
                                    "
                                    class="flex flex-wrap items-center gap-2"
                                >
                                    <span
                                        class="inline-flex items-center gap-1.5 rounded-full bg-muted px-3 py-1 text-xs font-semibold text-muted-foreground"
                                    >
                                        <BookOpen class="h-3.5 w-3.5" />
                                        {{ props.deck.source.label }}
                                    </span>
                                    <Link
                                        :href="props.deck.source.url"
                                        data-testid="study-open-lesson"
                                        class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground transition-colors hover:bg-primary/90"
                                    >
                                        <BookOpen class="h-4 w-4" />
                                        View lesson
                                    </Link>
                                </div>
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
                        </div>
                    </template>
                    <template #right>
                        <div
                            class="flex h-full min-h-[12rem] items-center justify-center"
                        >
                            <Layers class="h-16 w-16 text-primary/40" />
                        </div>
                    </template>
                </PathHero>

                <!-- Learning path: one primary action driven by where the student is -->
                <section
                    data-testid="deck-path"
                    class="surface-card mt-3 p-4 sm:mt-4 sm:p-5"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <p
                            class="mr-1 text-[11px] font-semibold tracking-[0.14em] text-muted-foreground"
                        >
                            Your path
                        </p>
                        <template
                            v-for="(step, index) in pathSteps"
                            :key="step.key"
                        >
                            <span
                                v-if="index > 0"
                                class="h-0.5 w-5 rounded-full transition-colors"
                                :class="
                                    pathSteps[index - 1] &&
                                    pathSteps[index - 1].done
                                        ? 'bg-emerald-500/60'
                                        : 'bg-border'
                                "
                                aria-hidden="true"
                            ></span>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold transition-colors"
                                :class="
                                    step.done
                                        ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300'
                                        : step.current
                                          ? 'bg-brand text-white shadow-xs'
                                          : 'bg-muted text-muted-foreground'
                                "
                            >
                                <CheckCircle2
                                    v-if="step.done"
                                    class="h-3.5 w-3.5"
                                />
                                <span
                                    v-else
                                    class="inline-flex h-4 w-4 items-center justify-center rounded-full text-[10px] font-bold tabular-nums"
                                    :class="
                                        step.current
                                            ? 'bg-white/20 text-white'
                                            : 'bg-background/70 text-muted-foreground'
                                    "
                                >
                                    {{ index + 1 }}
                                </span>
                                {{ step.label }}
                            </span>
                        </template>
                    </div>

                    <div
                        v-if="pathAction && pathAction.kind !== 'lesson'"
                        class="mt-4 flex flex-wrap items-center gap-2"
                    >
                        <!-- Review next -->
                        <template v-if="pathAction.kind === 'review'">
                            <Link
                                v-if="props.active_session_id"
                                :href="
                                    studySession(props.active_session_id).url
                                "
                                data-testid="deck-path-action"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                            >
                                <Play class="h-4 w-4" />
                                Continue session
                            </Link>
                            <button
                                v-else
                                type="button"
                                data-testid="deck-path-action"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                @click="startReview"
                            >
                                <Play class="h-4 w-4" />
                                Review {{ queueSize }}
                            </button>
                        </template>

                        <!-- Learn the unseen cards first -->
                        <template v-else-if="pathAction.kind === 'learn'">
                            <Link
                                v-if="props.active_learn_session_id"
                                :href="
                                    studySession(props.active_learn_session_id)
                                        .url
                                "
                                data-testid="deck-path-action"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                            >
                                <Play class="h-4 w-4" />
                                Continue learning
                            </Link>
                            <button
                                v-else
                                type="button"
                                data-testid="deck-path-action"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                @click="startLearn"
                            >
                                <Play class="h-4 w-4" />
                                Learn {{ props.counts.total_new }} new
                                {{
                                    props.counts.total_new === 1
                                        ? 'card'
                                        : 'cards'
                                }}
                            </button>
                        </template>

                        <!-- Practice next -->
                        <button
                            v-else-if="pathAction.kind === 'practice'"
                            type="button"
                            data-testid="deck-path-action"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-emerald-600 px-5 text-sm font-bold text-white hover:bg-emerald-600/90"
                            @click="startPractice"
                        >
                            <GraduationCap class="h-4 w-4" />
                            Practice ({{ props.practice_count }})
                        </button>

                        <!-- Continue the source course -->
                        <Link
                            v-else-if="pathAction.kind === 'course'"
                            :href="pathAction.href"
                            data-testid="deck-path-action"
                            class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                        >
                            Continue course
                            <ArrowRight class="h-4 w-4" />
                        </Link>

                        <p
                            v-if="
                                pathAction.kind === 'caught_up' && nextDueLabel
                            "
                            class="text-sm font-semibold text-muted-foreground"
                        >
                            All caught up — next review {{ nextDueLabel }}.
                        </p>
                    </div>
                </section>

                <!-- Mastery (sidebar on wide screens) -->
                <section
                    v-if="props.mastery.total > 0"
                    data-testid="deck-mastery"
                    class="surface-card mt-3 p-4 sm:mt-3 sm:p-5 xl:hidden"
                >
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-bold">Mastery</h2>
                        <p class="text-xs font-semibold text-muted-foreground">
                            {{ props.mastery.seen }} of
                            {{ props.mastery.total }}
                            cards seen
                        </p>
                    </div>
                    <div
                        v-if="props.mastery.seen > 0"
                        class="mt-3 flex h-2.5 gap-1 overflow-hidden rounded-full"
                        role="img"
                        :aria-label="`Mastery: ${props.mastery.new} new, ${props.mastery.learning} learning, ${props.mastery.young} young, ${props.mastery.mature} mature`"
                    >
                        <span
                            v-for="bucket in masteryBuckets"
                            :key="bucket.key"
                            class="h-full transition-all"
                            :class="bucket.class"
                            :style="{ width: bucketWidth(bucket.count) }"
                        ></span>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1">
                        <span
                            v-for="bucket in masteryBuckets"
                            :key="bucket.key"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground"
                        >
                            <span
                                class="h-2.5 w-2.5 rounded-sm"
                                :class="bucket.class"
                                aria-hidden="true"
                            ></span>
                            {{ bucket.label }} · {{ bucket.count }}
                        </span>
                    </div>
                </section>

                <div
                    class="mt-3 grid gap-3 sm:gap-5 xl:grid-cols-[minmax(0,1fr)_21rem] xl:items-start"
                >
                    <div class="flex min-w-0 flex-col gap-3 sm:gap-5">
                        <section
                            v-if="props.expired"
                            class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 dark:text-amber-300"
                        >
                            Your previous review session expired to keep your
                            queue fresh. Start a new one below.
                        </section>

                        <section
                            v-if="emptyNotice"
                            class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 dark:text-amber-300"
                        >
                            <template v-if="limitReached">
                                You have reached today's review limit for this
                                deck. Come back tomorrow for the next batch.
                            </template>
                            <template v-else>
                                Nothing is due in this deck right now. Come back
                                later.
                            </template>
                        </section>

                        <section
                            v-if="emptyPracticeNotice"
                            class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 dark:text-amber-300"
                        >
                            Practice needs at least one multiple-choice, true /
                            false or identification card.
                        </section>

                        <section
                            class="hidden grid-cols-3 gap-2 sm:gap-3 md:grid xl:hidden"
                        >
                            <div
                                class="surface-card min-w-0 px-3 py-3 sm:px-4 sm:py-3.5"
                            >
                                <p
                                    class="text-xl leading-none font-semibold sm:text-2xl"
                                >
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
                                <p
                                    class="text-xl leading-none font-semibold sm:text-2xl"
                                >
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
                                <p
                                    class="text-xl leading-none font-semibold sm:text-2xl"
                                >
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
                            class="surface-card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5"
                        >
                            <div class="flex min-w-0 flex-1 items-start gap-3">
                                <span
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                                >
                                    <RotateCcw class="h-5 w-5" />
                                </span>
                                <div class="min-w-0">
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
                                            {{ props.counts.new }} new cards in
                                            this queue.
                                        </template>
                                        <template v-else-if="limitReached">
                                            You reviewed
                                            {{
                                                props.counts
                                                    .reviews_remaining === 0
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
                                            No cards are due today. New cards
                                            reset with your deck limits.
                                        </template>
                                    </p>
                                </div>
                            </div>

                            <div
                                class="flex w-full shrink-0 items-center gap-2 sm:w-auto"
                                :class="{
                                    'max-sm:hidden':
                                        queueSize === 0 &&
                                        !props.active_session_id,
                                }"
                            >
                                <Link
                                    v-if="props.active_session_id"
                                    :href="
                                        studySession(props.active_session_id)
                                            .url
                                    "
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
                                    {{
                                        limitReached
                                            ? 'Limit reached'
                                            : 'Nothing due'
                                    }}
                                </span>
                            </div>
                        </section>

                        <section
                            v-if="props.practice_count > 0"
                            data-tour="study-deck-practice"
                            class="surface-card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5"
                        >
                            <div class="flex min-w-0 flex-1 items-start gap-3">
                                <span
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
                                >
                                    <GraduationCap class="h-5 w-5" />
                                </span>
                                <div>
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <p class="text-sm font-bold">
                                            Practice
                                        </p>
                                        <span
                                            v-if="props.practice_xp_claimed"
                                            data-testid="deck-practice-xp-status"
                                            class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground"
                                        >
                                            <CheckCircle2
                                                class="h-3 w-3 text-emerald-600 dark:text-emerald-400"
                                            />
                                            XP claimed · Free practice
                                        </span>
                                        <span
                                            v-else-if="
                                                (props.practice_xp_reward ??
                                                    10) > 0
                                            "
                                            data-testid="deck-practice-xp-status"
                                            class="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300"
                                        >
                                            +{{
                                                props.practice_xp_reward ?? 10
                                            }}
                                            XP one-time
                                        </span>
                                        <span
                                            v-else
                                            data-testid="deck-practice-xp-status"
                                            class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground"
                                        >
                                            Free practice
                                        </span>
                                    </div>
                                    <p
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        {{ props.practice_count }} questions
                                        graded instantly. Practice does not
                                        change your review schedule.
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
                            class="surface-card hidden p-4 sm:p-5 md:block"
                        >
                            <h2 class="text-sm font-bold">How review works</h2>
                            <ul
                                class="mt-2 space-y-1.5 text-sm text-muted-foreground"
                            >
                                <li>
                                    Each card asks you to recall the answer,
                                    then rates your recall.
                                </li>
                                <li>
                                    Again brings the card back in this session;
                                    Easy pushes it out furthest.
                                </li>
                                <li>
                                    Due dates are set by the scheduler, so the
                                    deck stays small on busy days.
                                </li>
                            </ul>
                        </section>
                        <!-- Card browser: front-only until a card has been studied -->
                        <section
                            v-if="props.cards_meta.total > 0"
                            data-testid="deck-card-browser"
                            class="surface-card p-4 sm:p-5"
                        >
                            <button
                                type="button"
                                class="flex w-full items-center justify-between gap-2 text-left"
                                :aria-expanded="browserOpen"
                                @click="browserOpen = !browserOpen"
                            >
                                <h2 class="text-sm font-bold">
                                    Cards in this deck ({{
                                        props.cards_meta.total
                                    }})
                                </h2>
                                <span
                                    class="text-xs font-semibold text-primary"
                                    aria-hidden="true"
                                >
                                    {{ browserOpen ? 'Hide' : 'Browse' }}
                                    <ChevronDown
                                        class="inline h-3.5 w-3.5 transition-transform"
                                        :class="browserOpen ? 'rotate-180' : ''"
                                    />
                                </span>
                            </button>

                            <div v-if="browserOpen" class="mt-4">
                                <ul class="divide-y divide-border/60">
                                    <li
                                        v-for="card in props.cards"
                                        :key="card.id"
                                        class="flex items-start justify-between gap-3 py-2.5"
                                    >
                                        <div class="min-w-0">
                                            <p class="text-sm leading-6">
                                                {{ card.front }}
                                            </p>
                                            <p
                                                v-if="card.back"
                                                class="mt-0.5 text-xs leading-5 text-muted-foreground"
                                            >
                                                {{ card.back }}
                                            </p>
                                        </div>
                                        <div
                                            class="flex shrink-0 items-center gap-1.5"
                                        >
                                            <span
                                                v-if="card.weak"
                                                class="inline-flex items-center gap-1 rounded-full bg-red-500/10 px-2 py-0.5 text-[10px] font-bold text-red-600 dark:text-red-300"
                                            >
                                                Weak
                                            </span>
                                            <span
                                                class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground"
                                            >
                                                {{ bucketLabels[card.bucket] }}
                                            </span>
                                            <span
                                                class="hidden rounded-full bg-muted px-2 py-0.5 text-[10px] font-semibold text-muted-foreground sm:inline"
                                            >
                                                {{ card.type_label }}
                                            </span>
                                        </div>
                                    </li>
                                </ul>

                                <div
                                    v-if="props.cards_meta.last_page > 1"
                                    class="mt-4 flex items-center justify-between"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border px-3 text-xs font-bold disabled:opacity-40"
                                        :disabled="
                                            props.cards_meta.current_page <= 1
                                        "
                                        @click="
                                            goToCardPage(
                                                props.cards_meta.current_page -
                                                    1,
                                            )
                                        "
                                    >
                                        <ArrowLeft class="h-3.5 w-3.5" />
                                        Previous
                                    </button>
                                    <p
                                        class="text-xs font-semibold text-muted-foreground"
                                    >
                                        Page
                                        {{ props.cards_meta.current_page }} of
                                        {{ props.cards_meta.last_page }}
                                    </p>
                                    <button
                                        type="button"
                                        class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border px-3 text-xs font-bold disabled:opacity-40"
                                        :disabled="
                                            props.cards_meta.current_page >=
                                            props.cards_meta.last_page
                                        "
                                        @click="
                                            goToCardPage(
                                                props.cards_meta.current_page +
                                                    1,
                                            )
                                        "
                                    >
                                        Next
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                        </section>
                    </div>

                    <aside
                        class="flex min-w-0 flex-col gap-3 sm:gap-5 xl:sticky xl:top-6"
                    >
                        <section
                            v-if="props.mastery.total > 0"
                            data-testid="deck-mastery"
                            class="surface-card hidden p-4 sm:p-5 xl:block"
                        >
                            <div class="flex items-center justify-between">
                                <h2 class="text-sm font-bold">Mastery</h2>
                                <p
                                    class="text-xs font-semibold text-muted-foreground"
                                >
                                    {{ props.mastery.seen }} of
                                    {{ props.mastery.total }}
                                    cards seen
                                </p>
                            </div>
                            <div
                                v-if="props.mastery.seen > 0"
                                class="mt-3 flex h-2.5 gap-1 overflow-hidden rounded-full"
                                role="img"
                                :aria-label="`Mastery: ${props.mastery.new} new, ${props.mastery.learning} learning, ${props.mastery.young} young, ${props.mastery.mature} mature`"
                            >
                                <span
                                    v-for="bucket in masteryBuckets"
                                    :key="bucket.key"
                                    class="h-full transition-all"
                                    :class="bucket.class"
                                    :style="{
                                        width: bucketWidth(bucket.count),
                                    }"
                                ></span>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1">
                                <span
                                    v-for="bucket in masteryBuckets"
                                    :key="bucket.key"
                                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground"
                                >
                                    <span
                                        class="h-2.5 w-2.5 rounded-sm"
                                        :class="bucket.class"
                                        aria-hidden="true"
                                    ></span>
                                    {{ bucket.label }} · {{ bucket.count }}
                                </span>
                            </div>
                        </section>

                        <section
                            class="surface-card hidden p-4 sm:p-5 xl:block"
                        >
                            <h2 class="text-sm font-bold">This deck</h2>
                            <dl class="mt-3 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <dt
                                        class="text-xs font-semibold text-muted-foreground"
                                    >
                                        Due now
                                    </dt>
                                    <dd class="text-sm font-semibold">
                                        {{ props.counts.due }}
                                    </dd>
                                </div>
                                <div class="flex items-center justify-between">
                                    <dt
                                        class="text-xs font-semibold text-muted-foreground"
                                    >
                                        New cards today
                                    </dt>
                                    <dd class="text-sm font-semibold">
                                        {{ props.counts.new }}
                                    </dd>
                                </div>
                                <div class="flex items-center justify-between">
                                    <dt
                                        class="text-xs font-semibold text-muted-foreground"
                                    >
                                        Cards in deck
                                    </dt>
                                    <dd class="text-sm font-semibold">
                                        {{ props.deck.cards_count }}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                    </aside>
                </div>
            </div>
        </div>

        <OnboardingTour
            ref="studyDeckTourRef"
            tour-id="study-deck"
            :steps="studyDeckTourSteps"
        />
    </AppLayout>
</template>
