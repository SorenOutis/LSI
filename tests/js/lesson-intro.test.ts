import { describe, expect, it } from 'vitest';
import { lessonIntroFromHtml } from '@/lib/lessonIntro';

describe('lesson intro', () => {
    it('takes the first sentence of the first paragraph', () => {
        const html = `
            <h2>Why it matters</h2>
            <p>Rows need identity. Keys give rows identity.</p>
            <p>Another paragraph.</p>
        `;

        expect(lessonIntroFromHtml(html)).toBe('Rows need identity.');
    });

    it('skips headings and empty paragraphs before the lead', () => {
        const html = `
            <h2>Overview</h2>
            <p> </p>
            <p><strong>Constraints</strong> protect the schema.</p>
        `;

        expect(lessonIntroFromHtml(html)).toBe(
            'Constraints protect the schema.',
        );
    });

    it('decodes entities and collapses whitespace', () => {
        const html = '<p>SQL &amp; keys\n   keep&nbsp;rows honest.</p>';

        expect(lessonIntroFromHtml(html)).toBe('SQL & keys keep rows honest.');
    });

    it('returns null when the lesson has no text', () => {
        expect(lessonIntroFromHtml('<h2>Empty</h2>')).toBeNull();
        expect(lessonIntroFromHtml('')).toBeNull();
    });

    it('cuts very long sentences at a word boundary', () => {
        const html = `<p>${'word '.repeat(80)}end.</p>`;
        const intro = lessonIntroFromHtml(html, 40);

        expect(intro?.endsWith('…')).toBe(true);
        expect(intro?.length).toBeLessThanOrEqual(41);
    });
});
