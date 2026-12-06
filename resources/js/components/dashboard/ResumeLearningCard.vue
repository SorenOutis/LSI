<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, BookOpen, Compass, X } from 'lucide-vue-next';
import { ref } from 'vue';

defineProps<{
    resume: {
        course: { id: number; name: string };
        lesson: { id: number; title: string; url: string };
        item: { title: string; type_label: string } | null;
        completed_lessons: number;
        total_lessons: number;
    };
}>();

const dismissed = ref(false);
</script>

<template>
    <section
        v-if="!dismissed"
        class="surface-card relative w-full min-w-0 p-3 sm:p-4"
    >
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div
                class="flex w-full min-w-0 items-center gap-2 max-md:pr-10 md:w-auto"
            >
                <span
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary"
                >
                    <Compass class="h-4 w-4" />
                </span>
                <div class="min-w-0">
                    <h2
                        class="truncate text-[15px] font-semibold text-foreground"
                    >
                        Resume learning
                    </h2>
                    <p class="truncate text-[12px] text-muted-foreground">
                        {{ resume.course.name }} ·
                        {{ resume.completed_lessons }}/{{
                            resume.total_lessons
                        }}
                        lessons done
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-1">
                <Link
                    :href="resume.lesson.url"
                    data-testid="resume-learning-link"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-primary px-4 py-1.5 text-[13px] font-bold text-primary-foreground transition-colors hover:bg-primary/90"
                >
                    <BookOpen class="h-3.5 w-3.5" />
                    {{ resume.item ? 'Next step' : 'Continue' }}
                    <ArrowRight class="h-3.5 w-3.5" />
                </Link>
                <button
                    type="button"
                    class="absolute top-2 right-2 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border/60 bg-card/60 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-brand md:static md:-mr-1 md:h-8 md:w-8"
                    aria-label="Dismiss resume learning"
                    title="Dismiss resume learning"
                    @click="dismissed = true"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>
        </div>

        <p
            v-if="resume.item"
            class="mt-3 truncate border-t border-border/40 pt-3 text-[12px] text-muted-foreground"
        >
            Up next in
            <span class="font-semibold text-foreground">{{
                resume.lesson.title
            }}</span>
            — {{ resume.item.type_label }}:
            {{ resume.item.title }}
        </p>
        <p
            v-else
            class="mt-3 truncate border-t border-border/40 pt-3 text-[12px] text-muted-foreground"
        >
            Up next: {{ resume.lesson.title }}
        </p>
    </section>
</template>
