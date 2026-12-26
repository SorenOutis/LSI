<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, Compass, X } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        resume: {
            course: { id: number; name: string };
            lesson: { id: number; title: string; url: string };
            item: { title: string; type_label: string } | null;
            completed_lessons: number;
            total_lessons: number;
        };
        dismissible?: boolean;
        compact?: boolean;
    }>(),
    {
        dismissible: false,
        compact: false,
    },
);

const dismissed = ref(false);

const progressPercent = computed(() => {
    const total = props.resume.total_lessons;
    if (!total || total <= 0) return 0;
    return Math.min(
        100,
        Math.max(0, Math.round((props.resume.completed_lessons / total) * 100)),
    );
});
</script>

<template>
    <section
        v-if="!dismissed"
        class="surface-card relative flex h-full w-full min-w-0 flex-col justify-between gap-4 overflow-hidden border border-border/80 bg-card shadow-sm dark:border-white/[0.11] dark:bg-[#111111]"
        :class="compact ? 'p-3.5' : 'p-5 sm:p-6'"
    >
        <div
            class="pointer-events-none absolute -top-20 -right-16 h-52 w-52 rounded-full bg-brand/[0.08] blur-3xl dark:bg-white/[0.04]"
            aria-hidden="true"
        />

        <div class="relative flex items-start justify-between gap-3">
            <div class="min-w-0 space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold tracking-[0.04em] text-brand uppercase"
                    >
                        <Compass class="h-3 w-3" />
                        Continue learning
                    </span>
                    <span
                        class="text-[12px] font-medium text-muted-foreground tabular-nums"
                    >
                        {{ progressPercent }}% complete
                    </span>
                </div>

                <h2
                    class="line-clamp-2 font-semibold tracking-tight text-foreground"
                    :class="
                        compact ? 'text-[17px]' : 'text-[20px] sm:text-[22px]'
                    "
                >
                    {{ resume.course.name }}
                </h2>

                <p
                    class="line-clamp-2 text-[13px] leading-snug text-muted-foreground"
                >
                    <template v-if="resume.item">
                        Up next in
                        <span class="font-medium text-foreground">{{
                            resume.lesson.title
                        }}</span>
                        · {{ resume.item.type_label }}: {{ resume.item.title }}
                    </template>
                    <template v-else>
                        Up next:
                        <span class="font-medium text-foreground">{{
                            resume.lesson.title
                        }}</span>
                    </template>
                </p>
            </div>

            <button
                v-if="dismissible"
                type="button"
                class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border/60 bg-card/60 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-brand"
                aria-label="Dismiss resume learning"
                title="Dismiss resume learning"
                @click="dismissed = true"
            >
                <X class="h-4 w-4" />
            </button>
        </div>

        <div class="relative flex flex-col gap-3">
            <div class="flex items-center gap-3">
                <div
                    class="h-2 flex-1 overflow-hidden rounded-full bg-muted dark:bg-white/10"
                >
                    <div
                        class="h-full rounded-full bg-brand transition-[width] duration-500 ease-out"
                        :style="{ width: `${progressPercent}%` }"
                    />
                </div>
                <span
                    class="shrink-0 text-[12px] font-medium text-muted-foreground tabular-nums"
                >
                    {{ resume.completed_lessons }}/{{ resume.total_lessons }}
                    lessons
                </span>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <Link
                    :href="resume.lesson.url"
                    data-testid="resume-learning-link"
                    class="inline-flex min-h-[42px] items-center justify-center gap-2 rounded-full bg-primary px-5 py-2 text-[13.5px] font-semibold text-primary-foreground shadow-sm transition-all hover:bg-primary/90"
                    :class="compact ? 'w-full' : 'w-auto'"
                >
                    <BookOpen class="h-4 w-4" />
                    {{ resume.item ? 'Next step' : 'Continue course' }}
                    <ArrowRight class="h-4 w-4" />
                </Link>

                <Link
                    v-if="!compact"
                    href="/study"
                    class="inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-[12.5px] font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                    Browse courses
                    <ArrowRight class="h-3.5 w-3.5" />
                </Link>
            </div>
        </div>
    </section>
</template>
