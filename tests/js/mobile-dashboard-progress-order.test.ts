import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import MobileDashboard from '@/components/dashboard/MobileDashboard.vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: defineComponent({
        props: { href: { type: String, default: '#' } },
        setup(props, { slots }) {
            return () => h('a', { href: props.href }, slots.default?.());
        },
    }),
    router: { visit: vi.fn() },
    usePage: () => ({ props: {} }),
}));

const baseProps = {
    userName: 'Alex',
    userStats: {
        totalXP: 120,
        level: 3,
        currentXP: 120,
        maxXPForLevel: 300,
        rank: 'Bronze',
        rankNumber: 1,
        totalPlayers: 10,
        achievements: 2,
        points: 50,
        streak: 5,
        longestStreak: 5,
        joinedAt: '2025-01-01',
    },
    timeBasedGreeting: 'Good morning',
    greetingTheme: 'dawn',
    isRefreshing: false,
    todayTasks: [],
    claimXp: {
        canClaim: false,
        amount: 1,
        nextClaimAt: null,
    },
    sectionLeaderboards: [],
    leaderboardExpanded: false,
};

const mountDashboard = (
    announcements: any[],
    overrides: Record<string, unknown> = {},
) =>
    mount(MobileDashboard, {
        props: {
            ...baseProps,
            announcements,
            ...overrides,
        } as any,
        global: {
            stubs: {
                ClaimXpButton: true,
                CurtainWipeOverlay: true,
                FoxCompanion: true,
                ImprovedLeaderboard: true,
                LevelProgressCard: true,
                StreakCard: true,
                StreakHeatmap: true,
                TodayPanel: true,
            },
        },
    });

const directClasses = (wrapper: ReturnType<typeof mountDashboard>) =>
    Array.from(
        wrapper.find('.mobile-dashboard-composition').element.children,
    ).map((child) => child.className);

const indexOfClass = (
    wrapper: ReturnType<typeof mountDashboard>,
    className: string,
) =>
    directClasses(wrapper).findIndex((classes) =>
        classes.split(/\s+/).includes(className),
    );

const announcement = {
    id: 42,
    title: 'Midterm Lab Reminder',
    description: 'Bring your school IDs and lab coats.',
};

describe('mobile dashboard progress placement', () => {
    it('renders the XP block immediately below an open announcement', () => {
        const wrapper = mountDashboard([announcement]);
        const announcementIndex = indexOfClass(
            wrapper,
            'mobile-dashboard-announcement',
        );

        expect(announcementIndex).toBeGreaterThan(-1);
        expect(indexOfClass(wrapper, 'mobile-dashboard-reward-grid')).toBe(-1);
        expect(indexOfClass(wrapper, 'mobile-dashboard-progress-band')).toBe(
            announcementIndex + 1,
        );
        expect(indexOfClass(wrapper, 'mobile-dashboard-progress-details')).toBe(
            announcementIndex + 2,
        );
    });

    it('moves the XP block directly under the greeting after dismissal', async () => {
        const wrapper = mountDashboard([announcement]);

        await wrapper
            .find('[aria-label="Dismiss announcement"]')
            .trigger('click');
        expect(wrapper.emitted('closeAnnouncement')?.[0]).toEqual([42]);

        await wrapper.setProps({ announcements: [] });

        expect(indexOfClass(wrapper, 'mobile-dashboard-announcement')).toBe(-1);
        expect(indexOfClass(wrapper, 'mobile-dashboard-greeting')).toBe(0);
        expect(indexOfClass(wrapper, 'mobile-dashboard-reward-grid')).toBe(-1);
        expect(indexOfClass(wrapper, 'mobile-dashboard-progress-band')).toBe(1);
        expect(indexOfClass(wrapper, 'mobile-dashboard-progress-details')).toBe(
            2,
        );
    });

    it('keeps the claim card in the band only while a reward is available', () => {
        const claimed = mountDashboard([]);
        expect(claimed.find('.mobile-dashboard-reward-grid').exists()).toBe(
            false,
        );

        const available = mountDashboard([], {
            claimXp: { ...baseProps.claimXp, canClaim: true },
        });
        expect(available.find('.mobile-dashboard-reward-grid').exists()).toBe(
            true,
        );
    });

    it('shows streak beside season and drops the duplicated level band', () => {
        const wrapper = mountDashboard([]);
        const band = wrapper.find('.mobile-dashboard-progress-band');

        expect(
            band.find('.mobile-dashboard-progress-band__streak').exists(),
        ).toBe(true);
        expect(
            band.find('.mobile-dashboard-progress-band__season').exists(),
        ).toBe(true);
        expect(
            band.find('.mobile-dashboard-progress-band__level').exists(),
        ).toBe(false);
        expect(wrapper.text()).not.toContain('Level progress');
        expect(wrapper.text()).toContain('Season progress');
    });
});
