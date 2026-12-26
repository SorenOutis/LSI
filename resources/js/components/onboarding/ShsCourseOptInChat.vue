<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    BookOpen,
    Check,
    Loader2,
    Sparkles,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { setTourStatus } from '@/lib/onboarding';

export interface ShsOptInCourse {
    id: number;
    name: string;
    description: string | null;
    modulesCount: number;
    lessonsCount: number;
}

const props = withDefaults(
    defineProps<{
        open: boolean;
        userName?: string;
        courses?: ShsOptInCourse[];
    }>(),
    {
        userName: '',
        courses: () => [],
    },
);

const emit = defineEmits<{
    enrolled: [courseIds: number[]];
    close: [];
}>();

const page = usePage();
const stage = ref<'ask' | 'pick'>('ask');
const selectedIds = ref<number[]>([]);
const submitting = ref(false);
const error = ref<string | null>(null);

const firstName = computed(() => {
    const trimmed = props.userName.trim();
    if (!trimmed) return 'there';
    return trimmed.split(/\s+/)[0] || 'there';
});

const scope = computed(() => page.props.auth?.user?.public_id ?? '');

const reset = (): void => {
    stage.value = 'ask';
    selectedIds.value = [];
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

const toggleCourse = (id: number): void => {
    if (selectedIds.value.includes(id)) {
        selectedIds.value = selectedIds.value.filter((item) => item !== id);
    } else {
        selectedIds.value = [...selectedIds.value, id];
    }
    error.value = null;
};

const handleSkip = (): void => {
    if (submitting.value) return;
    submitting.value = true;
    error.value = null;

    setTourStatus('shs-it-courses-optin', 'skipped', scope.value, {
        persistRemote: false,
    });

    router.post(
        '/dashboard/shs-courses',
        { action: 'skip' },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                submitting.value = false;
                emit('close');
            },
        },
    );
};

