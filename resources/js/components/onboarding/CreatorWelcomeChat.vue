<script setup lang="ts">
import {
    ArrowLeft,
    ArrowRight,
    Award,
    BookOpen,
    Brain,
    CalendarDays,
    Clock,
    FileCheck2,
    GraduationCap,
    Layers,
    LayoutGrid,
    Library,
    TrendingUp,
    Volume2,
    VolumeX,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import CreatorTourPreviewStage from '@/components/onboarding/CreatorTourPreviewStage.vue';
import type { TourStepId } from '@/components/onboarding/CreatorTourPreviewStage.vue';
import {
    playIncomingMessagePop,
    playStartChime,
    unlockCreatorChatAudio,
} from '@/lib/creatorChatSound';

export interface CreatorWelcomeFinishPayload {
    destination?: string;
}

const props = withDefaults(
    defineProps<{
        open: boolean;
        userName?: string;
        dailyMinutes?: number | null;
        creatorName?: string;
        creatorRole?: string;
        creatorAvatarUrl?: string | null;
    }>(),
    {
        userName: '',
        dailyMinutes: 10,
        creatorName: 'Soren',
        creatorRole: 'Creator',
        creatorAvatarUrl: null,
    },
);

const emit = defineEmits<{
    finish: [payload?: CreatorWelcomeFinishPayload];
}>();

const BUBBLE_SURFACE_CLASS =
    'bg-white text-zinc-900 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_0_0_1px_rgba(0,0,0,0.045)] dark:bg-zinc-900/95 dark:text-zinc-100 dark:shadow-[0_1px_2px_rgba(0,0,0,0.35),0_0_0_1px_rgba(255,255,255,0.08)]';

type Phase = 'intro' | 'tour' | 'choose';

interface TourStepConfig {
    id: TourStepId;
    label: string;
    messageLead: string;
    chipLabel: string;
    chipTone: string;
    messageTail: string;
}

const TOUR_STEPS: readonly TourStepConfig[] = [
    {
        id: 'study',
        label: 'Study',
        messageLead: 'first up is',
        chipLabel: 'Study',
        chipTone:
            'bg-amber-500/14 text-amber-800 ring-amber-500/25 dark:bg-amber-400/15 dark:text-amber-300 dark:ring-amber-400/25',
        messageTail:
            '. open it from the sidebar for guided lessons, daily recall, and your verified certificate.',
    },
    {
        id: 'activities',
        label: 'Activity Hub',
        messageLead: 'next is',
        chipLabel: 'Activity Hub',
        chipTone:
            'bg-rose-500/12 text-rose-700 ring-rose-500/20 dark:bg-rose-400/15 dark:text-rose-300 dark:ring-rose-400/25',
        messageTail:
            '. all your exams and assignments live here, sorted by what needs attention first.',
    },
    {
        id: 'calendar',
        label: 'Calendar',
        messageLead: 'here is your',
        chipLabel: 'Calendar',
        chipTone:
            'bg-sky-500/12 text-sky-700 ring-sky-500/20 dark:bg-sky-400/15 dark:text-sky-300 dark:ring-sky-400/25',
        messageTail:
            '. every exam date and assignment deadline sits on one clear timeline.',
    },
    {
        id: 'library',
        label: 'Library Hub',
        messageLead: 'next up is',
        chipLabel: 'Library Hub',
        chipTone:
            'bg-violet-500/12 text-violet-700 ring-violet-500/20 dark:bg-violet-400/15 dark:text-violet-300 dark:ring-violet-400/25',
        messageTail:
            '. open free PDF modules, handouts, and study guides shared with your section.',
    },
    {
        id: 'grades',
        label: 'Grades',
        messageLead: 'lastly,',
        chipLabel: 'Grades',
        chipTone:
            'bg-emerald-500/12 text-emerald-700 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/25',
        messageTail:
            '. track your scores by subject and quarter, or export a clean PDF report anytime.',
    },
] as const;

interface DestinationOption {
    id: string;
    label: string;
    href: string;
    icon: typeof Layers;
}

const DESTINATION_OPTIONS: readonly DestinationOption[] = [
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

const INTRO_BUBBLES = 5;
const INTRO_TYPING_DURATIONS = [1050, 950, 1550, 2000, 2100] as const;
const PAUSE_BETWEEN_BUBBLES_MS = 480;
const TOUR_TYPING_MS = 620;
const CHOOSE_TYPING_DURATIONS = [850, 750] as const;

const firstName = computed(() => {
    const raw = props.userName?.trim() ?? '';

    if (!raw || raw.toLowerCase() === 'user') {
        return '';
    }

    const token = raw.split(/\s+/)[0] ?? '';

    return token ? token.charAt(0).toUpperCase() + token.slice(1) : '';
});

const minutesLabel = computed(() => `${props.dailyMinutes ?? 10} mins`);

const creatorInitials = computed(() => {
    const parts = props.creatorName.trim().split(/\s+/).filter(Boolean);

    if (parts.length === 0) {
        return 'SO';
    }

    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
});

const phase = ref<Phase>('intro');
const visibleCount = ref(0);
const tourStepIndex = ref(0);
const tourMessageVisible = ref(false);
const chooseVisibleCount = ref(0);
const selectedDestination = ref<DestinationOption | null>(null);
const isRedirecting = ref(false);
const isTyping = ref(false);
const canInteract = ref(false);
const soundEnabled = ref(true);
const threadScrollRef = ref<HTMLElement | null>(null);

const activeTourStep = computed<TourStepConfig>(
    () => TOUR_STEPS[tourStepIndex.value] ?? TOUR_STEPS[0],
);

const introRevealed = computed(() => visibleCount.value >= INTRO_BUBBLES);
const chooseRevealed = computed(() => chooseVisibleCount.value >= 2);
const isLastTourStep = computed(
    () => tourStepIndex.value >= TOUR_STEPS.length - 1,
);

const scrollThreadToBottom = (): void => {
    void nextTick(() => {
        const el = threadScrollRef.value;

        if (!el) {
            return;
        }

        if (typeof el.scrollTo === 'function') {
            el.scrollTo({
                top: el.scrollHeight,
                behavior: prefersReducedMotion() ? 'auto' : 'smooth',
            });
        } else {
            el.scrollTop = el.scrollHeight;
        }
    });
};

const toggleSound = (): void => {
    soundEnabled.value = !soundEnabled.value;

    if (soundEnabled.value) {
        unlockCreatorChatAudio();
        playIncomingMessagePop(0);
    }
};

const bubbleRadiusClass = (
    bubbleNumber: number,
    totalVisible: number,
): string => {
    const isLastVisible = bubbleNumber === totalVisible && !isTyping.value;

    if (bubbleNumber === 1 && isLastVisible) {
        return 'rounded-[21px] rounded-bl-[5px]';
    }

    if (bubbleNumber === 1) {
        return 'rounded-[21px] rounded-bl-[7px]';
    }

    if (isLastVisible) {
        return 'rounded-[21px] rounded-tl-[7px] rounded-bl-[5px]';
    }

    return 'rounded-[21px] rounded-l-[7px]';
};

const showIntroAvatarAt = (bubbleNumber: number): boolean =>
    phase.value === 'intro' &&
    bubbleNumber === visibleCount.value &&
    !isTyping.value;

let sequenceTimer: number | null = null;
let unlockTimer: number | null = null;
let redirectTimer: number | null = null;

const clearTimers = (): void => {
    if (sequenceTimer !== null) {
        window.clearTimeout(sequenceTimer);
        sequenceTimer = null;
    }

    if (unlockTimer !== null) {
        window.clearTimeout(unlockTimer);
        unlockTimer = null;
    }

    if (redirectTimer !== null) {
        window.clearTimeout(redirectTimer);
        redirectTimer = null;
    }
};

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const revealIntroImmediately = (): void => {
    if (sequenceTimer !== null) {
        window.clearTimeout(sequenceTimer);
        sequenceTimer = null;
    }

    isTyping.value = false;
    visibleCount.value = INTRO_BUBBLES;
};

const scheduleIntroBubble = (index: number): void => {
    if (index >= INTRO_BUBBLES) {
        isTyping.value = false;
        return;
    }

    isTyping.value = true;
    const typingMs = INTRO_TYPING_DURATIONS[index] ?? 900;

    sequenceTimer = window.setTimeout(() => {
        visibleCount.value = index + 1;
        isTyping.value = false;

        if (soundEnabled.value) {
            playIncomingMessagePop(index);
        }

        if (index + 1 < INTRO_BUBBLES) {
            sequenceTimer = window.setTimeout(() => {
                scheduleIntroBubble(index + 1);
            }, PAUSE_BETWEEN_BUBBLES_MS);
        }
    }, typingMs);
};

const revealTourStep = (index: number): void => {
    if (sequenceTimer !== null) {
        window.clearTimeout(sequenceTimer);
        sequenceTimer = null;
    }

    tourStepIndex.value = Math.max(0, Math.min(index, TOUR_STEPS.length - 1));
    tourMessageVisible.value = false;

    if (prefersReducedMotion()) {
        isTyping.value = false;
        tourMessageVisible.value = true;
        scrollThreadToBottom();
        return;
    }

    isTyping.value = true;
    scrollThreadToBottom();

    sequenceTimer = window.setTimeout(() => {
        isTyping.value = false;
        tourMessageVisible.value = true;

        if (soundEnabled.value) {
            playIncomingMessagePop(index + 1);
        }

        scrollThreadToBottom();
    }, TOUR_TYPING_MS);
};

const startTour = (): void => {
    unlockCreatorChatAudio();

    if (!introRevealed.value) {
        revealIntroImmediately();
    }

    phase.value = 'tour';
    revealTourStep(0);
};

const scheduleChooseBubble = (index: number): void => {
    if (index >= CHOOSE_TYPING_DURATIONS.length) {
        isTyping.value = false;
        return;
    }

    isTyping.value = true;
    const typingMs = CHOOSE_TYPING_DURATIONS[index] ?? 750;

    sequenceTimer = window.setTimeout(() => {
        chooseVisibleCount.value = index + 1;
        isTyping.value = false;

        if (soundEnabled.value) {
            playIncomingMessagePop(index + 3);
        }

        if (index + 1 < CHOOSE_TYPING_DURATIONS.length) {
            sequenceTimer = window.setTimeout(() => {
                scheduleChooseBubble(index + 1);
            }, 380);
        }
    }, typingMs);
};

const enterChoosePhase = (): void => {
    if (sequenceTimer !== null) {
        window.clearTimeout(sequenceTimer);
        sequenceTimer = null;
    }

    phase.value = 'choose';
    chooseVisibleCount.value = 0;

    if (prefersReducedMotion()) {
        isTyping.value = false;
        chooseVisibleCount.value = 2;
        return;
    }

    scheduleChooseBubble(0);
};

const handleTourNext = (): void => {
    unlockCreatorChatAudio();

    if (!tourMessageVisible.value) {
        if (sequenceTimer !== null) {
            window.clearTimeout(sequenceTimer);
            sequenceTimer = null;
        }
        isTyping.value = false;
        tourMessageVisible.value = true;
        return;
    }

    if (isLastTourStep.value) {
        enterChoosePhase();
        return;
    }

    revealTourStep(tourStepIndex.value + 1);
};

const handleTourBack = (): void => {
    unlockCreatorChatAudio();

    if (tourStepIndex.value <= 0) {
        return;
    }

    revealTourStep(tourStepIndex.value - 1);
};

const selectDestination = (option: DestinationOption): void => {
    if (isRedirecting.value) {
        return;
    }

    unlockCreatorChatAudio();
    selectedDestination.value = option;
    isRedirecting.value = true;

    if (soundEnabled.value) {
        playStartChime();
    }

    const delayMs = prefersReducedMotion() ? 40 : 360;
    redirectTimer = window.setTimeout(() => {
        emit('finish', { destination: option.href });
    }, delayMs);
};

const handleSkipAll = (): void => {
    if (isRedirecting.value) {
        return;
    }

    unlockCreatorChatAudio();

    if (soundEnabled.value) {
        playStartChime();
    }

    emit('finish', { destination: '/dashboard' });
};

const handleSurfaceTap = (): void => {
    unlockCreatorChatAudio();

    if (!props.open || !canInteract.value || isRedirecting.value) {
        return;
    }

    if (phase.value === 'intro' && !introRevealed.value) {
        revealIntroImmediately();

        if (soundEnabled.value) {
            playIncomingMessagePop(INTRO_BUBBLES - 1);
        }

        return;
    }

    if (phase.value === 'choose' && !chooseRevealed.value) {
        if (sequenceTimer !== null) {
            window.clearTimeout(sequenceTimer);
            sequenceTimer = null;
        }
        isTyping.value = false;
        chooseVisibleCount.value = 2;
    }
};

watch(
    () => props.open,
    (isOpen) => {
        clearTimers();

        if (!isOpen) {
            phase.value = 'intro';
            visibleCount.value = 0;
            tourStepIndex.value = 0;
            tourMessageVisible.value = false;
            chooseVisibleCount.value = 0;
            selectedDestination.value = null;
            isRedirecting.value = false;
            isTyping.value = false;
            canInteract.value = false;
            return;
        }

        phase.value = 'intro';
        tourStepIndex.value = 0;
        tourMessageVisible.value = false;
        chooseVisibleCount.value = 0;
        selectedDestination.value = null;
        isRedirecting.value = false;
        canInteract.value = false;

        unlockTimer = window.setTimeout(() => {
            canInteract.value = true;
        }, 300);

        if (prefersReducedMotion()) {
            visibleCount.value = INTRO_BUBBLES;
            isTyping.value = false;
            return;
        }

        visibleCount.value = 0;
        isTyping.value = true;
        unlockCreatorChatAudio();
        scheduleIntroBubble(0);
    },
    { immediate: true },
);

const onKeyDown = (event: KeyboardEvent): void => {
    if (!props.open || !canInteract.value || isRedirecting.value) {
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();
        handleSkipAll();
        return;
    }

    if (phase.value === 'intro') {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            if (!introRevealed.value) {
                revealIntroImmediately();
            } else {
                startTour();
            }
        }
        return;
    }

    if (phase.value === 'tour') {
        if (event.key === 'Enter' || event.key === 'ArrowRight') {
            event.preventDefault();
            handleTourNext();
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            handleTourBack();
        }
    }
};

onMounted(() => {
    window.addEventListener('keydown', onKeyDown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeyDown);
    clearTimers();
});
</script>

<template>
    <Transition
        enter-active-class="transition-opacity duration-200 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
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
            aria-label="A quick note from the creator"
            data-testid="creator-welcome-chat"
            class="creator-chat-overlay fixed inset-0 z-[150] flex items-center justify-center overflow-y-auto px-4 py-6 text-zinc-900 select-none sm:px-6 sm:py-10 dark:text-zinc-100"
            :class="[
                phase === 'intro' && !introRevealed ? 'cursor-pointer' : '',
                isRedirecting
                    ? 'scale-[0.985] opacity-0 transition-[opacity,transform] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none'
                    : '',
            ]"
            @click="handleSurfaceTap"
        >
            <!-- Calm atmospheric canvas -->
            <div
                class="pointer-events-none fixed inset-0 bg-[radial-gradient(ellipse_at_top,rgba(255,255,255,0.85),rgba(247,246,243,1)_65%)] dark:bg-[radial-gradient(ellipse_at_top,rgba(39,39,42,0.35),rgba(9,9,11,1)_65%)]"
                aria-hidden="true"
            />

            <!-- Top-right utility controls (Skip + Sound toggle) -->
            <div
                class="fixed top-4 right-4 z-20 flex items-center gap-2"
                @pointerdown.stop
                @click.stop
            >
                <button
                    type="button"
                    data-testid="creator-skip-tour"
                    class="inline-flex h-9 cursor-pointer items-center rounded-full bg-white/80 px-3.5 text-[12.5px] font-medium text-zinc-500 shadow-[0_1px_2px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] backdrop-blur-md transition-[color,background-color] duration-150 hover:text-zinc-900 dark:bg-zinc-900/80 dark:text-zinc-400 dark:ring-white/[0.08] dark:hover:text-zinc-100"
                    @click="handleSkipAll"
                >
                    Skip
                </button>
                <button
                    type="button"
                    data-testid="creator-sound-toggle"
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

            <!-- Adaptive layout shell: centered during intro/choose, split-screen during tour -->
            <div
                class="relative z-10 my-auto w-full transition-[max-width] duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                :class="
                    phase === 'tour'
                        ? 'max-w-[1040px]'
                        : phase === 'choose'
                          ? 'max-w-[468px]'
                          : 'max-w-[448px]'
                "
            >
                <div
                    class="grid items-center"
                    :class="
                        phase === 'tour'
                            ? 'grid-cols-1 gap-6 lg:grid-cols-[380px_minmax(0,1fr)] lg:gap-8'
                            : 'grid-cols-1'
                    "
                >
                    <!-- RIGHT STAGE (appears during tour; stacks above chat on mobile) -->
                    <Transition
                        enter-active-class="transition-[opacity,transform] duration-400 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                        enter-from-class="translate-y-2 scale-[0.97] opacity-0"
                        enter-to-class="translate-y-0 scale-100 opacity-100"
                        leave-active-class="transition-[opacity,transform] duration-200 ease-out motion-reduce:transition-none"
                        leave-from-class="opacity-100"
                        leave-to-class="scale-[0.98] opacity-0"
                    >
                        <div
                            v-if="phase === 'tour'"
                            class="order-1 lg:order-2"
                            @click.stop
                        >
                            <CreatorTourPreviewStage
                                :active-step="activeTourStep.id"
                            />
                        </div>
                    </Transition>

                    <!-- LEFT / CENTERED CHAT COLUMN -->
                    <div
                        class="flex flex-col"
                        :class="phase === 'tour' ? 'order-2 lg:order-1' : ''"
                    >
                        <!-- Sender header -->
                        <div
                            class="mb-2.5 flex items-center justify-between pr-1 pl-11 text-[12.5px] tracking-[-0.005em]"
                        >
                            <div class="flex items-center gap-1.5">
                                <span
                                    class="font-semibold text-zinc-600 dark:text-zinc-300"
                                >
                                    {{ creatorName }}
                                </span>
                                <span class="text-zinc-300 dark:text-zinc-700"
                                    >·</span
                                >
                                <span class="text-zinc-400 dark:text-zinc-500">
                                    {{ creatorRole }}
                                </span>
                            </div>
                            <span
                                v-if="isTyping"
                                data-testid="creator-typing-status"
                                class="text-[12px] font-medium text-zinc-400 dark:text-zinc-500"
                            >
                                is typing…
                            </span>
                            <span
                                v-else-if="phase === 'tour'"
                                class="text-[11.5px] font-medium text-zinc-400 dark:text-zinc-500"
                            >
                                {{ tourStepIndex + 1 }} of
                                {{ TOUR_STEPS.length }}
                            </span>
                            <span
                                v-else-if="introRevealed"
                                class="text-[11.5px] text-zinc-400/90 dark:text-zinc-500"
                            >
                                Just now
                            </span>
                        </div>

                        <!-- Scrollable thread during tour, open during intro & choose -->
                        <div
                            ref="threadScrollRef"
                            class="creator-thread flex flex-col items-start gap-[7px]"
                            :class="
                                phase === 'tour'
                                    ? 'creator-thread-tour max-h-[260px] overflow-y-auto pt-4 pr-1 lg:max-h-[340px]'
                                    : ''
                            "
                        >
                            <!-- INTRO BUBBLES (1–5) -->
                            <template v-if="phase !== 'choose'">
                                <div
                                    class="flex w-full flex-col items-start gap-[7px] transition-opacity duration-300"
                                    :class="
                                        phase === 'tour'
                                            ? 'opacity-45 hover:opacity-75'
                                            : 'opacity-100'
                                    "
                                >
                                    <!-- Bubble 1 -->
                                    <div
                                        v-if="visibleCount >= 1"
                                        class="creator-bubble flex items-end gap-2.5"
                                    >
                                        <div
                                            v-if="showIntroAvatarAt(1)"
                                            class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
                                            aria-hidden="true"
                                        >
                                            <img
                                                v-if="creatorAvatarUrl"
                                                :src="creatorAvatarUrl"
                                                :alt="creatorName"
                                                class="h-full w-full rounded-full object-cover"
                                            />
                                            <span v-else>{{
                                                creatorInitials
                                            }}</span>
                                            <span
                                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                            />
                                        </div>
                                        <div
                                            class="max-w-[388px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                            :class="[
                                                BUBBLE_SURFACE_CLASS,
                                                bubbleRadiusClass(
                                                    1,
                                                    visibleCount,
                                                ),
                                                showIntroAvatarAt(1)
                                                    ? ''
                                                    : 'ml-10.5',
                                            ]"
                                        >
                                            <template v-if="firstName">
                                                hey {{ firstName }}, welcome to
                                                LSIv2 🎉
                                            </template>
                                            <template v-else>
                                                welcome to LSIv2 🎉
                                            </template>
                                        </div>
                                    </div>

                                    <!-- Bubble 2 -->
                                    <div
                                        v-if="visibleCount >= 2"
                                        class="creator-bubble flex items-end gap-2.5"
                                    >
                                        <div
                                            v-if="showIntroAvatarAt(2)"
                                            class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
                                            aria-hidden="true"
                                        >
                                            <img
                                                v-if="creatorAvatarUrl"
                                                :src="creatorAvatarUrl"
                                                :alt="creatorName"
                                                class="h-full w-full rounded-full object-cover"
                                            />
                                            <span v-else>{{
                                                creatorInitials
                                            }}</span>
                                            <span
                                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                            />
                                        </div>
                                        <div
                                            class="max-w-[388px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                            :class="[
                                                BUBBLE_SURFACE_CLASS,
                                                bubbleRadiusClass(
                                                    2,
                                                    visibleCount,
                                                ),
                                                showIntroAvatarAt(2)
                                                    ? ''
                                                    : 'ml-10.5',
                                            ]"
                                        >
                                            i’m {{ creatorName.toLowerCase() }}.
                                            you’re already on the new version 👋
                                        </div>
                                    </div>

                                    <!-- Bubble 3 -->
                                    <div
                                        v-if="visibleCount >= 3"
                                        class="creator-bubble mt-1 flex items-end gap-2.5"
                                    >
                                        <div
                                            v-if="showIntroAvatarAt(3)"
                                            class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
                                            aria-hidden="true"
                                        >
                                            <img
                                                v-if="creatorAvatarUrl"
                                                :src="creatorAvatarUrl"
                                                :alt="creatorName"
                                                class="h-full w-full rounded-full object-cover"
                                            />
                                            <span v-else>{{
                                                creatorInitials
                                            }}</span>
                                            <span
                                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                            />
                                        </div>
                                        <div
                                            class="max-w-[388px] px-4 py-2.5 text-[15px] leading-[1.52] tracking-[-0.011em]"
                                            :class="[
                                                BUBBLE_SURFACE_CLASS,
                                                bubbleRadiusClass(
                                                    3,
                                                    visibleCount,
                                                ),
                                                showIntroAvatarAt(3)
                                                    ? ''
                                                    : 'ml-10.5',
                                            ]"
                                        >
                                            passing a quiz is easy. remembering
                                            it a week later is the hard part.
                                        </div>
                                    </div>

                                    <!-- Bubble 4 -->
                                    <div
                                        v-if="visibleCount >= 4"
                                        class="creator-bubble flex items-end gap-2.5"
                                    >
                                        <div
                                            v-if="showIntroAvatarAt(4)"
                                            class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
                                            aria-hidden="true"
                                        >
                                            <img
                                                v-if="creatorAvatarUrl"
                                                :src="creatorAvatarUrl"
                                                :alt="creatorName"
                                                class="h-full w-full rounded-full object-cover"
                                            />
                                            <span v-else>{{
                                                creatorInitials
                                            }}</span>
                                            <span
                                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                            />
                                        </div>
                                        <div
                                            class="max-w-[388px] px-4 py-3 text-[15px] leading-[1.58] tracking-[-0.011em]"
                                            :class="[
                                                BUBBLE_SURFACE_CLASS,
                                                bubbleRadiusClass(
                                                    4,
                                                    visibleCount,
                                                ),
                                                showIntroAvatarAt(4)
                                                    ? ''
                                                    : 'ml-10.5',
                                            ]"
                                        >
                                            most platforms just dump
                                            <span
                                                class="pill-chip bg-sky-500/12 text-sky-700 ring-sky-500/20 dark:bg-sky-400/15 dark:text-sky-300 dark:ring-sky-400/25"
                                            >
                                                <BookOpen
                                                    class="h-3.5 w-3.5 shrink-0"
                                                />
                                                lessons
                                            </span>
                                            and
                                            <span
                                                class="pill-chip bg-rose-500/12 text-rose-700 ring-rose-500/20 dark:bg-rose-400/15 dark:text-rose-300 dark:ring-rose-400/25"
                                            >
                                                <FileCheck2
                                                    class="h-3.5 w-3.5 shrink-0"
                                                />
                                                scores
                                            </span>
                                            on you, then leave you to
                                            <span
                                                class="pill-chip bg-violet-500/12 text-violet-700 ring-violet-500/20 dark:bg-violet-400/15 dark:text-violet-300 dark:ring-violet-400/25"
                                            >
                                                <Brain
                                                    class="h-3.5 w-3.5 shrink-0"
                                                />
                                                keep it
                                            </span>
                                            on your own.
                                        </div>
                                    </div>

                                    <!-- Bubble 5 -->
                                    <div
                                        v-if="visibleCount >= 5"
                                        class="creator-bubble mt-1 flex items-end gap-2.5"
                                    >
                                        <div
                                            v-if="showIntroAvatarAt(5)"
                                            class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
                                            aria-hidden="true"
                                        >
                                            <img
                                                v-if="creatorAvatarUrl"
                                                :src="creatorAvatarUrl"
                                                :alt="creatorName"
                                                class="h-full w-full rounded-full object-cover"
                                            />
                                            <span v-else>{{
                                                creatorInitials
                                            }}</span>
                                            <span
                                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                            />
                                        </div>
                                        <div
                                            class="max-w-[388px] px-4 py-3 text-[15px] leading-[1.58] tracking-[-0.011em]"
                                            :class="[
                                                BUBBLE_SURFACE_CLASS,
                                                bubbleRadiusClass(
                                                    5,
                                                    visibleCount,
                                                ),
                                                showIntroAvatarAt(5)
                                                    ? ''
                                                    : 'ml-10.5',
                                            ]"
                                        >
                                            so i built a calmer loop:
                                            <span
                                                class="pill-chip bg-amber-500/14 text-amber-800 ring-amber-500/25 dark:bg-amber-400/15 dark:text-amber-300 dark:ring-amber-400/25"
                                            >
                                                <Clock
                                                    class="h-3.5 w-3.5 shrink-0"
                                                />
                                                {{ minutesLabel }}
                                            </span>
                                            a day of
                                            <span
                                                class="pill-chip bg-violet-500/12 text-violet-700 ring-violet-500/20 dark:bg-violet-400/15 dark:text-violet-300 dark:ring-violet-400/25"
                                            >
                                                <Layers
                                                    class="h-3.5 w-3.5 shrink-0"
                                                />
                                                active recall
                                            </span>
                                            and quick checks toward your
                                            <span
                                                class="pill-chip bg-emerald-500/12 text-emerald-700 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/25"
                                            >
                                                <Award
                                                    class="h-3.5 w-3.5 shrink-0"
                                                />
                                                certificate</span
                                            >.
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <!-- TOUR STEP ACTIVE BUBBLE -->
                            <div
                                v-if="phase === 'tour' && tourMessageVisible"
                                :key="activeTourStep.id"
                                data-testid="creator-tour-bubble"
                                class="creator-bubble mt-2 flex items-end gap-2.5"
                            >
                                <div
                                    class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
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
                                        class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                    />
                                </div>
                                <div
                                    class="max-w-[330px] rounded-[21px] rounded-bl-[5px] px-4 py-3 text-[15px] leading-[1.55] tracking-[-0.011em]"
                                    :class="BUBBLE_SURFACE_CLASS"
                                >
                                    {{ activeTourStep.messageLead }}
                                    <span
                                        class="pill-chip"
                                        :class="activeTourStep.chipTone"
                                    >
                                        {{ activeTourStep.chipLabel }} </span
                                    >{{ activeTourStep.messageTail }}
                                </div>
                            </div>

                            <!-- CHOOSE PHASE CLOSING BUBBLES -->
                            <template v-if="phase === 'choose'">
                                <div
                                    v-if="chooseVisibleCount >= 1"
                                    class="creator-bubble flex items-end gap-2.5"
                                >
                                    <div
                                        v-if="
                                            chooseVisibleCount === 1 &&
                                            !isTyping
                                        "
                                        class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
                                        aria-hidden="true"
                                    >
                                        <img
                                            v-if="creatorAvatarUrl"
                                            :src="creatorAvatarUrl"
                                            :alt="creatorName"
                                            class="h-full w-full rounded-full object-cover"
                                        />
                                        <span v-else>{{
                                            creatorInitials
                                        }}</span>
                                        <span
                                            class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                        />
                                    </div>
                                    <div
                                        class="max-w-[388px] px-4 py-3 text-[15px] leading-[1.55] tracking-[-0.011em]"
                                        :class="[
                                            BUBBLE_SURFACE_CLASS,
                                            chooseVisibleCount === 1 &&
                                            !isTyping
                                                ? 'rounded-[21px] rounded-bl-[5px]'
                                                : 'ml-10.5 rounded-[21px] rounded-bl-[7px]',
                                        ]"
                                    >
                                        thanks for being here. let’s make every
                                        session
                                        <span
                                            class="pill-chip bg-emerald-500/12 text-emerald-700 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/25"
                                        >
                                            <TrendingUp
                                                class="h-3.5 w-3.5 shrink-0"
                                            />
                                            count</span
                                        >.
                                    </div>
                                </div>

                                <div
                                    v-if="chooseVisibleCount >= 2"
                                    class="creator-bubble flex items-end gap-2.5"
                                >
                                    <div
                                        class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
                                        aria-hidden="true"
                                    >
                                        <img
                                            v-if="creatorAvatarUrl"
                                            :src="creatorAvatarUrl"
                                            :alt="creatorName"
                                            class="h-full w-full rounded-full object-cover"
                                        />
                                        <span v-else>{{
                                            creatorInitials
                                        }}</span>
                                        <span
                                            class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                        />
                                    </div>
                                    <div
                                        class="max-w-[388px] rounded-[21px] rounded-tl-[7px] rounded-bl-[5px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                                        :class="BUBBLE_SURFACE_CLASS"
                                    >
                                        where do you want to start?
                                    </div>
                                </div>

                                <!-- Student's outgoing reply bubble once picked -->
                                <div
                                    v-if="selectedDestination"
                                    data-testid="creator-selected-reply"
                                    class="creator-reply-bubble mt-2 flex w-full justify-end"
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

                            <!-- Messenger-style typing bubble -->
                            <div
                                v-if="isTyping"
                                data-testid="creator-typing-bubble"
                                class="creator-bubble mt-1 flex items-end gap-2.5"
                                aria-live="polite"
                            >
                                <div
                                    class="creator-avatar relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-b from-zinc-700 to-zinc-950 text-[11px] font-semibold tracking-tight text-white shadow-[0_2px_6px_rgba(0,0,0,0.16)] ring-2 ring-[#F7F6F3] dark:from-zinc-100 dark:to-zinc-300 dark:text-zinc-950 dark:ring-zinc-950"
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
                                        class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                                    />
                                </div>
                                <div
                                    class="inline-flex h-10 items-center gap-1.5 rounded-[21px] rounded-bl-[5px] px-4"
                                    :class="BUBBLE_SURFACE_CLASS"
                                >
                                    <span
                                        class="typing-dot h-[7px] w-[7px] rounded-full bg-zinc-400 dark:bg-zinc-500"
                                        style="animation-delay: 0ms"
                                    />
                                    <span
                                        class="typing-dot h-[7px] w-[7px] rounded-full bg-zinc-400 dark:bg-zinc-500"
                                        style="animation-delay: 150ms"
                                    />
                                    <span
                                        class="typing-dot h-[7px] w-[7px] rounded-full bg-zinc-400 dark:bg-zinc-500"
                                        style="animation-delay: 300ms"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- BOTTOM ACTION AREA -->
                        <div class="mt-6 min-h-11" @click.stop>
                            <!-- Phase 1 CTA -->
                            <Transition
                                mode="out-in"
                                enter-active-class="transition-[opacity,transform] duration-250 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
                                enter-from-class="translate-y-1 opacity-0"
                                enter-to-class="translate-y-0 opacity-100"
                                leave-active-class="transition-opacity duration-150 ease-out motion-reduce:transition-none"
                                leave-from-class="opacity-100"
                                leave-to-class="opacity-0"
                            >
                                <div
                                    v-if="phase === 'intro' && introRevealed"
                                    key="intro-cta"
                                    class="flex items-center justify-end gap-2.5"
                                >
                                    <button
                                        type="button"
                                        data-testid="creator-start-tour"
                                        class="group inline-flex cursor-pointer items-center gap-2 rounded-full bg-zinc-900 px-4.5 py-2.5 text-[13.5px] font-medium tracking-[-0.01em] text-white shadow-[0_2px_10px_-2px_rgba(0,0,0,0.25)] transition-[transform,background-color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-zinc-800 focus-visible:ring-2 focus-visible:ring-zinc-400 focus-visible:outline-none active:scale-[0.97] dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-white"
                                        @click="startTour"
                                    >
                                        Show me around
                                        <ArrowRight
                                            class="h-3.5 w-3.5 shrink-0 transition-transform duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] group-hover:translate-x-0.5"
                                        />
                                    </button>
                                </div>

                                <div
                                    v-else-if="phase === 'intro'"
                                    key="intro-skip-hint"
                                    class="flex items-center justify-end pr-0.5"
                                >
                                    <span
                                        class="text-[12px] font-medium text-zinc-400/80 dark:text-zinc-600"
                                    >
                                        Tap anywhere to skip typing
                                    </span>
                                </div>

                                <!-- Phase 2 Tour Controls -->
                                <div
                                    v-else-if="phase === 'tour'"
                                    key="tour-controls"
                                    class="flex items-center justify-between gap-3 pl-10.5"
                                >
                                    <!-- Step dots -->
                                    <div
                                        class="flex items-center gap-1.5"
                                        role="tablist"
                                        aria-label="Feature tour steps"
                                    >
                                        <button
                                            v-for="(step, idx) in TOUR_STEPS"
                                            :key="step.id"
                                            type="button"
                                            role="tab"
                                            :aria-selected="
                                                idx === tourStepIndex
                                            "
                                            :aria-label="`Step ${idx + 1}: ${step.label}`"
                                            class="h-1.5 cursor-pointer rounded-full transition-all duration-300"
                                            :class="
                                                idx === tourStepIndex
                                                    ? 'w-5 bg-zinc-900 dark:bg-zinc-100'
                                                    : 'w-1.5 bg-zinc-300 hover:bg-zinc-400 dark:bg-zinc-700 dark:hover:bg-zinc-500'
                                            "
                                            @click="revealTourStep(idx)"
                                        />
                                    </div>

                                    <div class="flex items-center gap-2">
                                        <button
                                            v-if="tourStepIndex > 0"
                                            type="button"
                                            data-testid="creator-tour-back"
                                            class="inline-flex h-9 cursor-pointer items-center gap-1 rounded-full border border-black/[0.08] bg-white/90 px-3 text-[13px] font-medium text-zinc-700 transition-colors hover:bg-white hover:text-zinc-950 dark:border-white/[0.1] dark:bg-zinc-900/80 dark:text-zinc-300 dark:hover:text-white"
                                            @click="handleTourBack"
                                        >
                                            <ArrowLeft class="h-3.5 w-3.5" />
                                            Back
                                        </button>
                                        <button
                                            type="button"
                                            data-testid="creator-tour-next"
                                            class="group inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full bg-zinc-900 px-4 text-[13px] font-medium text-white shadow-[0_2px_10px_-2px_rgba(0,0,0,0.22)] transition-[transform,background-color] duration-150 hover:bg-zinc-800 active:scale-[0.97] dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-white"
                                            @click="handleTourNext"
                                        >
                                            {{
                                                isLastTourStep ? 'Done' : 'Next'
                                            }}
                                            <ArrowRight
                                                class="h-3.5 w-3.5 transition-transform duration-150 group-hover:translate-x-0.5"
                                            />
                                        </button>
                                    </div>
                                </div>

                                <!-- Phase 3 Destination Quick-Reply Pills -->
                                <div
                                    v-else-if="
                                        phase === 'choose' &&
                                        chooseRevealed &&
                                        !selectedDestination
                                    "
                                    key="choose-pills"
                                    data-testid="creator-destination-picker"
                                    class="flex flex-wrap justify-end gap-2 pl-8"
                                >
                                    <button
                                        v-for="option in DESTINATION_OPTIONS"
                                        :key="option.id"
                                        type="button"
                                        :data-testid="`creator-dest-${option.id}`"
                                        class="group inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-black/[0.08] bg-white px-3.5 py-2 text-[13px] font-medium text-zinc-800 shadow-[0_1px_2px_rgba(0,0,0,0.04)] transition-[transform,background-color,border-color,color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:border-zinc-900 hover:bg-zinc-900 hover:text-white active:scale-[0.97] dark:border-white/[0.1] dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-zinc-100 dark:hover:bg-zinc-100 dark:hover:text-zinc-950"
                                        @click="selectDestination(option)"
                                    >
                                        <component
                                            :is="option.icon"
                                            class="h-3.5 w-3.5 shrink-0 opacity-70 transition-opacity group-hover:opacity-100"
                                        />
                                        {{ option.label }}
                                    </button>
                                </div>
                            </Transition>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Transition>
