import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent } from 'vue';
import LessonDeckReviewModal from '@/components/lesson/LessonDeckReviewModal.vue';

const ResponsiveModalStub = defineComponent({
    name: 'ResponsiveModal',
    props: {
        open: { type: Boolean, default: false },
        title: { type: String, default: '' },
        description: { type: String, default: '' },
    },
    emits: ['close'],
    template: `
        <section v-if="open" data-testid="deck-review-modal">
            <h2>{{ title }}</h2>
            <p>{{ description }}</p>
            <slot />
            <slot name="footer" />
        </section>
    `,
});

const cards = [
    { id: 1, front: 'What is 1 + 1?', back: '2' },
    { id: 2, front: 'What is 2 + 2?', back: '4' },
];

const mountModal = (processing = false) =>
    mount(LessonDeckReviewModal, {
        props: {
            open: true,
            deckTitle: 'Binary Numbers & Data Representation',
            cards,
            processing,
        },
        global: {
            stubs: { ResponsiveModal: ResponsiveModalStub },
        },
    });

describe('LessonDeckReviewModal', () => {
    it('walks through every card and requires each answer to be revealed', async () => {
        const wrapper = mountModal();

        expect(wrapper.text()).toContain('Card 1 of 2');
        expect(wrapper.text()).toContain('What is 1 + 1?');
        expect(wrapper.text()).not.toContain('Back');

        await wrapper
            .get('[data-testid="deck-review-reveal"]')
            .trigger('click');

        expect(wrapper.text()).toContain('Back');
        expect(wrapper.text()).toContain('2');
        expect(wrapper.text()).toContain('Next card');

        await wrapper.get('[data-testid="deck-review-next"]').trigger('click');

        expect(wrapper.text()).toContain('Card 2 of 2');
        expect(wrapper.text()).toContain('What is 2 + 2?');
        expect(wrapper.text()).not.toContain('Back');
        expect(wrapper.find('[data-testid="deck-review-pass"]').exists()).toBe(
            false,
        );

        await wrapper
            .get('[data-testid="deck-review-reveal"]')
            .trigger('click');
        expect(wrapper.text()).toContain('4');

        await wrapper.get('[data-testid="deck-review-pass"]').trigger('click');

        expect(wrapper.emitted('pass')).toHaveLength(1);
    });

    it('shows multiple-choice options before the answer is revealed', async () => {
        const wrapper = mount(LessonDeckReviewModal, {
            props: {
                open: true,
                deckTitle: 'Sorting Algorithms',
                cards: [
                    {
                        id: 3,
                        front: 'Which algorithm is stable?',
                        back: 'Merge sort',
                        options: [
                            { label: 'A', text: 'Merge sort' },
                            { label: 'B', text: 'Quicksort' },
                        ],
                    },
                ],
            },
            global: {
                stubs: { ResponsiveModal: ResponsiveModalStub },
            },
        });

        expect(wrapper.text()).toContain('Which algorithm is stable?');
        const options = wrapper
            .get('[data-testid="deck-review-options"]')
            .text();

        expect(options).toContain('Merge sort');
        expect(options).toContain('Quicksort');
        expect(wrapper.text()).not.toContain('Back');

        await wrapper
            .get('[data-testid="deck-review-reveal"]')
            .trigger('click');

        expect(wrapper.text()).toContain('Back');
        expect(wrapper.text()).toContain('Merge sort');
    });

    it('shows the pass action disabled while the review is being saved', async () => {
        const wrapper = mountModal(true);

        await wrapper
            .get('[data-testid="deck-review-reveal"]')
            .trigger('click');
        await wrapper.get('[data-testid="deck-review-next"]').trigger('click');
        await wrapper
            .get('[data-testid="deck-review-reveal"]')
            .trigger('click');

        const pass = wrapper.get('[data-testid="deck-review-pass"]');

        expect(pass.attributes('disabled')).toBeDefined();
        expect(pass.text()).toContain('Unlocking');
    });

    it('can be dismissed without passing', async () => {
        const wrapper = mountModal();
        const notNow = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Not now');

        expect(notNow).toBeTruthy();

        await notNow!.trigger('click');

        expect(wrapper.emitted('close')).toHaveLength(1);
    });
});
