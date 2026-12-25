import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { beforeEach, describe, expect, it } from 'vitest';
import {
    consumeDestinationReveal,
    DESTINATION_REVEAL_STORAGE_KEY,
    markDestinationReveal,
} from '@/lib/destinationReveal';

const read = (rel: string) => readFileSync(join(process.cwd(), rel), 'utf8');

describe('destination reveal', () => {
    beforeEach(() => {
        window.sessionStorage.clear();
    });

    it('marks the pending reveal and consumes it only once', () => {
        expect(consumeDestinationReveal()).toBe(false);

        markDestinationReveal();
        expect(
            window.sessionStorage.getItem(DESTINATION_REVEAL_STORAGE_KEY),
        ).toBe('1');

        expect(consumeDestinationReveal()).toBe(true);
        expect(consumeDestinationReveal()).toBe(false);
    });

    it('shows the curtain loader and layout content reveal for every chat destination', () => {
        const dashboard = read('resources/js/pages/Dashboard.vue');
        expect(dashboard).toContain('markDestinationReveal()');
        expect(dashboard).toContain(
            'showLoader(`Opening ${destinationLabel}...`)',
        );
        expect(dashboard).toContain('hideLoaderWhenReady()');

        const layout = read('resources/js/layouts/app/AppSidebarLayout.vue');
        expect(layout).toContain('consumeDestinationReveal()');
        expect(layout).toContain('isRevealingDestination');
        expect(layout).toContain(
            "'destination-reveal': isRevealingDestination",
        );
        expect(layout).toContain('destination-reveal-in');
        expect(layout).toContain('prefers-reduced-motion');

        // Every page the creator chat can send a student to shares AppLayout,
        // so the content reveal plays on all of them, not just Dashboard.
        for (const page of [
            'Study/Index.vue',
            'Activities/Index.vue',
            'Calendar.vue',
            'Library/Index.vue',
            'Grades.vue',
            'Dashboard.vue',
        ]) {
            expect(read(`resources/js/pages/${page}`), page).toContain(
                'AppLayout',
            );
        }
    });
});
