<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Clock, Flame, GraduationCap } from 'lucide-vue-next';
import { computed } from 'vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';

/**
 * Once-a-day "time to study" reminder modal. Shown on the dashboard the
 * first time a student with a saved study plan opens it each calendar day
 * (parent owns the per-day localStorage check). Names the student's own
 * plan: daily minutes, picked subjects, the next lesson to continue, and
 * any cards due today.
 */

export interface DailyStudyReminder {
    needed: boolean;
    daily_minutes: number;
    subjects: string[];
    resume: {
        course: { id: number; name: string };
        lesson: { id: number; title: string; url: string };
    } | null;
    due: number;
    new: number;
    deck: { id: number; title: string; slug: string; url: string } | null;
}

const props = withDefaults(
    defineProps<{
        open: boolean;
        reminder?: DailyStudyReminder | null;
        userName?: string | null;
    }>(),
    { reminder: null, userName: null },
);

const emit = defineEmits<{
    close: [];
    study: [];
}>();

const firstName = computed(() => props.userName?.trim().split(/\s+/)[0] ?? '');

const headline = computed(() =>
    firstName.value ? `Ready, ${firstName.value}?` : 'Ready to study?',
);

const planLine = computed(() => {
    const minutes = props.reminder?.daily_minutes ?? 10;
    const subjects = props.reminder?.subjects ?? [];
    const subjectText =
        subjects.length > 0 ? subjects.join(', ') : 'your subjects';
    return `${minutes} min today · ${subjectText}`;
});

const dueLine = computed(() => {
    const due = props.reminder?.due ?? 0;
    const fresh = props.reminder?.new ?? 0;
    if (due > 0) {
        return `${due} card${due === 1 ? '' : 's'} due for review`;
    }
    if (fresh > 0) {
        return `${fresh} new card${fresh === 1 ? '' : 's'} ready to learn`;
    }
    return null;
});

const primaryHref = computed(
    () =>
        props.reminder?.resume?.lesson.url ?? props.reminder?.deck?.url ?? null,
);
const primaryLabel = computed(() => {
    if (props.reminder?.resume) return 'Continue lesson';
    if (props.reminder?.deck) return 'Start studying';
    return 'Go to Study';
});
</script>

<template>
    <ResponsiveModal
        :open="open"
        :title="headline"
        content-class="max-w-md"
        @close="emit('close')"
    >
        <div data-testid="daily-study-reminder" class="flex flex-col gap-4">
            <p class="text-sm leading-6 text-muted-foreground">
                It is time for your daily study session — just
                <strong class="font-semibold text-foreground">
                    {{ reminder?.daily_minutes ?? 10 }} minutes
                </strong>
                to keep your plan on track.
            </p>

            <dl
                class="divide-y divide-border/60 rounded-2xl border border-border bg-background px-4"
            >
                <div class="flex items-start gap-3 py-3">
                    <Clock class="mt-0.5 h-4 w-4 shrink-0 text-brand" />
                    <div class="min-w-0">
                        <dt
                            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Today's plan
                        </dt>
                        <dd class="mt-0.5 text-sm font-medium">
                            {{ planLine }}
                        </dd>
                    </div>
                </div>

                <div
                    v-if="reminder?.resume"
                    class="flex items-start gap-3 py-3"
                >
                    <GraduationCap class="mt-0.5 h-4 w-4 shrink-0 text-brand" />
                    <div class="min-w-0">
                        <dt
                            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Continue
                        </dt>
                        <dd class="mt-0.5 text-sm font-medium">
                            {{ reminder.resume.course.name }}
                            <span
                                class="block text-xs font-normal text-muted-foreground"
                            >
                                {{ reminder.resume.lesson.title }}
                            </span>
                        </dd>
                    </div>
                </div>

                <div
                    v-else-if="reminder?.deck"
                    class="flex items-start gap-3 py-3"
                >
                    <GraduationCap class="mt-0.5 h-4 w-4 shrink-0 text-brand" />
                    <div class="min-w-0">
                        <dt
                            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Up first
                        </dt>
                        <dd class="mt-0.5 text-sm font-medium">
                            {{ reminder.deck.title }}
                        </dd>
                    </div>
                </div>

                <div v-if="dueLine" class="flex items-start gap-3 py-3">
                    <Flame class="mt-0.5 h-4 w-4 shrink-0 text-brand" />
                    <div class="min-w-0">
                        <dt
                            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Reviews
                        </dt>
                        <dd class="mt-0.5 text-sm font-medium">
                            {{ dueLine }}
                        </dd>
                    </div>
                </div>
            </dl>
        </div>

        <template #footer>
            <div
                class="flex w-full flex-col-reverse gap-2 sm:flex-row sm:justify-end"
            >
                <button
                    type="button"
                    class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-xl px-4 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    @click="emit('close')"
                >
                    Later today
                </button>
                <Link
                    v-if="primaryHref"
                    :href="primaryHref"
                    data-testid="daily-study-reminder-cta"
                    class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold whitespace-nowrap text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                    @click="emit('study')"
                >
                    {{ primaryLabel }}
                    <ArrowRight class="h-4 w-4 shrink-0" />
                </Link>
                <Link
                    v-else
                    href="/study"
                    data-testid="daily-study-reminder-cta"
                    class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold whitespace-nowrap text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.97]"
                    @click="emit('study')"
                >
                    Go to Study
                    <ArrowRight class="h-4 w-4 shrink-0" />
                </Link>
            </div>
        </template>
    </ResponsiveModal>
</template>