const handleEnroll = (): void => {
    if (submitting.value || selectedIds.value.length === 0) return;
    submitting.value = true;
    error.value = null;

    const chosen = [...selectedIds.value];

    router.post(
        '/dashboard/shs-courses',
        { action: 'enroll', course_ids: chosen },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                setTourStatus('shs-it-courses-optin', 'done', scope.value, {
                    persistRemote: false,
                });
                emit('enrolled', chosen);
            },
            onError: (errors) => {
                error.value =
                    errors.course_ids ||
                    'Could not add those courses. Please try again.';
            },
            onFinish: () => {
                submitting.value = false;
            },
        },
    );
};
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            data-testid="shs-course-optin-chat"
            role="dialog"
            aria-modal="true"
            aria-label="Learn IT courses on LSI"
            class="fixed inset-0 z-[70] flex items-center justify-center bg-black/55 p-3 backdrop-blur-sm sm:p-6 dark:bg-black/80"
        >
            <div
                class="flex max-h-[88vh] w-full max-w-lg flex-col overflow-hidden rounded-3xl border border-border/70 bg-background shadow-2xl dark:border-white/[0.12] dark:bg-[#0c0c0c]"
            >
                <!-- Header -->
                <header
                    class="flex shrink-0 items-center justify-between gap-3 border-b border-border/60 bg-card/80 px-4 py-3.5 sm:px-5 dark:border-white/[0.08] dark:bg-[#111111]"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <div
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand text-sm font-bold text-white shadow-sm"
                        >
                            S
                        </div>
                        <div class="min-w-0">
                            <p
                                class="truncate text-[14px] font-semibold text-foreground"
                            >
                                Soren
                            </p>
                            <p
                                class="truncate text-[12px] text-muted-foreground"
                            >
                                Creator · Learning Systems Intelligence
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        :disabled="submitting"
                        aria-label="Not right now"
                        class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full border border-border/60 bg-background/70 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50 dark:border-white/10 dark:bg-white/[0.05] dark:hover:bg-white/10"
                        @click="handleSkip"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </header>

                <!-- Chat body -->
                <div
                    class="flex flex-1 flex-col gap-3 overflow-y-auto px-4 py-5 sm:px-5"
                >
                    <!-- Soren bubble 1 -->
                    <div class="flex max-w-[92%] flex-col items-start gap-2">
                        <div
                            class="rounded-2xl rounded-tl-md border border-border/50 bg-card px-4 py-3 text-[14px] leading-relaxed text-foreground shadow-xs dark:border-white/[0.08] dark:bg-[#171717]"
                        >
                            Hey {{ firstName }}! Welcome back to LSI.
                        </div>

                        <div
                            class="rounded-2xl rounded-tl-md border border-border/50 bg-card px-4 py-3 text-[14px] leading-relaxed text-foreground shadow-xs dark:border-white/[0.08] dark:bg-[#171717]"
                        >
                            On top of your Senior High classes, would you like
                            to also learn real-world IT &amp; tech courses (like
                            SQL, Git, Web Dev, and AI) and earn verified
                            certificates?
                        </div>
                    </div>

                    <!-- Stage 2: user reply + course picker -->
                    <template v-if="stage === 'pick'">
                        <div class="flex justify-end">
                            <div
                                class="max-w-[85%] rounded-2xl rounded-tr-md bg-brand px-4 py-2.5 text-[13.5px] font-medium text-white shadow-xs"
                            >
                                Yes, let&apos;s pick courses!
                            </div>
                        </div>

                        <div class="flex max-w-[92%] flex-col items-start">
                            <div
                                class="rounded-2xl rounded-tl-md border border-border/50 bg-card px-4 py-3 text-[14px] leading-relaxed text-foreground shadow-xs dark:border-white/[0.08] dark:bg-[#171717]"
                            >
                                Awesome! Pick the IT courses you want to add to
                                your dashboard. You can learn at your own pace
                                anytime.
                            </div>
                        </div>

                        <div
                            class="mt-1 grid grid-cols-1 gap-2.5"
                            role="group"
                            aria-label="Available IT courses"
                        >
                            <button
                                v-for="course in courses"
                                :key="course.id"
                                type="button"
                                data-testid="shs-course-option"
                                :aria-pressed="selectedIds.includes(course.id)"
                                class="flex w-full min-w-0 cursor-pointer items-start gap-3 rounded-2xl border p-3.5 text-left transition-all active:scale-[0.99]"
                                :class="
                                    selectedIds.includes(course.id)
                                        ? 'border-brand bg-brand/[0.08] dark:border-brand dark:bg-brand/[0.12]'
                                        : 'border-border/60 bg-card hover:border-border dark:border-white/[0.08] dark:bg-[#141414] dark:hover:border-white/20'
                                "
                                @click="toggleCourse(course.id)"
                            >
                                <span
                                    class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border transition-colors"
                                    :class="
                                        selectedIds.includes(course.id)
                                            ? 'border-brand bg-brand text-white'
                                            : 'border-muted-foreground/40 bg-transparent'
                                    "
                                >
                                    <Check
                                        v-if="selectedIds.includes(course.id)"
                                        class="h-3.5 w-3.5 stroke-[2.5]"
                                    />
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex items-start justify-between gap-2"
                                    >
                                        <h3
                                            class="line-clamp-2 text-[14px] leading-snug font-semibold text-foreground"
                                        >
                                            {{ course.name }}
                                        </h3>
                                    </div>
                                    <p
                                        v-if="course.description"
                                        class="mt-0.5 line-clamp-2 text-[12px] leading-relaxed text-muted-foreground"
                                    >
                                        {{ course.description }}
                                    </p>
                                    <div
                                        class="mt-1.5 flex flex-wrap items-center gap-2 text-[11px] font-medium text-muted-foreground tabular-nums"
                                    >
                                        <span
                                            class="inline-flex items-center gap-1"
                                        >
                                            <BookOpen class="h-3 w-3" />
                                            {{ course.modulesCount }}
                                            {{
                                                course.modulesCount === 1
                                                    ? 'module'
                                                    : 'modules'
                                            }}
                                        </span>
                                        <span>·</span>
                                        <span>
                                            {{ course.lessonsCount }}
                                            {{
                                                course.lessonsCount === 1
                                                    ? 'lesson'
                                                    : 'lessons'
                                            }}
                                        </span>
                                    </div>
                                </div>
                            </button>
                        </div>

                        <p
                            v-if="error"
                            class="text-[12.5px] font-medium text-destructive"
                        >
                            {{ error }}
                        </p>
                    </template>
                </div>

                <!-- Action footer -->
                <footer
                    class="flex shrink-0 flex-col gap-2 border-t border-border/60 bg-card/80 px-4 py-3.5 sm:px-5 dark:border-white/[0.08] dark:bg-[#111111]"
                >
                    <template v-if="stage === 'ask'">
                        <button
                            type="button"
                            data-testid="shs-optin-yes"
                            class="inline-flex min-h-[44px] w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-foreground px-5 py-2.5 text-[14px] font-semibold text-background transition-opacity hover:opacity-90"
                            @click="stage = 'pick'"
                        >
                            <Sparkles class="h-4 w-4" />
                            Yes, let&apos;s pick courses
                            <ArrowRight class="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            data-testid="shs-optin-skip"
                            :disabled="submitting"
                            class="inline-flex min-h-[44px] w-full cursor-pointer items-center justify-center rounded-full border border-border/70 bg-transparent px-5 py-2.5 text-[13.5px] font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50 dark:border-white/10 dark:hover:bg-white/[0.06]"
                            @click="handleSkip"
                        >
                            <Loader2
                                v-if="submitting"
                                class="mr-2 h-4 w-4 animate-spin"
                            />
                            Not right now, just my classes
                        </button>
                    </template>

                    <template v-else>
                        <div class="flex items-center gap-2.5">
                            <button
                                type="button"
                                :disabled="submitting"
                                class="inline-flex min-h-[44px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-full border border-border/70 bg-transparent px-4 py-2 text-[13.5px] font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50 dark:border-white/10 dark:hover:bg-white/[0.06]"
                                @click="stage = 'ask'"
                            >
                                <ArrowLeft class="h-4 w-4" />
                                Back
                            </button>
                            <button
                                type="button"
                                data-testid="shs-optin-submit"
                                :disabled="
                                    submitting || selectedIds.length === 0
                                "
                                class="inline-flex min-h-[44px] flex-1 cursor-pointer items-center justify-center gap-2 rounded-full bg-brand px-5 py-2.5 text-[14px] font-semibold text-white shadow-sm transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-45"
                                @click="handleEnroll"
                            >
                                <Loader2
                                    v-if="submitting"
                                    class="h-4 w-4 animate-spin"
                                />
                                <template v-else-if="selectedIds.length === 0">
                                    Select at least 1 course
                                </template>
                                <template v-else>
                                    Add {{ selectedIds.length }}
                                    {{
                                        selectedIds.length === 1
                                            ? 'course'
                                            : 'courses'
                                    }}
                                    <ArrowRight class="h-4 w-4" />
                                </template>
                            </button>
                        </div>
                    </template>
                </footer>
            </div>
        </div>
    </Teleport>
</template>
