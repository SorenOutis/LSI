/**
 * Regression test: opening and closing the Activity Hub review modal must
 * not permanently scroll-lock the page.
 *
 * The page used to set `document.body.style.overflow = 'hidden'` in its
 * `watch(showReviewModal)` before reka-ui's DialogOverlay mounted. Reka's
 * shared body-scroll lock snapshots the CURRENT body overflow the first time
 * it locks, so it saved `'hidden'` as the "previous" value and restored it
 * when the dialog closed — leaving the whole page unable to scroll until a
 * reload. The watch now only locks body scroll on mobile (where the custom
 * bottom sheet has no reka overlay); on desktop reka owns the lock.
 */
import { flushPromises, mount } from '@vue/test-utils';
import axios from 'axios';
import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';

vi.mock('axios', () => ({
    default: {
        get: vi.fn(async () => ({
            data: {
                exam: {
                    id: 7,
                    parts: [
                        {
                            id: 101,
                            title: 'Part I',
                            questions: [],
                        },
                    ],
                },
                submissions: [],
            },
        })),
    },
}));

vi.mock('@inertiajs/vue3', () => ({
    Head: defineComponent({ render: () => null }),
    Link: defineComponent({
        props: ['href'],
        setup(props: any, { slots }: any) {
            return () => h('a', { href: props.href }, slots.default?.());
        },
    }),
    router: {
        reload: vi.fn(),
        visit: vi.fn(),
        // The hub listens for `navigate` to follow calendar deep links; the
        // real router.on() hands back its own remover.
        on: vi.fn(() => vi.fn()),
    },
    usePoll: vi.fn(() => ({ start: vi.fn(), stop: vi.fn() })),
    usePage: () => ({
        props: {
            auth: { user: { id: 1, public_id: 'test-user' } },
            onboarding: { tours: { 'activities-hub': 'done' } },
        },
    }),
}));

vi.mock('@motionone/vue', () => ({
    Motion: defineComponent({
        setup(_: any, { slots }: any) {
            return () => h('div', slots.default?.());
        },
    }),
}));

const lenisStop = vi.fn();
const lenisStart = vi.fn();
vi.mock('@/composables/useLenis', () => ({
    getLenis: vi.fn(() => ({ stop: lenisStop, start: lenisStart })),
}));

vi.mock('@/routes/exams', () => ({
    show: (id: number) => ({ url: `/exams/${id}` }),
}));

vi.mock('@/layouts/AppLayout.vue', () => ({
    default: defineComponent({
        setup(_: any, { slots }: any) {
            return () => h('div', slots.default?.());
        },
    }),
}));

// Deliberately NOT stubbed: ResponsiveModal (real reka-ui Dialog) and
// useMobile (real — jsdom's default 1024px viewport is desktop).

const Activities = (await import('@/pages/Activities/Index.vue')).default;

const closedExam = {
    id: 7,
    title: 'Midterm Exam',
    description: 'Closed exam with results',
    exam_date: '2026-08-01',
    exam_date_iso: '2026-08-01T00:00:00+08:00',
    duration_minutes: 60,
    status: 'closed',
    url: null,
    submitted_parts_count: 1,
    total_parts: 1,
    is_locked: true,
    has_submissions: true,
    results_available: true,
    submissions: [
        {
            id: 1,
            exam_part_id: 101,
            answers: [],
            status: 'submitted',
            score: '8.0',
        },
    ],
    parts: [
        {
            id: 101,
            title: 'Part I',
            instructions: null,
            type: 'section',
            points: 1,
            questions: [],
        },
    ],
    section_name: 'Section A',
    season_name: 'Season 1',
};

const stubs = {
    Head: { render: () => null },
    Link: {
        props: ['href'],
        setup(props: any, { slots }: any) {
            return () => h('a', { href: props.href }, slots.default?.());
        },
    },
    Motion: {
        setup(_: any, { slots }: any) {
            return () => h('div', slots.default?.());
        },
    },
    AppLayout: {
        setup(_: any, { slots }: any) {
            return () => h('div', slots.default?.());
        },
    },
};

