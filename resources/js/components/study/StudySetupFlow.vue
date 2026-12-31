<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, Clock, GraduationCap, Target, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import HoldToConfirmButton from '@/components/study/HoldToConfirmButton.vue';
import { store as studySetupStore } from '@/routes/study/setup';

/**
 * The five-question Study setup. Required once per account (gate: the
 * `study-setup` onboarding tour, or an incomplete saved plan) — there is
 * no skip: the student must pick at least one subject, and Study only
 * shows courses for the subjects picked.
 *
 * One question per screen, a segmented progress bar, Back and Continue.
 * No name is asked — the account already has one.
 */

interface SetupPrefs {
    goals: string[];
    subjects: string[];
    level: string | null;
    daily_minutes: number | null;
}

type StepId = 'goals' | 'subjects' | 'level' | 'time' | 'plan';

const props = withDefaults(
    defineProps<{
        open: boolean;
        subjects?: string[];
        prefs?: SetupPrefs | null;
        cancelable?: boolean;
    }>(),
    {
        subjects: () => [],
        prefs: null,
        cancelable: false,
    },
);

const emit = defineEmits<{
    finish: [payload: { dailyMinutes: number; subjects: string[] }];
    close: [];
}>();

const GOAL_OPTIONS = [
    { value: 'pass_exams', label: 'Pass my exams' },
    { value: 'keep_up', label: 'Keep up in class' },
    { value: 'master_flashcards', label: 'Master my flashcards' },
    { value: 'earn_certificate', label: 'Earn a certificate' },
] as const;

const LEVEL_OPTIONS = [
    {
        value: 'starting',
        label: 'Just starting',
        detail: 'New to these topics. Start from the basics.',
    },
    {
        value: 'getting_there',
        label: 'Getting there',
        detail: 'I know some of it and want more practice.',
    },
    {
        value: 'confident',
        label: 'Confident',
        detail: 'I know the basics. Push me harder.',
    },
] as const;

const TIME_OPTIONS = [
    { value: 5, label: 'Light', detail: '5 min · about 5 new cards a day' },
    {
        value: 10,
        label: 'Regular',
        detail: '10 min · about 10 new cards a day',
    },
    {
        value: 20,
        label: 'Focused',
        detail: '20 min · about 20 new cards a day',
    },
] as const;

const stepIndex = ref(0);
const goals = ref<string[]>([]);
const selectedSubjects = ref<string[]>([]);
const level = ref<string>('starting');
const dailyMinutes = ref<number>(10);
const submitting = ref(false);
const error = ref<string | null>(null);

const steps = computed<StepId[]>(() => {
    const list: StepId[] = ['goals'];

    if (props.subjects.length > 0) {
        list.push('subjects');
    }

    list.push('level', 'time', 'plan');

    return list;
});

const isEditMode = computed(() => props.cancelable);

const canSaveEdit = computed(() => {
    if (submitting.value || goals.value.length === 0) {
        return false;
    }

    if (props.subjects.length > 0 && selectedSubjects.value.length === 0) {
        return false;
    }

    return true;
});

const currentStep = computed<StepId>(
    () => steps.value[stepIndex.value] ?? 'plan',
);
const total = computed(() => steps.value.length);
const isLastStep = computed(() => stepIndex.value === steps.value.length - 1);

const canContinue = computed(() => {
    if (currentStep.value === 'goals') {
        return goals.value.length > 0;
    }

    if (currentStep.value === 'subjects') {
        return selectedSubjects.value.length > 0;
    }

    return true;
});

const goalLabel = (value: string): string =>
    GOAL_OPTIONS.find((option) => option.value === value)?.label ?? value;

const levelLabel = (value: string): string =>
    LEVEL_OPTIONS.find((option) => option.value === value)?.label ?? value;

const timeLabel = (value: number): string =>
    TIME_OPTIONS.find((option) => option.value === value)?.label ??
    `${value} min`;

const reset = (): void => {
    stepIndex.value = 0;
    goals.value = props.prefs?.goals?.length ? [...props.prefs.goals] : [];
    selectedSubjects.value = props.prefs?.subjects?.length
        ? [...props.prefs.subjects]
        : [];
    level.value = props.prefs?.level ?? 'starting';
    dailyMinutes.value = props.prefs?.daily_minutes ?? 10;
    submitting.value = false;
    error.value = null;
};

watch(
    () => props.open,
    (open) => {
        if (open) {
            reset();
        }
    },
    { immediate: true },
);

const toggleGoal = (value: string): void => {
    goals.value = goals.value.includes(value)
        ? goals.value.filter((goal) => goal !== value)
        : [...goals.value, value];
};

