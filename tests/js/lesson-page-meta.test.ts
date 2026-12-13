import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const lessonPage = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Lesson.vue'),
    'utf8',
);

describe('lesson page lead and chips', () => {
    it('does not reserve a fixed reading height that leaves a blank gap', () => {
        expect(lessonPage).not.toContain('min-h-[22rem]');
        expect(lessonPage).not.toContain('lg:min-h-[32rem]');
    });

    it('shows a one-sentence intro above the reading', () => {
        expect(lessonPage).toContain('lessonIntroFromHtml');
        expect(lessonPage).toContain('data-testid="lesson-lead"');
    });

    it('removes the intro sentence from the reading body', () => {
        expect(lessonPage).toContain('removeIntroSentenceFromHtml');
        expect(lessonPage).toContain('v-html="displayedContentHtml"');
        expect(lessonPage).not.toContain('v-html="activeItemBody"');
    });

    it('shows read time, section count and question count chips', () => {
        expect(lessonPage).toContain('data-testid="lesson-meta-chips"');
        expect(lessonPage).toContain('{{ readingTime }}');
        expect(lessonPage).toContain('{{ sectionCount }}');
        expect(lessonPage).toContain('{{ totalQuestions }}');
        expect(lessonPage).toContain('at the end');
    });

    it('shows the On this page list below the topic buttons with a read percent for every lesson', () => {
        expect(lessonPage).toContain('const readPercent = computed');
        expect(lessonPage).toContain(':read-percent="readPercent"');
        expect(lessonPage).toContain(':current-id="activeTopicId"');
        expect(lessonPage).toContain('variant="rail"');
    });

    it('animates the lead and chips only when motion is allowed', () => {
        expect(lessonPage).toContain('prefers-reduced-motion: no-preference');
        expect(lessonPage).toContain('lesson-lead-in');
        expect(lessonPage).toContain('lesson-chip-in');
    });
});
