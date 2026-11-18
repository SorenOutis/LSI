<script setup lang="ts">
const bulbs = [
    { x: 40, color: '#ef4444', delay: '0s' },
    { x: 110, color: '#22c55e', delay: '0.4s' },
    { x: 180, color: '#f59e0b', delay: '0.8s' },
    { x: 250, color: '#38bdf8', delay: '0.2s' },
    { x: 320, color: '#ef4444', delay: '0.6s' },
    { x: 390, color: '#22c55e', delay: '1.0s' },
    { x: 460, color: '#f59e0b', delay: '0.3s' },
    { x: 530, color: '#38bdf8', delay: '0.7s' },
    { x: 600, color: '#ef4444', delay: '0.5s' },
    { x: 670, color: '#22c55e', delay: '0.9s' },
    { x: 740, color: '#f59e0b', delay: '0.1s' },
    { x: 810, color: '#38bdf8', delay: '0.6s' },
];
</script>

<template>
    <div
        aria-hidden="true"
        class="pointer-events-none h-4 w-full overflow-hidden select-none"
    >
        <svg
            viewBox="0 0 850 20"
            preserveAspectRatio="none"
            class="h-full w-full"
        >
            <path
                d="M0 3 Q 35 12, 70 3 T 140 3 T 210 3 T 280 3 T 350 3 T 420 3 T 490 3 T 560 3 T 630 3 T 700 3 T 770 3 T 850 3"
                fill="none"
                stroke="currentColor"
                stroke-width="1.2"
                class="text-emerald-700/35 dark:text-emerald-400/30"
            />
            <g v-for="(bulb, idx) in bulbs" :key="idx">
                <circle
                    :cx="bulb.x"
                    cy="9"
                    r="3.2"
                    :fill="bulb.color"
                    class="christmas-bulb"
                    :style="{ animationDelay: bulb.delay }"
                />
            </g>
        </svg>
    </div>
</template>

<style scoped>
@keyframes christmas-twinkle {
    0%,
    100% {
        opacity: 0.9;
        filter: drop-shadow(0 0 3px currentColor);
    }
    50% {
        opacity: 0.45;
        filter: none;
    }
}

.christmas-bulb {
    animation: christmas-twinkle 2.6s ease-in-out infinite;
}

@media (prefers-reduced-motion: reduce) {
    .christmas-bulb {
        animation: none;
        opacity: 0.85;
    }
}
</style>
