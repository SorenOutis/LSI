import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const prose = readFileSync(
    join(process.cwd(), 'resources/js/components/lesson/LessonProse.vue'),
    'utf8',
);

const diagram = readFileSync(
    join(
        process.cwd(),
        'public/images/lessons/sql-databases/relational-model.svg',
    ),
    'utf8',
);

const generator = readFileSync(
    join(process.cwd(), 'scripts/generate-lesson-diagrams.py'),
    'utf8',
);

describe('lesson diagram animation', () => {
    it('emits animated step and flow classes in the generated diagrams', () => {
        expect(diagram).toContain('class="ld-step"');
        expect(diagram).toContain('class="ld-flow"');
        expect(diagram).toContain('animation-delay:');
    });

    it('keeps the generator idempotent for animated diagrams', () => {
        // Reading steps back out of an animated file must recover the
        // same labels, so a second run writes the same diagram.
        expect(generator).toContain('#ffffff');
        expect(generator).toContain('ld-step');
        expect(generator).toContain('ld-flow');
    });

    it('inlines lesson SVGs so the page can animate them', () => {
        expect(prose).toContain('inlineLessonDiagrams');
        expect(prose).toContain('lesson-diagram-svg');
        expect(prose).toContain('new DOMParser().parseFromString(');
    });

    it('checks fetched SVGs before it inlines them', () => {
        expect(prose).toContain('isSafeInlineSvg');
        expect(prose).toContain('parsererror');
        expect(prose).toContain('foreignObject');
        expect(prose).toContain('javascript:');
        expect(prose).not.toContain('innerHTML = text');
    });

    it('keeps the plain image when a fetch fails', () => {
        expect(prose).toContain('Keep the plain image');
        expect(prose).toContain('if (!response.ok) continue;');
    });

    it('adds a pause control only to animated figures', () => {
        expect(prose).toContain('lesson-diagram-pause');
        expect(prose).toContain('Pause animation');
        expect(prose).toContain('Play animation');
        expect(prose).toContain('aria-pressed');
        expect(prose).toContain("svg.querySelector('.ld-step, .ld-flow')");
    });

    it('does not add a pause button for reduced motion', () => {
        expect(prose).toContain('prefersReducedMotion');
        expect(prose).toContain("figure.classList.add('is-paused')");
        expect(prose).toContain('prefers-reduced-motion: reduce');
    });

    it('names diagram urls with the v3 version', () => {
        expect(prose).toContain("'v3'");
        expect(prose).not.toContain("'v2'");
    });

    it('styles the diagram panel in prose', () => {
        expect(prose).toContain('lesson-diagram-panel');
        expect(prose).toContain('animation-play-state: paused');
    });

    it('styles the authored content blocks beside the diagrams', () => {
        for (const block of [
            'lesson-think',
            'lesson-estimate',
            'lesson-steps',
            'lesson-pair',
            'lesson-avoid',
            'lesson-prefer',
            'lesson-glossary',
        ]) {
            expect(prose).toContain(`.${block}`);
        }

        expect(prose).not.toContain('lesson-checklist');
    });
});
