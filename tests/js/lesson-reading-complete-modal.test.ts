import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent } from 'vue';
import LessonReadingCompleteModal from '@/components/lesson/LessonReadingCompleteModal.vue';

const ResponsiveModalStub = defineComponent({
    name: 'ResponsiveModal',
    props: {
        open: { type: Boolean, default: false },
        title: { type: String, default: '' },
        description: { type: String, default: '' },
    },
    emits: ['close'],
    template: `
        <section v-if="open" data-testid="reading-complete-modal">
            <h2>{{ title }}</h2>
            <p>{{ description }}</p>
            <slot />
            <slot name="footer" />
        </section>
    `,
});

type TestDeck = {
    title: string;
    unseen: number;
    learnable: boolean;
};

const deck: TestDeck = {
    title: 'Binary Numbers & Data Representation',
    unseen: 9,
    learnable: true,
};

const mountModal = (deckOverride: TestDeck | null = deck, topics = 7) =>
    mount(LessonReadingCompleteModal, {
        props: {
            open: true,
            topics,
            deck: deckOverride,
        },
        global: {
            stubs: { ResponsiveModal: ResponsiveModalStub },
        },
    });

describe('LessonReadingCompleteModal', () => {
    it('congratulates the reader and offers the card session', async () => {
        const wrapper = mountModal();
        const text = wrapper.text();

        expect(text).toContain('Reading complete');
        expect(text).toContain('Nice work — you finished all 7 topics');
        expect(text).toContain('You can now answer 9 new flashcards');
        expect(text).toContain(deck.title);
        expect(text).toContain('9 new cards');
        expect(text).toContain('Continue');
        expect(text).not.toContain('Start to answer');

        await wrapper
            .get('[data-testid="reading-complete-start"]')
            .trigger('click');

        expect(wrapper.emitted('start')).toHaveLength(1);
    });

    it('uses singular and reading copy for a one-topic lesson', () => {
        const wrapper = mountModal({ ...deck, unseen: 1 }, 1);
        const text = wrapper.text();

        expect(text).toContain('Nice work — you finished the reading');
        expect(text).toContain('You can now answer 1 new flashcard.');
        expect(text).toContain('1 new card');
    });

    it('switches to review copy when no unseen cards remain', () => {
        const wrapper = mountModal({ ...deck, unseen: 0, learnable: false }, 3);
        const text = wrapper.text();

        expect(text).toContain('ready for a quick review');
        expect(text).toContain('Ready to review');
        expect(text).toContain('Continue');
    });

    it('lets the student stay on the reading', async () => {
        const wrapper = mountModal();
        const notNow = wrapper
            .findAll('button')
            .find((button) => button.text() === 'Not now');

        expect(notNow).toBeTruthy();

        await notNow!.trigger('click');

        expect(wrapper.emitted('close')).toHaveLength(1);
    });
});
