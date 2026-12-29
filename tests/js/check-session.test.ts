import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

import {
    bestStreak,
    checkVerdict,
    formatCheckDuration,
    pickHintOption,
    streakTail,
    summarizeCheck,
} from '@/lib/checkSession';

const checkPage = readFileSync(
    join(process.cwd(), 'resources/js/pages/Study/CheckSession.vue'),
    'utf8',
);
const practicePage = readFileSync(
    join(process.cwd(), 'resources/js/pages/Study/Practice.vue'),
    'utf8',
);

describe('check session helpers', () => {
    it('strikes one wrong option and never the correct one', () => {
        expect(pickHintOption(2, 4, null, [], () => 0)).toBe(0);
        expect(pickHintOption(2, 4, null, [], () => 0.99)).toBe(3);
        expect(pickHintOption(2, 4, 0, [1], () => 0)).toBe(3);
    });

    it('returns no hint when only the correct option remains', () => {
        expect(pickHintOption(1, 2, null, [0])).toBeNull();
        expect(pickHintOption(0, 1, null, [])).toBeNull();
    });

    it('counts streaks', () => {
        expect(bestStreak([true, true, false, true, true, true])).toBe(3);
        expect(streakTail([true, false, true, true])).toBe(2);
        expect(streakTail([false, false])).toBe(0);
        expect(bestStreak([])).toBe(0);
    });

    it('formats duration and verdicts', () => {
        expect(formatCheckDuration(110)).toBe('1:50');
        expect(formatCheckDuration(5)).toBe('0:05');
        expect(checkVerdict(5, 5)).toBe('Perfect run');
        expect(checkVerdict(4, 5)).toBe('Strong finish');
        expect(checkVerdict(0, 0)).toBe('No questions');
    });

    it('summarizes a run', () => {
        const summary = summarizeCheck([true, false, true], 2, 75);

        expect(summary.correct).toBe(2);
        expect(summary.total).toBe(3);
        expect(summary.accuracy).toBe(67);
        expect(summary.bestStreak).toBe(1);
        expect(summary.hintsUsed).toBe(2);
        expect(summary.durationLabel).toBe('1:15');
    });
});

describe('check session page', () => {
    it('shows segmented progress and pick-one options', () => {
        expect(checkPage).toContain('Pick one');
        expect(checkPage).toContain('animate-seg');
        expect(checkPage).toContain('data-testid="check-option"');
        expect(checkPage).toContain('role="radiogroup"');
    });

    it('disables Check until a pick and checks through the server', () => {
        expect(checkPage).toContain(':disabled="picked === null || checking"');
        expect(checkPage).toContain('studyPracticeCheck');
        expect(checkPage).toContain('data-testid="check-button"');
    });

    it('offers a hint that strikes one wrong option', () => {
        expect(checkPage).toContain('Hint');
        // The server deducts no XP for a hint, so the label must not claim a cost.
        expect(checkPage).not.toContain('Hint −');
        expect(checkPage).not.toContain('Hint -');
        expect(checkPage).not.toContain('CHECK_HINT_COST_XP');
        expect(checkPage).toContain('studyPracticeHint');
        expect(checkPage).toContain('data-testid="check-hint"');
        expect(checkPage).toContain('hintsRemaining');
        expect(checkPage).toContain('hints_limit');
    });

    it('shows Correct feedback with streak and explanation', () => {
        expect(checkPage).toContain('feedback.correct');
        expect(checkPage).toContain('in a row');
        expect(checkPage).toContain('feedback.explanation');
    });

    it('submits picks to the existing practice submit route', () => {
        expect(checkPage).toContain('studyPracticeSubmit');
        expect(checkPage).toContain('data-testid="check-continue"');
        expect(checkPage).toContain('See results');
    });

    it('keeps the old practice page for non-lesson drills', () => {
        expect(practicePage).toContain('Submit practice');
        expect(practicePage).toContain('studyPracticeSubmit');
    });

    it('shows best streak, time, and hints used on the results screen', () => {
        expect(checkPage).toContain('Best streak');
        expect(checkPage).toContain('Time {{ resultDuration }}');
        expect(checkPage).toContain('resultHintsUsed');
        expect(checkPage).toContain('resultBestStreak');
        expect(checkPage).toContain('hints_used');
    });

    it('shows a course finish state on the last lesson results', () => {
        expect(checkPage).toContain('data-testid="course-finish"');
        expect(checkPage).toContain('Course complete');
        expect(checkPage).toContain('data-testid="course-finish-certificate"');
        expect(checkPage).toContain('certificate_url');
    });
});
