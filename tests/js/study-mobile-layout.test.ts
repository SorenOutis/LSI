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
            expect(source).toContain('w-full');
        },
    );

    it('uses the same surface cards as the rest of the student pages', () => {
        for (const page of ['Index', 'Show', 'Session', 'Practice']) {
            expect(studyPage(page)).toContain('surface-card');
        }
    });

    it('keeps the study hub to one heading and focused hero cards', () => {
        const index = studyPage('Index');
        const show = studyPage('Show');

        expect(index.match(/<h1/g)).toHaveLength(1);
        expect(index).toContain(
            'text-[1.75rem] leading-none font-semibold tracking-tight sm:text-4xl',
        );
        expect(index).toContain('data-tour="study-today"');
        expect(index).toContain('data-testid="study-resume-hero"');
        expect(index).toContain('w-full space-y-6 sm:space-y-8');
        expect(index).toContain('FoxCompanion');
        expect(index.match(/mascot="library"/g)).toHaveLength(1);
        expect(show).toContain('hidden grid-cols-3');
        expect(show).toContain('v-if="props.practice_count > 0"');
    });

    it('keeps the study hub header on the shared student page-header pattern', () => {
        const index = studyPage('Index');
        const normalized = index.replace(/\s+/g, ' ');

        // Same eyebrow, title and right-aligned action as Grades, Library and
        // Activities on phones.
        expect(index).toContain('mobile-dashboard-kicker');
        expect(index).toContain('mobile-dashboard-title');
        expect(normalized).toContain(
            'data-testid="study-certificates-button" class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border border-border/80 bg-card px-3',
        );

        // The actions no longer collapse into a stretched three-up grid that
        // made one cell look like a card and the others like plain links.
        expect(index).not.toContain('grid w-full grid-cols-3');
        expect(normalized).toContain(
            'flex w-full flex-wrap items-center justify-between gap-2',
        );
        expect(normalized).toContain(
            'class="-mt-1 text-[13px] leading-5 text-muted-foreground md:hidden"',
        );
    });

    it('renders structured course cards without the standalone study decks grid', () => {
        const index = studyPage('Index');

        expect(index).toContain('Courses &amp; Learning Paths');
        expect(index).toContain('course.modulesCount');
        expect(index).toContain('course.nextLesson');
        expect(index).not.toContain('data-tour="study-decks"');
    });

    it('does not repeat the Study hub action when the next step returns there', () => {
        const session = studyPage('Session');

        expect(session).toContain('props.summary.next_step?.url !==');
        expect(session).toContain('Study hub');
    });

    it('keeps practice results compact on phones', () => {
        const practice = studyPage('Practice');

        expect(practice).not.toContain('grid w-full max-w-md grid-cols-3');
        expect(practice).toContain(
            'flex w-full flex-col gap-2 sm:flex-row sm:flex-wrap',
        );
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

    it('starts the next deck action directly from today', () => {
        const index = studyPage('Index');
        const normalizedIndex = index.replace(/\s+/g, ' ');

        expect(index).toContain('focusDeck');
        expect(normalizedIndex).toContain('studyLearnStart(focusDeck.id).url');
        expect(normalizedIndex).toContain('studyStart(focusDeck.id).url');
        expect(normalizedIndex).toContain(
            'studySession(focusDeck.active_session_id)',
        );
    });

    it('keeps a calm empty course state when no courses exist', () => {
        const index = studyPage('Index');

        expect(index).toContain(
            'const hasDecks = computed(() => props.decks.length > 0);',
        );
        expect(index).toContain('No courses available yet');
        expect(index.replace(/\s+/g, ' ')).toContain(
            'When your instructor enrolls you in a course, it will appear here.',
        );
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
