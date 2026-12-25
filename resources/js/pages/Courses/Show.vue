<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeft,
    Award,
    BookOpen,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    Clock,
    GraduationCap,
    Info,
    Layers,
    Lock,
    PlayCircle,
    Sparkles,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import CoursePaywallModal from '@/components/courses/CoursePaywallModal.vue';
import type {
    CoursePaywallState,
    PaymentNoticeData,
} from '@/components/courses/CoursePaywallModal.vue';
import PaymentConfirmationModal from '@/components/courses/PaymentConfirmationModal.vue';
import type { PaymentConfirmationData } from '@/components/courses/PaymentConfirmationModal.vue';
import PathHero from '@/components/study/PathHero.vue';
import PathRail from '@/components/study/PathRail.vue';
import PathSteps from '@/components/study/PathSteps.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import {
    certificates as studyCertificates,
    index as studyIndex,
    show as studyShow,
    start as studyStart,
} from '@/routes/study';
import { start as studyPracticeStart } from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface Lesson {
    id: number;
    uuid?: string;
    title: string;
    sortOrder: number;
    completed: boolean;
    locked?: boolean;
    paywallLocked?: boolean;
    quizScore: number | null;
    hasQuiz: boolean;
    estimatedMinutes?: number | null;
}

interface Module {
    id: number;
    title: string;
    description: string | null;
    sortOrder: number;
    lessons: Lesson[];
}

interface CourseNextLesson {
    id: number;
    uuid?: string;
    title: string;
    paywalled?: boolean;
    url: string;
}

interface CourseData {
    id: number;
    uuid?: string;
    name: string;
    description: string | null;
    cover_photo: string | null;
    totalLessons: number;
    completedLessons: number;
    progress: number;
    certificateStatus?: 'enabled' | 'coming_soon' | 'disabled';
    certificateId?: number | null;
    enforceSequence?: boolean;
    totalMinutes?: number;
    lessonCount?: number;
    nextLesson?: CourseNextLesson | null;
}

interface CourseDeck {
    id: number;
    title: string;
    lesson_title: string | null;
    cards_count: number;
    practice_count: number;
}

const props = defineProps<{
    course: CourseData;
    modules: Module[];
    decks: CourseDeck[];
    paywall?: CoursePaywallState;
    openPaywall?: boolean;
    paymentConfirmation?: PaymentConfirmationData | null;
    paymentNotice?: PaymentNoticeData | null;
}>();

const paywallModalOpen = ref(
    Boolean(props.openPaywall && props.paywall?.locked),
);
const paywallInitialTab = ref<'checkout' | 'section'>('checkout');
const confirmationOpen = ref(Boolean(props.paymentConfirmation));
const noticeDismissed = ref(false);

const openPaywallModal = (tab: 'checkout' | 'section' = 'checkout'): void => {
    paywallInitialTab.value = tab;
    paywallModalOpen.value = true;
};

watch(
    () => props.openPaywall,
    (shouldOpen) => {
        if (shouldOpen && props.paywall?.locked) {
            openPaywallModal('checkout');
        }
    },
);

watch(
    () => props.paymentConfirmation,
    (confirmation) => {
        if (confirmation) {
            confirmationOpen.value = true;
            paywallModalOpen.value = false;
        }
    },
);

watch(
    () => props.paymentNotice,
    (notice) => {
        if (notice) {
            noticeDismissed.value = false;
        }
    },
);

const nextLessonIsPaywalled = computed(
    () =>
        Boolean(props.paywall?.locked) &&
        Boolean(
            (props.course.nextLesson as CourseNextLesson | null)?.paywalled,
        ),
);

const courseRouteKey = computed(() => props.course.uuid ?? props.course.id);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex().url },
    { title: props.course.name, href: `/courses/${courseRouteKey.value}` },
];

const flatLessons = computed(() => props.modules.flatMap((mod) => mod.lessons));

const lessonPosition = (lessonId: number): number =>
    flatLessons.value.findIndex((lesson) => lesson.id === lessonId) + 1;

