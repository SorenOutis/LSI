<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    GraduationCap,
    RotateCcw,
    XCircle,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import { index as studyIndex, show as studyShow } from '@/routes/study';
import {
    start as studyPracticeStart,
    submit as studyPracticeSubmit,
} from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface Question {
    id: number;
    type: string;
    type_label: string;
    front: string;
    options: { text: string }[] | null;
}

interface ResultItem {
    id: number;
    type: string;
    type_label: string;
    front: string;
    is_correct: boolean;
    your_answer: string;
    correct_answer: string;
    explanation: string | null;
}

interface Results {
    correct: number;
    total: number;
    accuracy: number;
    items: ResultItem[];
}

const props = defineProps<{
    session: {
        id: number;
        status: string;
        deck: { id: number | null; title: string };
        total: number;
    };
    questions: Question[];
    results: Results | null;
}>();

const index = ref(0);
const answers = ref<Record<number, string | number>>({});
const submitting = ref(false);

const current = computed<Question | null>(
    () => props.questions[index.value] ?? null,
);

const answeredCount = computed(
    () =>
        props.questions.filter((question) => {
            const answer = answers.value[question.id];

            return answer !== undefined && answer !== '';
        }).length,
);

const allAnswered = computed(
    () =>
        props.questions.length > 0 &&
        answeredCount.value === props.questions.length,
);

const isLast = computed(() => index.value === props.questions.length - 1);

const progress = computed(() =>
    props.questions.length > 0
        ? Math.round((answeredCount.value / props.questions.length) * 100)
        : 0,
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex() },
    {
        title: props.session.deck.title,
        href: props.session.deck.id
            ? studyShow(props.session.deck.id)
            : studyIndex(),
    },
    { title: 'Practice', href: '#' },
];

const select = (questionId: number, value: string | number): void => {
    answers.value[questionId] = value;
};

const next = (): void => {
    if (index.value < props.questions.length - 1) {
        index.value += 1;
    }
};

const previous = (): void => {
    if (index.value > 0) {
        index.value -= 1;
    }
};

