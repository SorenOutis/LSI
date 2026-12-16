import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const lessonPage = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Lesson.vue'),
    'utf8',
);

const diagram = readFileSync(
    join(
        process.cwd(),
        'public/images/lessons/sql-databases/relational-model.svg',
    ),
    'utf8',
);

const prose = readFileSync(
    join(process.cwd(), 'resources/js/components/lesson/LessonProse.vue'),
    'utf8',
);

describe('lesson topic navigation', () => {
    it('does not carry the topic hash into a fresh lesson navigation', () => {
        expect(lessonPage).toContain('pendingFreshStart');
        expect(lessonPage).toContain('freshStart ? null : readStoredTopicId()');
        expect(lessonPage).toContain('pendingFreshStart = true');
    });

    it('does not write the topic id into the URL while stepping', () => {
        expect(lessonPage).not.toContain('`#${topic.id}`');
        expect(lessonPage).not.toContain('`#${headingId}`');
    });

    it('clears the old hash before it requests the next lesson', () => {
        const navigate = lessonPage.slice(
            lessonPage.indexOf('const navigateToLesson = ('),
        );

        expect(navigate).toContain('pendingFreshStart = true');
        expect(navigate).toContain('replaceState(null');
    });
});

describe('lesson diagram svg', () => {
    it('uses theme-aware brand tokens, not the legacy dark gradient template', () => {
        expect(diagram).toContain('fill="#ffffff"');
        expect(diagram).toContain('var(--ld-brand, #d97757)');
        expect(diagram).not.toContain('#0b1220');
        expect(diagram).not.toContain('linearGradient');
        expect(diagram).not.toContain('Wave 1');
    });

    it('versions lesson diagram urls so cached diagrams are refetched', () => {
        expect(prose).toContain('DIAGRAM_VERSION');
        expect(prose).toContain('versionDiagramImages');
        expect(prose).toContain('/images/lessons/');
    });

    it('keeps the lesson steps from the old diagram', () => {
        expect(diagram).toContain('Relations &amp; rows');
        expect(diagram).toContain('Primary keys');
        expect(diagram).toContain('Foreign keys');
        expect(diagram).toContain('Constraints');
    });
});
