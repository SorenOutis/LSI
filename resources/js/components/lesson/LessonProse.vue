<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        /** Changes when the rendered content changes, so code blocks re-enhance. */
        contentKey?: string | number | null;
    }>(),
    { contentKey: null },
);

const root = ref<HTMLElement | null>(null);

// Lesson diagrams changed shape, so version their URLs. A browser that
// cached the old dark diagram must fetch the new one instead.
const DIAGRAM_VERSION = 'v2';

const versionDiagramImages = (): void => {
    const container = root.value;

    if (!container) return;

    container
        .querySelectorAll<HTMLImageElement>('img[src*="/images/lessons/"]')
        .forEach((img) => {
            const src = img.getAttribute('src') ?? '';

            if (!src || src.includes(`?${DIAGRAM_VERSION}`)) return;

            img.setAttribute('src', `${src.split('?')[0]}?${DIAGRAM_VERSION}`);
        });
};

/**
 * Adds a copy button to every code block inside the rendered lesson content.
 */
const enhanceCodeBlocks = (): void => {
    const container = root.value;

    if (!container) return;

    container.querySelectorAll('pre').forEach((pre) => {
        if (pre.querySelector('.lesson-copy')) return;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'lesson-copy';
        button.textContent = 'Copy';
        button.setAttribute('data-testid', 'lesson-copy-code');

        button.addEventListener('click', () => {
            const code =
                pre.querySelector('code')?.textContent ?? pre.textContent ?? '';
            navigator.clipboard?.writeText(code).then(() => {
                button.textContent = 'Copied!';
                window.setTimeout(() => {
                    button.textContent = 'Copy';
                }, 1600);
            });
        });

        pre.appendChild(button);
    });
};

onMounted(() => {
    enhanceCodeBlocks();
    versionDiagramImages();
});
watch(
    () => props.contentKey,
    () =>
        nextTick(() => {
            enhanceCodeBlocks();
            versionDiagramImages();
        }),
);
</script>

<template>
    <div ref="root" class="lesson-prose">
        <slot />
    </div>
</template>

<style scoped>
@reference "../../../css/app.css";

/* ── Editorial rhythm ─────────────────────────────────────────── */
:deep(h2) {
    @apply mt-12 mb-4 scroll-mt-24 text-2xl font-bold tracking-tight text-foreground first:mt-0;
}
:deep(h3) {
    @apply mt-8 mb-3 scroll-mt-24 text-lg font-semibold tracking-tight text-foreground;
}
:deep(h4) {
    @apply mt-6 mb-2 scroll-mt-24 text-base font-semibold text-foreground;
}
:deep(p) {
    @apply mb-5 text-[1.0625rem] leading-[1.75] text-foreground/85;
}
:deep(strong) {
    @apply font-semibold text-foreground;
}
:deep(em) {
    @apply italic;
}
:deep(del) {
    @apply text-muted-foreground line-through;
}
:deep(a) {
    @apply font-medium text-primary underline decoration-primary/30 underline-offset-2 transition-colors hover:decoration-primary;
}
:deep(hr) {
    @apply my-10 border-border/60;
}

/* ── Lists ────────────────────────────────────────────────────── */
:deep(ul),
:deep(ol) {
    @apply mb-5 space-y-2 pl-6 text-[1.0625rem] leading-[1.75] text-foreground/85;
}
:deep(ul) {
    @apply list-disc;
}
:deep(ol) {
    @apply list-decimal;
}
:deep(li::marker) {
    @apply text-primary/50;
}
:deep(li > ul),
:deep(li > ol) {
    @apply mt-2 mb-0 space-y-1.5;
}

