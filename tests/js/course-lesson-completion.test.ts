import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const lesson = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Lesson.vue'),
    'utf8',
);

describe('course lesson completion summary', () => {
    it('avoids duplicate confirmation on completed quiz lessons', () => {
        expect(lesson).toContain('v-if="userProgress.completed && !quiz"');
        expect(lesson).toMatch(
            /v-if="\s*quizResult &&\s*showResult &&\s*!userProgress\.completed\s*"/,
        );
        expect(lesson).not.toContain('<!-- Already Completed -->');
    });

    it('shows the lesson time estimate only once in the header', () => {
        expect(lesson).not.toContain('md:hidden');
    });

    it('keeps the lesson steps at the top with one completion action', () => {
        expect(lesson).toContain('data-testid="lesson-steps"');
        expect(lesson).toContain('data-testid="lesson-item-complete"');
        expect(lesson).toContain('nextIncompleteItem');
        expect(lesson).not.toContain('data-testid="lesson-items"');
    });

    it('starts practice directly from the practice step', () => {
        expect(lesson).toContain('studyPracticeStart(');
        expect(lesson).toContain('startActivePractice');
    });

    it('starts a deck step directly with one action', () => {
        expect(lesson).not.toContain('Open deck');
        expect(lesson).not.toContain(':href="activeItem.deck.url"');
        expect(lesson).toContain('startActiveDeck');
        expect(lesson).toContain('studyLearnStart(');
        expect(lesson).toContain("? 'Learn new cards'");
        expect(lesson).toContain(": 'Review cards'");
    });

    it('renders legacy lessons with the same step layout', () => {
        expect(lesson).toContain('const displaySteps = computed<LessonStep[]>');
        expect(lesson).toContain("title: 'Read the lesson'");
        expect(lesson).toContain("title: 'Knowledge check'");
        expect(lesson).toContain('data-testid="lesson-complete-action"');
        expect(lesson).toContain('const focusedStepId = ref(-1)');
        expect(lesson).toContain('data-testid="lesson-item-panel"');
        expect(lesson).not.toContain('data-testid="lesson-objectives"');
    });
});