</template>

<style scoped>
.creator-chat-overlay,
.creator-thread {
    scrollbar-width: none;
    -ms-overflow-style: none;
}

.creator-chat-overlay::-webkit-scrollbar,
.creator-thread::-webkit-scrollbar {
    display: none;
}

.creator-thread-tour {
    mask-image: linear-gradient(
        to bottom,
        transparent 0px,
        black 28px,
        black 100%
    );
    -webkit-mask-image: linear-gradient(
        to bottom,
        transparent 0px,
        black 28px,
        black 100%
    );
}

.pill-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    border-radius: 9999px;
    padding: 0.0625rem 0.5rem;
    margin: 0 0.0625rem;
    font-size: 13.5px;
    font-weight: 500;
    line-height: 1.45;
    vertical-align: -1px;
    box-shadow: inset 0 0 0 1px var(--tw-ring-color, transparent);
}

@media (prefers-reduced-motion: no-preference) {
    .creator-bubble {
        transform-origin: left bottom;
        animation: creator-bubble-in 280ms cubic-bezier(0.23, 1, 0.32, 1)
            backwards;
    }

    .creator-reply-bubble {
        transform-origin: right bottom;
        animation: creator-bubble-in 240ms cubic-bezier(0.23, 1, 0.32, 1)
            backwards;
    }

    .typing-dot {
        animation: typing-bounce 1.05s ease-in-out infinite;
    }
}

@keyframes creator-bubble-in {
    from {
        opacity: 0;
        transform: translateY(8px) scale(0.94);
    }

    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@keyframes typing-bounce {
    0%,
    60%,
    100% {
        opacity: 0.32;
        transform: translateY(0);
    }

    30% {
        opacity: 1;
        transform: translateY(-3px);
    }
}
</style>
