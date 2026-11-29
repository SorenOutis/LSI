import { describe, expect, it } from 'vitest';
import { wrapCanvasText } from '@/filament/bot-office-3d';

// A predictable text metric: every glyph is 10px wide, so a 100px budget fits
// exactly ten characters and the assertions do not depend on a font.
const measure = (text: string): number => text.length * 10;

const ctx = {
    measureText: (text: string) => ({ width: measure(text) }),
} as unknown as CanvasRenderingContext2D;

describe('nameplate text wrapping', () => {
    it('keeps a short title on one line', () => {
        expect(wrapCanvasText(ctx, 'Registrar', 100, 2)).toEqual(['Registrar']);
    });

    it('breaks a long name at a word boundary', () => {
        expect(wrapCanvasText(ctx, 'Chief of Staff', 100, 2)).toEqual([
            'Chief of',
            'Staff',
        ]);
    });

    it('ellipsises the final line instead of silently dropping the tail', () => {
        const lines = wrapCanvasText(
            ctx,
            'Chief of Staff Operations Controller',
            100,
            2,
        );

        expect(lines).toHaveLength(2);
        expect(lines[1].endsWith('…')).toBe(true);
        expect(lines[1].length).toBeLessThanOrEqual(11);
        expect(measure(lines[1])).toBeLessThanOrEqual(100);
    });

    it('cuts a single word that is wider than the line', () => {
        const lines = wrapCanvasText(ctx, 'Extraordinarily-long-name', 60, 1);

        expect(lines).toHaveLength(1);
        expect(lines[0].endsWith('…')).toBe(true);
        expect(measure(lines[0])).toBeLessThanOrEqual(60);
    });

    it('collapses repeated whitespace and survives an empty label', () => {
        expect(wrapCanvasText(ctx, '  Data   Steward  ', 200, 2)).toEqual([
            'Data Steward',
        ]);
        expect(wrapCanvasText(ctx, '', 200, 2)).toEqual([]);
    });
});
