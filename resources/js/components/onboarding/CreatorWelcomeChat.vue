<script setup lang="ts">
import {
    ArrowRight,
    Award,
    BookOpen,
    Brain,
    Clock,
    FileCheck2,
    Layers,
    TrendingUp,
    Volume2,
    VolumeX,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import {
    playIncomingMessagePop,
    playStartChime,
    unlockCreatorChatAudio,
} from '@/lib/creatorChatSound';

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
    finish: [];
}>();

const TOTAL_BUBBLES = 6;

// Natural human reading + typing cadence per message (ms).
const TYPING_DURATIONS = [1100, 1050, 1750, 2300, 2400, 1500] as const;
const PAUSE_BETWEEN_BUBBLES_MS = 550;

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

const visibleCount = ref(0);
const isTyping = ref(false);
const canInteract = ref(false);
const isPressed = ref(false);
const soundEnabled = ref(true);

const toggleSound = (): void => {
    soundEnabled.value = !soundEnabled.value;

    if (soundEnabled.value) {
        unlockCreatorChatAudio();
        playIncomingMessagePop(0);
    }
};

const allRevealed = computed(() => visibleCount.value >= TOTAL_BUBBLES);

/**
 * Returns iMessage-style grouped corner radii so consecutive messages read as
 * one cohesive thread rather than disconnected boxes.
 */
