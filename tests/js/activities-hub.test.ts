import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';

describe('activity hub', () => {
    const page = readFileSync(
        join(process.cwd(), 'resources/js/pages/Activities/Index.vue'),
        'utf8',
    );

    it('omits the activity record summary card while keeping filters and print totals', () => {
        const record = readFileSync(
            join(
                process.cwd(),
                'resources/js/pages/Activities/Partials/ActivityRecordSheet.vue',
            ),
            'utf8',
        );
        expect(record).not.toContain('KPI Summary Card');
        expect(record).not.toContain('Activities graded');
        expect(record).not.toContain('Unsubmitted deadlines');
        expect(record).not.toContain('Open or pending');
        expect(record).not.toContain('activity-status-filters');
        expect(record).not.toContain('selectedStatus');
        expect(record).toContain('printable-record');
        expect(record).not.toContain('activity-record-component-summary');
        expect(record).not.toContain('Subtotal:');
        expect(record).toContain('activity-record-total-cell');
        expect(record).toMatch(/scope="col"[^>]*>\s*Activity\s*<\/th>/);
        expect(record).toMatch(/scope="col"[^>]*>\s*Score\s*<\/th>/);
        expect(record).toContain('activity-record-print-component-summary');
        expect(record).toContain('component.subtotalScore.toFixed(0)');
        expect(record).toContain('component.subtotalMax.toFixed(0)');
        expect(record).not.toContain('totalEarnedPoints');
    });

    it('renders the activity cards and keeps their actions wired', () => {
        expect(page).toContain('exam-theme-page');
        expect(page).toContain('exam-card');
        expect(page).toContain('v-for="(exam, eIdx) in seasonGroup.exams"');
        expect(page).toContain('@click="openExam(exam)"');
        expect(page).toContain('import { Head, Link, router, usePoll }');
        expect(page).toMatch(
            /:href="\s*examsShow\(\s*String\(exam\.uuid \?\? exam\.id\),?\s*\)\.url\s*"/,
        );
    });

    it('allows the hub content to scroll so later cards are reachable', () => {
        expect(page).toContain('overflow-y-auto');
        expect(page).toContain('data-lenis-prevent');
        expect(page).not.toContain(
            'flex h-full flex-1 flex-col gap-3 overflow-hidden',
        );
    });

    it('uses immediate animations for cards inside the nested scroll container', () => {
        const contentStart = page.indexOf('<!-- Exams content -->');
        const contentEnd = page.indexOf('<OnboardingTour', contentStart);
        const examContent = page.slice(contentStart, contentEnd);

        // The hub owns its scroll container. Viewport-only in-view animations
        // can leave the whole season group at opacity 0, hiding every card.
        expect(examContent).toContain(':animate="{ opacity: 1, y: 0 }"');
        expect(examContent).not.toContain(':in-view=');
    });

    it('uses the nested hub stats shape returned by the controller', () => {
        expect(page).toContain(
            'hubStats: {\n        exams: { total: number; pending: number; completed: number };\n    };',
        );
        expect(page).toContain('props.hubStats.exams.total');
    });

    it('offers an Activity Record button wired to the record drawer', () => {
        expect(page).toContain('Activity Record');
        expect(page).toContain('@click="showScoresDrawer = true"');
        expect(page).toContain('<ActivityRecordSheet');
        expect(page).toContain(':open="showScoresDrawer"');
        expect(page).toContain(':groups="(activityScores as any) ?? []"');
        expect(page).toContain('@update:open="showScoresDrawer = $event"');
    });

    it('adds an exam overview and a resume card above the exam grid', () => {
        expect(page).toContain('data-test="exam-overview-stats"');
        expect(page).toContain('data-test="exam-continue-card"');
        expect(page).toContain('props.hubStats.exams.total');
        expect(page).toContain('props.hubStats.exams.pending');
        expect(page).toContain('props.hubStats.exams.completed');
        expect(page).toContain('const nextExam = computed<Exam | null>');
        expect(page).toContain('getPartSegments(');
        expect(page).toContain('getExamActionLabel(nextExam)');
        // The hub payload omits questions, so the card score must come from
        // the server-computed max rather than a client-side sum.
        expect(page).toContain('exam.max_points');
        expect(page).toContain('examScoreLabel(exam)');
    });

    it('summarizes and filters exam review answers into distinct buckets', () => {
        expect(page).toContain(
            "type ReviewFilter = 'all' | 'correct' | 'incorrect' | 'unanswered'",
        );
        expect(page).toContain('const filteredReviewRows = (part: ExamPart)');
        expect(page).toContain('reviewFilterCount(option.value)');
        expect(page).toContain(':aria-pressed="reviewFilter === option.value"');
        expect(page).toContain('No questions match this filter');
        expect(page).toContain('{{ reviewSummary.correct }}');
        expect(page).toContain('{{ reviewSummary.incorrect }}');
        expect(page).toContain('{{ reviewSummary.unanswered }}');
    });

    it('omits the overview stat cards from the activity hub', () => {
        expect(page).not.toContain('activities-mobile-stats');
    });
});