const nextLesson = computed(
    () =>
        props.course.nextLesson ??
        flatLessons.value.find((lesson) => !lesson.completed) ??
        null,
);

const lessonHref = (lessonId: number): string => {
    const match = flatLessons.value.find((lesson) => lesson.id === lessonId);
    const lessonKey = match?.uuid ?? lessonId;

    return `/courses/${courseRouteKey.value}/lessons/${lessonKey}`;
};

const startReview = (deckId: number): void => {
    router.post(studyStart(deckId).url);
};

const startPractice = (deckId: number): void => {
    router.post(studyPracticeStart(deckId).url);
};

const collapsedModules = ref<Set<number>>(new Set());

const isModuleExpanded = (moduleId: number): boolean =>
    !collapsedModules.value.has(moduleId);

const toggleModule = (moduleId: number): void => {
    const next = new Set(collapsedModules.value);

    if (next.has(moduleId)) {
        next.delete(moduleId);
    } else {
        next.add(moduleId);
    }

    collapsedModules.value = next;
};

const remainingMinutes = computed(() =>
    flatLessons.value
        .filter((lesson) => !lesson.completed)
        .reduce((sum, lesson) => sum + (lesson.estimatedMinutes ?? 0), 0),
);

const minutesLeftLabel = computed(() => {
    const minutes = remainingMinutes.value;

    if (minutes <= 0) {
        return null;
    }

    if (minutes < 60) {
        return `${minutes} min left`;
    }

    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return rest > 0 ? `${hours} hr ${rest} min left` : `${hours} hr left`;
});

const stepsDoneLabel = computed(
    () =>
        `${props.course.completedLessons} of ${props.course.totalLessons} steps done`,
);

const moduleCompletedCount = (mod: Module): number =>
    mod.lessons.filter((lesson) => lesson.completed).length;

const moduleMinutes = (mod: Module): number =>
    mod.lessons.reduce(
        (sum, lesson) => sum + (lesson.estimatedMinutes ?? 0),
        0,
    );

const totalMinutes = computed(
    () =>
        props.course.totalMinutes ??
        flatLessons.value.reduce(
            (sum, lesson) => sum + (lesson.estimatedMinutes ?? 0),
            0,
        ),
);

const lessonCount = computed(
    () => props.course.lessonCount ?? flatLessons.value.length,
);

const moduleCount = computed(() => props.modules.length);

const deckMeta = (deck: CourseDeck): string => {
    const parts = [`${deck.cards_count} cards`];

    if (deck.practice_count > 0) {
        parts.push(
            `${deck.practice_count} practice ${deck.practice_count === 1 ? 'question' : 'questions'}`,
        );
    }

    return parts.join(' · ');
};

const nextLessonTitle = computed(() => {
    const nl = nextLesson.value as { title?: string } | null;
    return nl?.title ?? null;
});

const nextLessonUrl = computed(() => {
    const nl = nextLesson.value as { url?: string } | null;
    return nl?.url ?? null;
});
</script>