const bubbleRadiusClass = (bubbleNumber: number): string => {
    const isLastVisible =
        bubbleNumber === visibleCount.value && !isTyping.value;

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

const showAvatarAt = (bubbleNumber: number): boolean =>
    bubbleNumber === visibleCount.value && !isTyping.value;

let sequenceTimer: number | null = null;
let unlockTimer: number | null = null;

const clearTimers = (): void => {
    if (sequenceTimer !== null) {
        window.clearTimeout(sequenceTimer);
        sequenceTimer = null;
    }

    if (unlockTimer !== null) {
        window.clearTimeout(unlockTimer);
        unlockTimer = null;
    }
};

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const revealAllImmediately = (): void => {
    if (sequenceTimer !== null) {
        window.clearTimeout(sequenceTimer);
        sequenceTimer = null;
    }

    isTyping.value = false;
    visibleCount.value = TOTAL_BUBBLES;
};

const scheduleNextBubble = (index: number): void => {
    if (index >= TOTAL_BUBBLES) {
        isTyping.value = false;
        return;
    }

    isTyping.value = true;
    const typingMs = TYPING_DURATIONS[index] ?? 700;

    sequenceTimer = window.setTimeout(() => {
        visibleCount.value = index + 1;
        isTyping.value = false;

        if (soundEnabled.value) {
            playIncomingMessagePop(index);
        }

        if (index + 1 < TOTAL_BUBBLES) {
            sequenceTimer = window.setTimeout(() => {
                scheduleNextBubble(index + 1);
            }, PAUSE_BETWEEN_BUBBLES_MS);
        }
    }, typingMs);
};

watch(
    () => props.open,
    (isOpen) => {
        clearTimers();

        if (!isOpen) {
            visibleCount.value = 0;
            isTyping.value = false;
            canInteract.value = false;
            isPressed.value = false;
            return;
        }

        canInteract.value = false;
        unlockTimer = window.setTimeout(() => {
            canInteract.value = true;
        }, 300);

        if (prefersReducedMotion()) {
            visibleCount.value = TOTAL_BUBBLES;
            isTyping.value = false;
            return;
        }

        visibleCount.value = 0;
        isTyping.value = true;
        unlockCreatorChatAudio();
        scheduleNextBubble(0);
    },
    { immediate: true },
);

const handleSurfaceTap = (): void => {
    isPressed.value = false;
    unlockCreatorChatAudio();

    if (!props.open || !canInteract.value) {
        return;
    }

    if (!allRevealed.value) {
        revealAllImmediately();
        if (soundEnabled.value) {
            playIncomingMessagePop(TOTAL_BUBBLES - 1);
        }
        return;
    }

    if (soundEnabled.value) {
        playStartChime();
    }

    emit('finish');
};

const onKeyDown = (event: KeyboardEvent): void => {
    if (!props.open || !canInteract.value) {
        return;
    }

    if (event.key === 'Enter' || event.key === ' ' || event.key === 'Escape') {
        event.preventDefault();
        handleSurfaceTap();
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
            class="creator-chat-overlay fixed inset-0 z-[150] flex cursor-pointer items-center justify-center overflow-y-auto px-4 py-6 text-zinc-900 select-none sm:px-6 sm:py-10 dark:text-zinc-100"
            @pointerdown="isPressed = allRevealed"
            @pointerup="isPressed = false"
            @pointercancel="isPressed = false"
            @click="handleSurfaceTap"
        >
            <!-- Subtle atmospheric warmth so the canvas feels calm, never sterile -->
            <div
                class="pointer-events-none fixed inset-0 bg-[radial-gradient(ellipse_at_top,rgba(255,255,255,0.85),rgba(247,246,243,1)_65%)] dark:bg-[radial-gradient(ellipse_at_top,rgba(39,39,42,0.35),rgba(9,9,11,1)_65%)]"
                aria-hidden="true"
            />

            <!-- Subtle sound toggle in top-right corner -->
            <button
                type="button"
                data-testid="creator-sound-toggle"
                :aria-label="
                    soundEnabled
                        ? 'Mute message sounds'
                        : 'Unmute message sounds'
                "
                :aria-pressed="soundEnabled"
                class="fixed top-4 right-4 z-20 inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-white/80 text-zinc-500 shadow-[0_1px_2px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] backdrop-blur-md transition-[transform,color,background-color] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:text-zinc-900 active:scale-[0.94] dark:bg-zinc-900/80 dark:text-zinc-400 dark:ring-white/[0.08] dark:hover:text-zinc-100"
                @pointerdown.stop
                @click.stop="toggleSound"
            >
                <Volume2 v-if="soundEnabled" class="h-4 w-4" />
                <VolumeX v-else class="h-4 w-4" />
            </button>

            <div class="relative z-10 my-auto w-full max-w-[448px]">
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
                        <span class="text-zinc-300 dark:text-zinc-700">·</span>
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
                        v-else-if="allRevealed"
                        class="text-[11.5px] text-zinc-400/90 dark:text-zinc-500"
                    >
                        Just now
                    </span>
                </div>

                <!-- Message thread -->
                <div class="flex flex-col items-start gap-[7px]">
                    <!-- Bubble 1 -->
                    <div
                        v-if="visibleCount >= 1"
                        class="creator-bubble flex items-end gap-2.5"
                    >
                        <div
                            v-if="showAvatarAt(1)"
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
                            class="bubble-surface max-w-[388px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                            :class="[
                                bubbleRadiusClass(1),
                                showAvatarAt(1) ? '' : 'ml-10.5',
                            ]"
                        >
                            <template v-if="firstName">
                                hey {{ firstName }}, you’re officially in 🎉
                            </template>
                            <template v-else>
                                you’re officially in 🎉
                            </template>
                        </div>
                    </div>

                    <!-- Bubble 2 -->
                    <div
                        v-if="visibleCount >= 2"
                        class="creator-bubble flex items-end gap-2.5"
                    >
                        <div
                            v-if="showAvatarAt(2)"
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
                            class="bubble-surface max-w-[388px] px-4 py-2.5 text-[15px] leading-[1.48] tracking-[-0.011em]"
                            :class="[
                                bubbleRadiusClass(2),
                                showAvatarAt(2) ? '' : 'ml-10.5',
                            ]"
                        >
                            i’m {{ creatorName.toLowerCase() }} — welcome to
                            LSIv2 👋 you’re already on the new version.
                        </div>
                    </div>

                    <!-- Bubble 3 -->
                    <div
                        v-if="visibleCount >= 3"
                        class="creator-bubble mt-1 flex items-end gap-2.5"
                    >
                        <div
                            v-if="showAvatarAt(3)"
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
                            class="bubble-surface max-w-[388px] px-4 py-2.5 text-[15px] leading-[1.52] tracking-[-0.011em]"
                            :class="[
                                bubbleRadiusClass(3),
                                showAvatarAt(3) ? '' : 'ml-10.5',
                            ]"
                        >
                            i built LSIv2 because i kept seeing how easy it is
                            to pass a quiz and forget everything a week later.
                        </div>
                    </div>

                    <!-- Bubble 4 -->
                    <div
                        v-if="visibleCount >= 4"
                        class="creator-bubble flex items-end gap-2.5"
                    >
                        <div
                            v-if="showAvatarAt(4)"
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
                            class="bubble-surface max-w-[388px] px-4 py-3 text-[15px] leading-[1.58] tracking-[-0.011em]"
                            :class="[
                                bubbleRadiusClass(4),
                                showAvatarAt(4) ? '' : 'ml-10.5',
                            ]"
                        >
                            most platforms just dump
                            <span
                                class="pill-chip bg-sky-500/12 text-sky-700 ring-sky-500/20 dark:bg-sky-400/15 dark:text-sky-300 dark:ring-sky-400/25"
                            >
                                <BookOpen class="h-3.5 w-3.5 shrink-0" />
                                lessons
                            </span>
                            and
                            <span
                                class="pill-chip bg-rose-500/12 text-rose-700 ring-rose-500/20 dark:bg-rose-400/15 dark:text-rose-300 dark:ring-rose-400/25"
                            >
                                <FileCheck2 class="h-3.5 w-3.5 shrink-0" />
                                scores
                            </span>
                            on you, leaving you to figure out how to actually
                            <span
                                class="pill-chip bg-violet-500/12 text-violet-700 ring-violet-500/20 dark:bg-violet-400/15 dark:text-violet-300 dark:ring-violet-400/25"
                            >
                                <Brain class="h-3.5 w-3.5 shrink-0" />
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
                            v-if="showAvatarAt(5)"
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
                            class="bubble-surface max-w-[388px] px-4 py-3 text-[15px] leading-[1.58] tracking-[-0.011em]"
                            :class="[
                                bubbleRadiusClass(5),
                                showAvatarAt(5) ? '' : 'ml-10.5',
                            ]"
                        >
                            so i made a calmer loop:
                            <span
                                class="pill-chip bg-amber-500/14 text-amber-800 ring-amber-500/25 dark:bg-amber-400/15 dark:text-amber-300 dark:ring-amber-400/25"
                            >
                                <Clock class="h-3.5 w-3.5 shrink-0" />
                                {{ minutesLabel }}
                            </span>
                            a day of
                            <span
                                class="pill-chip bg-violet-500/12 text-violet-700 ring-violet-500/20 dark:bg-violet-400/15 dark:text-violet-300 dark:ring-violet-400/25"
                            >
                                <Layers class="h-3.5 w-3.5 shrink-0" />
                                active recall
                            </span>
                            and quick checks that build toward your
                            <span
                                class="pill-chip bg-emerald-500/12 text-emerald-700 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/25"
                            >
                                <Award class="h-3.5 w-3.5 shrink-0" />
                                certificate</span
                            >.
                        </div>
                    </div>

                    <!-- Bubble 6 + Avatar -->
                    <div
                        v-if="visibleCount >= 6"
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
                            <span v-else>{{ creatorInitials }}</span>
                            <span
                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#F7F6F3] dark:ring-zinc-950"
                            />
                        </div>
                        <div
                            class="bubble-surface max-w-[388px] rounded-[21px] rounded-tl-[7px] rounded-bl-[5px] px-4 py-3 text-[15px] leading-[1.58] tracking-[-0.011em]"
                        >
                            thank you for being here — let’s make every session
                            <span
                                class="pill-chip bg-emerald-500/12 text-emerald-700 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/25"
                            >
                                <TrendingUp class="h-3.5 w-3.5 shrink-0" />
                                count</span
                            >.
                        </div>
                    </div>

                    <!-- Messenger-style typing bubble -->
                    <div
                        v-if="isTyping"
                        data-testid="creator-typing-bubble"
                        class="creator-bubble flex items-end gap-2.5"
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
                            class="bubble-surface inline-flex h-10 items-center gap-1.5 rounded-[21px] rounded-bl-[5px] px-4"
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

                <!-- Bottom cue: whisper-quiet skip while typing, crisp CTA once finished -->
                <div class="mt-7 flex min-h-10 items-center justify-end pr-0.5">
                    <Transition
                        mode="out-in"
                        enter-active-class="transition-[opacity,transform] duration-250 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
                        enter-from-class="translate-y-1 opacity-0"
                        enter-to-class="translate-y-0 opacity-100"
                        leave-active-class="transition-opacity duration-150 ease-out motion-reduce:transition-none"
                        leave-from-class="opacity-100"
                        leave-to-class="opacity-0"
                    >
                        <button
                            v-if="allRevealed"
                            key="start"
                            type="button"
                            data-testid="creator-welcome-start"
                            class="group inline-flex cursor-pointer items-center gap-2 rounded-full bg-zinc-900 px-4 py-2 text-[13.5px] font-medium tracking-[-0.01em] text-white shadow-[0_2px_10px_-2px_rgba(0,0,0,0.25)] transition-[transform,background-color,box-shadow] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-zinc-800 focus-visible:ring-2 focus-visible:ring-zinc-400 focus-visible:outline-none active:scale-[0.97] dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-white"
                            :class="isPressed ? 'scale-[0.97]' : ''"
                            @click.stop="handleSurfaceTap"
                        >
                            Tap anywhere to start
                            <ArrowRight
                                class="h-3.5 w-3.5 shrink-0 transition-transform duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] group-hover:translate-x-0.5"
                            />
                        </button>
                        <span
                            v-else
                            key="skip"
                            class="text-[12px] font-medium text-zinc-400/80 dark:text-zinc-600"
                        >
                            Tap to skip
                        </span>
                    </Transition>
                </div>
            </div>
        </div>
    </Transition>
</template>

<style scoped>
.creator-chat-overlay {
    scrollbar-width: none;
    -ms-overflow-style: none;
}

.creator-chat-overlay::-webkit-scrollbar {
    display: none;
}

.bubble-surface {
    background-color: #ffffff;
    color: #18181b;
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.04),
        0 0 0 1px rgba(0, 0, 0, 0.045);
}

:global(html.dark) .bubble-surface,
:global(.dark) .bubble-surface {
    background-color: rgba(24, 24, 27, 0.96) !important;
    color: #f4f4f5 !important;
    box-shadow:
        0 1px 2px rgba(0, 0, 0, 0.35),
        0 0 0 1px rgba(255, 255, 255, 0.08) !important;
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
