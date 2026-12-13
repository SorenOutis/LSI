import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const read = (relative: string): string =>
    readFileSync(join(process.cwd(), relative), 'utf8');

const appCss = read('resources/css/app.css');
const checkPage = read('resources/js/pages/Study/CheckSession.vue');
const practicePage = read('resources/js/pages/Study/Practice.vue');
const sessionPage = read('resources/js/pages/Study/Session.vue');
const lessonPage = read('resources/js/pages/Courses/Lesson.vue');
const lessonProse = read('resources/js/components/lesson/LessonProse.vue');

describe('shared study motion tokens', () => {
    it('defines the rise, pop, seg, flow, and type utilities once in app.css', () => {
        for (const [utility, keyframe] of [
            ['animate-rise', 'rise'],
            ['animate-pop', 'pop'],
            ['animate-seg', 'seg'],
            ['animate-flow', 'flow'],
            ['animate-type', 'type'],
        ] as const) {
            expect(appCss).toContain(`.${utility} {`);
            expect(appCss).toContain(`@keyframes ${keyframe} {`);
        }
    });

    it('runs the tokens only when motion is allowed', () => {
        expect(appCss).toContain(
            '@media (prefers-reduced-motion: no-preference) {',
        );
        const guard = appCss.slice(
            appCss.indexOf('@media (prefers-reduced-motion: no-preference) {'),
        );
        const block = guard.slice(0, guard.indexOf('.animate-type'));
        expect(block).toContain('.animate-rise');
        expect(block).toContain('.animate-flow');
    });

    it('uses backwards fill for entrances, never both with a transform', () => {
        expect(appCss).toContain(
            'animation: rise 240ms cubic-bezier(0.23, 1, 0.32, 1) backwards;',
        );
        expect(appCss).not.toContain(
            'animation: fadeUp 0.8s cubic-bezier(0.23, 1, 0.32, 1) both;',
        );
    });

    it('does not carry the low-end guard revert entries for the tokens', () => {
        expect(appCss).not.toContain('html[data-low-end] .animate-rise');
        expect(appCss).not.toContain('html[data-low-end] .animate-pop');
    });
});

describe('pages use the shared tokens', () => {
    it('check session uses rise, pop, and seg tokens', () => {
        expect(checkPage).toContain('animate-rise');
        expect(checkPage).toContain('animate-pop');
        expect(checkPage).toContain('animate-seg');
        expect(checkPage).not.toContain('check-rise');
        expect(checkPage).not.toContain('check-pop');
        expect(checkPage).not.toContain('check-seg');
        expect(checkPage).not.toContain('@keyframes check-');
        expect(checkPage).not.toContain('ui-enter');
    });

    it('practice results use rise and highlight the correct answer', () => {
        expect(practicePage).toContain('animate-rise');
        expect(practicePage).not.toContain('practice-enter');
        expect(practicePage).not.toContain('@keyframes practice-enter');
        expect(practicePage).not.toContain('ui-enter');
        expect(practicePage).toContain('Correct answer:');
        expect(practicePage).toContain('bg-emerald-500/15');
        expect(practicePage).toContain('#' + '');
        // The wrong pick is marked rose; the right one green (CheckSession pattern).
        expect(practicePage).toContain('text-rose-700 dark:text-rose-300');
    });

    it('lesson lead and chips use rise with the chip stagger kept', () => {
        expect(lessonPage).toContain('animate-rise');
        expect(lessonPage).toContain('lesson-chip-in:nth-child(2)');
        expect(lessonPage).not.toContain('animation: lesson-lead-in');
        expect(lessonPage).not.toContain('@keyframes lesson-lead-in');
        expect(lessonPage).not.toContain('both');
    });

    it('diagram flow runs on the shared flow token', () => {
        expect(lessonProse).toContain('animation: flow 2.7s linear infinite;');
        expect(lessonProse).not.toContain('@keyframes lesson-diagram-flow');
    });
});

describe('review session flip and confidence counts', () => {
    it('keeps the keyboard path: Space reveals, 1-4 rate, Escape ends', () => {
        expect(sessionPage).toContain("event.key === ' ' && !revealed.value");
        expect(sessionPage).toContain("event.key === 'Escape'");
        expect(sessionPage).toContain('ratings[event.key]');
        expect(sessionPage).toContain("'1': 'again'");
        expect(sessionPage).toContain("'2': 'hard'");
    });

    it('flips the card on Show answer and resets per card id', () => {
        expect(sessionPage).toContain('card-flip');
        expect(sessionPage).toContain('is-flipped');
        expect(sessionPage).toContain('card-face-front');
        expect(sessionPage).toContain('card-face-back');
        expect(sessionPage).toContain(':class="{ \'is-flipped\': revealed }"');
        expect(sessionPage).toContain('() => props.card?.id');
        expect(sessionPage).toContain('prefers-reduced-motion: reduce');
    });

    it('animates the confidence counts on complete', () => {
        expect(sessionPage).toContain('animatedCounts');
        expect(sessionPage).toContain('data-testid="session-rating-count"');
        expect(sessionPage).toContain('animateRatingCounts');
        expect(sessionPage).toContain('requestAnimationFrame');
    });
});