const mountHub = (exam: any = closedExam) =>
    mount(Activities, {
        props: {
            examsBySeason: [{ seasonName: 'Season 1', exams: [exam] }] as any,
            examPagination: { hasMore: false, nextCursor: null },
            sectionTabs: [{ key: 'all', label: 'All sections', count: 1 }],
            hubStats: { exams: { total: 1, pending: 0, completed: 1 } },
        },
        global: { stubs },
    });

beforeEach(() => {
    lenisStop.mockClear();
    lenisStart.mockClear();
    document.body.style.overflow = '';
    // jsdom doesn't implement element scrolling.
    Element.prototype.scrollTo = vi.fn() as any;
});

afterEach(() => {
    document.body.style.overflow = '';
});

const newTypesReview = {
    id: 12,
    title: 'New Types Exam',
    parts: [
        {
            id: 104,
            title: 'Part IV',
            instructions: null,
            type: 'section',
            points: 5,
            questions: [
                {
                    text: 'The capital of France is [blank].',
                    type: 'fill_in_blanks',
                    points: 1,
                    image_url:
                        'https://luav6.test/storage/exam-questions/queue-diagram.png',
                    blanks: [
                        {
                            index: 0,
                            points: 1,
                            answer: 'Paris',
                            accepted_answers: [],
                        },
                    ],
                },
                {
                    text: 'Put these queue operations in order.',
                    type: 'sequencing',
                    points: 2,
                    sequence_items: [
                        { index: 0, text: 'Enqueue an item', points: 1 },
                        { index: 1, text: 'Dequeue an item', points: 1 },
                    ],
                },
                {
                    text: 'List two queue operations.',
                    type: 'enumeration',
                    points: 2,
                    enumeration_answer_count: 2,
                    enumeration_items: [
                        { answer: 'Enqueue', points: 1 },
                        { answer: 'Dequeue', points: 1 },
                        { answer: 'Peek', points: 1 },
                    ],
                },
                {
                    text: 'Who wrote Noli Me Tangere?',
                    type: 'identification',
                    points: 1,
                    correct_answer: 'Jose Rizal',
                    accepted_answers: ['J. Rizal'],
                },
            ],
        },
    ],
    submissions: [
        {
            id: 4,
            exam_part_id: 104,
            answers: [
                {
                    question_number: 1,
                    answer: ['Paris'],
                    question_type: 'fill_in_blanks',
                    points: 1,
                },
                {
                    question_number: 2,
                    answer: [0, 1],
                    question_type: 'sequencing',
                    points: 2,
                },
                {
                    question_number: 3,
                    answer: ['Enqueue', 'Dequeue'],
                    question_type: 'enumeration',
                    points: 2,
                },
                {
                    question_number: 4,
                    answer: 'J. Rizal',
                    question_type: 'identification',
                    points: 1,
                },
            ],
            status: 'submitted',
            score: '5.00',
        },
    ],
};

