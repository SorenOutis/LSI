<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpenCheck,
    CalendarClock,
    Layers,
    Sparkles,
} from 'lucide-vue-next';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import {
    index as studyIndex,
    session as studySession,
    show as studyShow,
} from '@/routes/study';
import type { BreadcrumbItem } from '@/types';

interface DeckSection {
    id: number;
    name: string;
}

interface Deck {
    id: number;
    title: string;
    slug: string;
    description: string | null;
    cards_count: number;
    new_count: number;
    due_count: number;
    available_count: number;
    sections: DeckSection[];
    active_session_id: number | null;
}

const props = defineProps<{
    decks: Deck[];
    totals: { decks: number; due: number; new: number };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex() },
];

const hasCards = (deck: Deck): boolean => deck.available_count > 0;
</script>

<template>
    <Head title="Study" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="mx-auto w-full max-w-6xl">
                <header
                    class="relative overflow-hidden rounded-[1.25rem] border border-border/60 bg-gradient-to-br from-primary/[0.07] via-card to-card p-4 sm:p-6 md:p-8"
                >
                    <div
                        class="pointer-events-none absolute -top-24 -right-16 h-48 w-48 rounded-full bg-primary/10 blur-3xl"
                    ></div>
                    <div class="relative flex flex-col gap-3">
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
                            Review a few cards a day. Cards you find hard come
                            back sooner, cards you know wait longer.
                        </p>
                    </div>
                </header>

                <section class="mt-3 grid grid-cols-3 gap-2 sm:mt-5 sm:gap-3">
                    <div
                        class="surface-card flex min-w-0 flex-col gap-2 px-3 py-3 sm:flex-row sm:items-center sm:gap-3 sm:px-4 sm:py-3.5"
                    >
                        <span
                            class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-500/10 text-amber-500 sm:h-10 sm:w-10"
                        >
                            <CalendarClock class="h-4 w-4 sm:h-5 sm:w-5" />
                        </span>
                        <div>
                            <p
                                class="text-xl leading-none font-black sm:text-2xl"
                            >
                                {{ props.totals.due }}
                            </p>
                            <p
                                class="text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                            >
                                Due now
                            </p>
                        </div>
                    </div>
                    <div
                        class="surface-card flex min-w-0 flex-col gap-2 px-3 py-3 sm:flex-row sm:items-center sm:gap-3 sm:px-4 sm:py-3.5"
                    >
                        <span
                            class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-500 sm:h-10 sm:w-10"
                        >
                            <Sparkles class="h-4 w-4 sm:h-5 sm:w-5" />
                        </span>
                        <div>
                            <p
                                class="text-xl leading-none font-black sm:text-2xl"
                            >
                                {{ props.totals.new }}
                            </p>
                            <p
                                class="text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                            >
                                New cards
                            </p>
                        </div>
                    </div>
                    <div
                        class="surface-card flex min-w-0 flex-col gap-2 px-3 py-3 sm:flex-row sm:items-center sm:gap-3 sm:px-4 sm:py-3.5"
                    >
                        <span
                            class="flex h-8 w-8 items-center justify-center rounded-xl bg-primary/10 text-primary sm:h-10 sm:w-10"
                        >
                            <BookOpenCheck class="h-4 w-4 sm:h-5 sm:w-5" />
                        </span>
                        <div>
                            <p
                                class="text-xl leading-none font-black sm:text-2xl"
                            >
                                {{ props.totals.decks }}
                            </p>
                            <p
                                class="text-[11px] leading-tight font-semibold text-muted-foreground sm:text-xs"
                            >
                                Decks available
                            </p>
                        </div>
                    </div>
                </section>

                <section v-if="props.decks.length === 0" class="mt-3 sm:mt-5">
                    <div
                        class="flex flex-col items-center justify-center gap-3 rounded-2xl border border-dashed border-border bg-card/40 px-6 py-14 text-center"
                    >
                        <span
                            class="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary/10 text-primary"
                        >
                            <Layers class="h-7 w-7" />
                        </span>
                        <p class="text-base font-bold">No decks yet</p>
                        <p class="max-w-sm text-sm text-muted-foreground">
                            Your teachers have not published a study deck for
                            your sections yet. Check back soon.
                        </p>
                    </div>
                </section>

                <section
                    v-else
                    class="mt-4 grid grid-cols-1 gap-3 sm:mt-5 sm:gap-4 md:grid-cols-2"
                >
                    <article
                        v-for="deck in props.decks"
                        :key="deck.id"
                        class="surface-card flex flex-col gap-3 p-4 transition hover:border-primary/40 sm:p-5"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h2 class="line-clamp-2 text-base font-bold">
                                    {{ deck.title }}
                                </h2>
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
                            <span
                                class="shrink-0 rounded-full bg-muted px-2.5 py-1 text-[11px] font-bold text-muted-foreground"
                            >
                                {{ deck.cards_count }} cards
                            </span>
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
                                v-if="!hasCards(deck)"
                                class="rounded-full bg-muted px-2.5 py-1 text-muted-foreground"
                            >
                                All caught up
                            </span>
                        </div>

                        <div
                            class="mt-auto flex flex-wrap items-center gap-2 pt-1"
                        >
                            <Link
                                v-if="deck.active_session_id"
                                :href="studySession(deck.active_session_id).url"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-3.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                            >
                                Continue
                                <ArrowRight class="h-4 w-4" />
                            </Link>
                            <Link
                                :href="studyShow(deck.id).url"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-border px-3.5 text-sm font-bold hover:bg-muted"
                            >
                                {{
                                    deck.active_session_id
                                        ? 'Deck overview'
                                        : 'Open deck'
                                }}
                            </Link>
                        </div>
                    </article>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
