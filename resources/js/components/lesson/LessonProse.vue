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

        const rawSrc = img.getAttribute('src') ?? '';
        const src = rawSrc.split('?')[0];

        try {
            const response = await fetch(`${src}?${DIAGRAM_VERSION}&t=4`, {
                cache: 'no-cache',
            });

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

        const caption = figure.querySelector('figcaption');
        const footer = document.createElement('div');
        footer.className = 'lesson-diagram-footer';

        if (caption) {
            footer.appendChild(caption);
        }

        footer.appendChild(button);
        figure.appendChild(footer);
    });
};

/**
 * Give the authored lesson blocks their study shape:
 *
 * - a plain blockquote reads as a peach "Think it through" panel
 * - an ordered list reads as numbered step blocks
 * - a definition list reads as a glossary
 * - an avoid/prefer pair gets its two labels
 *
 * Blocks that already carry their class keep it. The function is idempotent,
 * so a re-render never stacks a second label or a second animation.
 */
const enhanceContentBlocks = (): void => {
    const container = root.value;

    if (!container) return;

    container.querySelectorAll('blockquote').forEach((quote) => {
        quote.classList.add('lesson-think', 'lesson-block-in');

        if (!quote.hasAttribute('data-label')) {
            quote.setAttribute('data-label', 'Think it through');
        }
    });

    container
        .querySelectorAll<HTMLElement>('aside, .callout')
        .forEach((block) => {
            block.classList.add('lesson-block-in');
        });

    container.querySelectorAll<HTMLElement>('ol').forEach((list) => {
        // Only top-level lists read as numbered blocks; lists inside a
        // list item stay plain.
        if (list.parentElement?.closest('li')) return;

        list.classList.add('lesson-steps', 'lesson-block-in');
    });

    container.querySelectorAll<HTMLElement>('dl').forEach((list) => {
        list.classList.add('lesson-glossary', 'lesson-block-in');
    });

    container.querySelectorAll<HTMLElement>('.lesson-pair').forEach((pair) => {
        pair.classList.add('lesson-block-in');

        pair.querySelectorAll<HTMLElement>('.lesson-avoid').forEach((cell) => {
            if (!cell.hasAttribute('data-label')) {
                cell.setAttribute('data-label', 'Avoid');
            }
        });

        pair.querySelectorAll<HTMLElement>('.lesson-prefer').forEach((cell) => {
            if (!cell.hasAttribute('data-label')) {
                cell.setAttribute('data-label', 'Prefer');
            }
        });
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
    enhanceContentBlocks();
    enhanceCodeBlocks();
    versionDiagramImages();
    void inlineLessonDiagrams();
});
watch(
    () => props.contentKey,
    () =>
        nextTick(() => {
            enhanceContentBlocks();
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

/* ── LARPR-style content blocks ───────────────────────────────── */
/* Shared motion: blocks use the `rise` token from `app.css`. */
@media (prefers-reduced-motion: no-preference) {
    :deep(.lesson-block-in) {
        animation: rise 420ms ease-out both;
    }
}

:deep(.lesson-think),
:deep(.callout--think) {
    @apply relative my-8 rounded-3xl border border-brand/25 bg-brand/[0.08] p-5 text-[1.0625rem] leading-[1.7] text-foreground/85;
}
:deep(.lesson-think)::before,
:deep(.callout--think)::before {
    content: attr(data-label);
    @apply mb-2 block font-mono text-[11px] font-bold tracking-[0.14em] text-brand uppercase;
}
:deep(.lesson-think p),
:deep(.callout--think p) {
    @apply mb-2 text-inherit last:mb-0;
}

:deep(.lesson-estimate),
:deep(.callout--estimate) {
    @apply my-8 rounded-2xl bg-[#1c1917] px-5 py-4 font-mono text-sm leading-relaxed text-[#f5ede4];
}
:deep(.lesson-estimate)::before,
:deep(.callout--estimate)::before {
    content: attr(data-label);
    @apply mb-2 block text-[10px] font-bold tracking-[0.18em] text-[#f5ede4]/60 uppercase;
}
:deep(.lesson-estimate p),
:deep(.callout--estimate p) {
    @apply mb-1.5 text-inherit last:mb-0;
}
:deep(.lesson-estimate figcaption),
:deep(.callout--estimate figcaption) {
    @apply mt-2 text-left text-[11px] text-[#f5ede4]/55;
}

:deep(ol.lesson-steps) {
    counter-reset: lesson-step;
    @apply my-8 list-none space-y-3 pl-0;
}
:deep(ol.lesson-steps > li) {
    counter-increment: lesson-step;
    @apply relative rounded-2xl border border-border/60 bg-card py-3.5 pr-4 pl-14 text-[1.0625rem] leading-[1.7] text-foreground/85;
}
:deep(ol.lesson-steps > li)::before {
    content: counter(lesson-step);
    @apply absolute top-3 left-3 grid size-8 place-items-center rounded-full bg-foreground font-mono text-sm font-bold text-background;
}

:deep(.lesson-pair) {
    @apply my-8 grid gap-3 sm:grid-cols-2;
}
:deep(.lesson-avoid),
:deep(.lesson-prefer) {
    @apply relative rounded-2xl border p-4 pt-10 text-sm leading-relaxed text-foreground/85;
}
:deep(.lesson-avoid) {
    @apply border-rose-500/25 bg-rose-500/[0.05];
}
:deep(.lesson-prefer) {
    @apply border-emerald-500/25 bg-emerald-500/[0.06];
}
:deep(.lesson-avoid)::before,
:deep(.lesson-prefer)::before {
    content: attr(data-label);
    @apply absolute top-3.5 left-4 font-mono text-[10px] font-bold tracking-[0.16em] uppercase;
}
:deep(.lesson-avoid)::before {
    @apply text-rose-600 dark:text-rose-400;
}
:deep(.lesson-prefer)::before {
    @apply text-emerald-600 dark:text-emerald-400;
}
:deep(.lesson-pair p),
:deep(.lesson-avoid p),
:deep(.lesson-prefer p) {
    @apply mb-1.5 text-sm text-inherit last:mb-0;
}
:deep(.lesson-pair pre) {
    @apply my-0 text-xs;
}

:deep(.lesson-glossary) {
    @apply my-8 space-y-3 rounded-2xl border border-border/60 bg-muted/30 p-5;
}
:deep(.lesson-glossary dt) {
    @apply font-mono text-[11px] font-bold tracking-[0.14em] text-brand uppercase;
}
:deep(.lesson-glossary dd) {
    @apply m-0 mt-1 text-sm leading-relaxed text-foreground/85;
}

/* ── Interactive self-check disclosures ───────────────────────── */
:deep(details.lesson-self-check) {
    @apply my-3 overflow-hidden rounded-2xl border border-border/70 bg-card transition-colors;
}
:deep(details.lesson-self-check[open]) {
    @apply border-brand/40;
}
:deep(details.lesson-self-check > summary) {
    @apply flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-foreground select-none hover:bg-muted/40 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand;
}
:deep(details.lesson-self-check > summary::-webkit-details-marker) {
    display: none;
}
:deep(details.lesson-self-check > summary::after) {
    content: '+';
    @apply inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-muted font-mono text-sm font-bold text-muted-foreground transition-transform;
}
:deep(details.lesson-self-check[open] > summary::after) {
    content: '−';
    @apply bg-brand-soft text-brand-strong;
}
:deep(.lesson-self-check__body) {
    @apply border-t border-border/60 bg-muted/25 px-4 py-3.5 text-sm leading-relaxed text-foreground/85;
}
:deep(.lesson-self-check__body p) {
    @apply mb-0 text-sm text-inherit;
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
    --ld-bg: #ffffff;
    --ld-surface: #f8f6f3;
    --ld-ink: #1c1917;
    --ld-muted: #78716c;
    --ld-brand: var(--color-brand, #d97757);
    --ld-brand-soft: color-mix(
        in srgb,
        var(--color-brand, #d97757) 14%,
        transparent
    );
    --ld-line: #e7e5e4;
    --ld-dot: rgba(120, 113, 108, 0.16);
}
:global(html.dark) :deep(figure.lesson-diagram) {
    --ld-bg: #141312;
    --ld-surface: #1d1b19;
    --ld-ink: #f5f4f2;
    --ld-muted: #a8a29e;
    --ld-brand: var(--color-brand, #e08262);
    --ld-brand-soft: color-mix(
        in srgb,
        var(--color-brand, #e08262) 16%,
        transparent
    );
    --ld-line: #2e2a27;
    --ld-dot: rgba(168, 162, 158, 0.14);
}
:deep(figure.lesson-diagram-panel) {
    @apply rounded-2xl border border-border/70 bg-card p-3 sm:p-4;
}
:deep(figure.lesson-diagram-panel svg) {
    @apply rounded-xl;
}
:deep(.lesson-diagram-footer) {
    @apply mt-3 flex flex-wrap items-center justify-between gap-2.5 px-1;
}
:deep(.lesson-diagram-footer figcaption) {
    @apply mt-0 min-w-0 flex-1 text-left text-xs leading-relaxed text-muted-foreground sm:text-sm;
}
:deep(.lesson-diagram-pause) {
    @apply ml-auto inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-foreground;
}
@keyframes lesson-diagram-pulse {
    0%,
    100% {
        opacity: 1;
        transform: scale(1);
    }
    45% {
        opacity: 0.72;
        transform: scale(1.1);
    }
}
@keyframes lesson-diagram-ring {
    0% {
        opacity: 0.6;
        transform: scale(0.95);
    }
    70%,
    100% {
        opacity: 0;
        transform: scale(1.6);
    }
}
@keyframes lesson-diagram-card {
    0%,
    100% {
        transform: translateY(0);
    }
    45% {
        transform: translateY(-4px);
    }
}
/* Diagram pulse/flow use the shared study motion tokens in `app.css`:
   `flow` (dashoffset) for .ld-flow, pulse/ring/card waves below. */
@media (prefers-reduced-motion: no-preference) {
    :deep(.lesson-diagram-svg .ld-step) {
        transform-box: fill-box;
        transform-origin: center;
        animation: lesson-diagram-pulse 2.6s ease-in-out infinite;
    }
    :deep(.lesson-diagram-svg .ld-ring) {
        transform-box: fill-box;
        transform-origin: center;
        animation: lesson-diagram-ring 2.6s cubic-bezier(0.22, 1, 0.36, 1)
            infinite;
    }
    :deep(.lesson-diagram-svg .ld-card) {
        transform-box: fill-box;
        transform-origin: center;
        animation: lesson-diagram-card 2.6s ease-in-out infinite;
    }
    :deep(.lesson-diagram-svg .ld-flow) {
        stroke-dasharray: 14 14;
        animation: flow 2.7s linear infinite;
    }
}
:deep(.lesson-diagram.is-paused .ld-step),
:deep(.lesson-diagram.is-paused .ld-ring),
:deep(.lesson-diagram.is-paused .ld-card),
:deep(.lesson-diagram.is-paused .ld-flow) {
    animation-play-state: paused;
}
@media (prefers-reduced-motion: reduce) {
    :deep(.lesson-diagram-svg .ld-step),
    :deep(.lesson-diagram-svg .ld-ring),
    :deep(.lesson-diagram-svg .ld-card),
    :deep(.lesson-diagram-svg .ld-flow) {
        animation: none;
    }
}

/* ── Ask Echo at each topic heading ───────────────────────────── */
:deep(.lesson-ask-echo-h) {
    @apply ml-3 inline-flex -translate-y-0.5 items-center rounded-full border border-border/70 bg-card px-2.5 py-1 align-middle text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground;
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

<style>
html.dark .lesson-prose figure.lesson-diagram {
    --ld-bg: #141312;
    --ld-surface: #1d1b19;
    --ld-ink: #f5f4f2;
    --ld-muted: #a8a29e;
    --ld-brand: var(--color-brand, #e08262);
    --ld-brand-soft: color-mix(
        in srgb,
        var(--color-brand, #e08262) 16%,
        transparent
    );
    --ld-line: #2e2a27;
    --ld-dot: rgba(168, 162, 158, 0.14);
}
</style>
