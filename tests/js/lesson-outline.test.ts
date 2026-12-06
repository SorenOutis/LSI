import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import LessonProse from '@/components/lesson/LessonProse.vue';
import { extractLessonOutline } from '@/lib/lessonOutline';

describe('lesson outline extraction', () => {
    it('extracts headings with anchor ids in document order', () => {
        const html =
            '<h2 id="bits">Bits and binary</h2><p>Body.</p>' +
            '<h3 id="place-value">Place value</h3><h2 id="hex">Hexadecimal</h2>';

        expect(extractLessonOutline(html)).toEqual([
            { level: 2, id: 'bits', text: 'Bits and binary' },
            { level: 3, id: 'place-value', text: 'Place value' },
            { level: 2, id: 'hex', text: 'Hexadecimal' },
        ]);
    });

    it('strips inline markup and decodes entities in heading text', () => {
        const html = '<h2 id="two"><strong>Two&#039;s</strong> complement &amp; overflow</h2>';

        expect(extractLessonOutline(html)).toEqual([
            { level: 2, id: 'two', text: "Two's complement & overflow" },
        ]);
    });

    it('ignores headings without anchor ids and out-of-range levels', () => {
        const html =
            '<h1 id="title">Title</h1><h2>No id</h2>' +
            '<h5 id="deep">Deep</h5><h2 id="real">Real</h2>';

        expect(extractLessonOutline(html)).toEqual([
            { level: 2, id: 'real', text: 'Real' },
        ]);
    });
});

describe('LessonProse', () => {
    it('adds a copy button to every code block', async () => {
        const wrapper = mount(LessonProse, {
            slots: {
                default:
                    '<pre data-lang="text"><code>1011</code></pre><pre><code>0110</code></pre>',
            },
            attachTo: document.body,
        });

        await wrapper.vm.$nextTick();

        expect(wrapper.findAll('[data-testid="lesson-copy-code"]')).toHaveLength(2);
        wrapper.unmount();
    });

    it('renders heading, callout and table markup from canonical lesson html', async () => {
        const wrapper = mount(LessonProse, {
            slots: {
                default:
                    '<h2 id="bits">Bits</h2>' +
                    '<aside class="callout callout--tip" data-label="Tip"><p>Count from the right.</p></aside>' +
                    '<div class="table-wrap"><table><tbody><tr><td>Binary</td></tr></tbody></table></div>',
            },
            attachTo: document.body,
        });

        await wrapper.vm.$nextTick();

        expect(wrapper.find('h2#bits').exists()).toBe(true);
        expect(wrapper.find('aside.callout--tip[data-label="Tip"]').exists()).toBe(true);
        expect(wrapper.find('div.table-wrap table td').text()).toBe('Binary');
        wrapper.unmount();
    });
});