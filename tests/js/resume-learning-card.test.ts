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

const mountCard = () =>
    mount(ResumeLearningCard, {
        props: { resume },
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
    it('offers a dismiss control that hides the card', async () => {
        const wrapper = mountCard();

        expect(wrapper.text()).toContain('Resume learning');
        expect(wrapper.text()).toContain('Next step');

        const dismiss = wrapper.get(
            'button[aria-label="Dismiss resume learning"]',
        );

        await dismiss.trigger('click');

        expect(wrapper.find('section').exists()).toBe(false);
    });
});
