<script setup lang="ts">
import { computed, ref, useSlots, watch } from 'vue';
import { useSeasonalTheme } from '@/composables/useSeasonalTheme';

interface Props {
    mascot?: string;
    message?: string;
    label?: string;
    size?: number;
    compact?: boolean;
    initiallyOpen?: boolean;
    showMessage?: boolean;
    festive?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    mascot: 'welcome',
    message: '',
    label: 'Show fox message',
    size: 150,
    compact: false,
    initiallyOpen: true,
    showMessage: true,
    festive: undefined,
});

const { isChristmasActive } = useSeasonalTheme();
const showSantaHat = computed(() =>
    props.festive !== undefined ? props.festive : isChristmasActive.value,
);

const slots = useSlots();
const webpFailed = ref(false);
const imageLoaded = ref(false);
const isMessageVisible = ref(props.initiallyOpen);

const src = computed(() =>
    webpFailed.value
        ? `/images/mascots/fox-${props.mascot}.png`
        : `/images/mascots/fox-${props.mascot}.webp`,
);

watch(src, () => {
    imageLoaded.value = false;
});

const toggleMessage = (): void => {
    isMessageVisible.value = !isMessageVisible.value;
};
</script>

<template>
    <div
        class="fox-companion relative flex items-center gap-3"
        :class="
            slots.default
                ? 'w-full max-w-none'
                : compact
                  ? 'max-w-[300px]'
                  : 'max-w-[420px]'
        "
        role="group"
        :aria-label="label"
    >
        <button
            v-if="showMessage"
            type="button"
            class="fox-companion__button relative shrink-0 rounded-full transition-transform duration-150 outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
            :aria-label="isMessageVisible ? 'Hide fox message' : label"
            :aria-expanded="isMessageVisible"
            @click="toggleMessage"
        >
            <svg
                v-if="showSantaHat && imageLoaded"
                viewBox="0 0 64 44"
                aria-hidden="true"
                class="pointer-events-none absolute -top-3 left-1/2 z-10 w-10 -translate-x-1/2 -rotate-12 drop-shadow-sm"
            >
                <path d="M12 32 C18 8, 42 4, 52 24 L46 32 Z" fill="#dc2626" />
                <circle cx="52" cy="24" r="5" fill="#ffffff" />
                <rect
                    x="8"
                    y="29"
                    width="40"
                    height="8"
                    rx="4"
                    fill="#ffffff"
                />
            </svg>
            <img
                :src="src"
                :alt="label"
                :width="size"
                :height="size"
                class="fox-companion__image h-auto w-auto object-contain transition-opacity duration-200 select-none"
                :class="imageLoaded ? 'opacity-100' : 'opacity-0'"
                :style="{ width: `${size}px`, maxWidth: '32vw' }"
                draggable="false"
                decoding="async"
                fetchpriority="high"
                @load="imageLoaded = true"
                @error="webpFailed = true"
            />
        </button>

        <div v-else class="shrink-0">
            <img
                :src="src"
                :alt="label"
                :width="size"
                :height="size"
                class="fox-companion__image h-auto w-auto object-contain transition-opacity duration-200 select-none"
                :class="imageLoaded ? 'opacity-100' : 'opacity-0'"
                :style="{ width: `${size}px`, maxWidth: '32vw' }"
                draggable="false"
                decoding="async"
                fetchpriority="high"
                @load="imageLoaded = true"
                @error="webpFailed = true"
            />
        </div>

        <div
            v-if="$slots.default"
            class="fox-companion__content min-w-0 flex-1"
        >
            <slot />
        </div>

        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="translate-y-1 scale-[0.97] opacity-0"
            enter-to-class="translate-y-0 scale-100 opacity-100"
            leave-active-class="transition duration-125 ease-out"
            leave-from-class="translate-y-0 scale-100 opacity-100"
            leave-to-class="translate-y-1 scale-[0.97] opacity-0"
        >
            <p
                v-if="showMessage && isMessageVisible"
                class="fox-companion__bubble relative rounded-2xl border border-brand/20 bg-card px-3.5 py-2.5 text-xs leading-relaxed text-foreground shadow-sm sm:text-sm"
                :class="compact ? 'w-[180px]' : 'w-[220px]'"
            >
                {{ message }}
            </p>
        </Transition>
    </div>
</template>

<style scoped>
.fox-companion__image {
    animation: fox-companion-float 4.5s ease-in-out infinite;
}

@keyframes fox-companion-float {
    0%,
    100% {
        transform: translateY(0);
    }
    50% {
        transform: translateY(-5px);
    }
}

@media (hover: hover) and (pointer: fine) {
    .fox-companion__button:hover {
        transform: translateY(-2px) scale(1.02);
    }
}

@media (prefers-reduced-motion: reduce) {
    .fox-companion__image {
        animation: none;
    }
}
</style>
