import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it, vi } from 'vitest';

const source = () => {
    const blade = readFileSync(
        join(process.cwd(), 'resources/views/filament/pages/ai-chat-script.blade.php'),
        'utf8',
    );
    const match = blade.match(/<script>([\s\S]*)<\/script>/);

    if (!match) {
        throw new Error('ai-chat-script.blade.php: inline <script> not found');
    }

    return match[1];
};

const loadComponent = (config: Record<string, unknown> = {}) => {
    const data = vi.fn();
    const fakeWindow: Record<string, unknown> = {
        Alpine: { data },
        innerWidth: 1200,
        matchMedia: () => ({ matches: false }),
    };
    const fakeDocument = {
        addEventListener: vi.fn(),
    };

    new Function('window', 'document', source())(fakeWindow, fakeDocument);

    const factory = data.mock.calls.find((call) => call[0] === 'adminAiChat')?.[1];

    if (typeof factory !== 'function') {
        throw new Error('adminAiChat was not registered with Alpine');
    }

    const component = factory({
        csrfToken: 'token',
        provider: 'gemini',
        providerLabel: 'Gemini',
        modelName: 'model',
        workspace: { id: 1, name: 'Default Workspace' },
        adminUser: { id: 1, name: 'Admin', first_name: 'Admin', email: 'a@b.c' },
        workspaceStats: { sections: 0, students: 0, pendingApprovals: 0 },
        ...config,
    });

    return { data, component };
};

describe('ai-chat-script inline component', () => {
    it('parses without syntax errors', () => {
        expect(() => new Function('window', 'document', source())).not.toThrow();
    });

    it('registers the adminAiChat Alpine component', () => {
        const { data } = loadComponent();

        expect(data).toHaveBeenCalledWith('adminAiChat', expect.any(Function));
    });

    it('initializes the session list from initialSessions', () => {
        const initialSessions = [
            { id: 7, uuid: 'uuid-7', title: 'Draft quiz', mode: 'solo', bot: null, participantBotIds: [] },
        ];
        const { component } = loadComponent({ initialSessions, initialActiveSession: null });

        expect(component.sessions).toEqual(initialSessions);
        expect(component.filteredSessions).toBe(initialSessions);
        expect(component.activeSessionId).toBeNull();
        expect(component.botPicker).toEqual({ coordinator: null, specialists: [] });
    });

    it('restores the active session and bot teams state', () => {
        const initialActiveSession = {
            id: 42,
            uuid: 'uuid-42',
            title: 'Team chat',
            mode: 'group',
            bot: null,
            participantBotIds: [3, 4],
        };
        const { component } = loadComponent({
            initialSessions: [initialActiveSession],
            initialActiveSession,
        });

        expect(component.activeSessionId).toBe(42);
        expect(component.activeSessionUuid).toBe('uuid-42');
    });

    it('builds attachment and conversational completion trace steps cleanly', () => {
        const { component } = loadComponent();
        const steps = component.buildInitialTraceSteps(false, [
            { name: 'rubric.pdf', kind: 'document' },
            { name: 'chart.png', kind: 'image' },
        ]);

        expect(steps.map((s: { label: string }) => s.label)).toEqual([
            'Reading workspace context',
            'Reading rubric.pdf',
            'Placing chart.png',
            'Thinking through your request',
        ]);

        const completed = component.buildCompletedConversationalSteps();
        expect(completed.map((s: { label: string }) => s.label)).toEqual([
            'Reading workspace context',
            'Adding the finishing touches',
        ]);
    });

    it('detects provider failure replies for the admin settings hint', () => {
        const { component } = loadComponent();

        expect(
            component.isErrorReply({
                role: 'assistant',
                typing: false,
                content: 'Sorry, something went wrong. Please try again in a moment.',
            }),
        ).toBe(true);

        expect(
            component.isErrorReply({
                role: 'assistant',
                typing: false,
                content: 'Here are the quiz questions you requested.',
            }),
        ).toBe(false);
    });

    it('provides contextual follow-up prompt pills matching the previous user turn', () => {
        const { component } = loadComponent();
        component.messages = [
            { role: 'user', content: 'hello' },
            { role: 'assistant', content: 'Hi Admin! How can I help today?' },
        ];

        const greetingFollowUps = component.followUpPrompts(component.messages[1], 1);
        expect(greetingFollowUps).toHaveLength(2);
        expect(greetingFollowUps[0].label).toContain('workspace pulse check');

        component.messages = [
            { role: 'user', content: 'How are exam scores looking?' },
            { role: 'assistant', content: 'Your recent exams look healthy.' },
        ];
        const examFollowUps = component.followUpPrompts(component.messages[1], 1);
        expect(examFollowUps[0].label).toContain('submissions');
    });

    it('manages exam draft preview state, inline editing, point totals, and student parts', () => {
        const { component } = loadComponent();
        const examAction = {
            id: 'act-1',
            status: 'pending',
            nonce: 'n'.repeat(64),
            examDraft: {
                actionId: 'act-1',
                revision: 1,
                status: 'pending',
                title: 'Midterm Exam',
                description: 'Read carefully.',
                term: 'Midterm',
                durationMinutes: 45,
                examDateInput: '2026-12-01T09:00',
                endsAtInput: '',
                sectionLabel: 'BSCS-2A (#1)',
                questionCount: 2,
                totalPoints: 3,
                questions: [
                    {
                        text: 'What is FIFO?',
                        type: 'multiple_choice',
                        points: 1,
                        options: [
                            { text: 'Stack', is_correct: false },
                            { text: 'Queue', is_correct: true },
                        ],
                        correct_answer: null,
                    },
                    {
                        text: 'Binary search requires sorted input.',
                        type: 'true_false',
                        points: 2,
                        options: [
                            { text: 'True', is_correct: true },
                            { text: 'False', is_correct: false },
                        ],
                        correct_answer: null,
                    },
                ],
            },
        };

        component.aiActions = [examAction];
        component.openExamPreview(examAction);

        expect(component.examPreviewOpen).toBe(true);
        expect(component.examEditor?.title).toBe('Midterm Exam');
        expect(component.computedExamTotalPoints()).toBe(3);

        // Toggle MC correct option and T/F answer
        component.toggleCorrectOption(0, 0);
        expect(component.examDraftDirty).toBe(true);
        expect(component.examEditor?.questions[0].options[0].is_correct).toBe(true);
        expect(component.examEditor?.questions[0].options[1].is_correct).toBe(false);

        component.setTrueFalseAnswer(1, 1);
        expect(component.examEditor?.questions[1].options[1].is_correct).toBe(true);
        expect(component.examEditor?.questions[1].options[0].is_correct).toBe(false);

        // Add identification question
        component.addExamQuestion('identification');
        expect(component.examEditor?.questions).toHaveLength(3);
        expect(component.computedExamTotalPoints()).toBe(4);

        const parts = component.computedStudentParts();
        expect(parts).toHaveLength(3);
        expect(parts.map((p: { title: string }) => p.title)).toEqual([
            'Part 1: Multiple Choice',
            'Part 2: True/False',
            'Part 3: Identification',
        ]);
        expect(parts[2].questions[0].number).toBe(3);
    });
});
