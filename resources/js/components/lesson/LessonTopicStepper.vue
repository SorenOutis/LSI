<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        /** 1-based position of the active topic. */
        current: number;
        /** Total number of topics in the lesson content. */
        total: number;
        /** Primary action label ("Next: …", "Next step", …). */
        nextLabel: string;
        prevDisabled?: boolean;
    }>(),
    { prevDisabled: false },
);

// On phones the two controls share one row, so the full "Next: <topic>" label
// is trimmed to keep the tap targets readable. The full label stays on tablet
// and desktop.
const mobileNextLabel = computed((): string => {
    if (props.nextLabel.startsWith('Next: ')) {
        return 'Next';
    }

    if (props.nextLabel === 'Finish the lesson') {
        return 'Finish';
    }

    return props.nextLabel;
});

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
        class="sticky bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-30 mt-6 grid grid-cols-2 gap-2 rounded-2xl border border-border/60 bg-background/95 p-2.5 shadow-xl shadow-black/10 backdrop-blur-md sm:bottom-4 sm:mt-8 sm:flex sm:flex-row sm:items-center sm:justify-between"
    >
        <button
            type="button"
            data-testid="lesson-topic-prev"
            :disabled="prevDisabled"
            class="order-2 inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border/50 px-3 py-2.5 text-sm font-semibold text-muted-foreground transition-colors hover:border-primary/30 hover:text-foreground disabled:pointer-events-none disabled:opacity-40 sm:order-1 sm:w-auto sm:min-w-[7.5rem] sm:px-4"
            @click="$emit('prev')"
        >
            <ChevronLeft class="h-4 w-4 shrink-0" />
            Previous
        </button>

        <div
            data-testid="lesson-topic-count"
            class="order-1 col-span-2 flex items-center justify-center gap-2.5 sm:order-2 sm:col-auto"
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
                class="text-xs font-semibold whitespace-nowrap text-muted-foreground tabular-nums"
            >
                Topic {{ current }} of {{ total }}
            </span>
        </div>

        <button
            type="button"
            data-testid="lesson-topic-next"
            class="order-3 inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground shadow-md shadow-primary/15 transition-colors hover:bg-primary/90 sm:order-3 sm:w-56 sm:px-5"
            @click="$emit('next')"
        >
            <span class="truncate sm:hidden">{{ mobileNextLabel }}</span>
            <span class="hidden truncate sm:inline">{{ nextLabel }}</span>
            <ChevronRight class="h-4 w-4 shrink-0" />
        </button>
    </nav>
</template>
