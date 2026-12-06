import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const courseOverview = readFileSync(
    join(process.cwd(), 'resources/js/pages/Courses/Show.vue'),
    'utf8',
);

describe('course overview navigation', () => {
    it('avoids repeating the course continue action in its resume module', () => {
        expect(courseOverview).toContain(
            'const isPrimaryContinueModule = (module: Module): boolean =>',
        );
        expect(courseOverview).toContain(
            'v-if="!isPrimaryContinueModule(mod)"',
        );
    });

    it('keeps module-specific actions for other modules', () => {
        expect(courseOverview).toContain("'Continue'");
        expect(courseOverview).toContain("'Start'");
        expect(courseOverview).toContain('All done');
    });

    it('offers learn and practice modes on the course page', () => {
        expect(courseOverview).toContain('role="tablist"');
        expect(courseOverview).toContain("mode = 'practice'");
        expect(courseOverview).toContain('startPractice(deck.id)');
    });
});
