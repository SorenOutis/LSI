<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';

const progress = ref(0);

const updateProgress = (): void => {
    if (typeof document === 'undefined' || typeof window === 'undefined')
        return;

    const article = document.querySelector('[data-lesson-article]');

    if (!article) return;

    const rect = article.getBoundingClientRect();
    const scrollable = rect.height - window.innerHeight;
    const scrolled = -rect.top;

    progress.value =
        scrollable <= 0
            ? 100
            : Math.min(100, Math.max(0, (scrolled / scrollable) * 100));
};

onMounted(() => {
    updateProgress();
    window.addEventListener('scroll', updateProgress, { passive: true });
    window.addEventListener('resize', updateProgress);
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('scroll', updateProgress);
        window.removeEventListener('resize', updateProgress);
    }
});
</script>

<template>
    <div
        class="sticky top-0 z-20 h-1.5 overflow-hidden rounded-full bg-background/95"
        role="progressbar"
        aria-label="Lesson reading progress"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-valuenow="Math.round(progress)"
        data-testid="lesson-reading-progress"
    >
        <div
            class="h-full rounded-full bg-primary/70"
            :style="{ width: `${progress}%` }"
        ></div>
    </div>
</template>
