import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ResumeLearningCard from '@/components/dashboard/ResumeLearningCard.vue';

const resume = {
    course: { id: 7, name: 'Computer Science Foundations' },
    lesson: {
        id: 34,
        title: 'Binary Numbers and Data Representation',
        url: '/courses/7/lessons/34',
    },
    item: {
        title: 'Binary Numbers & Data Representation',
        type_label: 'Flashcards',
    },
    completed_lessons: 1,
    total_lessons: 4,
};

const mountCard = (extraProps: Record<string, unknown> = {}) =>
    mount(ResumeLearningCard, {
        props: { resume, ...extraProps },
        global: {
            stubs: {
                Link: {
                    props: ['href'],
                    template: '<a :href="href"><slot /></a>',
                },
            },
        },
    });

describe('ResumeLearningCard', () => {
    it('renders the hero continue learning state without a dismiss button by default', () => {
        const wrapper = mountCard();

        expect(wrapper.text()).toContain('Continue learning');
        expect(wrapper.text()).toContain('Next step');
        expect(wrapper.text()).toContain('25% complete');
        expect(
            wrapper
                .find('button[aria-label="Dismiss resume learning"]')
                .exists(),
        ).toBe(false);
    });

    it('offers a dismiss control that hides the card when dismissible', async () => {
        const wrapper = mountCard({ dismissible: true });

        expect(wrapper.text()).toContain('Continue learning');
        expect(wrapper.text()).toContain('Next step');

        const dismiss = wrapper.get(
            'button[aria-label="Dismiss resume learning"]',
        );

        await dismiss.trigger('click');

        expect(wrapper.find('section').exists()).toBe(false);
    });
});
