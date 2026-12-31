<script setup lang="ts">
import {
    ArrowRight,
    BookOpen,
    CheckCircle2,
    Clock,
    Layers,
    Sparkles,
    X,
} from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    open: boolean;
    lessonTitle: string;
    lessonNumber: number;
    totalLessons: number;
    timeEstimate: string;
    objectives: string[];
    hasDeck: boolean;
    completed: boolean;
}>();

const emit = defineEmits<{
    continue: [];
}>();

const dialogEl = ref<HTMLDialogElement | null>(null);
let pressedOutside = false;

const isOutsideDialog = (
    e: PointerEvent,
    dialog: HTMLDialogElement,
): boolean => {
    const rect = dialog.getBoundingClientRect();

    return (
        e.clientX < rect.left ||
        e.clientX > rect.right ||
        e.clientY < rect.top ||
        e.clientY > rect.bottom
    );
};

const syncDialog = (shouldOpen: boolean): void => {
    const dialog = dialogEl.value;

    if (!dialog) return;

    if (shouldOpen && !dialog.open) {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    } else if (!shouldOpen && dialog.open) {
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }
};

const handleClose = (): void => {
    if (props.open) {
        emit('continue');
    }
};

const handlePointerDown = (e: PointerEvent): void => {
    const dialog = dialogEl.value;

    if (!dialog || 'closedBy' in HTMLDialogElement.prototype) return;

    pressedOutside = isOutsideDialog(e, dialog);
};

const handlePointerUp = (e: PointerEvent): void => {
    const dialog = dialogEl.value;

    if (!dialog || 'closedBy' in HTMLDialogElement.prototype) return;

    if (pressedOutside && isOutsideDialog(e, dialog)) {
        emit('continue');
    }

    pressedOutside = false;
};

watch(
    () => props.open,
    (val) => syncDialog(val),
);

onMounted(() => {
    syncDialog(props.open);
});

onBeforeUnmount(() => {
    const dialog = dialogEl.value;

    if (dialog?.open && typeof dialog.close === 'function') {
        dialog.close();
    }
});
</script>

<template>
    <dialog
        ref="dialogEl"
        closedby="any"
        aria-labelledby="lesson-intro-title"
        data-testid="lesson-intro-modal"
        data-lenis-prevent
        class="lesson-intro-dialog m-auto max-h-[90dvh] w-[min(calc(100vw-1.5rem),34rem)] overflow-y-auto overscroll-contain rounded-2xl border border-border/80 bg-card p-0 text-foreground shadow-[0_20px_50px_-12px_rgba(0,0,0,0.55)] dark:border-white/[0.08] dark:bg-[#111113]"
        @close="handleClose"
        @pointerdown="handlePointerDown"
        @pointerup="handlePointerUp"
        @wheel.stop
    >
        <div class="flex max-h-[90dvh] flex-col overflow-hidden">
            <!-- Header -->
            <div
                class="flex items-start justify-between gap-3 border-b border-border/60 px-5 pt-5 pb-4 sm:px-6"
            >
                <div class="min-w-0">
                    <div
                        class="flex flex-wrap items-center gap-2 text-[11px] font-semibold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        <span v-if="lessonNumber > 0">
                            Lesson {{ lessonNumber }} of {{ totalLessons }}
                        </span>
                        <span
                            v-if="lessonNumber > 0"
                            aria-hidden="true"
                            class="opacity-40"
                            >·</span
                        >
                        <span class="inline-flex items-center gap-1">
                            <Clock class="h-3 w-3" />
                            {{ timeEstimate }}
                        </span>
                    </div>
                    <h1
                        id="lesson-intro-title"
                        class="mt-1.5 text-lg leading-snug font-semibold tracking-tight text-balance text-foreground sm:text-xl"
                    >
                        {{ lessonTitle }}
                    </h1>
                </div>

                <button
                    type="button"
                    aria-label="Close lesson overview"
                    class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-border/70 bg-background/60 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    @click="emit('continue')"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- Body -->
            <div class="flex-1 space-y-5 overflow-y-auto px-5 py-5 sm:px-6">
                <div>
                    <p
                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        What you'll learn
                    </p>
                    <ul class="mt-3 space-y-2.5">
                        <li
                            v-for="(objective, idx) in objectives"
                            :key="idx"
                            class="flex items-start gap-2.5 text-sm leading-relaxed text-foreground/90"
                        >
                            <CheckCircle2
                                class="mt-0.5 h-4 w-4 shrink-0 text-brand"
                            />
                            <span>{{ objective }}</span>
                        </li>
                    </ul>
                </div>

                <!-- Compact 3-stage path preview -->
                <div
                    class="rounded-2xl border border-border/60 bg-muted/40 p-3.5"
                >
                    <p
                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        How this lesson flows
                    </p>
                    <div
                        class="mt-2.5 flex flex-wrap items-center gap-2 text-xs font-semibold text-foreground"
                    >
                        <span
                            class="inline-flex items-center gap-1.5 rounded-lg bg-card px-2.5 py-1.5 shadow-2xs ring-1 ring-border/60"
                        >
                            <BookOpen class="h-3.5 w-3.5 text-brand" />
                            1. Read topics
                        </span>
                        <template v-if="hasDeck">
                            <span
                                class="text-muted-foreground/50"
                                aria-hidden="true"
                                >→</span
                            >
                            <span
                                class="inline-flex items-center gap-1.5 rounded-lg bg-card px-2.5 py-1.5 shadow-2xs ring-1 ring-border/60"
                            >
                                <Layers class="h-3.5 w-3.5 text-brand" />
                                2. Review cards
                            </span>
                            <span
                                class="text-muted-foreground/50"
                                aria-hidden="true"
                                >→</span
                            >
                            <span
                                class="inline-flex items-center gap-1.5 rounded-lg bg-card px-2.5 py-1.5 shadow-2xs ring-1 ring-border/60"
                            >
                                <Sparkles
                                    class="h-3.5 w-3.5 text-emerald-600"
                                />
                                3. Answer cards
                            </span>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div
                class="flex items-center justify-end gap-2 border-t border-border/60 px-5 py-4 sm:px-6"
            >
                <button
                    type="button"
                    autofocus
                    data-testid="lesson-intro-continue"
                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:opacity-90 active:scale-[0.98] sm:w-auto"
                    @click="emit('continue')"
                >
                    {{ completed ? 'Continue to lesson' : 'Start lesson' }}
                    <ArrowRight class="h-4 w-4" />
                </button>
            </div>
        </div>
    </dialog>
</template>

<style>
.lesson-intro-dialog:modal {
    overscroll-behavior: contain;
}

.lesson-intro-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
    background: rgb(0 0 0 / 0.6);
    backdrop-filter: blur(4px);
}

@media (prefers-reduced-transparency: reduce) {
    .lesson-intro-dialog::backdrop {
        background: rgb(0 0 0 / 0.72);
        backdrop-filter: none;
    }
}
</style>
