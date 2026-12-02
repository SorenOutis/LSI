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

    it('drops the inactive deck action on small phones', () => {
        const show = studyPage('Show');

        expect(show).toContain("'max-sm:hidden':");
        expect(show).toContain('queueSize === 0 && !props.active_session_id');
        expect(show).toContain('min-h-11 w-full');
    });

    it('opens a fresh review or practice at the top of the page', () => {
        const show = studyPage('Show');

        expect(show).toContain('router.post(studyStart(props.deck.id).url);');
        expect(show).toContain(
            'router.post(studyPracticeStart(props.deck.id).url);',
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
