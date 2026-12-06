<script setup lang="ts">
import { Check } from 'lucide-vue-next';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import type { LessonOutlineHeading } from '@/lib/lessonOutline';

const props = withDefaults(
    defineProps<{
        headings: LessonOutlineHeading[];
        variant?: 'rail' | 'mobile';
        /** Heading ids whose topic has been read (topic stepping only). */
        viewedIds?: string[];
        /** Re-runs the active-section tracking when the topic changes. */
        activeTopicId?: string | null;
    }>(),
    { variant: 'rail', viewedIds: () => [], activeTopicId: null },
);

const emit = defineEmits<{
    select: [id: string];
}>();

const activeId = ref<string | null>(props.headings[0]?.id ?? null);

const indented = computed(() =>
    props.headings
        .filter((heading) => heading.level >= 3)
        .map((heading) => heading.id),
);

const updateActive = (): void => {
    if (typeof document === 'undefined') return;

    let current = props.headings[0]?.id ?? null;

    for (const heading of props.headings) {
        const element = document.getElementById(heading.id);

        if (
            element &&
            element.getClientRects().length > 0 &&
            element.getBoundingClientRect().top <= 140
        ) {
            current = heading.id;
        }
    }

    activeId.value = current;
};

/** The parent reveals the right topic and scrolls (see Lesson.vue). */
const select = (id: string): void => {
    emit('select', id);
};

watch(
    () => props.activeTopicId,
    () => nextTick(updateActive),
);

onMounted(() => {
    updateActive();
    window.addEventListener('scroll', updateActive, { passive: true });
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('scroll', updateActive);
    }
});
</script>

<template>
    <!-- Sticky outline rail (wide screens) -->
    <nav
        v-if="variant === 'rail'"
        data-testid="lesson-outline"
        aria-label="Lesson outline"
        class="sticky top-24 hidden pt-10 xl:block"
    >
        <p
            class="text-xs font-bold tracking-wider text-muted-foreground uppercase"
        >
            In this lesson
        </p>
        <ul class="mt-3 space-y-1 border-l border-border/50">
            <li v-for="heading in headings" :key="heading.id">
                <button
                    type="button"
                    class="-ml-px w-full border-l-2 py-1 pr-2 text-left text-[13px] leading-snug transition-colors"
                    :class="[
                        indented.includes(heading.id) ? 'pl-5' : 'pl-3',
                        activeId === heading.id
                            ? 'border-primary font-semibold text-foreground'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    ]"
                    :aria-current="activeId === heading.id ? 'true' : undefined"
                    @click="select(heading.id)"
                >
                    <span class="flex items-start justify-between gap-2">
                        <span>{{ heading.text }}</span>
                        <Check
                            v-if="viewedIds.includes(heading.id)"
                            class="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary/60"
                            aria-hidden="true"
                        />
                    </span>
                </button>
            </li>
        </ul>
    </nav>

    <!-- Collapsible contents (narrow screens) -->
    <details
        v-else
        data-testid="lesson-outline-mobile"
        class="group rounded-2xl border border-border/40 bg-muted/20 px-4 py-3"
    >
        <summary
            class="cursor-pointer list-none text-sm font-bold text-foreground"
        >
            <span class="flex items-center justify-between">
                In this lesson
                <span
                    class="text-xs font-semibold text-muted-foreground transition-transform group-open:rotate-180"
                    aria-hidden="true"
                    >▾</span
                >
            </span>
        </summary>
        <ul class="mt-2 space-y-1">
            <li v-for="heading in headings" :key="heading.id">
                <button
                    type="button"
                    class="w-full py-1 text-left text-sm leading-snug text-muted-foreground hover:text-foreground"
                    :class="indented.includes(heading.id) ? 'pl-4' : 'pl-0'"
                    @click="select(heading.id)"
                >
                    <span class="flex items-start justify-between gap-2">
                        <span>{{ heading.text }}</span>
                        <Check
                            v-if="viewedIds.includes(heading.id)"
                            class="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary/60"
                            aria-hidden="true"
                        />
                    </span>
                </button>
            </li>
        </ul>
    </details>
</template>
