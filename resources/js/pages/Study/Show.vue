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
    router.post(studyStart(props.deck.id).url, {}, { preserveScroll: true });
};

const startPractice = (): void => {
    router.post(
        studyPracticeStart(props.deck.id).url,
        {},
        { preserveScroll: true },
    );
};
</script>

<template>
    <Head :title="props.deck.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-4xl px-4 py-6 md:px-6 md:py-8">
            <Link
                :href="studyIndex().url"
                class="inline-flex items-center gap-1.5 text-sm font-semibold text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="h-4 w-4" />
                All decks
            </Link>

            <header class="mt-4 flex flex-col gap-3">
                <div class="flex items-center gap-3">
                    <span
                        class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <Layers class="h-5 w-5" />
                    </span>
                    <div>
                        <h1
                            class="text-2xl font-black tracking-tight md:text-3xl"
                        >
                            {{ props.deck.title }}
                        </h1>
                        <p class="text-xs font-semibold text-muted-foreground">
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
                class="mt-5 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 dark:text-amber-300"
            >
                Nothing is due in this deck right now. Come back later.
            </section>

            <section
                v-if="emptyPracticeNotice"
                class="mt-5 rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm font-semibold text-amber-700 dark:text-amber-300"
            >
                Practice needs at least one multiple-choice, true / false or
                identification card.
            </section>

            <section class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div
                    class="rounded-2xl border border-border/60 bg-card px-4 py-4"
                >
                    <p class="text-2xl leading-none font-black">
                        {{ props.counts.due }}
                    </p>
                    <p class="text-xs font-semibold text-muted-foreground">
                        Due now
                    </p>
                </div>
                <div
                    class="rounded-2xl border border-border/60 bg-card px-4 py-4"
                >
                    <p class="text-2xl leading-none font-black">
                        {{ props.counts.new }}
                    </p>
                    <p class="text-xs font-semibold text-muted-foreground">
                        New cards today
                    </p>
                </div>
                <div
                    class="rounded-2xl border border-border/60 bg-card px-4 py-4"
                >
                    <p class="text-2xl leading-none font-black">
                        {{ props.deck.cards_count }}
                    </p>
                    <p class="text-xs font-semibold text-muted-foreground">
                        Cards in deck
                    </p>
                </div>
            </section>

            <section
                class="mt-5 flex flex-col gap-4 rounded-2xl border border-border/60 bg-card p-5 sm:flex-row sm:items-center sm:justify-between"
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
                                {{ props.counts.new }} new cards in this queue.
                            </template>
                            <template v-else>
                                No cards are due today. New cards reset with
                                your deck limits.
                            </template>
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <Link
                        v-if="props.active_session_id"
                        :href="studySession(props.active_session_id).url"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                    >
                        <Play class="h-4 w-4" />
                        Continue session
                    </Link>
                    <button
                        v-else-if="queueSize > 0"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                        @click="startReview"
                    >
                        <Play class="h-4 w-4" />
                        Start review
                    </button>
                    <span
                        v-else
                        class="inline-flex items-center gap-1.5 rounded-xl bg-muted px-4 py-2.5 text-sm font-bold text-muted-foreground"
                    >
                        <CheckCircle2 class="h-4 w-4" />
                        Nothing due
                    </span>
                </div>
            </section>

            <section
                class="mt-5 flex flex-col gap-4 rounded-2xl border border-border/60 bg-card p-5 sm:flex-row sm:items-center sm:justify-between"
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
                                instantly. Practice does not change your review
                                schedule.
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
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-emerald-600/30 bg-emerald-500/10 px-4 py-2.5 text-sm font-bold text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300"
                    @click="startPractice"
                >
                    <GraduationCap class="h-4 w-4" />
                    Practice ({{ props.practice_count }})
                </button>
            </section>

            <section
                class="mt-5 rounded-2xl border border-border/60 bg-card p-5"
            >
                <h2 class="text-sm font-bold">How review works</h2>
                <ul class="mt-2 space-y-1.5 text-sm text-muted-foreground">
                    <li>
                        Each card asks you to recall the answer, then rates your
                        recall.
                    </li>
                    <li>
                        Again brings the card back in this session; Easy pushes
                        it out furthest.
                    </li>
                    <li>
                        Due dates are set by the scheduler, so the deck stays
                        small on busy days.
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
