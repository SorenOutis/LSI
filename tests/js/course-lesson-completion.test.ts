import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const lesson = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Lesson.vue'),
    'utf8',
);

describe('course lesson completion summary', () => {
    it('avoids duplicate confirmation on completed quiz lessons', () => {
        expect(lesson).toContain('userProgress.completed && !quiz');
        expect(lesson).toMatch(
            /v-if="\s*quizResult &&\s*showResult &&\s*!userProgress\.completed\s*"/,
        );
        expect(lesson).not.toContain('<!-- Already Completed -->');
    });

    it('shows the lesson time estimate only once in the header', () => {
        expect(lesson).not.toContain('md:hidden');
    });

    it('removes the lesson steps card and hands off directly to deck review or practice', () => {
        expect(lesson).not.toContain('data-testid="lesson-steps"');
        expect(lesson).toContain('data-testid="lesson-item-complete"');
        expect(lesson).toContain('data-testid="lesson-deck-quick-actions"');
        expect(lesson).toContain('launchLessonStep');
        expect(lesson).toContain('nextIncompleteItem');
        expect(lesson).not.toContain('data-testid="lesson-items"');
    });

    it('starts practice directly from the practice step', () => {
        expect(lesson).toContain('studyPracticeStart(');
        expect(lesson).toContain('startActivePractice');
    });

    it('opens the check without a card review gate', () => {
        expect(lesson).not.toContain('Open deck');
        expect(lesson).not.toContain(':href="activeItem.deck.url"');
        expect(lesson).toContain('startActiveDeck');
        expect(lesson).toContain('openDeckReview');
        expect(lesson).toContain(
            'studyLearnStart(item.deck.id, { query: { review: 1 } })',
        );
        expect(lesson).toContain('studyPracticeStart(item.deck.id)');
        expect(lesson).toContain('data-testid="deck-review"');
        expect(lesson).toContain('data-testid="deck-answer"');
        expect(lesson).not.toContain('isDeckAnswerLocked');
        expect(lesson).not.toContain('cards to unlock');
        expect(lesson).not.toContain(':aria-describedby');
        expect(lesson).toContain('Review cards');
        const normalized = lesson.replace(/\s+/g, ' ');

        expect(lesson).toContain('data-testid="lesson-reading-continuation"');
        expect(normalized).toContain('>Start the check</template');
        expect(lesson).toContain('Take Test');
    });

    it('opens on reading and hands off to the next step', () => {
        expect(lesson).toContain(
            "props.items.find((item) => item.type === 'reading')?.id",
        );
        expect(lesson).toContain('goToNextStep');
        expect(lesson).toContain('>Next step</template');
        expect(lesson).not.toContain('Continue to the steps');
        expect(lesson).not.toContain('Continue to the quiz');
    });

    it('sends the reader straight from the reading to the check', () => {
        const normalized = lesson.replace(/\s+/g, ' ');

        expect(normalized).toContain(
            'completeReadingStepIfNeeded(() => launchLessonStep(nextStep))',
        );
        expect(lesson).not.toContain('LessonReadingCompleteModal');
        expect(lesson).not.toContain('pendingDeck');
        expect(lesson).not.toContain('showReadingComplete');
    });

    it('keeps step lessons focused on the active step', () => {
        const normalized = lesson.replace(/\s+/g, ' ');

        expect(lesson).toContain('class="w-full min-w-0"');
        expect(
            lesson.match(/v-if="outline.length && !items.length"/g),
        ).toHaveLength(1);
        expect(lesson).not.toContain('Not yet completed');
        expect(lesson).not.toContain('{{ activeItem.deck.title }}');
        expect(lesson).toContain('rows="3"');
        expect(lesson).toContain('text-xs font-medium text-muted-foreground');
        expect(normalized).toContain('new cards to finish this step.');
        expect(normalized).toContain(
            'border-t border-border/50 pt-6 sm:flex-row',
        );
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
