<script setup lang="ts">
import { computed, useId } from 'vue';

const props = withDefaults(
    defineProps<{
        size?: 'xs' | 'sm' | 'md';
        label?: string;
        crestOnly?: boolean;
    }>(),
    {
        size: 'sm',
        label: 'PRO',
        crestOnly: false,
    },
);

const uid = useId();

const crestSizeClass = computed(() => {
    if (props.crestOnly) {
        return matchSize(props.size, 'h-6 w-6', 'h-8 w-8', 'h-9 w-9');
    }

    return matchSize(props.size, 'h-3 w-3', 'h-3.5 w-3.5', 'h-4 w-4');
});

const pillClass = computed(() =>
    matchSize(
        props.size,
        'gap-0.5 px-1.5 py-0.5 text-[9px]',
        'gap-1 px-2 py-0.5 text-[10px]',
        'gap-1 px-2.5 py-0.5 text-[11px]',
    ),
);

function matchSize(
    size: 'xs' | 'sm' | 'md',
    xs: string,
    sm: string,
    md: string,
): string {
    if (size === 'xs') {
        return xs;
    }
    if (size === 'md') {
        return md;
    }
    return sm;
}
</script>

<template>
    <svg
        v-if="crestOnly"
        viewBox="0 0 80 80"
        fill="none"
        class="shrink-0"
        :class="crestSizeClass"
        role="img"
        :aria-label="label"
    >
        <defs>
            <linearGradient
                :id="`pb-fill-${uid}`"
                x1="16"
                y1="8"
                x2="64"
                y2="72"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#60a5fa" />
                <stop offset="48%" stop-color="#2563eb" />
                <stop offset="100%" stop-color="#1e3a8a" />
            </linearGradient>
            <linearGradient
                :id="`pb-rim-${uid}`"
                x1="14"
                y1="10"
                x2="66"
                y2="70"
                gradientUnits="userSpaceOnUse"
            >
                <stop offset="0%" stop-color="#dbeafe" stop-opacity="0.9" />
                <stop offset="50%" stop-color="#60a5fa" stop-opacity="0.35" />
                <stop offset="100%" stop-color="#1e3a8a" stop-opacity="0.65" />
            </linearGradient>
        </defs>
        <path
            d="M40 9.5 C46 9.5 57.5 13 62.5 15.8 C64.2 16.7 65 18.4 65 20.3 L65 37.8 C65 52.8 54.6 64 41.9 69.7 C40.7 70.2 39.3 70.2 38.1 69.7 C25.4 64 15 52.8 15 37.8 L15 20.3 C15 18.4 15.8 16.7 17.5 15.8 C22.5 13 34 9.5 40 9.5 Z"
            :fill="`url(#pb-fill-${uid})`"
            :stroke="`url(#pb-rim-${uid})`"
            stroke-width="2.2"
        />
        <path
            d="M40 22 L43.4 31.6 L53 35 L43.4 38.4 L40 48 L36.6 38.4 L27 35 L36.6 31.6 Z"
            fill="#f0f9ff"
        />
    </svg>
    <span
        v-else
        class="inline-flex shrink-0 items-center rounded-full border border-blue-500/30 bg-blue-500/12 font-bold tracking-[0.08em] text-blue-600 uppercase dark:border-sky-400/30 dark:bg-sky-500/15 dark:text-sky-300"
        :class="pillClass"
    >
        <svg
            viewBox="0 0 80 80"
            fill="none"
            class="shrink-0"
            :class="crestSizeClass"
            aria-hidden="true"
        >
            <defs>
                <linearGradient
                    :id="`pb-fill-${uid}`"
                    x1="16"
                    y1="8"
                    x2="64"
                    y2="72"
                    gradientUnits="userSpaceOnUse"
                >
                    <stop offset="0%" stop-color="#60a5fa" />
                    <stop offset="48%" stop-color="#2563eb" />
                    <stop offset="100%" stop-color="#1e3a8a" />
                </linearGradient>
                <linearGradient
                    :id="`pb-rim-${uid}`"
                    x1="14"
                    y1="10"
                    x2="66"
                    y2="70"
                    gradientUnits="userSpaceOnUse"
                >
                    <stop offset="0%" stop-color="#dbeafe" stop-opacity="0.9" />
                    <stop
                        offset="100%"
                        stop-color="#1e3a8a"
                        stop-opacity="0.6"
                    />
                </linearGradient>
            </defs>
            <path
                d="M40 9.5 C46 9.5 57.5 13 62.5 15.8 C64.2 16.7 65 18.4 65 20.3 L65 37.8 C65 52.8 54.6 64 41.9 69.7 C40.7 70.2 39.3 70.2 38.1 69.7 C25.4 64 15 52.8 15 37.8 L15 20.3 C15 18.4 15.8 16.7 17.5 15.8 C22.5 13 34 9.5 40 9.5 Z"
                :fill="`url(#pb-fill-${uid})`"
                :stroke="`url(#pb-rim-${uid})`"
                stroke-width="3"
            />
            <path
                d="M40 23 L43.4 32.1 L52.5 35.5 L43.4 38.9 L40 48 L36.6 38.9 L27.5 35.5 L36.6 32.1 Z"
                fill="#f0f9ff"
            />
        </svg>
        <span>{{ label }}</span>
    </span>
</template>
