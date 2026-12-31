<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Award,
    BookOpen,
    CalendarDays,
    Check,
    GraduationCap,
    Layers,
    LayoutGrid,
    Library,
    Loader2,
    Sparkles,
    Volume2,
    VolumeX,
} from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { getLenis } from '@/composables/useLenis';
import {
    playIncomingMessagePop,
    playStartChime,
    unlockCreatorChatAudio,
} from '@/lib/creatorChatSound';
import { setTourStatus } from '@/lib/onboarding';

export interface ShsOptInCourse {
    id: number;
    name: string;
    description: string | null;
    modulesCount: number;
    lessonsCount: number;
}

export interface ShsDestinationOption {
    id: string;
    label: string;
    href: string;
    icon: typeof Layers;
}

export interface ShsOptInFinishPayload {
    destination?: string;
    destinationLabel?: string;
}

const DESTINATION_OPTIONS: readonly ShsDestinationOption[] = [
    { id: 'study', label: 'Start studying', href: '/study', icon: Layers },
    {
        id: 'activities',
        label: 'Activity Hub',
        href: '/activities',
        icon: GraduationCap,
    },
    {
        id: 'calendar',
        label: 'Open Calendar',
        href: '/calendar',
        icon: CalendarDays,
    },
    { id: 'library', label: 'Library', href: '/library', icon: Library },
    { id: 'grades', label: 'Check Grades', href: '/grades', icon: Award },
    {
        id: 'dashboard',
        label: 'Dashboard',
        href: '/dashboard',
        icon: LayoutGrid,
    },
] as const;

const props = withDefaults(
    defineProps<{
        open: boolean;
        userName?: string;
        courses?: ShsOptInCourse[];
        startAtPick?: boolean;
        creatorName?: string;
        creatorRole?: string;
        creatorAvatarUrl?: string | null;
    }>(),
    {
        userName: '',
        courses: () => [],
        startAtPick: false,
        creatorName: 'Soren',
        creatorRole: 'Creator',
        creatorAvatarUrl: null,
    },
);

const emit = defineEmits<{
    finish: [payload?: ShsOptInFinishPayload];
    close: [];
}>();

const BUBBLE_SURFACE_CLASS =
    'bg-white text-zinc-900 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_0_0_1px_rgba(0,0,0,0.045)] dark:bg-zinc-900/95 dark:text-zinc-100 dark:shadow-[0_1px_2px_rgba(0,0,0,0.35),0_0_0_1px_rgba(255,255,255,0.08)]';

const page = usePage();
const stage = ref<'ask' | 'pick' | 'review' | 'choose'>('ask');
const selectedIds = ref<number[]>([]);
const enrolledCount = ref(0);
const selectedDestination = ref<ShsDestinationOption | null>(null);
const isRedirecting = ref(false);
const submitting = ref(false);
const error = ref<string | null>(null);
const visibleCount = ref(0);
const pickRevealed = ref(false);
const reviewVisibleCount = ref(0);
const isTyping = ref(false);
const soundEnabled = ref(true);
const courseListRef = ref<HTMLElement | null>(null);
const reviewListRef = ref<HTMLElement | null>(null);
let revealTimers: number[] = [];

const firstName = computed(() => {
    const trimmed = props.userName.trim();
    if (!trimmed) return '';
    return trimmed.split(/\s+/)[0] || '';
});

const creatorInitials = computed(() => {
    const parts = props.creatorName.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'S';
    return parts
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
});

const activeDestinationOptions = computed(() =>
    enrolledCount.value > 0
        ? DESTINATION_OPTIONS
        : DESTINATION_OPTIONS.filter((option) => option.id !== 'study'),
);

const scope = computed(() => page.props.auth?.user?.public_id ?? '');
const introRevealed = computed(
    () => visibleCount.value >= 2 && !isTyping.value,
);

const selectedCourses = computed(() =>
    props.courses.filter((course) => selectedIds.value.includes(course.id)),
);

const reviewTotalBubbles = computed(() => selectedCourses.value.length + 2);

const reviewRevealed = computed(
    () => reviewVisibleCount.value >= reviewTotalBubbles.value && !isTyping.value,
);

const selectedReplyLabel = computed(() => {
    const names = selectedCourses.value.map((course) => course.name);
    if (names.length === 0) return '';
    if (names.length === 1) return names[0];
    if (names.length === 2) return `${names[0]} and ${names[1]}`;
    return `${names[0]}, ${names[1]}, and ${names.length - 2} more`;
});

const clearTimers = (): void => {
    for (const timer of revealTimers) {
        window.clearTimeout(timer);
    }
    revealTimers = [];
};

const prefersReducedMotion = (): boolean => {
    if (typeof window === 'undefined' || !window.matchMedia) return false;
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
};

const scrollReviewToBottom = async (): Promise<void> => {
    await nextTick();
    if (reviewListRef.value) {
        reviewListRef.value.scrollTo({
            top: reviewListRef.value.scrollHeight,
            behavior: 'smooth',
        });
    }
};