const toggleSubject = (subject: string): void => {
    selectedSubjects.value = selectedSubjects.value.includes(subject)
        ? selectedSubjects.value.filter((item) => item !== subject)
        : [...selectedSubjects.value, subject];
};

const back = (): void => {
    if (stepIndex.value > 0) {
        stepIndex.value -= 1;
    }
};

const next = (): void => {
    if (!canContinue.value) {
        return;
    }

    if (!isLastStep.value) {
        stepIndex.value += 1;
    }
};

const payload = () => ({
    goals: goals.value,
    subjects: selectedSubjects.value,
    level: level.value,
    daily_minutes: dailyMinutes.value,
});

const finish = (): void => {
    if (submitting.value) {
        return;
    }

    if (props.subjects.length > 0 && selectedSubjects.value.length === 0) {
        error.value = 'Pick at least one subject first.';
        stepIndex.value = Math.max(0, steps.value.indexOf('subjects'));
        return;
    }

    submitting.value = true;
    error.value = null;

    router.post(studySetupStore.url(), payload(), {
        preserveScroll: true,
        onSuccess: () => {
            submitting.value = false;
            emit('finish', {
                dailyMinutes: dailyMinutes.value,
                subjects: [...selectedSubjects.value],
            });
        },
        onError: () => {
            submitting.value = false;
            error.value = 'Could not save your plan. Please try again.';
        },
    });
};

const close = (): void => {
    if (!props.cancelable || submitting.value) {
        return;
    }

    emit('close');
};

const onKeyDown = (event: KeyboardEvent): void => {
    if (event.key === 'Escape' && props.open && props.cancelable) {
        event.preventDefault();
        close();
    }
};

