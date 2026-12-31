import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import CoursePaywallModal from '@/components/courses/CoursePaywallModal.vue';
import type { CoursePaywallState } from '@/components/courses/CoursePaywallModal.vue';

vi.mock('@inertiajs/vue3', () => ({
    router: { post: vi.fn(), reload: vi.fn() },
    usePage: () => ({
        props: {
            auth: {
                user: {
                    name: 'E2E Student',
                    public_id: 'abc113d',
                },
            },
        },
    }),
}));

const paywall: CoursePaywallState = {
    locked: true,
    isGuest: false,
    hasPaidAccess: false,
    freeModulesCount: 1,
    lockedModulesCount: 3,
    priceLabel: '₱499',
    certificateReleasePriceLabel: '₱199',
    sectionCertificatePaymentRequired: true,
    checkoutUrl: '/checkout',
    joinSectionUrl: '/sections/join',
    stripeEnabled: true,
};

describe('CoursePaywallModal flippable LSI Pro Pass card', () => {
    it('renders the front card with holder name, LSI PRO badge, and price', () => {
        const wrapper = mount(CoursePaywallModal, {
            props: {
                open: true,
                paywall,
                courseName: 'E2E Web Foundations',
            },
        });

        const front = wrapper.find('[data-testid="paywall-card-front"]');
        expect(front.exists()).toBe(true);
        expect(front.text()).toContain('E2E STUDENT');
        expect(front.text()).toContain('PRO');
        expect(front.text()).toContain('₱499');
        expect(wrapper.find('[data-testid="paywall-card-back"]').exists()).toBe(
            false,
        );
    });

    it('flips between front and obsidian perks back when clicking the flip button', async () => {
        const wrapper = mount(CoursePaywallModal, {
            props: {
                open: true,
                paywall,
                courseName: 'E2E Web Foundations',
            },
        });

        const flipBtn = wrapper.find('[data-testid="paywall-card-flip-btn"]');
        expect(flipBtn.text()).toContain('View included perks');

        await flipBtn.trigger('click');

        const back = wrapper.find('[data-testid="paywall-card-back"]');
        expect(back.exists()).toBe(true);
        expect(back.text()).toContain("What's Included");
        expect(back.text()).toContain('All Modules 2+');
        expect(back.text()).toContain('Future courses');
        expect(back.text()).toContain('PRO badge');
        expect(back.text()).toContain('Verified certs');
        expect(flipBtn.text()).toContain('View pass front');

        await flipBtn.trigger('click');
        expect(
            wrapper.find('[data-testid="paywall-card-front"]').exists(),
        ).toBe(true);
    });

    it('updates the front card to INCLUDED FREE on the Join Section tab', async () => {
        const wrapper = mount(CoursePaywallModal, {
            props: {
                open: true,
                paywall,
                courseName: 'E2E Web Foundations',
            },
        });

        await wrapper
            .find('[data-testid="paywall-tab-section"]')
            .trigger('click');

        const front = wrapper.find('[data-testid="paywall-card-front"]');
        expect(front.text()).toContain('SECTION');
        expect(front.text()).toContain('INCLUDED FREE');
    });
});