const startRevealSequence = (): void => {
    clearTimers();
    visibleCount.value = 0;
    isTyping.value = false;

    if (typeof window === 'undefined' || prefersReducedMotion()) {
        visibleCount.value = 2;
        isTyping.value = false;
        return;
    }

    isTyping.value = true;
    revealTimers.push(
        window.setTimeout(() => {
            visibleCount.value = 1;
            if (soundEnabled.value) playIncomingMessagePop(0);

            revealTimers.push(
                window.setTimeout(() => {
                    visibleCount.value = 2;
                    isTyping.value = false;
                    if (soundEnabled.value) playIncomingMessagePop(1);
                }, 680),
            );
        }, 420),
    );
};

const startPickReveal = (): void => {
    clearTimers();
    pickRevealed.value = false;
    isTyping.value = false;

    if (typeof window === 'undefined' || prefersReducedMotion()) {
        pickRevealed.value = true;
        isTyping.value = false;
        return;
    }

    isTyping.value = true;
    revealTimers.push(
        window.setTimeout(async () => {
            pickRevealed.value = true;
            isTyping.value = false;
            if (soundEnabled.value) playIncomingMessagePop(0);
            await nextTick();
            courseListRef.value?.scrollTo({ top: 0, behavior: 'auto' });
        }, 420),
    );
};

const startReviewReveal = (): void => {
    clearTimers();
    reviewVisibleCount.value = 0;
    isTyping.value = false;

    const total = reviewTotalBubbles.value;

    if (typeof window === 'undefined' || prefersReducedMotion()) {
        reviewVisibleCount.value = total;
        isTyping.value = false;
        return;
    }

    isTyping.value = true;
    let delay = 380;

    revealTimers.push(
        window.setTimeout(() => {
            reviewVisibleCount.value = 1;
            if (soundEnabled.value) playIncomingMessagePop(0);
            scrollReviewToBottom();
        }, delay),
    );

    const courseCount = selectedCourses.value.length;
    for (let i = 0; i < courseCount; i++) {
        delay += 520;
        const step = i + 2;
        revealTimers.push(
            window.setTimeout(() => {
                reviewVisibleCount.value = step;
                if (soundEnabled.value) playIncomingMessagePop(i + 1);
                scrollReviewToBottom();
            }, delay),
        );
    }

    delay += 480;
    revealTimers.push(
        window.setTimeout(() => {
            reviewVisibleCount.value = total;
            isTyping.value = false;
            if (soundEnabled.value) playIncomingMessagePop(courseCount + 1);
            scrollReviewToBottom();
        }, delay),
    );
};

const revealAllImmediately = (): void => {
    if (stage.value === 'ask' && !introRevealed.value) {
        clearTimers();
        visibleCount.value = 2;
        isTyping.value = false;
    } else if (stage.value === 'pick' && !pickRevealed.value) {
        clearTimers();
        pickRevealed.value = true;
        isTyping.value = false;
    } else if (stage.value === 'review' && !reviewRevealed.value) {
        clearTimers();
        reviewVisibleCount.value = reviewTotalBubbles.value;
        isTyping.value = false;
        scrollReviewToBottom();
    }
};

const handleSurfaceTap = (): void => {
    unlockCreatorChatAudio();
    revealAllImmediately();
};

const toggleSound = (): void => {
    unlockCreatorChatAudio();
    soundEnabled.value = !soundEnabled.value;
};

const reset = (): void => {
    clearTimers();
    stage.value = props.startAtPick ? 'pick' : 'ask';
    selectedIds.value = [];
    enrolledCount.value = 0;
    selectedDestination.value = null;
    isRedirecting.value = false;
    submitting.value = false;
    error.value = null;
    pickRevealed.value = false;
    reviewVisibleCount.value = 0;
    if (props.startAtPick) {
        visibleCount.value = 2;
        startPickReveal();
    } else {
        startRevealSequence();
    }
};

const handleKeydown = (event: KeyboardEvent): void => {
    if (event.key === 'Escape' && props.open && props.startAtPick) {
        event.preventDefault();
        emit('close');
    }
};

watch(
    () => props.open,
    (open) => {
        if (typeof window !== 'undefined') {
            if (open) {
                window.addEventListener('keydown', handleKeydown);
                getLenis()?.stop();
            } else {
                window.removeEventListener('keydown', handleKeydown);
                getLenis()?.start();
            }
        }
        if (open) {
            reset();
        } else {
            clearTimers();
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleKeydown);
        if (props.open) {
            getLenis()?.start();
        }
    }
    clearTimers();
});

const bubbleRadiusClass = (index: number, total: number): string => {
    if (total <= 1) return 'rounded-[20px]';
    if (index === 1) return 'rounded-[20px] rounded-bl-[7px]';
    if (index === total) return 'rounded-[20px] rounded-tl-[7px]';
    return 'rounded-[20px] rounded-l-[7px]';
};

const goToPick = (): void => {
    unlockCreatorChatAudio();
    if (soundEnabled.value) playStartChime();
    revealAllImmediately();
    stage.value = 'pick';
    startPickReveal();
};

