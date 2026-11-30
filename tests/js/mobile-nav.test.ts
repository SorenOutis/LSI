import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

const mobileNavSource = (): string =>
    readFileSync(
        join(process.cwd(), 'resources/js/components/MobileNav.vue'),
        'utf8',
    );

describe('mobile navigation', () => {
    it('keeps every student destination available', () => {
        const source = mobileNavSource();

        const labels = [...source.matchAll(/label: '([^']+)'/g)].map(
            (match) => match[1],
        );

        expect(labels).toEqual([
            'Home',
            'Activity Hub',
            'Study',
            'Chats',
            'Calendar',
            'Assignments',
            'Courses',
            'Library',
            'Grades',
            'Games',
        ]);

        expect(source).toContain("href: '/activities'");
        expect(source).toContain("studentPageKey: 'exams'");
    });

    it('shows four primary destinations plus a More button', () => {
        const source = mobileNavSource();

        expect(source).toContain('const primaryItems');
        expect(source).toContain('el?.$el instanceof HTMLElement');
        expect(source).toContain('const overflowItems');
        expect(source).toContain('slice(0, 4)');
        expect(source).toContain('activePrimaryIndex.value === -1');
        expect(source).toContain('v-if="hasOverflow"');
        expect(source).toContain('More');
        expect(source).toContain('Ellipsis');
    });

    it('opens every page in a sheet and closes it on navigation', () => {
        const source = mobileNavSource();

        expect(source).toContain('v-model:open="showMore"');
        expect(source).toContain('side="bottom"');
        expect(source).toContain('aria-controls="mobile-more-navigation"');
        expect(source).toContain(':aria-expanded="showMore"');
        expect(source).toContain('v-for="item in navItems"');
        expect(source).toContain('watch(');
        expect(source).toContain('() => page.url');
        expect(source).toContain('showMore.value = false');
    });

    it('keeps long labels inside their slot so items never overlap', () => {
        const source = mobileNavSource();

        // Equal slots + a hard truncation guard: no label can paint outside
        // its share of the bar, however many items are enabled.
        expect(source).toContain('flex-1 basis-0');
        expect(source).toContain('truncate');

        // Crowded bars fall back to short labels at a tighter type scale.
        expect(source).toContain('isCompact');
        expect(source).toContain("shortLabel: 'Agenda'");
        expect(source).toContain("shortLabel: 'Tasks'");

        // Full names stay available to screen readers and tooltips.
        expect(source).toContain(':aria-label="item.label"');
    });

    it('respects page controls while letting admins see every destination', () => {
        const source = mobileNavSource();

        expect(source).toContain('studentPageControls');
        expect(source).toContain("mode !== 'disabled'");
        expect(source).toContain('is_admin');
        expect(source).toContain('is_super_admin');
    });

    it('reserves room for the fixed bar plus the device safe area', () => {
        const source = readFileSync(
            join(
                process.cwd(),
                'resources/js/layouts/app/AppSidebarLayout.vue',
            ),
            'utf8',
        );

        expect(source).toContain('safe-area-inset-bottom');
        expect(source).toContain('md:pb-0');
    });

    it('keeps the chats workspace compact on small screens', () => {
        const source = readFileSync(
            join(process.cwd(), 'resources/js/pages/Chats.vue'),
            'utf8',
        );

        expect(source).toContain('100dvh');
        expect(source).toContain('isMobileHistoryOpen');
        expect(source).toContain('min-h-0');
        expect(source).not.toContain('min-h-[480px]');
    });
});
