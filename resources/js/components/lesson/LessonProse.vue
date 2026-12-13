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
const DIAGRAM_VERSION = 'v3';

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

const prefersReducedMotion = (): boolean =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * A fetched diagram is inlined only when it is a plain SVG: no scripts,
 * no foreign content, and no event handlers or javascript: links.
 */
const isSafeInlineSvg = (svg: SVGSVGElement): boolean => {
    if (svg.querySelector('script, foreignObject')) return false;

    return ![...svg.querySelectorAll('*')].some((el) =>
        [...el.attributes].some(
            (attr) =>
                attr.name.toLowerCase().startsWith('on') ||
                attr.value.trim().toLowerCase().startsWith('javascript:'),
        ),
    );
};

/**
 * Inline lesson diagram SVGs so the page CSS can animate them.
 *
 * Lesson diagrams are stored as `<img src="….svg">`. An image cannot be
 * paused, so each SVG file is fetched, checked, and swapped in place of
 * its `<img>`. Any failure (network, parse, unsafe content) keeps the
 * plain image, which still shows the static diagram.
 */
const inlineLessonDiagrams = async (): Promise<void> => {
    const container = root.value;

    if (!container) return;

    const images = [
        ...container.querySelectorAll<HTMLImageElement>('img'),
    ].filter((img) => /\.svg(\?|$)/.test(img.getAttribute('src') ?? ''));

    for (const img of images) {
        if (!img.isConnected) continue;

        const src = (img.getAttribute('src') ?? '').split('?')[0];

        try {
            const response = await fetch(src);

            if (!response.ok) continue;

            const text = await response.text();
            const doc = new DOMParser().parseFromString(text, 'image/svg+xml');
            const svg = doc.querySelector('svg');

            if (!svg || doc.querySelector('parsererror')) continue;
            if (!isSafeInlineSvg(svg)) continue;
            if (!img.isConnected) continue;

            svg.setAttribute('class', 'lesson-diagram-svg');
            svg.setAttribute('role', 'img');

            const alt = img.getAttribute('alt')?.trim();

            if (alt) svg.setAttribute('aria-label', alt);

            img.replaceWith(svg);
        } catch {
            // Keep the plain image when the fetch fails.
        }
    }

    enhanceDiagramControls();
};

/**
 * Wraps each inlined diagram in a panel and, for animated diagrams,
 * adds a Pause animation button. Readers who reduce motion get a still
 * diagram and no button.
 */
const enhanceDiagramControls = (): void => {
    const container = root.value;

    if (!container) return;

    container.querySelectorAll('figure').forEach((figure) => {
        const svg = figure.querySelector('svg.lesson-diagram-svg');

        if (!svg) return;

        figure.classList.add('lesson-diagram', 'lesson-diagram-panel');

        const animated = svg.querySelector('.ld-step, .ld-flow');

        if (!animated) return;

        if (prefersReducedMotion()) {
            figure.classList.add('is-paused');
            return;
        }

        if (figure.querySelector('.lesson-diagram-pause')) return;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'lesson-diagram-pause';
        button.textContent = 'Pause animation';
        button.setAttribute('data-testid', 'lesson-diagram-pause');
        button.setAttribute('aria-pressed', 'false');

        button.addEventListener('click', () => {
            const paused = figure.classList.toggle('is-paused');
            button.textContent = paused ? 'Play animation' : 'Pause animation';
            button.setAttribute('aria-pressed', String(paused));
        });

        figure.appendChild(button);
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
    void inlineLessonDiagrams();
});
watch(
    () => props.contentKey,
    () =>
        nextTick(() => {
            enhanceCodeBlocks();
            versionDiagramImages();
            void inlineLessonDiagrams();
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

/* ── Animated diagram figures ─────────────────────────────────── */
:deep(figure.lesson-diagram) {
    @apply relative;
}
:deep(figure.lesson-diagram-panel) {
    @apply rounded-3xl border border-primary/20 bg-primary/[0.04] p-3 sm:p-4;
}
:deep(figure.lesson-diagram-panel svg) {
    @apply rounded-2xl;
}
:deep(.lesson-diagram-pause) {
    @apply absolute right-4 bottom-4 inline-flex items-center gap-2 rounded-full bg-foreground px-3.5 py-1.5 text-xs font-semibold text-background shadow-sm transition-opacity hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-foreground;
}
@keyframes lesson-diagram-pulse {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.45;
    }
}
@keyframes lesson-diagram-flow {
    from {
        stroke-dashoffset: 100;
    }
    to {
        stroke-dashoffset: 0;
    }
}
@media (prefers-reduced-motion: no-preference) {
    :deep(.lesson-diagram-svg .ld-step) {
        animation: lesson-diagram-pulse 2.7s ease-in-out infinite;
    }
    :deep(.lesson-diagram-svg .ld-flow) {
        stroke-dasharray: 100;
        animation: lesson-diagram-flow 2.7s linear infinite;
    }
}
:deep(.lesson-diagram.is-paused .ld-step),
:deep(.lesson-diagram.is-paused .ld-flow) {
    animation-play-state: paused;
}
@media (prefers-reduced-motion: reduce) {
    :deep(.lesson-diagram-svg .ld-step),
    :deep(.lesson-diagram-svg .ld-flow) {
        animation: none;
    }
}

/* ── Diagram panel block types ────────────────────────────────── */
/* Dark mono estimate box: a figure with class `lesson-estimate` whose
   caption reads as the estimate note under the dark box. */
:deep(figure.lesson-estimate) {
    @apply rounded-2xl bg-foreground p-4;
}
:deep(figure.lesson-estimate svg),
:deep(figure.lesson-estimate img) {
    @apply border-0 bg-transparent font-mono;
}
:deep(figure.lesson-estimate figcaption) {
    @apply mt-3 font-mono text-background/70;
}
/* Numbered checklist: an ordered list with class `lesson-checklist`. */
:deep(ol.lesson-checklist) {
    @apply space-y-3 pl-0;
    counter-reset: lesson-check;
    list-style: none;
}
:deep(ol.lesson-checklist li) {
    @apply relative pl-10;
    counter-increment: lesson-check;
}
:deep(ol.lesson-checklist li::before) {
    content: counter(lesson-check);
    @apply absolute top-0.5 left-0 inline-flex h-6 w-6 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary;
}
/* Avoid / prefer pair: a wrapper with class `lesson-pair` holding two
   code blocks; the first is labelled to avoid, the second to prefer. */
:deep(.lesson-pair) {
    @apply my-6 grid gap-4 md:grid-cols-2;
}
:deep(.lesson-pair > *:first-child) {
    @apply border-rose-500/25;
}
:deep(.lesson-pair > *:last-child) {
    @apply border-emerald-500/25;
}
/* Glossary list. */
:deep(dl) {
    @apply my-6 space-y-3;
}
:deep(dt) {
    @apply font-semibold text-foreground;
}
:deep(dd) {
    @apply text-foreground/80;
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