const goToReview = (): void => {
    if (selectedIds.value.length === 0) return;
    unlockCreatorChatAudio();
    if (soundEnabled.value) playStartChime();
    error.value = null;
    stage.value = 'review';
    startReviewReveal();
};

const backToPick = async (): Promise<void> => {
    clearTimers();
    isTyping.value = false;
    error.value = null;
    stage.value = 'pick';
    pickRevealed.value = true;
    await nextTick();
    courseListRef.value?.scrollTo({ top: 0, behavior: 'auto' });
};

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

    if (props.startAtPick) {
        emit('close');
        return;
    }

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

const handleNotNow = (): void => {
    if (submitting.value) return;
    unlockCreatorChatAudio();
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
                enrolledCount.value = 0;
                stage.value = 'choose';
                if (soundEnabled.value) playIncomingMessagePop(2);
            },
        },
    );
};

const handleEnroll = (): void => {
    if (submitting.value || selectedIds.value.length === 0) return;
    unlockCreatorChatAudio();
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
                enrolledCount.value = chosen.length;
                setTourStatus('shs-it-courses-optin', 'done', scope.value, {
                    persistRemote: false,
                });
                stage.value = 'choose';
                if (soundEnabled.value) playIncomingMessagePop(2);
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

const selectDestination = (option: ShsDestinationOption): void => {
    if (selectedDestination.value || isRedirecting.value) return;
    unlockCreatorChatAudio();
    if (soundEnabled.value) playStartChime();
    selectedDestination.value = option;

    revealTimers.push(
        window.setTimeout(() => {
            isRedirecting.value = true;
            emit('finish', {
                destination: option.href,
                destinationLabel: option.label,
            });
        }, 260),
    );
};
</script>

<template>
    <Transition
        enter-active-class="transition-opacity duration-250 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition-opacity duration-200 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div
            v-if="open"
            role="dialog"
            aria-modal="true"
            aria-label="Learn IT courses on LSI"
            data-testid="shs-course-optin-chat"
            data-lenis-prevent
            class="fixed inset-0 z-[150] flex items-center justify-center overflow-y-auto px-4 pt-16 pb-6 text-zinc-900 select-none sm:px-6 sm:py-10 dark:text-zinc-100"
            :class="[
                (stage === 'ask' && !introRevealed) ||
                (stage === 'pick' && !pickRevealed) ||
                (stage === 'review' && !reviewRevealed)
                    ? 'cursor-pointer'
                    : '',
                isRedirecting
                    ? 'scale-[0.985] opacity-0 transition-[opacity,transform] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none'
                    : '',
            ]"
            @click="handleSurfaceTap"
        >
            <!-- Calm atmospheric canvas (matches CreatorWelcomeChat) -->
            <div
                class="pointer-events-none fixed inset-0 bg-[radial-gradient(ellipse_at_top,rgba(255,255,255,0.85),rgba(247,246,243,1)_65%)] dark:bg-[radial-gradient(ellipse_at_top,rgba(39,39,42,0.28),rgba(0,0,0,1)_65%)]"
                aria-hidden="true"
            />

            <!-- Top-right floating pill controls (Skip + Sound toggle) -->
            <div
                class="fixed top-4 right-4 z-20 flex items-center gap-2"
                @pointerdown.stop
                @click.stop
            >
                <button
                    type="button"
                    data-testid="shs-optin-top-skip"
                    :disabled="submitting"
                    class="inline-flex h-9 cursor-pointer items-center rounded-full bg-white/80 px-3.5 text-[12.5px] font-medium text-zinc-500 shadow-[0_1px_2px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] backdrop-blur-md transition-[color,background-color] duration-150 hover:text-zinc-900 disabled:opacity-50 dark:bg-zinc-900/80 dark:text-zinc-400 dark:ring-white/[0.08] dark:hover:text-zinc-100"
                    @click="handleSkip"
                >
                    {{ startAtPick ? 'Close' : 'Skip' }}
                </button>
                <button
                    type="button"
                    data-testid="shs-sound-toggle"
                    :aria-label="
                        soundEnabled
                            ? 'Mute message sounds'
                            : 'Unmute message sounds'
                    "
                    :aria-pressed="soundEnabled"
                    class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-white/80 text-zinc-500 shadow-[0_1px_2px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] backdrop-blur-md transition-[transform,color,background-color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:text-zinc-900 active:scale-[0.94] dark:bg-zinc-900/80 dark:text-zinc-400 dark:ring-white/[0.08] dark:hover:text-zinc-100"
                    @click="toggleSound"
                >
                    <Volume2 v-if="soundEnabled" class="h-4 w-4" />
                    <VolumeX v-else class="h-4 w-4" />
                </button>
            </div>

            <!-- Centered open conversational column (no boxed modal border) -->
            <div
                class="relative z-10 my-auto w-full transition-[max-width] duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                :class="
                    stage === 'pick' || stage === 'review'
                        ? 'max-w-[520px]'
                        : stage === 'choose'
                          ? 'max-w-[468px]'
                          : 'max-w-[448px]'
                "
                @click.stop
            >
                <!-- Minimal sender header -->
                <div
                    class="mb-2.5 flex items-center justify-between pr-1 pl-11 text-[12.5px] tracking-[-0.005em]"
                >
                    <div class="flex items-center gap-1.5">
                        <span
                            class="font-semibold text-zinc-600 dark:text-zinc-300"
                        >
                            {{ creatorName }}
                        </span>
                        <span class="text-zinc-300 dark:text-zinc-700">·</span>
                        <span class="text-zinc-400 dark:text-zinc-500">
                            {{ creatorRole }}
                        </span>
                    </div>
                    <span
                        v-if="isTyping"
                        class="text-[12px] font-medium text-zinc-400 dark:text-zinc-500"
                    >
                        is typing…
                    </span>
                    <span
                        v-else-if="
                            (stage === 'ask' && introRevealed) ||
                            (stage === 'pick' && pickRevealed) ||
                            (stage === 'review' && reviewRevealed) ||
                            stage === 'choose'
                        "
                        class="hidden text-[11.5px] text-zinc-400/90 sm:inline dark:text-zinc-500"
                    >
                        Just now
                    </span>
                </div>

                <!-- Floating thread -->
                <div class="flex flex-col items-start gap-[7px]">
                    <template v-if="stage !== 'choose' && !startAtPick">
                        <!-- Bubble 1 -->
                        <div
                            v-if="visibleCount >= 1"
                            class="flex items-end gap-2.5"
                        >
                            <div
                                class="ml-10.5 max-w-[388px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                :class="[
                                    BUBBLE_SURFACE_CLASS,
                                    bubbleRadiusClass(1, visibleCount),
                                ]"
                            >
                                <template v-if="firstName">
                                    hey {{ firstName }}, welcome back to LSIv2
                                </template>
                                <template v-else>
                                    welcome back to LSIv2
                                </template>
                            </div>
                        </div>

                        <!-- Bubble 2 (with Soren avatar beside it) -->
                        <div
                            v-if="visibleCount >= 2"
                            class="flex items-end gap-2.5"
                        >
                            <div
                                class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-black"
                                aria-hidden="true"
                            >
                                <img
                                    v-if="creatorAvatarUrl"
                                    :src="creatorAvatarUrl"
                                    :alt="creatorName"
                                    class="h-full w-full rounded-full object-cover"
                                />
                                <span v-else>{{ creatorInitials }}</span>
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-black"
                                />
                            </div>
                            <div
                                class="max-w-[400px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                :class="[
                                    BUBBLE_SURFACE_CLASS,
                                    bubbleRadiusClass(2, 2),
                                ]"
                            >
                                on top of your Senior High classes, would you
                                like to also learn real-world IT &amp; tech
                                courses (like SQL, Git, Web Dev, and AI) and
                                earn verified certificates?
                            </div>
                        </div>

                        <!-- Typing dots indicator -->
                        <div
                            v-if="isTyping"
                            class="flex items-end gap-2.5"
                            aria-hidden="true"
                        >
                            <div
                                class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-black"
                            >
                                <span>{{ creatorInitials }}</span>
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-black"
                                />
                            </div>
                            <div
                                class="flex items-center gap-1 rounded-[20px] px-4 py-3"
                                :class="BUBBLE_SURFACE_CLASS"
                            >
                                <span
                                    class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:0ms] dark:bg-zinc-500"
                                />
                                <span
                                    class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:140ms] dark:bg-zinc-500"
                                />
                                <span
                                    class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:280ms] dark:bg-zinc-500"
                                />
                            </div>
                        </div>
                    </template>

                    <!-- Stage 2: creator asks what courses user likes + compact course checklist (no descriptions) -->
                    <template v-if="stage === 'pick'">
                        <div
                            v-if="!startAtPick"
                            class="shs-msg-enter mt-2 flex w-full justify-end"
                            style="--enter-delay: 0ms"
                        >
                            <div
                                class="max-w-[85%] rounded-[20px] rounded-br-[7px] bg-brand px-4 py-2.5 text-[14.5px] leading-[1.45] font-medium text-white shadow-xs"
                            >
                                Yes, let&apos;s pick courses!
                            </div>
                        </div>

                        <!-- Typing dots while creator types the prompt -->
                        <div
                            v-if="!pickRevealed && isTyping"
                            class="flex items-end gap-2.5"
                            :class="!startAtPick && 'mt-1'"
                            aria-hidden="true"
                        >
                            <div
                                class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-black"
                            >
                                <img
                                    v-if="creatorAvatarUrl"
                                    :src="creatorAvatarUrl"
                                    :alt="creatorName"
                                    class="h-full w-full rounded-full object-cover"
                                />
                                <span v-else>{{ creatorInitials }}</span>
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-black"
                                />
                            </div>
                            <div
                                class="flex items-center gap-1 rounded-[20px] px-4 py-3"
                                :class="BUBBLE_SURFACE_CLASS"
                            >
                                <span
                                    class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:0ms] dark:bg-zinc-500"
                                />
                                <span
                                    class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:140ms] dark:bg-zinc-500"
                                />
                                <span
                                    class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:280ms] dark:bg-zinc-500"
                                />
                            </div>
                        </div>

                        <template v-else-if="pickRevealed">
                            <div
                                class="shs-msg-enter flex items-end gap-2.5"
                                :class="!startAtPick && 'mt-1'"
                                :style="{
                                    '--enter-delay': startAtPick ? '0ms' : '60ms',
                                }"
                            >
                                <div
                                    class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-black"
                                    aria-hidden="true"
                                >
                                    <img
                                        v-if="creatorAvatarUrl"
                                        :src="creatorAvatarUrl"
                                        :alt="creatorName"
                                        class="h-full w-full rounded-full object-cover"
                                    />
                                    <span v-else>{{ creatorInitials }}</span>
                                    <span
                                        class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-black"
                                    />
                                </div>
                                <div
                                    class="max-w-[420px] rounded-[20px] rounded-bl-[7px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                    :class="BUBBLE_SURFACE_CLASS"
                                >
                                    <template v-if="startAtPick && firstName">
                                        hey {{ firstName }}, what courses are
                                        you interested in? check as many as
                                        you&apos;d like.
                                    </template>
                                    <template v-else-if="startAtPick">
                                        what courses are you interested in?
                                        check as many as you&apos;d like.
                                    </template>
                                    <template v-else>
                                        awesome! what courses are you interested
                                        in? check as many as you&apos;d like.
                                    </template>
                                </div>
                            </div>

                            <!-- Scrollable compact course checklist (titles + counts only) -->
                            <div
                                ref="courseListRef"
                                data-lenis-prevent
                                @wheel.stop
                                class="shs-course-scroller mt-3 w-full space-y-2 overflow-y-auto px-0.5 py-2 pr-2"
                                :class="
                                    startAtPick
                                        ? 'max-h-[min(58vh,480px)]'
                                        : 'max-h-[44vh]'
                                "
                                role="group"
                                aria-label="Available IT courses"
                            >
                                <button
                                    v-for="(course, idx) in courses"
                                    :key="course.id"
                                    type="button"
                                    data-testid="shs-course-option"
                                    :aria-pressed="
                                        selectedIds.includes(course.id)
                                    "
                                    class="shs-course-enter flex w-full min-w-0 cursor-pointer items-center gap-3 rounded-2xl px-3.5 py-3 text-left transition-[background-color,box-shadow,transform] duration-150 active:scale-[0.99]"
                                    :style="{ '--card-idx': idx }"
                                    :class="
                                        selectedIds.includes(course.id)
                                            ? 'bg-brand/[0.08] ring-2 ring-brand dark:bg-brand/[0.14]'
                                            : `${BUBBLE_SURFACE_CLASS} hover:bg-zinc-50 dark:hover:bg-zinc-800/90`
                                    "
                                    @click="toggleCourse(course.id)"
                                >
                                    <span
                                        class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md border transition-colors"
                                        :class="
                                            selectedIds.includes(course.id)
                                                ? 'border-brand bg-brand text-white'
                                                : 'border-zinc-400/60 bg-transparent dark:border-zinc-500/60'
                                        "
                                    >
                                        <Check
                                            v-if="
                                                selectedIds.includes(course.id)
                                            "
                                            class="h-3.5 w-3.5 stroke-[2.5]"
                                        />
                                    </span>

                                    <div class="min-w-0 flex-1">
                                        <h3
                                            class="line-clamp-2 text-[14px] leading-snug font-semibold text-zinc-900 dark:text-zinc-100"
                                        >
                                            {{ course.name }}
                                        </h3>
                                        <div
                                            class="mt-0.5 flex flex-wrap items-center gap-2 text-[11.5px] font-medium text-zinc-500 tabular-nums dark:text-zinc-400"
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
                        </template>

                        <p
                            v-if="error"
                            class="pl-1 text-[12.5px] font-medium text-destructive"
                        >
                            {{ error }}
                        </p>
                    </template>

                    <!-- Stage 3: creator describes each selected course + asks "sounds good?" -->
                    <template v-else-if="stage === 'review'">
                        <div
                            class="shs-msg-enter mt-2 flex w-full justify-end"
                            style="--enter-delay: 0ms"
                        >
                            <div
                                class="max-w-[85%] rounded-[20px] rounded-br-[7px] bg-brand px-4 py-2.5 text-[14.5px] leading-[1.45] font-medium text-white shadow-xs"
                            >
                                {{ selectedReplyLabel }}
                            </div>
                        </div>

                        <div
                            ref="reviewListRef"
                            data-lenis-prevent
                            @wheel.stop
                            class="shs-course-scroller mt-2 flex max-h-[min(56vh,460px)] w-full flex-col items-start gap-[7px] overflow-y-auto px-0.5 py-2 pr-2"
                        >
                            <!-- Intro bubble -->
                            <div
                                v-if="reviewVisibleCount >= 1"
                                class="shs-msg-enter flex items-end gap-2.5"
                                style="--enter-delay: 0ms"
                            >
                                <div
                                    class="ml-10.5 max-w-[420px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                    :class="[
                                        BUBBLE_SURFACE_CLASS,
                                        bubbleRadiusClass(
                                            1,
                                            reviewVisibleCount,
                                        ),
                                    ]"
                                >
                                    {{
                                        selectedCourses.length === 1
                                            ? "nice pick! here's what it covers:"
                                            : "nice picks! here's a quick look at each one:"
                                    }}
                                </div>
                            </div>

                            <!-- One description bubble per selected course -->
                            <template
                                v-for="(course, idx) in selectedCourses"
                                :key="course.id"
                            >
                                <div
                                    v-if="reviewVisibleCount >= idx + 2"
                                    data-testid="shs-review-course-bubble"
                                    class="shs-msg-enter flex items-end gap-2.5"
                                    style="--enter-delay: 0ms"
                                >
                                    <div
                                        class="ml-10.5 max-w-[430px] px-4 py-3 text-[14px] leading-[1.48] tracking-[-0.011em]"
                                        :class="[
                                            BUBBLE_SURFACE_CLASS,
                                            bubbleRadiusClass(
                                                idx + 2,
                                                reviewVisibleCount,
                                            ),
                                        ]"
                                    >
                                        <p
                                            class="font-semibold text-zinc-900 dark:text-zinc-100"
                                        >
                                            {{ course.name }}
                                        </p>
                                        <p
                                            class="mt-0.5 text-[11.5px] font-medium text-zinc-500 tabular-nums dark:text-zinc-400"
                                        >
                                            {{ course.modulesCount }}
                                            {{
                                                course.modulesCount === 1
                                                    ? 'module'
                                                    : 'modules'
                                            }}
                                            · {{ course.lessonsCount }}
                                            {{
                                                course.lessonsCount === 1
                                                    ? 'lesson'
                                                    : 'lessons'
                                            }}
                                        </p>
                                        <p
                                            class="mt-1.5 text-[13.5px] leading-relaxed text-zinc-600 dark:text-zinc-300"
                                        >
                                            {{
                                                course.description ||
                                                'Self-paced guided path with structured modules, lessons, and a verified certificate.'
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </template>

                            <!-- Final confirmation bubble with avatar -->
                            <div
                                v-if="reviewVisibleCount >= reviewTotalBubbles"
                                class="shs-msg-enter flex items-end gap-2.5"
                                style="--enter-delay: 0ms"
                            >
                                <div
                                    class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-black"
                                    aria-hidden="true"
                                >
                                    <img
                                        v-if="creatorAvatarUrl"
                                        :src="creatorAvatarUrl"
                                        :alt="creatorName"
                                        class="h-full w-full rounded-full object-cover"
                                    />
                                    <span v-else>{{ creatorInitials }}</span>
                                    <span
                                        class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-black"
                                    />
                                </div>
                                <div
                                    class="max-w-[420px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                    :class="[
                                        BUBBLE_SURFACE_CLASS,
                                        bubbleRadiusClass(
                                            reviewTotalBubbles,
                                            reviewTotalBubbles,
                                        ),
                                    ]"
                                >
                                    {{
                                        selectedCourses.length === 1
                                            ? 'sounds good? ready for me to add this to your courses?'
                                            : 'sounds good? ready for me to add these to your courses?'
                                    }}
                                </div>
                            </div>

                            <!-- Typing dots indicator while revealing descriptions -->
                            <div
                                v-if="isTyping"
                                class="flex items-end gap-2.5"
                                aria-hidden="true"
                            >
                                <div
                                    class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-black"
                                >
                                    <img
                                        v-if="creatorAvatarUrl"
                                        :src="creatorAvatarUrl"
                                        :alt="creatorName"
                                        class="h-full w-full rounded-full object-cover"
                                    />
                                    <span v-else>{{ creatorInitials }}</span>
                                    <span
                                        class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-black"
                                    />
                                </div>
                                <div
                                    class="flex items-center gap-1 rounded-[20px] px-4 py-3"
                                    :class="BUBBLE_SURFACE_CLASS"
                                >
                                    <span
                                        class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:0ms] dark:bg-zinc-500"
                                    />
                                    <span
                                        class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:140ms] dark:bg-zinc-500"
                                    />
                                    <span
                                        class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:280ms] dark:bg-zinc-500"
                                    />
                                </div>
                            </div>
                        </div>

                        <p
                            v-if="error"
                            class="pl-1 text-[12.5px] font-medium text-destructive"
                        >
                            {{ error }}
                        </p>
                    </template>

                    <!-- Stage 3: Destination picker (matches CreatorWelcomeChat Phase 3) -->
                    <template v-else-if="stage === 'choose'">
                        <div class="flex items-end gap-2.5">
                            <div
                                class="ml-10.5 max-w-[400px] rounded-[20px] rounded-bl-[7px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                :class="BUBBLE_SURFACE_CLASS"
                            >
                                <template v-if="enrolledCount > 0">
                                    you&apos;re all set —
                                    {{ enrolledCount }} IT
                                    {{
                                        enrolledCount === 1
                                            ? 'course'
                                            : 'courses'
                                    }}
                                    added to your dashboard.
                                </template>
                                <template v-else>
                                    no problem — your Senior High classes are
                                    ready whenever you need them.
                                </template>
                            </div>
                        </div>

                        <div class="flex items-end gap-2.5">
                            <div
                                class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-black"
                                aria-hidden="true"
                            >
                                <img
                                    v-if="creatorAvatarUrl"
                                    :src="creatorAvatarUrl"
                                    :alt="creatorName"
                                    class="h-full w-full rounded-full object-cover"
                                />
                                <span v-else>{{ creatorInitials }}</span>
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-black"
                                />
                            </div>
                            <div
                                class="max-w-[388px] rounded-[21px] rounded-tl-[7px] rounded-bl-[5px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                :class="BUBBLE_SURFACE_CLASS"
                            >
                                where do you want to start?
                            </div>
                        </div>

                        <!-- Student's outgoing reply bubble once destination is picked -->
                        <div
                            v-if="selectedDestination"
                            data-testid="shs-selected-reply"
                            class="mt-2 flex w-full justify-end"
                        >
                            <div
                                class="inline-flex items-center gap-1.5 rounded-[21px] rounded-br-[5px] bg-zinc-900 px-4 py-2.5 text-[14.5px] font-medium text-white shadow-sm dark:bg-zinc-100 dark:text-zinc-950"
                            >
                                <component
                                    :is="selectedDestination.icon"
                                    class="h-3.5 w-3.5 shrink-0"
                                />
                                {{ selectedDestination.label }}
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Floating pill actions -->
                <div
                    v-if="stage === 'ask' && introRevealed"
                    class="mt-6 flex flex-col gap-2.5 pl-0 sm:pl-10.5"
                >
                    <button
                        type="button"
                        data-testid="shs-optin-yes"
                        class="inline-flex min-h-[46px] w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-zinc-900 px-5 py-2.5 text-[14.5px] font-semibold text-white shadow-sm transition-[opacity,transform] hover:opacity-90 active:scale-[0.985] dark:bg-zinc-100 dark:text-zinc-950"
                        @click="goToPick"
                    >
                        <Sparkles class="h-4 w-4" />
                        Yes, let&apos;s pick courses
                        <ArrowRight class="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        data-testid="shs-optin-skip"
                        :disabled="submitting"
                        class="inline-flex min-h-[44px] w-full cursor-pointer items-center justify-center rounded-full bg-white/80 px-5 py-2.5 text-[13.5px] font-medium text-zinc-600 ring-1 ring-black/[0.06] backdrop-blur-md transition-colors hover:bg-white hover:text-zinc-900 disabled:opacity-50 dark:bg-zinc-900/80 dark:text-zinc-300 dark:ring-white/[0.08] dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        @click="handleNotNow"
                    >
                        <Loader2
                            v-if="submitting"
                            class="mr-2 h-4 w-4 animate-spin"
                        />
                        Not right now, just my classes
                    </button>
                </div>

                <div
                    v-else-if="stage === 'pick' && pickRevealed"
                    class="shs-msg-enter mt-4 flex items-center gap-2.5"
                    style="--enter-delay: 110ms"
                >
                    <button
                        type="button"
                        :disabled="submitting"
                        class="inline-flex min-h-[46px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-full bg-white/80 px-4 py-2 text-[13.5px] font-medium text-zinc-600 ring-1 ring-black/[0.06] backdrop-blur-md transition-colors hover:bg-white hover:text-zinc-900 disabled:opacity-50 dark:bg-zinc-900/80 dark:text-zinc-300 dark:ring-white/[0.08] dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        @click="
                            props.startAtPick ? emit('close') : (stage = 'ask')
                        "
                    >
                        <ArrowLeft v-if="!props.startAtPick" class="h-4 w-4" />
                        {{ props.startAtPick ? 'Close' : 'Back' }}
                    </button>
                    <button
                        type="button"
                        data-testid="shs-optin-continue"
                        :disabled="submitting || selectedIds.length === 0"
                        class="inline-flex min-h-[46px] flex-1 cursor-pointer items-center justify-center gap-2 rounded-full bg-brand px-5 py-2.5 text-[14.5px] font-semibold text-white shadow-sm transition-[opacity,transform] hover:opacity-90 active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-45"
                        @click="goToReview"
                    >
                        <template v-if="selectedIds.length === 0">
                            Select at least 1 course
                        </template>
                        <template v-else>
                            Continue ({{ selectedIds.length }} selected)
                            <ArrowRight class="h-4 w-4" />
                        </template>
                    </button>
                </div>

                <div
                    v-else-if="stage === 'review' && reviewRevealed"
                    class="shs-msg-enter mt-4 flex items-center gap-2.5"
                    style="--enter-delay: 110ms"
                >
                    <button
                        type="button"
                        :disabled="submitting"
                        class="inline-flex min-h-[46px] shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-full bg-white/80 px-4 py-2 text-[13.5px] font-medium text-zinc-600 ring-1 ring-black/[0.06] backdrop-blur-md transition-colors hover:bg-white hover:text-zinc-900 disabled:opacity-50 dark:bg-zinc-900/80 dark:text-zinc-300 dark:ring-white/[0.08] dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        @click="backToPick"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Change picks
                    </button>
                    <button
                        type="button"
                        data-testid="shs-optin-submit"
                        :disabled="submitting || selectedIds.length === 0"
                        class="inline-flex min-h-[46px] flex-1 cursor-pointer items-center justify-center gap-2 rounded-full bg-brand px-5 py-2.5 text-[14.5px] font-semibold text-white shadow-sm transition-[opacity,transform] hover:opacity-90 active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-45"
                        @click="handleEnroll"
                    >
                        <Loader2
                            v-if="submitting"
                            class="h-4 w-4 animate-spin"
                        />
                        <template v-else>
                            Sounds good, add {{ selectedIds.length }}
                            {{
                                selectedIds.length === 1 ? 'course' : 'courses'
                            }}
                            <ArrowRight class="h-4 w-4" />
                        </template>
                    </button>
                </div>

                <!-- Stage 3 Destination Quick-Reply Pills -->
                <div
                    v-else-if="stage === 'choose' && !selectedDestination"
                    data-testid="shs-destination-picker"
                    class="mt-6 flex flex-wrap justify-end gap-2 pl-4 sm:pl-8"
                >
                    <button
                        v-for="option in activeDestinationOptions"
                        :key="option.id"
                        type="button"
                        :data-testid="`shs-dest-${option.id}`"
                        class="group inline-flex min-h-[40px] cursor-pointer items-center gap-1.5 rounded-full border border-black/[0.08] bg-white px-3.5 py-2 text-[13px] font-medium text-zinc-800 shadow-[0_1px_2px_rgba(0,0,0,0.04)] transition-[transform,background-color,border-color,color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:border-zinc-900 hover:bg-zinc-900 hover:text-white active:scale-[0.97] dark:border-white/[0.1] dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-zinc-100 dark:hover:bg-zinc-100 dark:hover:text-zinc-950"
                        @click="selectDestination(option)"
                    >
                        <component
                            :is="option.icon"
                            class="h-3.5 w-3.5 shrink-0"
                        />
                        {{ option.label }}
                    </button>
                </div>
            </div>
        </div>
    </Transition>
