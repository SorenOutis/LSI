<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    GraduationCap,
    Layers,
    Play,
    RotateCcw,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import {
    index as studyIndex,
    session as studySession,
    show as studyShow,
    start as studyStart,
} from '@/routes/study';
import { start as studyPracticeStart } from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface Deck {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    cards_count: number;
    sections: { id: number; name: string }[];
}

const props = defineProps<{
    deck: Deck;
    counts: { new: number; due: number; total_new: number; total_due: number };
    active_session_id: number | null;
    practice_count: number;
}>();

const page = usePage();
const emptyNotice = computed(() => page.url.includes('empty=1'));
const emptyPracticeNotice = computed(() => page.url.includes('practice=empty'));
const queueSize = computed(() => props.counts.new + props.counts.due);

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

                <header
                    class="surface-card mt-3 flex flex-col gap-3 p-4 sm:mt-4 sm:p-6"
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
                </header>

                <section
                    v-if="emptyNotice"
                    class="mt-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 sm:mt-5 dark:text-amber-300"
                >
                    Nothing is due in this deck right now. Come back later.
                </section>

                <section
                    v-if="emptyPracticeNotice"
                    class="mt-3 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 sm:mt-5 dark:text-amber-300"
                >
                    Practice needs at least one multiple-choice, true / false or
                    identification card.
                </section>

                <section class="mt-3 grid grid-cols-3 gap-2 sm:mt-5 sm:gap-3">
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
                                        : 'You are all caught up'
                                }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="queueSize > 0">
                                    {{ props.counts.due }} due and
                                    {{ props.counts.new }} new cards in this
                                    queue.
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
                            Nothing due
                        </span>
                    </div>
                </section>

                <section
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
                                <template v-if="props.practice_count > 0">
                                    {{ props.practice_count }} questions graded
                                    instantly. Practice does not change your
                                    review schedule.
                                </template>
                                <template v-else>
                                    Add multiple-choice, true / false or
                                    identification cards to unlock practice.
                                </template>
                            </p>
                        </div>
                    </div>

                    <button
                        v-if="props.practice_count > 0"
                        type="button"
                        class="inline-flex min-h-11 shrink-0 items-center justify-center gap-1.5 rounded-xl border border-emerald-600/30 bg-emerald-500/10 px-4 text-sm font-bold text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300"
                        @click="startPractice"
                    >
                        <GraduationCap class="h-4 w-4" />
                        Practice ({{ props.practice_count }})
                    </button>
                </section>

                <section class="surface-card mt-3 p-4 sm:mt-5 sm:p-5">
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
    </AppLayout>
</template>