/* ── Inline code & code blocks ────────────────────────────────── */
:deep(code) {
    @apply rounded-md bg-muted px-1.5 py-0.5 font-mono text-[0.875em] text-foreground;
}
:deep(pre) {
    @apply relative my-6 overflow-x-auto rounded-2xl border border-border/50 bg-muted/40 p-4 pr-24 font-mono text-sm leading-relaxed text-foreground/90;
}
:deep(pre code) {
    @apply bg-transparent p-0 text-[0.875em] leading-relaxed;
}
:deep(pre[data-lang]:not([data-lang=''])::before) {
    content: attr(data-lang);
    @apply absolute -top-2.5 left-4 rounded-md border border-border/50 bg-muted px-2 py-0.5 text-[10px] font-semibold tracking-wider text-muted-foreground uppercase;
}
:deep(.lesson-copy) {
    @apply absolute top-3 right-3 rounded-lg border border-border/50 bg-background/80 px-2.5 py-1 text-xs font-semibold text-muted-foreground opacity-0 transition-opacity hover:text-foreground focus-visible:opacity-100;
}
:deep(pre:hover .lesson-copy) {
    @apply opacity-100;
}

/* ── Tables ───────────────────────────────────────────────────── */
:deep(.table-wrap) {
    @apply my-6 overflow-x-auto rounded-2xl border border-border/50;
}
:deep(table) {
    @apply w-full border-collapse text-sm;
}
:deep(th) {
    @apply bg-muted/50 px-4 py-2.5 text-left font-semibold text-foreground;
}
:deep(td) {
    @apply border-t border-border/40 px-4 py-2.5 align-top text-foreground/85;
}
:deep(td code),
:deep(th code) {
    @apply bg-transparent p-0 whitespace-pre;
}

/* ── Callouts ─────────────────────────────────────────────────── */
:deep(.callout) {
    @apply my-6 rounded-2xl border p-5 text-[1.0625rem] leading-[1.7] text-foreground/85;
}
:deep(.callout::before) {
    content: attr(data-label);
    @apply mb-2 block text-xs font-bold tracking-wider uppercase;
}
:deep(.callout p) {
    @apply mb-3 text-inherit last:mb-0;
}
:deep(.callout--tip) {
    @apply border-emerald-500/25 bg-emerald-500/[0.06];
}
:deep(.callout--tip::before) {
    @apply text-emerald-600 dark:text-emerald-400;
}
:deep(.callout--note) {
    @apply border-sky-500/25 bg-sky-500/[0.06];
}
:deep(.callout--note::before) {
    @apply text-sky-600 dark:text-sky-400;
}
:deep(.callout--warning) {
    @apply border-rose-500/25 bg-rose-500/[0.05];
}
:deep(.callout--warning::before) {
    @apply text-rose-600 dark:text-rose-400;
}
:deep(.callout--example) {
    @apply border-brand/30 bg-brand/[0.06];
}
:deep(.callout--example::before) {
    @apply text-brand;
}

/* ── Topic stepping ───────────────────────────────────────────── */
:deep(.lesson-topic) {
    @apply scroll-mt-24;
}
:deep(.lesson-topic.is-entering) {
    /* No animation-fill-mode: the end state is the element's natural state. */
    animation: lesson-topic-enter 240ms ease-out;
}
@keyframes lesson-topic-enter {
    from {
        opacity: 0;
        translate: 0 10px;
    }
    to {
        opacity: 1;
        translate: 0 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    :deep(.lesson-topic.is-entering) {
        animation: none;
    }
}

/* ── Quotes, figures & SVG diagrams ───────────────────────────── */
:deep(blockquote) {
    @apply my-6 border-l-4 border-primary/30 pl-5 text-muted-foreground italic;
}
:deep(blockquote p) {
    @apply mb-2 last:mb-0;
}
:deep(figure) {
    @apply my-5 sm:my-6;
}
:deep(figure img),
:deep(figure svg) {
    @apply mx-auto block h-auto max-h-[18rem] w-full max-w-4xl rounded-2xl border border-border/40 object-contain sm:max-h-[24rem] lg:max-h-[26rem];
}
:deep(figcaption) {
    @apply mt-2 text-center text-xs text-muted-foreground sm:text-sm;
}
:deep(img) {
    @apply my-5 h-auto max-h-[18rem] max-w-full rounded-2xl object-contain sm:my-6 sm:max-h-[24rem] lg:max-h-[26rem];
}
:deep(svg) {
    @apply h-auto max-w-full;
}
</style>
