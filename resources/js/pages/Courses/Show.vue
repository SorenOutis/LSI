<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    CheckCircle2,
    ChevronRight,
    GraduationCap,
    Layers,
    PlayCircle,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import { start as studyStart } from '@/routes/study';
import { start as studyPracticeStart } from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface Lesson {
    id: number;
    title: string;
    sortOrder: number;
    completed: boolean;
    quizScore: number | null;
    hasQuiz: boolean;
}

interface Module {
    id: number;
    title: string;
    description: string | null;
    sortOrder: number;
    lessons: Lesson[];
}

interface CourseData {
    id: number;
    name: string;
    description: string | null;
    cover_photo: string | null;
    totalLessons: number;
    completedLessons: number;
    progress: number;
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
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: '/study' },
    { title: props.course.name, href: `/courses/${props.course.id}` },
];

const flatLessons = computed(() => props.modules.flatMap((mod) => mod.lessons));

const lessonPosition = (lessonId: number): number =>
    flatLessons.value.findIndex((lesson) => lesson.id === lessonId) + 1;

const nextLesson = computed(
    () => flatLessons.value.find((lesson) => !lesson.completed) ?? null,
);

const lessonHref = (lessonId: number): string =>
    `/courses/${props.course.id}/lessons/${lessonId}`;

const startReview = (deckId: number): void => {
    router.post(studyStart(deckId).url);
};

const startPractice = (deckId: number): void => {
    router.post(studyPracticeStart(deckId).url);
};

const deckMeta = (deck: CourseDeck): string => {
    const parts = [`${deck.cards_count} cards`];

    if (deck.practice_count > 0) {
        parts.push(
            `${deck.practice_count} practice ${deck.practice_count === 1 ? 'question' : 'questions'}`,
        );
    }

    return parts.join(' · ');
};
</script>

<template>
    <Head :title="course.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="student-ui w-full bg-background p-4 sm:p-6 md:p-8">
            <div class="mx-auto w-full max-w-3xl">
                <header class="flex flex-col gap-5">
                    <div
                        class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"
                    >
                        <div class="min-w-0">
                            <p
                                class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                            >
                                Course
                            </p>
                            <h1
                                class="mt-1 text-2xl font-semibold tracking-tight text-balance md:text-3xl"
                            >
                                {{ course.name }}
                            </h1>
                            <p
                                v-if="course.description"
                                class="mt-2 max-w-xl text-sm leading-6 text-muted-foreground"
                            >
                                {{ course.description }}
                            </p>
                        </div>

                        <Link
                            v-if="nextLesson"
                            :href="lessonHref(nextLesson.id)"
                            data-testid="course-continue"
                            class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 self-start rounded-full bg-foreground px-5 text-sm font-semibold text-background transition-colors hover:bg-foreground/90"
                        >
                            <PlayCircle class="h-4 w-4" />
                            {{
                                course.completedLessons > 0
                                    ? 'Continue'
                                    : 'Start course'
                            }}
                            <ChevronRight class="h-4 w-4" />
                        </Link>
                    </div>

                    <div class="rounded-2xl bg-muted/40 p-4">
                        <div
                            class="flex items-center justify-between text-xs font-medium"
                        >
                            <span class="text-muted-foreground">
                                {{ course.completedLessons }} of
                                {{ course.totalLessons }} lessons complete
                            </span>
                            <span class="font-semibold tabular-nums">
                                {{ course.progress }}%
                            </span>
                        </div>
                        <div
                            class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-foreground transition-[width] duration-500"
                                :style="{ width: `${course.progress}%` }"
                            ></div>
                        </div>
                    </div>
                </header>

                <section class="mt-8" data-testid="course-lessons">
                    <h2 class="text-sm font-bold tracking-tight">Lessons</h2>

                    <div
                        v-for="(mod, mIdx) in modules"
                        :key="mod.id"
                        class="mt-4"
                    >
                        <p
                            class="px-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            Module {{ mIdx + 1 }} · {{ mod.title }}
                        </p>
                        <div class="mt-2 space-y-1.5">
                            <Link
                                v-for="lesson in mod.lessons"
                                :key="lesson.id"
                                :href="lessonHref(lesson.id)"
                                :data-testid="`course-lesson-${lesson.id}`"
                                class="group flex items-center gap-3 rounded-xl px-3 py-3 transition-colors hover:bg-muted/50"
                                :class="{
                                    'bg-muted/60': nextLesson?.id === lesson.id,
                                }"
                            >
                                <span
                                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold tabular-nums"
                                    :class="[
                                        lesson.completed
                                            ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                            : nextLesson?.id === lesson.id
                                              ? 'bg-foreground text-background'
                                              : 'bg-muted text-muted-foreground',
                                    ]"
                                >
                                    <CheckCircle2
                                        v-if="lesson.completed"
                                        class="h-4 w-4"
                                    />
                                    <template v-else>
                                        {{ lessonPosition(lesson.id) }}
                                    </template>
                                </span>
                                <span
                                    class="min-w-0 flex-1 text-sm leading-snug font-medium sm:truncate"
                                    :class="{
                                        'text-muted-foreground':
                                            lesson.completed,
                                    }"
                                >
                                    {{ lesson.title }}
                                </span>
                                <span
                                    v-if="nextLesson?.id === lesson.id"
                                    class="hidden shrink-0 rounded-full bg-muted px-2 py-0.5 text-[10px] font-semibold tracking-wide text-muted-foreground uppercase sm:inline-flex"
                                >
                                    Next
                                </span>
                                <ChevronRight
                                    class="h-4 w-4 shrink-0 text-muted-foreground/50 transition-transform group-hover:translate-x-0.5 group-hover:text-foreground"
                                />
                            </Link>
                        </div>
                    </div>

                    <p
                        v-if="!flatLessons.length"
                        class="mt-3 rounded-xl border border-dashed border-border/60 px-4 py-6 text-center text-sm text-muted-foreground"
                    >
                        This course has no lessons yet.
                    </p>
                </section>

                <section
                    v-if="decks.length"
                    class="mt-10"
                    data-testid="course-practice-decks"
                >
                    <div class="flex items-end justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-bold tracking-tight">
                                Practice
                            </h2>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Flashcards and drills that match these lessons.
                            </p>
                        </div>
                        <GraduationCap
                            class="h-4 w-4 text-muted-foreground/60"
                        />
                    </div>

                    <div class="mt-3 space-y-1.5">
                        <div
                            v-for="deck in decks"
                            :key="deck.id"
                            class="flex flex-wrap items-center gap-3 rounded-xl px-3 py-3 transition-colors hover:bg-muted/50"
                        >
                            <span
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground"
                            >
                                <Layers class="h-4 w-4" />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">
                                    {{ deck.title }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ deckMeta(deck) }}
                                    <template v-if="deck.lesson_title">
                                        · {{ deck.lesson_title }}
                                    </template>
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <button
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-full px-3.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground sm:min-h-9"
                                    @click="startReview(deck.id)"
                                >
                                    Review
                                </button>
                                <button
                                    v-if="deck.practice_count > 0"
                                    type="button"
                                    class="inline-flex min-h-11 items-center rounded-full bg-foreground px-3.5 text-xs font-semibold text-background transition-colors hover:bg-foreground/90 sm:min-h-9"
                                    @click="startPractice(deck.id)"
                                >
                                    Practice
                                </button>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
