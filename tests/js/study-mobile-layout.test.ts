import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const studyPage = (name: string): string =>
    readFileSync(
        join(process.cwd(), `resources/js/pages/Study/${name}.vue`),
        'utf8',
    );

describe('study mobile layout', () => {
    it.each(['Index', 'Show', 'Session', 'Practice'])(
        '%s uses the shared student page shell',
        (page) => {
            const source = studyPage(page);

            expect(source).toContain('student-ui mobile-ui-page');
            expect(source).toContain('p-3 sm:p-6 md:p-8');
            expect(source).toContain('mx-auto w-full');
        },
    );

    it('uses the same surface cards as the rest of the student pages', () => {
        for (const page of ['Index', 'Show', 'Session', 'Practice']) {
            expect(studyPage(page)).toContain('surface-card');
        }
    });

    it('uses the shared mobile heading and hides repeated stats on phones', () => {
        const index = studyPage('Index');
        const show = studyPage('Show');

        for (const source of [index, show]) {
            expect(source).toContain('mobile-dashboard-kicker');
            expect(source).toContain('mobile-dashboard-title');
            expect(source).toContain('md:hidden');
        }

        expect(index).toContain('hidden grid-cols-2');
        expect(index).toContain('lg:grid-cols-4');
        expect(show).toContain('hidden grid-cols-3');
        expect(show).toContain('v-if="props.practice_count > 0"');
        expect(index).toContain('hidden flex-col justify-between');
        expect(index).toContain('mascot="library"');
        expect(index).toContain('flex min-w-0 flex-1 items-center gap-2');
    });

    it('shows the study fox in both headings and aligns deck actions right', () => {
        const index = studyPage('Index');

        expect(index.match(/mascot="library"/g)).toHaveLength(2);
        expect(index).toContain(
            'mt-auto flex flex-wrap items-center justify-end gap-2 pt-1',
        );
    });

    it('keeps practice results compact on phones', () => {
        const practice = studyPage('Practice');

        expect(practice).not.toContain('grid w-full max-w-md grid-cols-3');
        expect(practice).toContain('grid grid-cols-2 gap-2 sm:flex');
        expect(practice).toContain('aria-label="Practice navigation"');
        expect(practice).toContain('min-h-11 w-full');
    });

    it('keeps one lesson link on the deck page instead of a repeated CTA', () => {
        const show = studyPage('Show');

        expect(show).not.toContain('Read the lesson first');
        expect(show).toContain("pathAction.kind !== 'lesson'");
        expect(show).toContain('View lesson');
    });

    it('drops the inactive deck action on small phones', () => {
        const show = studyPage('Show');

        expect(show).toContain("'max-sm:hidden':");
        expect(show.replace(/\s+/g, ' ')).toContain(
            'queueSize === 0 && !props.active_session_id',
        );
        expect(show).toContain('min-h-11 w-full');
    });

    it('opens a fresh review or practice at the top of the page', () => {
        const show = studyPage('Show');

        expect(show).toContain('router.post(studyStart(props.deck.id).url);');
        expect(show).toContain(
            'router.post(studyPracticeStart(props.deck.id).url);',
        );
    });

    it('shows a calm empty forecast and starts the next deck action directly', () => {
        const index = studyPage('Index');
        const normalizedIndex = index.replace(/\s+/g, ' ');

        expect(index).toContain('No reviews scheduled yet');
        expect(index).toContain('v-if="hasForecastReviews"');
        expect(index).toContain('v-if="day.count > 0"');
        expect(normalizedIndex).toContain('studyLearnStart(deck.id).url');
        expect(normalizedIndex).toContain('studyStart(deck.id).url');
        expect(index).toContain('studySession(deck.active_session_id).url');
        expect(index).toContain('Overview');
    });

    it('keeps the empty catalog focused and preserves filtered search recovery', () => {
        const index = studyPage('Index');

        expect(index).toContain(
            'const hasDecks = computed(() => props.decks.length > 0);',
        );
        expect(index.match(/v-if="hasDecks"/g)).toHaveLength(4);
        expect(index).toContain('v-if="hasDecks || isFiltered"');
        expect(index).toContain('No study decks available yet');
        expect(index).toContain(
            'When your instructor shares a study deck with your section, it will appear here.',
        );
        expect(index).toContain('Clear filters');
    });

    it('keeps review and practice controls finger-sized on phones', () => {
        const session = studyPage('Session');
        const practice = studyPage('Practice');

        expect(session).toContain('min-h-14');
        expect(session).toContain('sm:min-h-[20rem]');
        expect(practice).toContain('min-h-12');
        expect(practice).toContain('min-h-11');
    });

    it('prioritizes learning unseen cards before opening a review queue', () => {
        const show = studyPage('Show');
        const activeReview = show.indexOf('if (props.active_session_id)');
        const firstPass = show.indexOf(
            'if (props.active_learn_session_id || props.counts.total_new > 0)',
        );
        const dueReview = show.indexOf('if (queueSize.value > 0)');

        expect(activeReview).toBeGreaterThanOrEqual(0);
        expect(firstPass).toBeGreaterThan(activeReview);
        expect(dueReview).toBeGreaterThan(firstPass);
    });

    it('shows the lesson action on the deck overview only when authorized', () => {
        const show = studyPage('Show');
        const session = studyPage('Session');

        // No inline lesson notes / reader: the lesson lives on the lesson page
        expect(show).not.toContain('lessonReaderOpen');
        expect(show).not.toContain('data-testid="study-lesson-reader"');
        expect(show).not.toContain('v-html="lessonNotes"');

        // Both responsive headers offer the authorized source lesson.
        expect(show.match(/data-testid="study-open-lesson"/g)).toHaveLength(2);
        expect(show.match(/View lesson/g)).toHaveLength(2);
        expect(show).not.toContain('Open lesson');
        expect(show).toContain('!!props.deck.source?.url');
        expect(show).toContain(
            "props.deck.source?.kind === 'lesson' && props.deck.source.url",
        );
        expect(show).not.toContain('@click="openLessonReader"');
        expect(session).not.toContain('study-session-source-lesson');
        expect(session).not.toContain('source_lesson_url');
    });

    it('gates Explain with Echo behind reveal/results and preserves a11y attributes', () => {
        const session = studyPage('Session');
        const practice = studyPage('Practice');

        expect(session).toContain('Explain with Echo');
        expect(session).toContain("event.key === 'Escape'");
        expect(session).toContain('role="progressbar"');
        expect(session).toContain('motion-reduce:transition-none');
        expect(practice).toContain('Explain with Echo');
        expect(practice).toContain('role="progressbar"');
        expect(practice).toContain('motion-reduce:transition-none');
    });
});
