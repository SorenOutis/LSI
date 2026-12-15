import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import CreatorWelcomeChat from '@/components/onboarding/CreatorWelcomeChat.vue';

describe('CreatorWelcomeChat', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('types messages line by line with a typing indicator and fresh creator copy', async () => {
        const wrapper = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Ortiz Cruz',
                dailyMinutes: 10,
            },
        });

        // Initially shows "is typing…" and the typing bubble before message 1 arrives.
        expect(
            wrapper.find('[data-testid="creator-typing-bubble"]').exists(),
        ).toBe(true);
        expect(wrapper.text()).toContain('is typing…');
        expect(wrapper.text()).not.toContain('hey Ortiz');

        // After first typing beat, bubble 1 appears.
        vi.advanceTimersByTime(1150);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('hey Ortiz, welcome to LSIv2');

        // Advance through the full typing sequence.
        vi.advanceTimersByTime(15000);
        await wrapper.vm.$nextTick();

        expect(
            wrapper.find('[data-testid="creator-typing-bubble"]').exists(),
        ).toBe(false);
        expect(wrapper.text()).toContain(
            'i’m soren. you’re already on the new version',
        );
        expect(wrapper.text()).toContain('thanks for being here');
        expect(wrapper.text()).not.toContain('because');
        expect(wrapper.text()).not.toContain('—');
        expect(wrapper.text()).toContain('10 mins');
        expect(wrapper.text()).toContain('active recall');
        expect(wrapper.text()).toContain('certificate');
        expect(wrapper.text()).toContain('Tap anywhere to start');
    });

    it('fast-forwards typing on first tap, then emits finish on the next tap', async () => {
        const wrapper = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Test Student',
                dailyMinutes: 20,
            },
        });

        // Wait past the brief entrance guard while still typing.
        vi.advanceTimersByTime(400);
        await wrapper.vm.$nextTick();

        // First tap reveals all bubbles without dismissing yet.
        await wrapper
            .get('[data-testid="creator-welcome-chat"]')
            .trigger('click');
        expect(wrapper.emitted('finish')).toBeUndefined();
        expect(wrapper.text()).toContain('Tap anywhere to start');

        // Second tap dismisses cleanly.
        await wrapper
            .get('[data-testid="creator-welcome-chat"]')
            .trigger('click');
        expect(wrapper.emitted('finish')).toHaveLength(1);
    });

    it('toggles sound mute without dismissing the overlay', async () => {
        const wrapper = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Maya Santos',
                dailyMinutes: 10,
            },
        });

        vi.advanceTimersByTime(15000);
        await wrapper.vm.$nextTick();

        const toggle = wrapper.get('[data-testid="creator-sound-toggle"]');
        expect(toggle.attributes('aria-pressed')).toBe('true');

        await toggle.trigger('click');
        expect(toggle.attributes('aria-pressed')).toBe('false');
        expect(wrapper.emitted('finish')).toBeUndefined();
    });
});