onMounted(() => {
    window.addEventListener('keydown', onKeyDown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeyDown);
});
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-[140] flex items-center justify-center p-3 sm:p-6"
        :class="
            cancelable
                ? 'bg-black/60 backdrop-blur-[4px]'
                : 'bg-[#F7F6F3] dark:bg-zinc-950'
        "
        role="dialog"
        aria-modal="true"
        aria-labelledby="study-setup-title"
        data-lenis-prevent
    >
        <div
            v-if="isEditMode"
            class="flex max-h-[calc(100dvh-1.5rem)] w-full max-w-[560px] flex-col overflow-hidden rounded-2xl border border-border/80 bg-card shadow-[0_20px_50px_-12px_rgba(0,0,0,0.55)] sm:max-h-[min(720px,calc(100dvh-3rem))] dark:border-white/[0.08] dark:bg-[#111113]"
        >
            <!-- Edit mode header -->
            <div
                class="flex items-start gap-3 border-b border-border/60 px-5 py-4 sm:px-7 sm:py-5"
            >
                <div class="min-w-0 flex-1">
                    <p
                        class="text-[10px] font-semibold tracking-[0.16em] text-muted-foreground uppercase"
                    >
                        Study plan
                    </p>
                    <h2
                        id="study-setup-title"
                        class="mt-0.5 text-xl font-semibold tracking-tight"
                    >
                        Update your plan
                    </h2>
                </div>
                <button
                    type="button"
                    aria-label="Close study plan"
                    data-testid="study-setup-close"
                    class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40"
                    :disabled="submitting"
                    @click="close"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- Edit mode body -->
            <div
                data-lenis-prevent
                @wheel.stop
                class="min-h-0 flex-1 space-y-6 overflow-y-auto px-5 py-5 sm:px-7"
            >
                <section v-if="props.subjects.length > 0">
                    <h3
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Subjects
                    </h3>
                    <div class="mt-2.5 flex flex-wrap gap-2">
                        <button
                            v-for="subject in props.subjects"
                            :key="subject"
                            type="button"
                            :aria-pressed="selectedSubjects.includes(subject)"
                            class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-full border px-3.5 text-xs font-semibold transition-colors"
                            :class="
                                selectedSubjects.includes(subject)
                                    ? 'border-brand bg-brand/10 text-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:border-brand/40 hover:text-foreground'
                            "
                            @click="toggleSubject(subject)"
                        >
                            <Check
                                v-if="selectedSubjects.includes(subject)"
                                class="h-3.5 w-3.5 text-brand"
                            />
                            {{ subject }}
                        </button>
                    </div>
                </section>

                <section>
                    <h3
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Daily pace
                    </h3>
                    <div class="mt-2.5 grid grid-cols-3 gap-2">
                        <button
                            v-for="option in TIME_OPTIONS"
                            :key="option.value"
                            type="button"
                            :aria-pressed="dailyMinutes === option.value"
                            class="flex min-h-12 cursor-pointer flex-col items-center justify-center rounded-2xl border px-3 py-2 text-center transition-colors"
                            :class="
                                dailyMinutes === option.value
                                    ? 'border-brand bg-brand/10 text-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:border-brand/40 hover:text-foreground'
                            "
                            @click="dailyMinutes = option.value"
                        >
                            <span class="text-sm font-semibold">
                                {{ option.value }} min
                            </span>
                            <span class="text-[11px] opacity-80">
                                {{ option.label }}
                            </span>
                        </button>
                    </div>
                </section>

                <section>
                    <h3
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Level
                    </h3>
                    <div class="mt-2.5 grid gap-2 sm:grid-cols-3">
                        <button
                            v-for="option in LEVEL_OPTIONS"
                            :key="option.value"
                            type="button"
                            :aria-pressed="level === option.value"
                            class="flex min-h-11 cursor-pointer items-center justify-center rounded-2xl border px-3 text-center text-xs font-semibold transition-colors"
                            :class="
                                level === option.value
                                    ? 'border-brand bg-brand/10 text-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:border-brand/40 hover:text-foreground'
                            "
                            @click="level = option.value"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                </section>

                <section>
                    <h3
                        class="text-xs font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Goals
                    </h3>
                    <div class="mt-2.5 flex flex-wrap gap-2">
                        <button
                            v-for="option in GOAL_OPTIONS"
                            :key="option.value"
                            type="button"
                            :aria-pressed="goals.includes(option.value)"
                            class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-full border px-3.5 text-xs font-semibold transition-colors"
                            :class="
                                goals.includes(option.value)
                                    ? 'border-brand bg-brand/10 text-foreground'
                                    : 'border-border bg-background text-muted-foreground hover:border-brand/40 hover:text-foreground'
                            "
                            @click="toggleGoal(option.value)"
                        >
                            <Check
                                v-if="goals.includes(option.value)"
                                class="h-3.5 w-3.5 text-brand"
                            />
                            {{ option.label }}
                        </button>
                    </div>
                </section>

                <p
                    v-if="error"
                    class="text-xs font-semibold text-destructive"
                    role="alert"
                >
                    {{ error }}
                </p>
            </div>

            <!-- Edit mode footer -->
            <div
                class="flex items-center justify-between gap-2 border-t border-border/60 px-5 py-4 sm:px-7"
            >
                <button
                    type="button"
                    class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40"
                    :disabled="submitting"
                    @click="close"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    data-testid="study-setup-save"
                    class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-full bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-40 motion-reduce:transition-none"
                    :disabled="!canSaveEdit"
                    @click="finish"
                >
                    {{ submitting ? 'Saving…' : 'Save changes' }}
                </button>
            </div>
        </div>

        <div
            v-else
            class="flex max-h-[calc(100dvh-1.5rem)] w-full max-w-[520px] flex-col overflow-hidden rounded-2xl border border-border/80 bg-card shadow-[0_20px_50px_-12px_rgba(0,0,0,0.55)] sm:max-h-[min(680px,calc(100dvh-3rem))] dark:border-white/[0.08] dark:bg-[#111113]"
        >
            <!-- Top bar -->
            <div class="flex items-center gap-3 px-5 pt-5 sm:px-7 sm:pt-6">
                <p
                    class="flex-1 text-[10px] font-semibold tracking-[0.16em] text-muted-foreground uppercase"
                >
                    Study setup
                </p>
                <p
                    class="text-[11px] font-semibold text-muted-foreground tabular-nums"
                >
                    Step {{ stepIndex + 1 }} of {{ total }}
                </p>
                <button
                    v-if="cancelable"
                    type="button"
                    aria-label="Close study setup"
                    data-testid="study-setup-close"
                    class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40"
                    :disabled="submitting"
                    @click="close"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- Progress -->
            <div class="mt-3 px-5 sm:px-7" aria-hidden="true">
                <div class="flex h-1.5 gap-1">
                    <span
                        v-for="(step, index) in steps"
                        :key="step"
                        class="h-full flex-1 rounded-full transition-colors duration-200 motion-reduce:transition-none"
                        :class="index <= stepIndex ? 'bg-brand' : 'bg-muted'"
                    />
                </div>
            </div>

            <!-- Body -->
            <div
                data-lenis-prevent
                @wheel.stop
                class="min-h-0 flex-1 overflow-y-auto px-5 pt-5 pb-2 sm:px-7"
            >
                <div :key="currentStep" class="setup-step">
                    <!-- 1. Goals -->
                    <div v-if="currentStep === 'goals'">
                        <h2
                            id="study-setup-title"
                            class="text-2xl leading-tight font-semibold tracking-tight text-balance sm:text-[1.75rem]"
                        >
                            What do you want to get out of Study?
                        </h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">
                            Pick all that apply. This sets your daily plan.
                        </p>

                        <div class="mt-5 grid gap-2">
                            <button
                                v-for="option in GOAL_OPTIONS"
                                :key="option.value"
                                type="button"
                                :aria-pressed="goals.includes(option.value)"
                                class="flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl border px-4 text-left text-sm font-medium transition-[transform,background-color,border-color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] active:scale-[0.99] motion-reduce:transition-none"
                                :class="
                                    goals.includes(option.value)
                                        ? 'border-brand bg-brand/10 text-foreground'
                                        : 'border-border bg-background hover:border-brand/40'
                                "
                                @click="toggleGoal(option.value)"
                            >
                                <span
                                    class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border"
                                    :class="
                                        goals.includes(option.value)
                                            ? 'border-brand bg-brand text-white'
                                            : 'border-border'
                                    "
                                    aria-hidden="true"
                                >
                                    <Check
                                        v-if="goals.includes(option.value)"
                                        class="h-3 w-3"
                                    />
                                </span>
                                {{ option.label }}
                            </button>
                        </div>
                    </div>

                    <!-- 2. Subjects -->
                    <div v-else-if="currentStep === 'subjects'">
                        <h2
                            id="study-setup-title"
                            class="text-2xl leading-tight font-semibold tracking-tight text-balance sm:text-[1.75rem]"
                        >
                            Which subjects matter most?
                        </h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">
                            Pick at least one subject. Study will only show
                            courses for the subjects you pick.
                        </p>

                        <div class="mt-5 flex flex-wrap gap-2">
                            <button
                                v-for="subject in subjects"
                                :key="subject"
                                type="button"
                                :aria-pressed="
                                    selectedSubjects.includes(subject)
                                "
                                class="min-h-10 cursor-pointer rounded-full border px-3.5 text-sm font-medium transition-[transform,background-color,border-color] duration-150 active:scale-[0.98] motion-reduce:transition-none"
                                :class="
                                    selectedSubjects.includes(subject)
                                        ? 'border-brand bg-brand/10 text-foreground'
                                        : 'border-border bg-background hover:border-brand/40'
                                "
                                @click="toggleSubject(subject)"
                            >
                                {{ subject }}
                            </button>
                        </div>
                        <p
                            v-if="selectedSubjects.length === 0"
                            class="mt-4 text-xs font-medium text-muted-foreground"
                        >
                            Pick at least one subject to continue.
                        </p>
                        <p
                            v-else
                            class="mt-4 text-xs font-medium text-muted-foreground"
                        >
                            {{ selectedSubjects.length }}
                            {{
                                selectedSubjects.length === 1
                                    ? 'subject'
                                    : 'subjects'
                            }}
                            selected — only courses for these subjects will show
                            in Study.
                        </p>
                    </div>

                    <!-- 3. Level -->
                    <div v-else-if="currentStep === 'level'">
                        <h2
                            id="study-setup-title"
                            class="text-2xl leading-tight font-semibold tracking-tight text-balance sm:text-[1.75rem]"
                        >
                            Where are you today?
                        </h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">
                            Pick the one that fits best.
                        </p>

                        <div class="mt-5 grid gap-2">
                            <button
                                v-for="option in LEVEL_OPTIONS"
                                :key="option.value"
                                type="button"
                                :aria-pressed="level === option.value"
                                class="flex cursor-pointer flex-col gap-0.5 rounded-2xl border px-4 py-3 text-left transition-[transform,background-color,border-color] duration-150 active:scale-[0.99] motion-reduce:transition-none"
                                :class="
                                    level === option.value
                                        ? 'border-brand bg-brand/10'
                                        : 'border-border bg-background hover:border-brand/40'
                                "
                                @click="level = option.value"
                            >
                                <span class="text-sm font-semibold">
                                    {{ option.label }}
                                </span>
                                <span class="text-xs text-muted-foreground">
                                    {{ option.detail }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- 4. Daily time -->
                    <div v-else-if="currentStep === 'time'">
                        <h2
                            id="study-setup-title"
                            class="text-2xl leading-tight font-semibold tracking-tight text-balance sm:text-[1.75rem]"
                        >
                            How much time each day?
                        </h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">
                            Short daily sessions beat one long cram.
                        </p>

                        <div class="mt-5 grid gap-2">
                            <button
                                v-for="option in TIME_OPTIONS"
                                :key="option.value"
                                type="button"
                                :aria-pressed="dailyMinutes === option.value"
                                class="flex items-center justify-between gap-3 rounded-2xl border px-4 py-3 text-left transition-[transform,background-color,border-color] duration-150 active:scale-[0.99] motion-reduce:transition-none"
                                :class="
                                    dailyMinutes === option.value
                                        ? 'border-brand bg-brand/10'
                                        : 'border-border bg-background hover:border-brand/40'
                                "
                                @click="dailyMinutes = option.value"
                            >
                                <span>
                                    <span class="block text-sm font-semibold">
                                        {{ option.label }}
                                    </span>
                                    <span
                                        class="mt-0.5 block text-xs text-muted-foreground"
                                    >
                                        {{ option.detail }}
                                    </span>
                                </span>
                                <Clock
                                    class="h-4 w-4 shrink-0 text-muted-foreground"
                                />
                            </button>
                        </div>
                    </div>

                    <!-- 5. Plan + hold -->
                    <div v-else>
                        <h2
                            id="study-setup-title"
                            class="text-2xl leading-tight font-semibold tracking-tight text-balance sm:text-[1.75rem]"
                        >
                            Your plan
                        </h2>
                        <p class="mt-1.5 text-sm text-muted-foreground">
                            Reviews come first, then new cards, then practice.
                        </p>

                        <dl
                            class="mt-5 divide-y divide-border/60 rounded-2xl border border-border bg-background px-4"
                        >
                            <div class="flex items-start gap-3 py-3">
                                <Target
                                    class="mt-0.5 h-4 w-4 shrink-0 text-brand"
                                />
                                <div class="min-w-0">
                                    <dt
                                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        Goal
                                    </dt>
                                    <dd class="mt-0.5 text-sm font-medium">
                                        {{
                                            goals.map(goalLabel).join(' · ') ||
                                            'Not set'
                                        }}
                                    </dd>
                                </div>
                            </div>
                            <div class="flex items-start gap-3 py-3">
                                <GraduationCap
                                    class="mt-0.5 h-4 w-4 shrink-0 text-brand"
                                />
                                <div class="min-w-0">
                                    <dt
                                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        Subjects
                                    </dt>
                                    <dd class="mt-0.5 text-sm font-medium">
                                        {{
                                            selectedSubjects.length > 0
                                                ? selectedSubjects.join(', ')
                                                : 'None picked yet'
                                        }}
                                    </dd>
                                </div>
                            </div>
                            <div class="flex items-start gap-3 py-3">
                                <Clock
                                    class="mt-0.5 h-4 w-4 shrink-0 text-brand"
                                />
                                <div class="min-w-0">
                                    <dt
                                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        Daily plan
                                    </dt>
                                    <dd class="mt-0.5 text-sm font-medium">
                                        {{ levelLabel(level) }} ·
                                        {{ timeLabel(dailyMinutes) }}
                                        {{ dailyMinutes }} min a day
                                    </dd>
                                </div>
                            </div>
                        </dl>

                        <p class="mt-3 text-xs text-muted-foreground">
                            You can change this later in Study.
                        </p>

                        <div class="mt-5">
                            <HoldToConfirmButton
                                label="Hold to start studying"
                                holding-label="Keep holding…"
                                :disabled="submitting"
                                @confirm="finish"
                            />
                        </div>
                    </div>

                    <p
                        v-if="error"
                        class="mt-3 text-xs font-semibold text-destructive"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                </div>
            </div>

            <!-- Footer -->
            <div
                class="flex items-center justify-between gap-2 border-t border-border/60 px-5 py-4 sm:px-7"
            >
                <button
                    type="button"
                    class="inline-flex min-h-11 cursor-pointer items-center rounded-full px-4 text-sm font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:cursor-not-allowed disabled:opacity-40"
                    :disabled="stepIndex === 0 || submitting"
                    @click="back"
                >
                    Back
                </button>
                <button
                    v-if="!isLastStep"
                    type="button"
                    class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-full bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 hover:opacity-90 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-40 motion-reduce:transition-none"
                    :disabled="!canContinue"
                    @click="next"
                >
                    Continue
                </button>
                <span
                    v-else
                    class="text-[11px] font-medium text-muted-foreground"
                >
                    Press and hold, then let go
                </span>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .setup-step {
        animation: setup-step-in 240ms cubic-bezier(0.23, 1, 0.32, 1) backwards;
    }
}

@keyframes setup-step-in {
    from {
        opacity: 0;
        transform: translateY(8px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>
