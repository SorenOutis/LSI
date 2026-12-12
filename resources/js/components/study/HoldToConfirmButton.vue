<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import { useMobile } from '@/composables/useMobile';

/**
 * Press-and-hold button, modelled on the LARPR pledge button.
 *
 * The fill and the hold timer are the promise: an early release resets and
 * asks for a longer hold. Keyboard users hold Space or Enter. The fill keeps
 * its duration on low-end devices (see the `data-hold-fill` exclusion in
 * app.css).
 */
const props = withDefaults(
    defineProps<{
        label: string;
        holdingLabel?: string;
        holdMs?: number;
        disabled?: boolean;
    }>(),
    {
        holdingLabel: 'Hold a little longer',
        holdMs: 1600,
        disabled: false,
    },
);

const emit = defineEmits<{
    confirm: [];
}>();

const { prefersReducedMotion } = useMobile();

const holding = ref(false);
const filled = ref(false);
const hint = ref('');
let timer: number | null = null;

const fillDuration = computed(() =>
    filled.value && !prefersReducedMotion.value ? `${props.holdMs}ms` : '0ms',
);

const start = (): void => {
    if (props.disabled || holding.value) {
        return;
    }

    holding.value = true;
    filled.value = true;
    hint.value = '';

    timer = window.setTimeout(() => {
        timer = null;
        holding.value = false;
        filled.value = false;
        emit('confirm');
    }, props.holdMs);
};

const release = (): void => {
    if (!holding.value) {
        return;
    }

    holding.value = false;
    filled.value = false;

    if (timer !== null) {
        window.clearTimeout(timer);
        timer = null;
    }

    hint.value = 'Hold a little longer';
};

const onKeyDown = (event: KeyboardEvent): void => {
    if (event.repeat) {
        return;
    }

    start();
};

const onKeyUp = (): void => {
    release();
};

onBeforeUnmount(() => {
    if (timer !== null) {
        window.clearTimeout(timer);
    }
});
</script>

<template>
    <div class="w-full">
        <button
            type="button"
            :disabled="disabled"
            :aria-label="label"
            class="relative isolate flex min-h-14 w-full cursor-pointer touch-none items-center justify-center overflow-hidden rounded-full bg-foreground px-6 text-sm font-semibold text-background transition-[transform,opacity] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] select-none hover:opacity-90 focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:ring-offset-card focus-visible:outline-none active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transition-none"
            @pointerdown.prevent="start"
            @pointerup="release"
            @pointerleave="release"
            @pointercancel="release"
            @keydown.space.prevent="onKeyDown"
            @keydown.enter.prevent="onKeyDown"
            @keyup.space.prevent="onKeyUp"
            @keyup.enter.prevent="onKeyUp"
            @blur="release"
            @contextmenu.prevent
        >
            <span
                aria-hidden="true"
                data-hold-fill
                class="absolute inset-0 origin-left rounded-full bg-brand/35"
                :style="{
                    transform: filled ? 'scaleX(1)' : 'scaleX(0)',
                    transitionDuration: fillDuration,
                    transitionProperty: 'transform',
                    transitionTimingFunction: 'linear',
                }"
            />
            <span class="relative z-10 inline-flex items-center gap-2">
                {{ label }}
                <svg
                    class="h-4 w-4"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M5 12h14M13 6l6 6-6 6" />
                </svg>
            </span>
        </button>
        <p
            class="mt-2 min-h-4 text-center text-[11px] font-medium text-muted-foreground"
            aria-live="polite"
        >
            {{ hint || holdingLabel }}
        </p>
    </div>
</template>
