import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const outline = readFileSync(
    join(process.cwd(), 'resources/js/components/lesson/LessonOutline.vue'),
    'utf8',
);

const layout = readFileSync(
    join(process.cwd(), 'resources/js/layouts/app/AppSidebarLayout.vue'),
    'utf8',
);

const lessonPage = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Lesson.vue'),
    'utf8',
);

describe('lesson on this page rail', () => {
    it('sits below the topic buttons and is titled On this page', () => {
        expect(outline).toContain('On this page');
        expect(outline).not.toContain('sticky top-20');
        expect(outline).toContain('border-t border-border/40 pt-6');
    });

    it('shows the read percent with a small bar', () => {
        expect(outline).toContain('readPercent');
        expect(outline).toContain('% read');
        expect(outline).toContain('data-testid="lesson-outline-read"');
    });

    it('marks the current topic from the page instead of scroll only', () => {
        expect(outline).toContain('currentId');
        expect(outline).toContain('isCurrent(heading.id)');
    });

    it('uses clip on learning pages so the sticky rail can stick', () => {
        expect(layout).toContain(
            "isLearningRoute.value ? 'overflow-x-clip' : 'overflow-x-hidden'",
        );
    });

    it('keeps the rail tight against the article', () => {
        expect(outline).not.toContain('pt-10');
        expect(lessonPage).not.toContain('xl:grid-cols-[minmax(0,1fr)_13rem]');
        expect(lessonPage).not.toContain('xl:gap-10');
        expect(lessonPage).not.toContain('class="self-stretch"');
    });

    it('is placed after the topic stepper, not in a side column', () => {
        const stepperIndex = lessonPage.indexOf(
            'data-testid="lesson-topic-stepper"',
        );
        expect(lessonPage.indexOf('variant="rail"')).toBeGreaterThan(
            lessonPage.indexOf('@next="nextTopic"'),
        );
        expect(stepperIndex).toBe(-1);
    });
});
