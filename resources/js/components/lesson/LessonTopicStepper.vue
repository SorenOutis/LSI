<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';

withDefaults(
    defineProps<{
        /** 1-based position of the active topic. */
        current: number;
        /** Total number of topics in the lesson content. */
        total: number;
        /** Primary action label ("Next: …", "Continue to the quiz", …). */
        nextLabel: string;
        prevDisabled?: boolean;
    }>(),
    { prevDisabled: false },
);

defineEmits<{
    prev: [];
    next: [];
}>();
</script>

<template>
    <nav
        v-if="total > 1"
        data-testid="lesson-topic-stepper"
        aria-label="Lesson topics"
        class="sticky bottom-4 z-20 mt-8 flex flex-col gap-2 rounded-2xl border border-border/50 bg-background/90 p-2.5 shadow-xl shadow-black/5 backdrop-blur sm:flex-row sm:items-center sm:justify-between"
    >
        <button
            type="button"
            data-testid="lesson-topic-prev"
            :disabled="prevDisabled"
            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border/50 px-4 py-2.5 text-sm font-semibold text-muted-foreground transition-colors hover:border-primary/30 hover:text-foreground disabled:pointer-events-none disabled:opacity-40 sm:w-auto"
            @click="$emit('prev')"
        >
            <ChevronLeft class="h-4 w-4" />
            Previous
        </button>

        <div
            data-testid="lesson-topic-count"
            class="flex items-center justify-center gap-2.5"
        >
            <span class="flex items-center gap-1" aria-hidden="true">
                <span
                    v-for="topicNumber in total"
                    :key="topicNumber"
                    class="h-1.5 rounded-full transition-all"
                    :class="
                        topicNumber === current
                            ? 'w-5 bg-primary'
                            : topicNumber < current
                              ? 'w-2.5 bg-primary/45'
                              : 'w-2.5 bg-muted'
                    "
                ></span>
            </span>
            <span
                class="text-xs font-semibold whitespace-nowrap text-muted-foreground"
            >
                Topic {{ current }} of {{ total }}
            </span>
        </div>

        <button
            type="button"
            data-testid="lesson-topic-next"
            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground shadow-md shadow-primary/15 transition-colors hover:bg-primary/90 sm:w-auto"
            @click="$emit('next')"
        >
            <span class="max-w-[13rem] truncate">{{ nextLabel }}</span>
            <ChevronRight class="h-4 w-4 shrink-0" />
        </button>
    </nav>
</template>