</template>

<style>
@property --shs-fade-start {
    syntax: '<length>';
    inherits: false;
    initial-value: 0px;
}

@property --shs-fade-end {
    syntax: '<length>';
    inherits: false;
    initial-value: 0px;
}

.shs-course-scroller {
    --shs-sb-thumb: rgb(113 113 122 / 0.55);
    --shs-sb-track: transparent;
    --shs-fade-size: 1.75rem;

    overscroll-behavior: contain;
    scroll-padding-block: 2rem;
    scrollbar-width: thin;
    scrollbar-color: var(--shs-sb-thumb) var(--shs-sb-track);

    mask:
        linear-gradient(black, black) no-clip subtract,
        linear-gradient(to bottom, black, transparent) 0 0 / 100%
            var(--shs-fade-start) no-repeat no-clip,
        linear-gradient(to bottom, transparent, black) 0 100% / 100%
            var(--shs-fade-end) no-repeat no-clip;
    animation:
        shs-reveal-fade-start linear both,
        shs-hide-fade-end linear both;
    animation-timeline: scroll(self block);
    animation-range:
        0 var(--shs-fade-size),
        calc(100% - var(--shs-fade-size)) 100%;
}

:is(.dark) .shs-course-scroller {
    --shs-sb-thumb: rgb(161 161 170 / 0.5);
}

