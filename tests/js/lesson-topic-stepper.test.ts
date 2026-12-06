import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import LessonTopicStepper from '@/components/lesson/LessonTopicStepper.vue';

const mountStepper = (props: Record<string, unknown> = {}) =>
    mount(LessonTopicStepper, {
        props: {
            current: 2,
            total: 7,
            nextLabel: 'Next: Add binary numbers',
            ...props,
        },
    });

describe('LessonTopicStepper', () => {
    it('puts the topic count above one horizontal row of buttons on phones', () => {
        const wrapper = mountStepper();
        const nav = wrapper.get('[data-testid="lesson-topic-stepper"]');

        expect(nav.classes()).toEqual(
            expect.arrayContaining(['grid', 'grid-cols-2', 'sm:flex']),
        );
        expect(
            wrapper.get('[data-testid="lesson-topic-count"]').classes(),
        ).toEqual(
            expect.arrayContaining(['order-1', 'col-span-2', 'sm:order-2']),
        );
        expect(
            wrapper.get('[data-testid="lesson-topic-prev"]').classes(),
        ).toEqual(expect.arrayContaining(['order-2', 'sm:order-1']));
        expect(
            wrapper.get('[data-testid="lesson-topic-next"]').classes(),
        ).toEqual(expect.arrayContaining(['order-3']));
    });

    it('shortens the next topic label on phones and keeps it on desktop', () => {
        const wrapper = mountStepper();
        const next = wrapper.get('[data-testid="lesson-topic-next"]');
        const mobileLabel = next
            .findAll('span')
            .find((span) => span.classes().includes('sm:hidden'));

        expect(mobileLabel?.text()).toBe('Next');
        expect(next.text()).toContain('Next: Add binary numbers');
    });

    it('keeps the next-step label intact on phones', () => {
        const wrapper = mountStepper({ nextLabel: 'Next step' });
        const next = wrapper.get('[data-testid="lesson-topic-next"]');
        const mobileLabel = next
            .findAll('span')
            .find((span) => span.classes().includes('sm:hidden'));

        expect(mobileLabel?.text()).toBe('Next step');
    });

    it('emits previous and next actions', async () => {
        const wrapper = mountStepper();

        await wrapper.get('[data-testid="lesson-topic-prev"]').trigger('click');
        await wrapper.get('[data-testid="lesson-topic-next"]').trigger('click');

        expect(wrapper.emitted('prev')).toHaveLength(1);
        expect(wrapper.emitted('next')).toHaveLength(1);
    });
});