const submit = (): void => {
    if (!allAnswered.value || submitting.value) {
        return;
    }

    submitting.value = true;

    router.post(
        studyPracticeSubmit(props.session.id).url,
        { answers: { ...answers.value } },
        {
            preserveScroll: true,
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};

const practiceAgain = (): void => {
    if (!props.session.deck.id) {
        return;
    }

    router.post(studyPracticeStart(props.session.deck.id).url);
};

watch(
    () => props.session.id,
    () => {
        index.value = 0;
        answers.value = {};
    },
);
</script>

<template>
    <Head :title="`Practice · ${props.session.deck.title}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto w-full max-w-3xl px-4 py-6 md:px-6 md:py-8">
            <Link
                v-if="props.session.deck.id"
                :href="studyShow(props.session.deck.id).url"
                class="inline-flex items-center gap-1.5 text-sm font-semibold text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft class="h-4 w-4" />
                {{ props.session.deck.title }}
            </Link>

            <template v-if="props.results">
                <section
                    class="mt-4 flex flex-col items-center rounded-2xl border border-border/60 bg-card px-5 py-8 text-center"
                >
                    <span
                        class="flex h-14 w-14 items-center justify-center rounded-2xl"
                        :class="
                            props.results.accuracy >= 70
                                ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                : 'bg-amber-500/10 text-amber-600 dark:text-amber-400'
                        "
                    >
                        <GraduationCap class="h-7 w-7" />
                    </span>
                    <p
                        class="mt-4 text-xs font-bold tracking-widest text-muted-foreground uppercase"
                    >
                        Practice complete
                    </p>
                    <h1 class="mt-1 text-2xl font-black tracking-tight">
                        {{ props.session.deck.title }}
                    </h1>
                    <div
                        class="mt-5 grid w-full max-w-md grid-cols-3 gap-2 text-sm"
                    >
                        <div class="rounded-xl bg-muted/60 px-3 py-3">
                            <p class="text-xl leading-none font-black">
                                {{ props.results.correct }}/{{
                                    props.results.total
                                }}
                            </p>
                            <p
                                class="mt-1 text-[11px] font-semibold text-muted-foreground"
                            >
                                Correct
                            </p>
                        </div>
                        <div class="rounded-xl bg-muted/60 px-3 py-3">
                            <p class="text-xl leading-none font-black">
                                {{ props.results.accuracy }}%
                            </p>
                            <p
                                class="mt-1 text-[11px] font-semibold text-muted-foreground"
                            >
                                Score
                            </p>
                        </div>
                        <div class="rounded-xl bg-muted/60 px-3 py-3">
                            <p class="text-xl leading-none font-black">
                                {{ props.session.total }}
                            </p>
                            <p
                                class="mt-1 text-[11px] font-semibold text-muted-foreground"
                            >
                                Questions
                            </p>
                        </div>
                    </div>
                </section>

                <section class="mt-5 space-y-3">
                    <article
                        v-for="item in props.results.items"
                        :key="item.id"
                        class="rounded-2xl border p-4"
                        :class="
                            item.is_correct
                                ? 'border-emerald-500/30 bg-emerald-500/5'
                                : 'border-rose-500/30 bg-rose-500/5'
                        "
                    >
                        <div class="flex items-start gap-3">
                            <component
                                :is="item.is_correct ? CheckCircle2 : XCircle"
                                class="mt-0.5 h-5 w-5 shrink-0"
                                :class="
                                    item.is_correct
                                        ? 'text-emerald-600 dark:text-emerald-400'
                                        : 'text-rose-600 dark:text-rose-400'
                                "
                            />
                            <div class="min-w-0">
                                <p class="text-sm font-bold">
                                    {{ item.front }}
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    Your answer:
                                    <span class="font-semibold text-foreground">
                                        {{ item.your_answer }}
                                    </span>
                                </p>
                                <p
                                    v-if="!item.is_correct"
                                    class="mt-0.5 text-xs text-muted-foreground"
                                >
                                    Correct answer:
                                    <span class="font-semibold text-foreground">
                                        {{ item.correct_answer }}
                                    </span>
                                </p>
                                <p
                                    v-if="item.explanation"
                                    class="mt-2 text-xs leading-relaxed text-muted-foreground"
                                >
                                    {{ item.explanation }}
                                </p>
                            </div>
                        </div>
                    </article>
                </section>

                <div class="mt-6 flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                        @click="practiceAgain"
                    >
                        <RotateCcw class="h-4 w-4" />
                        Practice again
                    </button>
                    <Link
                        v-if="props.session.deck.id"
                        :href="studyShow(props.session.deck.id).url"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border px-4 py-2.5 text-sm font-bold hover:bg-muted"
                    >
                        Back to deck
                    </Link>
                    <Link
                        :href="studyIndex().url"
                        class="inline-flex items-center gap-1.5 rounded-xl px-4 py-2.5 text-sm font-bold text-muted-foreground hover:text-foreground"
                    >
                        Study hub
                    </Link>
                </div>
            </template>

            <template v-else-if="props.questions.length === 0">
                <section
                    class="mt-5 rounded-2xl border border-border/60 bg-card px-5 py-8 text-center"
                >
                    <p class="text-sm font-bold">
                        This attempt has no questions
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        The deck's cards may have been removed.
                    </p>
                </section>
            </template>

            <template v-else>
                <header class="mt-4">
                    <p
                        class="text-xs font-bold tracking-widest text-muted-foreground uppercase"
                    >
                        Practice
                    </p>
                    <h1 class="mt-1 text-xl font-black tracking-tight">
                        {{ props.session.deck.title }}
                    </h1>
                    <div class="mt-3 flex items-center gap-3">
                        <div class="h-1.5 flex-1 rounded-full bg-muted">
                            <div
                                class="h-1.5 rounded-full bg-emerald-500 transition-all"
                                :style="{ width: `${progress}%` }"
                            />
                        </div>
                        <p
                            class="shrink-0 text-xs font-semibold text-muted-foreground"
                        >
                            {{ answeredCount }}/{{ props.questions.length }}
                        </p>
                    </div>
                </header>

                <section
                    v-if="current"
                    :key="current.id"
                    class="mt-4 rounded-2xl border border-border/60 bg-card p-5"
                >
                    <div class="flex items-center justify-between gap-3">
                        <span
                            class="rounded-full bg-muted px-2.5 py-1 text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                        >
                            {{ current.type_label }}
                        </span>
                        <p class="text-xs font-semibold text-muted-foreground">
                            Question {{ index + 1 }} of
                            {{ props.questions.length }}
                        </p>
                    </div>

                    <p class="mt-4 text-lg leading-snug font-bold">
                        {{ current.front }}
                    </p>

                    <div
                        v-if="current.options && current.options.length"
                        class="mt-4 space-y-2"
                    >
                        <label
                            v-for="(option, optionIndex) in current.options"
                            :key="optionIndex"
                            class="flex cursor-pointer items-center gap-3 rounded-xl border px-4 py-3 text-sm font-semibold transition-colors"
                            :class="
                                answers[current.id] === optionIndex
                                    ? 'border-emerald-500/60 bg-emerald-500/10'
                                    : 'border-border/70 hover:bg-muted/60'
                            "
                        >
                            <input
                                type="radio"
                                class="h-4 w-4 accent-emerald-600"
                                :name="`question-${current.id}`"
                                :checked="answers[current.id] === optionIndex"
                                @change="select(current.id, optionIndex)"
                            />
                            <span>{{ option.text }}</span>
                        </label>
                    </div>

                    <div
                        v-else-if="current.type === 'identification'"
                        class="mt-4"
                    >
                        <label
                            class="text-xs font-semibold text-muted-foreground"
                            :for="`answer-${current.id}`"
                        >
                            Your answer
                        </label>
                        <input
                            :id="`answer-${current.id}`"
                            type="text"
                            autocomplete="off"
                            class="mt-1 w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm font-semibold outline-none focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/20"
                            :value="answers[current.id] ?? ''"
                            @input="
                                select(
                                    current.id,
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                        />
                    </div>
                </section>

                <div class="mt-5 flex items-center justify-between gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-border px-4 py-2.5 text-sm font-bold disabled:opacity-40"
                        :disabled="index === 0"
                        @click="previous"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Back
                    </button>

                    <button
                        v-if="!isLast"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-40"
                        :disabled="answers[current?.id ?? -1] === undefined"
                        @click="next"
                    >
                        Next
                        <ArrowRight class="h-4 w-4" />
                    </button>

                    <button
                        v-else
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-700 disabled:opacity-40"
                        :disabled="!allAnswered || submitting"
                        @click="submit"
                    >
                        <CheckCircle2 class="h-4 w-4" />
                        {{ submitting ? 'Grading…' : 'Submit practice' }}
                    </button>
                </div>

                <p
                    v-if="!allAnswered && isLast"
                    class="mt-2 text-right text-xs text-muted-foreground"
                >
                    Answer all questions to submit. Use Back to fill the rest.
                </p>
            </template>
        </div>
    </AppLayout>
</template>
