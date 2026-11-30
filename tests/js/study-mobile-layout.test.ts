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

    it('keeps the hub and deck stats in one compact row on phones', () => {
        for (const page of ['Index', 'Show']) {
            const source = studyPage(page);

            expect(source).toContain('grid grid-cols-3');
            expect(source).toContain('text-[11px]');
        }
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
});
