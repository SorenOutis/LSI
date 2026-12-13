import { describe, expect, it } from 'vitest';
import {
    groupContentIntoTopics,
    revealAllTopics,
    topicIdAtScroll,
} from '@/lib/lessonTopics';

const mountContent = (html: string): HTMLElement => {
    const container = document.createElement('div');
    container.innerHTML = html;
    document.body.appendChild(container);

    return container;
};

describe('lesson topic grouping', () => {
    it('returns no topics for content without section headings', () => {
        const container = mountContent(
            '<p>Just a wall of text.</p><p>More.</p>',
        );

        expect(groupContentIntoTopics(container)).toEqual([]);
        expect(container.querySelectorAll('section')).toHaveLength(0);
    });

    it('returns no topics for a single section and leaves the content alone', () => {
        const container = mountContent(
            '<h2 id="only">Only section</h2><p>Body.</p>',
        );

        expect(groupContentIntoTopics(container)).toEqual([]);
        expect(container.querySelector('section')).toBeNull();
    });

    it('wraps each h2 section in its own topic', () => {
        const container = mountContent(`
            <h2 id="bits">Bits and binary place value</h2>
            <p>Intro</p>
            <h3 id="bytes">Bytes</h3>
            <p>More</p>
            <h2 id="convert">Convert decimal to binary</h2>
            <p>Second topic</p>
        `);

        const topics = groupContentIntoTopics(container);

        expect(topics).toHaveLength(2);
        expect(topics.map((topic) => topic.id)).toEqual(['bits', 'convert']);
        expect(topics.map((topic) => topic.title)).toEqual([
            'Bits and binary place value',
            'Convert decimal to binary',
        ]);
        expect(topics[0].headingIds).toEqual(['bits', 'bytes']);
        expect(topics[1].headingIds).toEqual(['convert']);

        const sections = container.querySelectorAll<HTMLElement>(
            'section.lesson-topic',
        );

        expect(sections).toHaveLength(2);
        expect(sections[0].dataset.topicId).toBe('bits');
        expect(sections[0].hidden).toBe(false);
        expect(sections[0].querySelector('h3#bytes')).not.toBeNull();
        expect(sections[1].hidden).toBe(true);
        expect(sections[1].textContent).toContain('Second topic');
    });

    it('keeps lead-in content with the first topic', () => {
        const container = mountContent(`
            <p class="lede">Lede paragraph.</p>
            <h2 id="a">First</h2>
            <p>One</p>
            <h2 id="b">Second</h2>
            <p>Two</p>
        `);

        const topics = groupContentIntoTopics(container);

        expect(topics.map((topic) => topic.id)).toEqual(['a', 'b']);
        expect(
            container.querySelector('section.lesson-topic .lede'),
        ).not.toBeNull();
    });

    it('generates ids for headings without anchors', () => {
        const container = mountContent(`
            <h2>First</h2>
            <p>One</p>
            <h2>Second</h2>
            <p>Two</p>
        `);

        const topics = groupContentIntoTopics(container);

        expect(topics.map((topic) => topic.id)).toEqual(['first', 'second']);
        expect(container.querySelector('h2')?.id).toBe('first');
    });

    it('is idempotent when regrouping the same container', () => {
        const container = mountContent(`
            <h2 id="a">First</h2>
            <p>One</p>
            <h2 id="b">Second</h2>
            <p>Two</p>
        `);

        const first = groupContentIntoTopics(container);
        const second = groupContentIntoTopics(container);

        expect(second.map((topic) => topic.id)).toEqual(
            first.map((topic) => topic.id),
        );
        expect(container.querySelectorAll('section.lesson-topic')).toHaveLength(
            2,
        );
        expect(container.querySelectorAll('section section')).toHaveLength(0);
    });
});

describe('continuous reading helpers', () => {
    it('reveals every topic section instead of hiding all but one', () => {
        const container = mountContent(`
            <h2 id="a">First</h2>
            <p>One</p>
            <h2 id="b">Second</h2>
            <p>Two</p>
        `);

        groupContentIntoTopics(container);

        const sections = revealAllTopics(container);

        expect(sections).toHaveLength(2);
        expect(sections.every((section) => !section.hidden)).toBe(true);
        expect(
            container.querySelectorAll('section.lesson-topic:not([hidden])'),
        ).toHaveLength(2);
    });

    it('finds the last topic whose heading reached the reading line', () => {
        const container = mountContent(
            `<div id="a"></div><div id="b"></div><div id="c"></div>`,
        );
        const elements = new Map<string, HTMLElement>([
            ['a', container.querySelector('#a') as HTMLElement],
            ['b', container.querySelector('#b') as HTMLElement],
            ['c', container.querySelector('#c') as HTMLElement],
        ]);
        const topics = [
            { id: 'a', title: 'A', headingIds: ['a'] },
            { id: 'b', title: 'B', headingIds: ['b'] },
            { id: 'c', title: 'C', headingIds: ['c'] },
        ];

        elements.get('a')!.getBoundingClientRect = () =>
            ({ top: -400 }) as DOMRect;
        elements.get('b')!.getBoundingClientRect = () =>
            ({ top: 50 }) as DOMRect;
        elements.get('c')!.getBoundingClientRect = () =>
            ({ top: 900 }) as DOMRect;

        expect(topicIdAtScroll(topics, elements, 140)).toBe('b');
    });

    it('returns the first topic when no heading has reached the line yet', () => {
        const container = mountContent(`<div id="a"></div><div id="b"></div>`);
        const elements = new Map<string, HTMLElement>([
            ['a', container.querySelector('#a') as HTMLElement],
            ['b', container.querySelector('#b') as HTMLElement],
        ]);

        elements.get('a')!.getBoundingClientRect = () =>
            ({ top: 300 }) as DOMRect;
        elements.get('b')!.getBoundingClientRect = () =>
            ({ top: 700 }) as DOMRect;

        expect(
            topicIdAtScroll(
                [
                    { id: 'a', title: 'A', headingIds: ['a'] },
                    { id: 'b', title: 'B', headingIds: ['b'] },
                ],
                elements,
                140,
            ),
        ).toBe('a');
    });
});
