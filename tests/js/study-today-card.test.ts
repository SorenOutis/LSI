import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import StudyTodayCard from '@/components/dashboard/StudyTodayCard.vue';

const baseStudy = {
    due: 2,
    new: 1,
    reviews_today: 3,
    xp_today: 3,
    practice_today: 0,
    decks: [
        {
            id: 7,
            title: 'Cell Biology',
            slug: 'cell-biology',
            due: 2,
            new: 1,
        },
    ],
};

const mountCard = (study: typeof baseStudy) =>
    mount(StudyTodayCard, {
        props: { study },
        global: {
            stubs: {
                Link: {
                    props: ['href'],
                    template: '<a :href="href"><slot /></a>',
                },
            },
        },
    });

describe('StudyTodayCard', () => {
    it('shows the due and new counts with daily xp', () => {
        const wrapper = mountCard(baseStudy);

        expect(wrapper.text()).toContain('2 due · 1 new cards');
        expect(wrapper.text()).toContain('3 reviewed today');
        expect(wrapper.text()).toContain('+3 XP');
        expect(wrapper.text()).toContain('Cell Biology');
        expect(wrapper.find('a[href="/study/decks/7"]').exists()).toBe(true);
        expect(wrapper.find('a[href="/study"]').exists()).toBe(true);
    });

    it('shows the caught-up state when nothing is due', () => {
        const wrapper = mountCard({
            ...baseStudy,
            due: 0,
            new: 0,
            xp_today: 0,
            decks: [],
        });

        expect(wrapper.text()).toContain('all caught up');
        expect(wrapper.text()).not.toContain('+0 XP');
        expect(wrapper.findAll('li')).toHaveLength(0);
    });
});
