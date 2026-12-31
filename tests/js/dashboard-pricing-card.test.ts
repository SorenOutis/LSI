import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import DashboardPricingCard from '@/components/dashboard/DashboardPricingCard.vue';
import type { DashboardPricingData } from '@/components/dashboard/DashboardPricingCard.vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: defineComponent({
        props: { href: { type: String, default: '#' } },
        setup(props, { slots }) {
            return () => h('a', { href: props.href }, slots.default?.());
        },
    }),
    usePage: () => ({
        props: {
            auth: {
                user: {
                    name: 'E2E Student',
                    public_id: 'abc113d',
                    created_at: '2026-12-01T00:00:00Z',
                },
            },
        },
    }),
}));

const basePricing: DashboardPricingData = {
    hasPaidCourseAccess: false,
    isSectionStudent: true,
    courseAccessPricePhp: 499,
    courseAccessPriceLabel: '₱499',
    certificateReleasePricePhp: 199,
    certificateReleasePriceLabel: '₱199',
    sectionCertificatePaymentRequired: true,
    checkoutUrl: '/checkout',
    joinSectionUrl: '/settings/profile',
    stripeEnabled: false,
    latestReceipt: null,
};

describe('DashboardPricingCard locked preview state', () => {
    it('shows the locked overlay badge, muted styling, LOCKED status, and emits open-paywall on click', async () => {
        const wrapper = mount(DashboardPricingCard, {
            props: {
                pricing: { ...basePricing, hasPaidCourseAccess: false },
                sectionName: 'E2E BSIT 3A',
            },
        });

        const metalCard = wrapper.find('[data-testid="dashboard-metal-card"]');
        expect(metalCard.exists()).toBe(true);
        expect(metalCard.classes()).toContain('lsi-metal-card--locked');
        expect(metalCard.text()).toContain('LOCKED');
        expect(metalCard.find('.lsi-metal-sheen').exists()).toBe(false);

        const lockedBadge = wrapper.find(
            '[data-testid="dashboard-card-locked-badge"]',
        );
        expect(lockedBadge.exists()).toBe(true);
        expect(lockedBadge.text()).toContain('Not yet unlocked');

        await metalCard.trigger('click');
        expect(wrapper.emitted('open-paywall')).toHaveLength(1);
    });

    it('renders the unlocked metallic sheen and UNLOCKED status without the locked overlay', () => {
        const wrapper = mount(DashboardPricingCard, {
            props: {
                pricing: { ...basePricing, hasPaidCourseAccess: true },
                sectionName: 'E2E BSIT 3A',
            },
        });

        const metalCard = wrapper.find('[data-testid="dashboard-metal-card"]');
        expect(metalCard.exists()).toBe(true);
        expect(metalCard.classes()).not.toContain('lsi-metal-card--locked');
        expect(metalCard.text()).toContain('UNLOCKED');
        expect(metalCard.find('.lsi-metal-sheen').exists()).toBe(true);
        expect(
            wrapper
                .find('[data-testid="dashboard-card-locked-badge"]')
                .exists(),
        ).toBe(false);
    });

    it('flips to the enhanced obsidian back card with 4 perk tiles, Locked pill, and emits open-paywall on click', async () => {
        const wrapper = mount(DashboardPricingCard, {
            props: {
                pricing: { ...basePricing, hasPaidCourseAccess: false },
                sectionName: 'E2E BSIT 3A',
            },
        });

        await wrapper
            .find('[data-testid="dashboard-card-next"]')
            .trigger('click');

        const backCard = wrapper.find('[data-testid="dashboard-perks-card"]');
        expect(backCard.exists()).toBe(true);
        expect(backCard.classes()).toContain('lsi-perks-card');
        expect(backCard.text()).toContain("What's Included");
        expect(backCard.text()).toContain('Locked');
        expect(backCard.text()).toContain('All Modules 2+');
        expect(backCard.text()).toContain('Future courses');
        expect(backCard.text()).toContain('PRO badge');
        expect(backCard.text()).toContain('Verified certs');
        expect(backCard.text()).toContain('No recurring fees');

        await backCard.trigger('click');
        expect(wrapper.emitted('open-paywall')).toHaveLength(1);
    });
});