<template>
    <Head :title="course.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="student-ui w-full bg-background p-4 sm:p-6 md:p-8">
            <div class="w-full space-y-8">
                <!-- Back link -->
                <div>
                    <Link
                        :href="studyIndex().url"
                        class="-ml-2 inline-flex min-h-10 items-center gap-1.5 rounded-xl px-2 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Study hub
                    </Link>
                </div>

                <!-- Payment status notice (dismissible Apple HIG banner) -->
                <div
                    v-if="
                        paymentNotice && !paywallModalOpen && !noticeDismissed
                    "
                    data-testid="course-payment-notice"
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

                <!-- Hero panel -->
                <PathHero>
                    <template #left>
                        <div class="space-y-4">
                            <div class="flex flex-wrap items-center gap-2">
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold text-brand"
                                >
                                    <GraduationCap class="h-3.5 w-3.5" />
                                    Learning path
                                </span>
                                <span
                                    v-if="course.progress >= 100"
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300"
                                >
                                    <CheckCircle2 class="h-3 w-3" />
                                    Completed
                                </span>
                            </div>

                            <p
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                {{ moduleCount }} module{{
                                    moduleCount === 1 ? '' : 's'
                                }}
                                ·
                                {{
                                    course.certificateStatus === 'enabled'
                                        ? 'Certificate available'
                                        : course.certificateStatus ===
                                            'coming_soon'
                                          ? 'Certificate coming soon'
                                          : 'No certificate'
                                }}
                            </p>

                            <h1
                                class="text-3xl font-extrabold tracking-tight text-balance sm:text-5xl"
                            >
                                {{ course.name }}
                            </h1>

                            <p
                                v-if="course.description"
                                class="max-w-xl text-sm leading-6 text-muted-foreground"
                            >
                                {{ course.description }}
                            </p>

                            <div
                                class="flex flex-wrap items-center gap-2 text-xs font-semibold text-muted-foreground tabular-nums"
                            >
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-card px-3 py-1.5"
                                >
                                    <BookOpen class="h-3.5 w-3.5" />
                                    {{ moduleCount }}
                                    {{
                                        moduleCount === 1 ? 'module' : 'modules'
                                    }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1.5 rounded-full bg-card px-3 py-1.5"
                                >
                                    {{ lessonCount }}
                                    {{
                                        lessonCount === 1 ? 'lesson' : 'lessons'
                                    }}
                                </span>
                                <span
                                    v-if="totalMinutes > 0"
                                    class="inline-flex items-center gap-1.5 rounded-full bg-card px-3 py-1.5"
                                >
                                    <Clock class="h-3.5 w-3.5" />
                                    {{ totalMinutes }} min
                                </span>
                            </div>

                            <div class="space-y-2">
                                <div
                                    class="flex items-center justify-between text-xs font-semibold text-muted-foreground"
                                >
                                    <span>
                                        {{
                                            course.completedLessons > 0
                                                ? `${course.progress}% complete`
                                                : 'Not started yet'
                                        }}
                                    </span>
                                    <span class="tabular-nums">
                                        {{ stepsDoneLabel }}
                                        <span
                                            v-if="minutesLeftLabel"
                                            class="text-muted-foreground/70"
                                        >
                                            · {{ minutesLeftLabel }}
                                        </span>
                                    </span>
                                </div>
                                <div
                                    class="flex gap-1"
                                    role="progressbar"
                                    :aria-valuenow="course.progress"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="`${course.name} progress`"
                                >
                                    <span
                                        v-for="i in Math.max(
                                            1,
                                            course.totalLessons,
                                        )"
                                        :key="i"
                                        class="h-1.5 flex-1 rounded"
                                        :class="
                                            i <= course.completedLessons
                                                ? 'bg-brand'
                                                : 'bg-muted'
                                        "
                                    ></span>
                                </div>
                            </div>

                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-center"
                            >
                                <button
                                    v-if="nextLessonIsPaywalled && paywall"
                                    type="button"
                                    data-testid="course-unlock-cta"
                                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-xl bg-amber-500 px-5 text-sm font-semibold text-zinc-950 transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97]"
                                    @click="openPaywallModal('checkout')"
                                >
                                    <Lock class="h-4 w-4" />
                                    Unlock Module 2+ ({{ paywall.priceLabel }})
                                    <ChevronRight class="h-4 w-4" />
                                </button>
                                <Link
                                    v-else-if="nextLessonUrl"
                                    :href="nextLessonUrl"
                                    data-testid="course-continue"
                                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand px-5 text-sm font-semibold text-white transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97]"
                                >
                                    <PlayCircle class="h-4 w-4" />
                                    {{
                                        course.completedLessons > 0
                                            ? 'Continue'
                                            : 'Start course'
                                    }}
                                    <ChevronRight class="h-4 w-4" />
                                </Link>
                                <Link
                                    v-else-if="
                                        course.progress >= 100 &&
                                        course.certificateId &&
                                        (course.certificateStatus ??
                                            'enabled') === 'enabled'
                                    "
                                    :href="
                                        studyCertificates({
                                            query: {
                                                preview: course.certificateId,
                                            },
                                        }).url
                                    "
                                    data-testid="course-view-certificate"
                                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-5 text-sm font-semibold text-white transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97]"
                                >
                                    <Award class="h-4 w-4" />
                                    View certificate
                                    <ChevronRight class="h-4 w-4" />
                                </Link>
                                <button
                                    v-if="
                                        course.certificateStatus ===
                                        'coming_soon'
                                    "
                                    type="button"
                                    disabled
                                    data-testid="course-certificate-coming-soon"
                                    class="inline-flex min-h-11 cursor-not-allowed items-center justify-center gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 text-sm font-semibold text-amber-700 opacity-90 dark:text-amber-300"
                                >
                                    <Award class="h-4 w-4" />
                                    Certificate coming soon
                                </button>
                            </div>

                            <p
                                v-if="nextLessonTitle"
                                class="text-sm font-medium text-muted-foreground"
                            >
                                Next:
                                <span class="text-foreground">{{
                                    nextLessonTitle
                                }}</span>
                            </p>
                        </div>
                    </template>

                    <template #right>
                        <div
                            class="flex h-full min-h-[12rem] items-center justify-center"
                        >
                            <img
                                v-if="course.cover_photo"
                                :src="course.cover_photo"
                                :alt="course.name"
                                class="h-full w-full rounded-2xl object-cover"
                            />
                            <div
                                v-else
                                class="flex flex-col items-center gap-3 text-center"
                            >
                                <span
                                    class="flex h-20 w-20 items-center justify-center rounded-3xl bg-card text-brand"
                                >
                                    <GraduationCap class="h-10 w-10" />
                                </span>
                                <span
                                    class="text-2xl font-extrabold tracking-tight text-brand"
                                >
                                    {{
                                        course.name
                                            .split(/\s+/)
                                            .filter((w) =>
                                                /^[A-Za-z0-9]/.test(w),
                                            )
                                            .map((w) => w[0])
                                            .join('')
                                            .slice(0, 3)
                                            .toUpperCase()
                                    }}
                                </span>
                            </div>
                        </div>
                        <!-- decorative dots -->
                        <span
                            class="pointer-events-none absolute top-4 right-4 h-2 w-2 rounded-full bg-brand/30"
                            aria-hidden="true"
                        ></span>
                        <span
                            class="pointer-events-none absolute bottom-6 left-6 h-1.5 w-1.5 rounded-full bg-brand/20"
                            aria-hidden="true"
                        ></span>
                    </template>
                </PathHero>

                <div class="grid gap-6 lg:grid-cols-12">
                    <div class="space-y-6 lg:col-span-8">
                        <!-- Your path -->
                        <section class="space-y-4" data-testid="course-lessons">
                            <div>
                                <h2
                                    class="text-base font-semibold tracking-tight"
                                >
                                    Your path
                                </h2>
                                <p class="mt-0.5 text-xs text-muted-foreground">
                                    Do the modules in order. Each one unlocks
                                    the next.
                                </p>
                            </div>

                            <!-- Guest Paywall Banner -->
                            <div
                                v-if="paywall?.locked"
                                data-testid="course-paywall-banner"
                                class="flex flex-col gap-3 rounded-2xl border border-amber-500/35 bg-amber-500/10 p-4 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="flex items-start gap-3">
                                    <span
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-500/20 text-amber-700 dark:text-amber-300"
                                    >
                                        <Lock class="h-4 w-4" />
                                    </span>
                                    <div>
                                        <p
                                            class="text-sm font-semibold text-foreground"
                                        >
                                            Module 1 is free — unlock Modules 2+
                                        </p>
                                        <p
                                            class="mt-0.5 text-xs text-muted-foreground"
                                        >
                                            Upgrade for {{ paywall.priceLabel }}
                                            (demo checkout) or join a class
                                            section with your instructor's code
                                            to unlock everything free.
                                        </p>
                                    </div>
                                </div>
                                <div class="flex shrink-0 flex-wrap gap-2">
                                    <button
                                        type="button"
                                        data-testid="paywall-banner-unlock"
                                        class="inline-flex min-h-9 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-3.5 text-xs font-semibold text-background transition-opacity hover:opacity-90"
                                        @click="openPaywallModal('checkout')"
                                    >
                                        Unlock full access
                                    </button>
                                    <button
                                        type="button"
                                        data-testid="paywall-banner-join"
                                        class="inline-flex min-h-9 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                                        @click="openPaywallModal('section')"
                                    >
                                        Join section (Free)
                                    </button>
                                </div>
                            </div>

                            <PathSteps>
                                <div
                                    v-for="(mod, mIdx) in modules"
                                    :key="mod.id"
                                    class="surface-card overflow-hidden"
                                >
                                    <button
                                        type="button"
                                        class="flex w-full cursor-pointer items-start justify-between gap-4 px-5 py-4 text-left transition-colors hover:bg-muted/35"
                                        :aria-expanded="
                                            isModuleExpanded(mod.id)
                                        "
                                        @click="toggleModule(mod.id)"
                                    >
                                        <div class="min-w-0 flex-1">
                                            <div
                                                class="flex flex-wrap items-center gap-2"
                                            >
                                                <span
                                                    class="rounded-md bg-muted px-2 py-0.5 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                                                >
                                                    Module
                                                </span>
                                                <span
                                                    class="text-xs font-semibold text-muted-foreground tabular-nums"
                                                >
                                                    STEP {{ mIdx + 1 }}
                                                </span>
                                                <span
                                                    v-if="
                                                        mIdx > 0 &&
                                                        paywall?.locked
                                                    "
                                                    data-testid="module-paywall-badge"
                                                    class="inline-flex items-center gap-1 rounded-full border border-amber-500/35 bg-amber-500/15 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:text-amber-300"
                                                >
                                                    <Lock class="h-3 w-3" />
                                                    Locked
                                                </span>
                                                <span
                                                    class="text-xs font-semibold text-muted-foreground tabular-nums"
                                                >
                                                    {{ mod.lessons.length }}
                                                    {{
                                                        mod.lessons.length === 1
                                                            ? 'lesson'
                                                            : 'lessons'
                                                    }}
                                                </span>
                                                <span
                                                    v-if="
                                                        moduleMinutes(mod) > 0
                                                    "
                                                    class="text-xs font-semibold text-muted-foreground tabular-nums"
                                                >
                                                    {{ moduleMinutes(mod) }} min
                                                </span>
                                                <span
                                                    class="text-xs font-semibold tabular-nums"
                                                    :class="
                                                        mod.lessons.length >
                                                            0 &&
                                                        moduleCompletedCount(
                                                            mod,
                                                        ) === mod.lessons.length
                                                            ? 'text-emerald-600 dark:text-emerald-400'
                                                            : 'text-muted-foreground'
                                                    "
                                                >
                                                    {{
                                                        moduleCompletedCount(
                                                            mod,
                                                        )
                                                    }}/{{ mod.lessons.length }}
                                                    done
                                                </span>
                                            </div>
                                            <h3
                                                class="mt-1.5 text-base font-semibold tracking-tight text-foreground"
                                            >
                                                {{ mod.title }}
                                            </h3>
                                            <p
                                                v-if="mod.description"
                                                class="mt-1 text-xs leading-relaxed text-muted-foreground"
                                            >
                                                {{ mod.description }}
                                            </p>
                                            <div
                                                class="mt-3 h-1 overflow-hidden rounded-full bg-muted"
                                            >
                                                <div
                                                    class="h-full rounded-full bg-brand transition-[width] duration-300"
                                                    :style="{
                                                        width: `${
                                                            mod.lessons.length >
                                                            0
                                                                ? (moduleCompletedCount(
                                                                      mod,
                                                                  ) /
                                                                      mod
                                                                          .lessons
                                                                          .length) *
                                                                  100
                                                                : 0
                                                        }%`,
                                                    }"
                                                ></div>
                                            </div>
                                        </div>
                                        <ChevronDown
                                            class="mt-1 h-4 w-4 shrink-0 text-muted-foreground transition-transform duration-200"
                                            :class="
                                                isModuleExpanded(mod.id)
                                                    ? 'rotate-180'
                                                    : ''
                                            "
                                        />
                                    </button>

                                    <div
                                        v-show="isModuleExpanded(mod.id)"
                                        class="border-t border-border/60 px-3 py-3 sm:px-4"
                                    >
                                        <div class="relative space-y-1">
                                            <component
                                                :is="
                                                    lesson.paywallLocked
                                                        ? 'button'
                                                        : lesson.locked
                                                          ? 'div'
                                                          : Link
                                                "
                                                v-for="(
                                                    lesson, lIdx
                                                ) in mod.lessons"
                                                :key="lesson.id"
                                                :type="
                                                    lesson.paywallLocked
                                                        ? 'button'
                                                        : undefined
                                                "
                                                :href="
                                                    lesson.locked ||
                                                    lesson.paywallLocked
                                                        ? undefined
                                                        : lessonHref(lesson.id)
                                                "
                                                :data-testid="`course-lesson-${lesson.id}`"
                                                :data-locked="
                                                    lesson.locked
                                                        ? 'true'
                                                        : undefined
                                                "
                                                :data-paywall-locked="
                                                    lesson.paywallLocked
                                                        ? 'true'
                                                        : undefined
                                                "
                                                :aria-disabled="
                                                    lesson.locked &&
                                                    !lesson.paywallLocked
                                                        ? 'true'
                                                        : undefined
                                                "
                                                :title="
                                                    lesson.paywallLocked
                                                        ? 'Unlock full course access or join a section'
                                                        : lesson.locked
                                                          ? 'Complete the previous lesson to unlock'
                                                          : undefined
                                                "
                                                class="group relative flex w-full items-center gap-3.5 rounded-xl px-3 py-3 text-left transition-[background-color,border-color] duration-150"
                                                :class="
                                                    lesson.paywallLocked
                                                        ? 'cursor-pointer opacity-80 hover:bg-amber-500/10'
                                                        : lesson.locked
                                                          ? 'cursor-not-allowed opacity-60'
                                                          : nextLesson?.id ===
                                                              lesson.id
                                                            ? 'bg-brand/[0.06] ring-1 ring-brand/25 hover:bg-muted/55'
                                                            : 'hover:bg-muted/55'
                                                "
                                                @click="
                                                    lesson.paywallLocked
                                                        ? openPaywallModal(
                                                              'checkout',
                                                          )
                                                        : undefined
                                                "
                                            >
                                                <span
                                                    v-if="
                                                        lIdx <
                                                        mod.lessons.length - 1
                                                    "
                                                    class="pointer-events-none absolute top-11 bottom-[-0.75rem] left-[1.6rem] w-px"
                                                    :class="
                                                        lesson.completed
                                                            ? 'bg-emerald-500/40'
                                                            : 'bg-border/70'
                                                    "
                                                    aria-hidden="true"
                                                ></span>

                                                <span
                                                    class="relative z-10 flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                                                    :class="[
                                                        lesson.completed
                                                            ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                                            : lesson.locked
                                                              ? 'bg-muted text-muted-foreground/70'
                                                              : nextLesson?.id ===
                                                                  lesson.id
                                                                ? 'bg-brand text-white shadow-sm'
                                                                : 'bg-muted text-muted-foreground',
                                                    ]"
                                                >
                                                    <CheckCircle2
                                                        v-if="lesson.completed"
                                                        class="h-4 w-4"
                                                    />
                                                    <Lock
                                                        v-else-if="
                                                            lesson.locked
                                                        "
                                                        class="h-3.5 w-3.5"
                                                    />
                                                    <template v-else>
                                                        {{
                                                            lessonPosition(
                                                                lesson.id,
                                                            )
                                                        }}
                                                    </template>
                                                </span>

                                                <div class="min-w-0 flex-1">
                                                    <p
                                                        class="text-sm leading-snug font-medium"
                                                        :class="
                                                            lesson.completed ||
                                                            lesson.locked
                                                                ? 'text-muted-foreground'
                                                                : 'text-foreground'
                                                        "
                                                    >
                                                        {{ lesson.title }}
                                                    </p>
                                                    <div
                                                        class="mt-0.5 flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground"
                                                    >
                                                        <span
                                                            v-if="
                                                                lesson.estimatedMinutes
                                                            "
                                                            class="inline-flex items-center gap-1 tabular-nums"
                                                        >
                                                            <Clock
                                                                class="h-3 w-3"
                                                            />
                                                            {{
                                                                lesson.estimatedMinutes
                                                            }}
                                                            min
                                                        </span>
                                                        <span
                                                            v-if="
                                                                lesson.completed &&
                                                                lesson.quizScore !==
                                                                    null
                                                            "
                                                            class="inline-flex items-center gap-1 font-semibold text-emerald-600 tabular-nums dark:text-emerald-400"
                                                        >
                                                            <Sparkles
                                                                class="h-3 w-3"
                                                            />
                                                            Quiz
                                                            {{
                                                                lesson.quizScore
                                                            }}%
                                                        </span>
                                                        <span
                                                            v-else-if="
                                                                lesson.hasQuiz
                                                            "
                                                            class="inline-flex items-center gap-1"
                                                        >
                                                            <Sparkles
                                                                class="h-3 w-3"
                                                            />
                                                            Quiz included
                                                        </span>
                                                    </div>
                                                </div>

                                                <span
                                                    v-if="lesson.paywallLocked"
                                                    class="hidden shrink-0 items-center gap-1 rounded-full border border-amber-500/35 bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700 sm:inline-flex dark:text-amber-300"
                                                >
                                                    <Lock class="h-3 w-3" />
                                                    Unlock
                                                </span>
                                                <span
                                                    v-else-if="lesson.locked"
                                                    class="hidden shrink-0 items-center gap-1 rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground sm:inline-flex"
                                                >
                                                    <Lock class="h-3 w-3" />
                                                    Locked
                                                </span>
                                                <template v-else>
                                                    <span
                                                        v-if="lesson.completed"
                                                        class="hidden shrink-0 items-center gap-1 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 sm:inline-flex dark:text-emerald-300"
                                                    >
                                                        Done · Open again
                                                    </span>
                                                    <span
                                                        v-else-if="
                                                            nextLesson?.id ===
                                                            lesson.id
                                                        "
                                                        class="hidden shrink-0 rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold text-brand sm:inline-flex"
                                                    >
                                                        Continue · Read
                                                    </span>
                                                    <span
                                                        v-else
                                                        class="hidden shrink-0 rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold text-brand sm:inline-flex"
                                                    >
                                                        Up next
                                                    </span>
                                                    <ChevronRight
                                                        class="h-4 w-4 shrink-0 text-muted-foreground/50 transition-transform duration-150 group-hover:translate-x-0.5 group-hover:text-foreground"
                                                    />
                                                </template>
                                            </component>
                                        </div>
                                    </div>
                                </div>
                            </PathSteps>

                            <p
                                v-if="!flatLessons.length"
                                class="rounded-xl border border-dashed border-border/60 px-4 py-8 text-center text-sm text-muted-foreground"
                            >
                                This course has no lessons yet.
                            </p>
                        </section>

                        <!-- Practice decks -->
                        <section
                            v-if="decks.length"
                            class="space-y-4"
                            data-testid="course-practice-decks"
                        >
                            <div class="flex items-end justify-between gap-3">
                                <div>
                                    <h2
                                        class="text-base font-semibold tracking-tight"
                                    >
                                        Flashcards &amp; Practice Drills
                                    </h2>
                                    <p
                                        class="mt-0.5 text-xs text-muted-foreground"
                                    >
                                        Spaced-repetition decks and
                                        instant-feedback drills paired with this
                                        course.
                                    </p>
                                </div>
                                <GraduationCap
                                    class="h-4 w-4 text-muted-foreground/60"
                                />
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div
                                    v-for="deck in decks"
                                    :key="deck.id"
                                    class="surface-card flex flex-col justify-between gap-4 p-4"
                                >
                                    <div class="flex items-start gap-3">
                                        <span
                                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground"
                                        >
                                            <Layers class="h-4 w-4" />
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <Link
                                                :href="studyShow(deck.id).url"
                                                class="block truncate text-sm font-semibold text-foreground transition-colors hover:text-brand"
                                            >
                                                {{ deck.title }}
                                            </Link>
                                            <p
                                                class="mt-0.5 truncate text-xs text-muted-foreground"
                                            >
                                                {{ deckMeta(deck) }}
                                            </p>
                                            <p
                                                v-if="deck.lesson_title"
                                                class="mt-1 truncate text-[11px] font-medium text-muted-foreground/80"
                                            >
                                                From: {{ deck.lesson_title }}
                                            </p>
                                        </div>
                                    </div>

                                    <div
                                        class="flex items-center justify-end gap-2 border-t border-border/60 pt-3"
                                    >
                                        <button
                                            type="button"
                                            class="inline-flex min-h-10 cursor-pointer items-center rounded-xl border border-border bg-card px-3.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                                            @click="startReview(deck.id)"
                                        >
                                            Review
                                        </button>
                                        <button
                                            v-if="deck.practice_count > 0"
                                            type="button"
                                            class="inline-flex min-h-10 cursor-pointer items-center rounded-xl bg-foreground px-3.5 text-xs font-semibold text-background transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97]"
                                            @click="startPractice(deck.id)"
                                        >
                                            Practice
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>

                    <PathRail>
                        <section class="surface-card p-4">
                            <h3
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                What you'll cover
                            </h3>
                            <ul class="mt-3 space-y-2">
                                <li
                                    v-for="(mod, idx) in modules"
                                    :key="mod.id"
                                    class="flex items-start gap-2 text-sm"
                                >
                                    <span
                                        class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-muted text-[10px] font-bold text-muted-foreground tabular-nums"
                                    >
                                        {{ idx + 1 }}
                                    </span>
                                    <span class="text-foreground">{{
                                        mod.title
                                    }}</span>
                                </li>
                                <li
                                    v-if="!modules.length"
                                    class="text-sm text-muted-foreground"
                                >
                                    No modules yet.
                                </li>
                            </ul>
                        </section>

                        <section class="surface-card p-4">
                            <h3
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Certificate
                            </h3>
                            <p
                                class="mt-2 text-sm font-semibold text-foreground"
                            >
                                {{ course.name }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{
                                    course.certificateStatus === 'enabled'
                                        ? course.progress >= 100
                                            ? 'You have completed this course. Your certificate is ready.'
                                            : 'Complete the course to earn your certificate.'
                                        : course.certificateStatus ===
                                            'coming_soon'
                                          ? 'Certificate coming soon.'
                                          : 'No certificate for this course.'
                                }}
                            </p>
                        </section>

                        <section class="surface-card p-4">
                            <h3
                                class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                How each step works
                            </h3>
                            <ul
                                class="mt-3 space-y-2 text-sm text-muted-foreground"
                            >
                                <li>Lessons — read and complete each topic.</li>
                                <li>Quizzes — pass to finish a lesson.</li>
                                <li>Flashcards — spaced repetition review.</li>
                                <li>Practice drills — instant feedback.</li>
                            </ul>
                        </section>
                    </PathRail>
                </div>
            </div>
        </div>

        <CoursePaywallModal
            v-if="paywall"
            :open="paywallModalOpen"
            :paywall="paywall"
            :course-name="course.name"
            :initial-tab="paywallInitialTab"
            :notice="paymentNotice"
            @close="paywallModalOpen = false"
        />

        <PaymentConfirmationModal
            :open="confirmationOpen"
            :confirmation="paymentConfirmation ?? null"
            :course-name="course.name"
            @close="confirmationOpen = false"
        />
    </AppLayout>
</template>

<style scoped>
/* Motion tokens (rise) live in `resources/css/app.css`. */
</style>
