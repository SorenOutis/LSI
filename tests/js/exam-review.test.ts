import { describe, expect, it } from 'vitest';
import { hasReviewAnswer } from '@/lib/examReview';

describe('hasReviewAnswer', () => {
    it('treats blank and missing answers as unanswered', () => {
        expect(hasReviewAnswer(null)).toBe(false);
        expect(hasReviewAnswer(undefined)).toBe(false);
        expect(hasReviewAnswer('')).toBe(false);
        expect(hasReviewAnswer('   ')).toBe(false);
        expect(hasReviewAnswer([])).toBe(false);
        expect(hasReviewAnswer(['', null])).toBe(false);
        expect(hasReviewAnswer({})).toBe(false);
        expect(hasReviewAnswer({ 1: '', 2: null })).toBe(false);
    });

    it('keeps valid falsy answers as answered', () => {
        expect(hasReviewAnswer(0)).toBe(true);
        expect(hasReviewAnswer(false)).toBe(true);
    });

    it('detects answers in arrays and objects', () => {
        expect(hasReviewAnswer(['', 'Paris'])).toBe(true);
        expect(hasReviewAnswer({ 1: '', 2: 'Paris' })).toBe(true);
        expect(hasReviewAnswer([{ answer: 'Paris' }])).toBe(true);
    });
});