@supports not (scrollbar-color: auto) {
    .shs-course-scroller {
        scrollbar-width: auto;
    }

    .shs-course-scroller::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }

    .shs-course-scroller::-webkit-scrollbar-track {
        background: var(--shs-sb-track);
    }

    .shs-course-scroller::-webkit-scrollbar-thumb {
        background: var(--shs-sb-thumb);
        border-radius: 9999px;
    }
}

@keyframes shs-reveal-fade-start {
    to {
        --shs-fade-start: var(--shs-fade-size);
    }
}

@keyframes shs-hide-fade-end {
    from {
        --shs-fade-end: var(--shs-fade-size);
    }
}

@media (prefers-reduced-motion: no-preference) {
    .shs-msg-enter {
        animation: shs-soft-rise 0.28s cubic-bezier(0.22, 1, 0.36, 1) both;
        animation-delay: var(--enter-delay, 0ms);
    }

    .shs-course-enter {
        animation: shs-soft-rise 0.26s cubic-bezier(0.22, 1, 0.36, 1) both;
        animation-delay: calc(min(var(--card-idx, 0), 8) * 32ms);
    }
}

@keyframes shs-soft-rise {
    from {
        opacity: 0;
        transform: translate3d(0, 8px, 0);
    }
    to {
        opacity: 1;
        transform: translate3d(0, 0, 0);
    }
}
</style>
