import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const courseOverview = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Show.vue'),
    'utf8',
);

const pathRail = readFileSync(
    join(process.cwd(), 'resources/js/components/study/PathRail.vue'),
    'utf8',
);

describe('course overview navigation', () => {
    it('lists every lesson in one flat list', () => {
        expect(courseOverview).toContain('data-testid="course-lessons"');
        expect(courseOverview).toContain('lessonHref(lesson.id)');
        expect(courseOverview).toContain('nextLesson?.id ===');
        expect(courseOverview).toContain('Up next');
        expect(courseOverview).not.toContain('role="tablist"');
    });

    it('gives the right rail four of the twelve grid columns on large screens', () => {
        expect(pathRail).toContain('lg:col-span-4');
    });

    it('jumps straight to the next unfinished lesson', () => {
        expect(courseOverview).toContain('data-testid="course-continue"');
        expect(courseOverview).toContain(
            'flatLessons.value.find((lesson) => !lesson.completed)',
        );
    });

    it('keeps practice reachable from the same page', () => {
        expect(courseOverview).toContain('data-testid="course-practice-decks"');
        expect(courseOverview).toContain('startReview(deck.id)');
        expect(courseOverview).toContain('startPractice(deck.id)');
        expect(courseOverview).not.toContain('deck.url');
    });
});
