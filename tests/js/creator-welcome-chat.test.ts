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

    it('types intro messages line by line and waits for student to trigger the tour', async () => {
        const wrapper = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Ortiz Cruz',
                dailyMinutes: 10,
            },
        });

        expect(
            wrapper.find('[data-testid="creator-typing-bubble"]').exists(),
        ).toBe(true);
        expect(wrapper.text()).toContain('is typing…');
        expect(wrapper.text()).not.toContain('hey Ortiz');

        vi.advanceTimersByTime(1100);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('hey Ortiz, welcome to LSIv2');

        vi.advanceTimersByTime(15000);
        await wrapper.vm.$nextTick();

        expect(
            wrapper.find('[data-testid="creator-typing-bubble"]').exists(),
        ).toBe(false);
        expect(wrapper.text()).toContain(
            'i’m soren. you’re already on the new version',
        );
        expect(wrapper.text()).toContain('10 mins');
        expect(wrapper.text()).toContain('active recall');
        expect(wrapper.text()).toContain('certificate');
        expect(wrapper.text()).not.toContain('because');
        expect(wrapper.text()).not.toContain('—');

        // Preview stage stays closed until the student triggers the tour.
        expect(
            wrapper.find('[data-testid="creator-tour-preview"]').exists(),
        ).toBe(false);
        expect(
            wrapper.find('[data-testid="creator-start-tour"]').exists(),
        ).toBe(true);
    });

    it('runs the 5-step split-screen tour and redirects to the chosen destination', async () => {
        const wrapper = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Test Student',
                dailyMinutes: 20,
            },
        });

        // Fast-forward intro typing on surface tap.
        vi.advanceTimersByTime(400);
        await wrapper.vm.$nextTick();
        await wrapper
            .get('[data-testid="creator-welcome-chat"]')
            .trigger('click');

        // Trigger the guided tour.
        await wrapper
            .get('[data-testid="creator-start-tour"]')
            .trigger('click');
        expect(
            wrapper.find('[data-testid="creator-tour-preview"]').exists(),
        ).toBe(true);

        // Step 1: Study
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('first up is');
        expect(wrapper.text()).toContain('Study');
        expect(wrapper.text()).toContain('1 of 5');

        // Step 2: Activity Hub
        await wrapper.get('[data-testid="creator-tour-next"]').trigger('click');
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('Activity Hub');
        expect(wrapper.text()).toContain('2 of 5');

        // Step 3: Calendar
        await wrapper.get('[data-testid="creator-tour-next"]').trigger('click');
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('Calendar');
        expect(wrapper.text()).toContain('3 of 5');

        // Step 4: Library Hub
        await wrapper.get('[data-testid="creator-tour-next"]').trigger('click');
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('Library Hub');
        expect(wrapper.text()).toContain('4 of 5');

        // Step 5: Grades
        await wrapper.get('[data-testid="creator-tour-next"]').trigger('click');
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('Grades');
        expect(wrapper.text()).toContain('5 of 5');
        expect(
            wrapper.get('[data-testid="creator-tour-next"]').text(),
        ).toContain('Done');

        // Finish tour -> closing note + destination picker
        await wrapper.get('[data-testid="creator-tour-next"]').trigger('click');
        vi.advanceTimersByTime(2500);
        await wrapper.vm.$nextTick();

        expect(
            wrapper.find('[data-testid="creator-tour-preview"]').exists(),
        ).toBe(false);
        expect(wrapper.text()).toContain('thanks for being here');
        expect(wrapper.text()).toContain('where do you want to start?');
        expect(wrapper.text()).not.toContain('because');
        expect(wrapper.text()).not.toContain('—');
        expect(
            wrapper.find('[data-testid="creator-destination-picker"]').exists(),
        ).toBe(true);

        // Pick Study destination -> shows outgoing reply bubble, then emits finish with destination.
        await wrapper
            .get('[data-testid="creator-dest-study"]')
            .trigger('click');
        expect(
            wrapper.find('[data-testid="creator-selected-reply"]').exists(),
        ).toBe(true);

        vi.advanceTimersByTime(400);
        await wrapper.vm.$nextTick();
        expect(wrapper.emitted('finish')).toEqual([
            [{ destination: '/study' }],
        ]);
    });

    it('toggles sound mute and lets the student skip directly to dashboard', async () => {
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

        await wrapper.get('[data-testid="creator-skip-tour"]').trigger('click');
        expect(wrapper.emitted('finish')).toEqual([
            [{ destination: '/dashboard' }],
        ]);
    });
});
