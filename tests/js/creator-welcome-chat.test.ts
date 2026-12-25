import { flushPromises, mount } from '@vue/test-utils';
import axios from 'axios';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import CreatorWelcomeChat from '@/components/onboarding/CreatorWelcomeChat.vue';

vi.mock('axios', () => ({
    default: {
        post: vi.fn(),
    },
}));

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
        expect(
            wrapper.get('[data-testid="creator-selected-reply"]').text(),
        ).toContain('Start studying');
        // The reply bubble holds briefly before the reveal transition starts.
        expect(wrapper.emitted('finish')).toBeUndefined();

        vi.advanceTimersByTime(400);
        await wrapper.vm.$nextTick();
        expect(wrapper.emitted('finish')).toEqual([
            [
                {
                    destination: '/study',
                    destinationLabel: 'Start studying',
                },
            ],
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

    it('lets sectionless students choose self-study and shows only Dashboard and Study in the tour', async () => {
        const wrapper = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Maya Santos',
                dailyMinutes: 10,
                hasSection: false,
            },
        });

        vi.advanceTimersByTime(15000);
        await wrapper.vm.$nextTick();

        expect(
            wrapper.find('[data-testid="creator-section-question"]').exists(),
        ).toBe(true);
        expect(
            wrapper.find('[data-testid="creator-section-yes"]').exists(),
        ).toBe(true);
        expect(
            wrapper.find('[data-testid="creator-section-no"]').exists(),
        ).toBe(true);

        await wrapper
            .get('[data-testid="creator-section-no"]')
            .trigger('click');
        // Typing indicator briefly plays before Soren's self-study reply lands.
        expect(
            wrapper.find('[data-testid="creator-typing-bubble"]').exists(),
        ).toBe(true);
        vi.advanceTimersByTime(400);
        await wrapper.vm.$nextTick();

        expect(
            wrapper.find('[data-testid="creator-self-study-bubble"]').exists(),
        ).toBe(true);

        // Start 2-step self-study tour: Dashboard -> Study (personalized with first name)
        await wrapper
            .get('[data-testid="creator-start-tour"]')
            .trigger('click');
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('Good to see you, Maya');
        expect(wrapper.text()).toContain('1 of 2');

        await wrapper.get('[data-testid="creator-tour-next"]').trigger('click');
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('Study');
        expect(wrapper.text()).toContain('2 of 2');
        expect(
            wrapper.get('[data-testid="creator-tour-next"]').text(),
        ).toContain('Done');

        // Destination chooser only shows Start studying and Dashboard
        await wrapper.get('[data-testid="creator-tour-next"]').trigger('click');
        vi.advanceTimersByTime(2500);
        await wrapper.vm.$nextTick();

        expect(
            wrapper.find('[data-testid="creator-dest-study"]').exists(),
        ).toBe(true);
        expect(
            wrapper.find('[data-testid="creator-dest-dashboard"]').exists(),
        ).toBe(true);
        expect(
            wrapper.find('[data-testid="creator-dest-activities"]').exists(),
        ).toBe(false);
        expect(
            wrapper.find('[data-testid="creator-dest-grades"]').exists(),
        ).toBe(false);
    });

    it('lets sectionless students enter a section code inline and unlocks the full 5-step tour', async () => {
        vi.mocked(axios.post).mockResolvedValueOnce({
            data: {
                valid: true,
                section: { id: 7, name: 'Drinks', already_joined: false },
            },
        });

        const wrapper = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Leo Cruz',
                dailyMinutes: 10,
                hasSection: false,
            },
        });

        vi.advanceTimersByTime(15000);
        await wrapper.vm.$nextTick();

        await wrapper
            .get('[data-testid="creator-section-yes"]')
            .trigger('click');
        vi.advanceTimersByTime(400);
        await wrapper.vm.$nextTick();

        const input = wrapper.get('[data-testid="creator-section-code-input"]');
        await input.setValue('epf8syse');
        await input.trigger('input');
        expect((input.element as HTMLInputElement).value).toBe('EPF8-SYSE');

        await wrapper.find('form').trigger('submit');
        await flushPromises();
        vi.advanceTimersByTime(400);
        await wrapper.vm.$nextTick();

        expect(axios.post).toHaveBeenCalledWith('/sections/join-by-code', {
            code: 'EPF8SYSE',
        });
        expect(wrapper.emitted('section-joined')).toEqual([
            [{ id: 7, name: 'Drinks', already_joined: false }],
        ]);
        expect(
            wrapper
                .find('[data-testid="creator-section-joined-bubble"]')
                .text(),
        ).toContain('Drinks');

        // Full 5-step tour is now unlocked and personalized with student name + joined section
        await wrapper
            .get('[data-testid="creator-start-tour"]')
            .trigger('click');
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('1 of 5');
        expect(wrapper.text()).toContain('Leo’s learning path');

        await wrapper.get('[data-testid="creator-tour-next"]').trigger('click');
        vi.advanceTimersByTime(700);
        await wrapper.vm.$nextTick();
        expect(wrapper.text()).toContain('Activity Hub · Drinks');
    });

    it('auto-submits when an 8-character code is pasted and supports startAtTour mode', async () => {
        vi.mocked(axios.post).mockResolvedValueOnce({
            data: {
                valid: true,
                section: { id: 7, name: 'Drinks', already_joined: false },
            },
        });

        const wrapper = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Sam Rivera',
                dailyMinutes: 10,
                hasSection: false,
            },
        });

        vi.advanceTimersByTime(15000);
        await wrapper.vm.$nextTick();

        await wrapper
            .get('[data-testid="creator-section-yes"]')
            .trigger('click');
        vi.advanceTimersByTime(400);
        await wrapper.vm.$nextTick();

        const input = wrapper.get('[data-testid="creator-section-code-input"]');
        await input.trigger('paste', {
            clipboardData: { getData: () => 'EPF8-SYSE' },
        });
        await flushPromises();

        expect(axios.post).toHaveBeenCalledWith('/sections/join-by-code', {
            code: 'EPF8SYSE',
        });

        const directTour = mount(CreatorWelcomeChat, {
            props: {
                open: true,
                userName: 'Sam Rivera',
                selectedSubjects: ['Python', 'Web'],
                hasSection: true,
                sectionName: 'Drinks',
                startAtTour: true,
            },
        });
        vi.advanceTimersByTime(700);
        await directTour.vm.$nextTick();
        expect(
            directTour.find('[data-testid="creator-tour-preview"]').exists(),
        ).toBe(true);
        expect(directTour.text()).toContain('you picked');
        expect(directTour.text()).toContain('Python');
        expect(directTour.text()).toContain('Web');
        expect(directTour.text()).toContain('Sam’s learning path');
        expect(directTour.text()).toContain('Focus: Python · Web');
    });
});
