import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent, nextTick } from 'vue';
import LessonProse from '@/components/lesson/LessonProse.vue';

const prose = readFileSync(
    join(process.cwd(), 'resources/js/components/lesson/LessonProse.vue'),
    'utf8',
);

const content = defineComponent({
    name: 'LessonBlockFixture',
    template: `
        <div>
            <h2>Baselines</h2>
            <blockquote>Start with the decision, not the model.</blockquote>

            <aside class="lesson-estimate" data-label="Estimate">
                <p>1,000 rows · 12 features</p>
            </aside>

            <ol>
                <li>Name the decision.</li>
                <li>Write the target.</li>
            </ol>

            <div class="lesson-pair">
                <div class="lesson-avoid"><p>Target known only after the decision.</p></div>
                <div class="lesson-prefer"><p>Target known at decision time.</p></div>
            </div>

            <aside class="callout callout--tip" data-label="Tip">
                <p>Ship the simple rule first.</p>
            </aside>

            <dl>
                <dt>Leakage</dt>
                <dd>Training data that is not available at prediction time.</dd>
            </dl>
        </div>
    `,
});

const mountProse = () =>
    mount(LessonProse, {
        global: { stubs: {} },
        slots: { default: content },
    });

describe('lesson content blocks', () => {
    it('turns a plain quote into a peach think panel', () => {
        const quote = mountProse().get('blockquote');

        expect(quote.classes()).toContain('lesson-think');
        expect(quote.classes()).toContain('lesson-block-in');
        expect(quote.attributes('data-label')).toBe('Think it through');
    });

    it('reads ordered lists as numbered blocks', () => {
        const list = mountProse().get('ol');

        expect(list.classes()).toContain('lesson-steps');
        expect(list.classes()).toContain('lesson-block-in');
    });

    it('labels the avoid and prefer pair', () => {
        const pair = mountProse().get('.lesson-pair');

        expect(pair.classes()).toContain('lesson-block-in');
        expect(pair.get('.lesson-avoid').attributes('data-label')).toBe(
            'Avoid',
        );
        expect(pair.get('.lesson-prefer').attributes('data-label')).toBe(
            'Prefer',
        );
    });

    it('keeps the authored estimate box, tip callout and glossary', () => {
        const wrapper = mountProse();

        expect(wrapper.find('.lesson-estimate').exists()).toBe(true);
        expect(wrapper.find('.callout--tip').exists()).toBe(true);
        expect(wrapper.get('dl').classes()).toContain('lesson-glossary');
        expect(
            wrapper.get('.callout--tip').classes(),
        ).toContain('lesson-block-in');
    });

    it('keeps one label and one animation after a content change', async () => {
        const wrapper = mountProse();

        await wrapper.setProps({ contentKey: 2 });
        await nextTick();

        const quote = wrapper.get('blockquote');

        expect(quote.attributes('data-label')).toBe('Think it through');
        expect(
            quote.classes().filter((name) => name === 'lesson-block-in'),
        ).toHaveLength(1);
    });

    it('styles every block and keeps the shared rise motion', () => {
        for (const className of [
            'lesson-think',
            'lesson-estimate',
            'lesson-steps',
            'lesson-pair',
            'lesson-avoid',
            'lesson-prefer',
            'lesson-glossary',
        ]) {
            expect(prose).toContain(`.${className}`);
        }

        expect(prose).toContain('animation: rise');
        expect(prose).toContain('prefers-reduced-motion: no-preference');
        expect(prose).toContain('font-mono');
        expect(prose).toContain('counter(lesson-step)');
    });

    it('applies the blocks on mount and on every content change', () => {
        expect(prose).toContain('enhanceContentBlocks');
        expect(prose).toMatch(
            /onMounted\(\(\) => \{\s*enhanceContentBlocks\(\)/,
        );
        expect(prose).toMatch(
            /nextTick\(\(\) => \{\s*enhanceContentBlocks\(\)/,
        );
    });

    it('keeps the animated diagram pause control', () => {
        expect(prose).toContain('Pause animation');
        expect(prose).toContain('Play animation');
        expect(prose).toContain('lesson-diagram-pause');
    });
});