const newTypesCard = {
    ...closedExam,
    id: 12,
    title: 'New Types Exam',
    total_parts: 1,
    submitted_parts_count: 1,
    results_available: true,
    parts: [{ ...newTypesReview.parts[0], questions: [] }],
    submissions: newTypesReview.submissions,
};
describe('activity hub — review modal scroll lock', () => {
    it('restores body scrolling after the review modal closes (desktop)', async () => {
        const wrapper = mountHub();
        await flushPromises();

        const reviewButton = wrapper
            .findAll('button')
            .find((b) => b.text().includes('Review results'));
        expect(reviewButton).toBeTruthy();

        await reviewButton!.trigger('click');
        await flushPromises();
        await nextTick();
        await flushPromises();

        // While open, the page is locked (reka owns this on desktop).
        expect(document.body.style.overflow).toBe('hidden');
        expect(lenisStop).toHaveBeenCalled();

        // The real reka Dialog teleports to document.body — look there.
        const closeButton = Array.from(
            document.querySelectorAll('button'),
        ).find((b) => b.textContent?.trim() === 'Close');
        expect(closeButton).toBeTruthy();

        closeButton!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await flushPromises();
        await nextTick();
        await flushPromises();
        await nextTick();

        // Regression: reka restores what it snapshotted. It must be '' —
        // before the fix it snapshotted our premature 'hidden' and left the
        // body permanently locked.
        expect(document.body.style.overflow).toBe('');
        expect(lenisStart).toHaveBeenCalled();
    });

    it('does not touch body overflow on desktop while the dialog is open/closed cleanly', async () => {
        const wrapper = mountHub();
        await flushPromises();

        const reviewButton = wrapper
            .findAll('button')
            .find((b) => b.text().includes('Review results'));
        await reviewButton!.trigger('click');
        await flushPromises();
        await nextTick();

        // The manual lock must not fire on desktop: reka sets 'hidden' itself,
        // and after close it restores the pre-dialog value ('') rather than a
        // value we raced ahead and wrote.
        const closeButton = Array.from(
            document.querySelectorAll('button'),
        ).find((b) => b.textContent?.trim() === 'Close');
        expect(closeButton).toBeTruthy();
        closeButton!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await flushPromises();
        await nextTick();
        await flushPromises();
        await nextTick();

        expect(document.body.style.overflow).toBe('');
    });

    it('renders fill-in-the-blanks, sequencing, enumeration, and an image', async () => {
        vi.mocked(axios.get).mockResolvedValueOnce({
            data: {
                exam: newTypesReview,
                submissions: newTypesReview.submissions,
            },
        } as any);

        const wrapper = mountHub(newTypesCard);
        await flushPromises();

        const reviewButton = wrapper
            .findAll('button')
            .find((b) => b.text().includes('Review results'));
        expect(reviewButton).toBeTruthy();
        await reviewButton!.trigger('click');
        await flushPromises();
        await nextTick();
        await flushPromises();

        const text = document.body.textContent ?? '';
        expect(text).toContain('The capital of France is [blank].');
        expect(text).toContain('Paris');
        expect(text).toContain('Enqueue an item');
        expect(text).toContain('Dequeue an item');
        expect(text).toContain('List two queue operations.');
        expect(text).not.toContain('No answer');

        const image = document.querySelector(
            'img[src="https://luav6.test/storage/exam-questions/queue-diagram.png"]',
        );
        expect(image).toBeTruthy();

        const identificationCard = Array.from(
            document.querySelectorAll('.question-card'),
        )
            .filter((item) =>
                item.textContent?.includes('Who wrote Noli Me Tangere?'),
            )
            .at(-1);
        expect(identificationCard?.textContent).toContain('Correct');
    });

    it('marks an enumeration as incorrect until every required slot is filled', async () => {
        const partialReview = {
            ...newTypesReview,
            submissions: [
                {
                    ...newTypesReview.submissions[0],
                    answers: newTypesReview.submissions[0].answers.map(
                        (answer: any) =>
                            answer.question_number === 3
                                ? { ...answer, answer: ['Enqueue', ''] }
                                : answer,
                    ),
                    score: '4.00',
                },
            ],
        };
        const partialCard = {
            ...newTypesCard,
            submissions: partialReview.submissions,
        };

        vi.mocked(axios.get).mockResolvedValueOnce({
            data: {
                exam: partialReview,
                submissions: partialReview.submissions,
            },
        } as any);

        const wrapper = mountHub(partialCard);
        await flushPromises();

        await wrapper
            .findAll('button')
            .find((b) => b.text().includes('Review results'))
            ?.trigger('click');
        await flushPromises();

        const cards = Array.from(
            document.querySelectorAll('.question-card'),
        ).filter((item) =>
            item.textContent?.includes('List two queue operations.'),
        );
        const card = cards.at(-1);

        expect(card).toBeTruthy();
        expect(card!.textContent).toContain('Incorrect');
    });
});
