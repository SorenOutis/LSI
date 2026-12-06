import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it, vi } from 'vitest';

const source = () => {
    const blade = readFileSync(
        join(
            process.cwd(),
            'resources/views/filament/pages/ai-chat-script.blade.php',
        ),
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
    const storage: Record<string, string> = {};
    const fakeWindow: Record<string, unknown> = {
        Alpine: { data },
        innerWidth: 1200,
        location: { search: '' },
        addEventListener: vi.fn(),
        matchMedia: () => ({ matches: false }),
        localStorage: {
            getItem: (key: string) => storage[key] ?? null,
            setItem: (key: string, val: string) => {
                storage[key] = val;
            },
            removeItem: (key: string) => {
                delete storage[key];
            },
        },
    };
    const fakeDocument = {
        addEventListener: vi.fn(),
        querySelector: vi.fn(() => null),
    };

    new Function('window', 'document', source())(fakeWindow, fakeDocument);

    const factory = data.mock.calls.find(
        (call) => call[0] === 'adminAiChat',
    )?.[1];

    if (typeof factory !== 'function') {
        throw new Error('adminAiChat was not registered with Alpine');
    }

    const component = factory({
        csrfToken: 'token',
        provider: 'gemini',
        providerLabel: 'Gemini',
        modelName: 'model',
        workspace: { id: 1, name: 'Default Workspace' },
        adminUser: {
            id: 1,
            name: 'Admin',
            first_name: 'Admin',
            email: 'a@b.c',
        },
        workspaceStats: { sections: 0, students: 0, pendingApprovals: 0 },
        ...config,
    });

    return { data, component };
};

describe('ai-chat-script inline component', () => {
    it('parses without syntax errors', () => {
        expect(
            () => new Function('window', 'document', source()),
        ).not.toThrow();
    });

    it('registers the adminAiChat Alpine component', () => {
        const { data } = loadComponent();

        expect(data).toHaveBeenCalledWith('adminAiChat', expect.any(Function));
    });

    it('initializes the session list from initialSessions', () => {
        const initialSessions = [
            {
                id: 7,
                uuid: 'uuid-7',
                title: 'Draft quiz',
                mode: 'solo',
                bot: null,
                participantBotIds: [],
            },
        ];
        const { component } = loadComponent({
            initialSessions,
            initialActiveSession: null,
        });

        expect(component.sessions).toEqual(initialSessions);
        expect(component.filteredSessions).toBe(initialSessions);
        expect(component.activeSessionId).toBeNull();
        expect(component.botPicker).toEqual({
            coordinator: null,
            specialists: [],
        });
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
                content:
                    'Sorry, something went wrong. Please try again in a moment.',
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

        const greetingFollowUps = component.followUpPrompts(
            component.messages[1],
            1,
        );
        expect(greetingFollowUps).toHaveLength(2);
        expect(greetingFollowUps[0].label).toContain('workspace pulse check');

        component.messages = [
            { role: 'user', content: 'How are exam scores looking?' },
            { role: 'assistant', content: 'Your recent exams look healthy.' },
        ];
        const examFollowUps = component.followUpPrompts(
            component.messages[1],
            1,
        );
        expect(examFollowUps[0].label).toContain('submissions');
    });

    it('offers document format pills when Echo asks how to format a deliverable', () => {
        const { component } = loadComponent();
        component.messages = [
            {
                role: 'user',
                content: 'I need a lesson plan about the OSI model',
            },
            {
                role: 'assistant',
                content:
                    'Happy to draft that. Which format works best — Word, PowerPoint, or Excel?',
            },
        ];

        const chips = component.followUpPrompts(component.messages[1], 1);
        expect(chips.map((chip: { label: string }) => chip.label)).toEqual([
            'Word document (.docx)',
            'PowerPoint deck (.pptx)',
            'Excel workbook (.xlsx)',
        ]);

        component.messages = [
            {
                role: 'user',
                content: 'I need a lesson plan about the OSI model',
            },
            {
                role: 'assistant',
                content: 'Here is the lesson plan outline you asked for.',
            },
        ];
        const withoutQuestion = component.followUpPrompts(
            component.messages[1],
            1,
        );
        expect(
            withoutQuestion.map((chip: { label: string }) => chip.label),
        ).not.toContain('Word document (.docx)');
    });

    it('adds a PDF pill when the deployment can convert PDFs', () => {
        const { component } = loadComponent({ pdfDocumentsEnabled: true });
        component.messages = [
            {
                role: 'user',
                content: 'I need a lesson plan about the OSI model',
            },
            {
                role: 'assistant',
                content:
                    'Happy to draft that. Which format works best — Word, PowerPoint, or Excel?',
            },
        ];

        const chips = component.followUpPrompts(component.messages[1], 1);
        expect(chips.map((chip: { label: string }) => chip.label)).toEqual([
            'Word document (.docx)',
            'PowerPoint deck (.pptx)',
            'Excel workbook (.xlsx)',
            'PDF (.pdf)',
        ]);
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
        expect(component.examEditor?.questions[0].options[0].is_correct).toBe(
            true,
        );
        expect(component.examEditor?.questions[0].options[1].is_correct).toBe(
            false,
        );

        component.setTrueFalseAnswer(1, 1);
        expect(component.examEditor?.questions[1].options[1].is_correct).toBe(
            true,
        );
        expect(component.examEditor?.questions[1].options[0].is_correct).toBe(
            false,
        );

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

    it('handles Auto-approve persistence, skips high-impact writes, and avoids single-step next-step prompts', async () => {
        const { component } = loadComponent({
            workspaceSections: [
                { id: 5, name: 'BSCS-2A', schoolLevel: 'college' },
            ],
            workspaceStudents: [
                { id: 11, name: 'Alice Cruz', sectionIds: [5] },
                { id: 12, name: 'Bob Reyes', sectionIds: [6] },
            ],
        });

        expect(component.autoApprove).toBe(false);
        component.toggleAutoApprove();
        expect(component.autoApprove).toBe(true);

        const approveSpy = vi.fn().mockResolvedValue(undefined);
        component.approveAction = approveSpy;
        component.aiActions = [
            {
                id: 'std-1',
                status: 'pending',
                nonce: 'n'.repeat(64),
                impact: { level: 'standard' },
            },
            {
                id: 'high-1',
                status: 'pending',
                nonce: 'n'.repeat(64),
                impact: { level: 'high' },
            },
        ];

        await component.processAutoApproveQueue();
        expect(approveSpy).toHaveBeenCalledTimes(1);
        expect(approveSpy.mock.calls[0][0].id).toBe('std-1');

        // Single-step action must not trigger multi-step continuation nag
        component.messages = [
            {
                role: 'user',
                content: 'Create a 15-minute draft quiz on Stacks.',
            },
            {
                role: 'assistant',
                content: 'Prepared your draft exam under action_id 123.',
                actionIds: ['std-1'],
            },
        ];
        expect(
            component.hasRemainingMultiStepWork({
                id: 'std-1',
                status: 'executed',
            }),
        ).toBe(false);

        // Chained multi-step prompt triggers continuation awareness
        component.messages = [
            {
                role: 'user',
                content:
                    'Create Section Z and then create a Midterm exam for Section Z.',
            },
            {
                role: 'assistant',
                content:
                    'Staged Section Z. Once approved, then I will create the exam.',
                actionIds: ['std-2'],
            },
        ];
        expect(
            component.hasRemainingMultiStepWork({
                id: 'std-2',
                status: 'executed',
            }),
        ).toBe(true);

        // Workspace section & blocked student filtering helpers
        const previewExamAction = {
            id: 'exam-1',
            status: 'pending',
            nonce: 'n'.repeat(64),
            examDraft: {
                title: 'Test',
                questions: [],
                sectionId: null,
                blockedUserIds: [],
            },
        };
        component.aiActions = [previewExamAction];
        component.openExamPreview(previewExamAction);
        component.updateExamSection('5');
        expect(component.examEditor?.sectionId).toBe(5);
        expect(
            component
                .filteredBlockedStudentOptions()
                .map((s: { name: string }) => s.name),
        ).toEqual(['Alice Cruz']);
        component.toggleBlockedStudent(11);
        expect(component.examSettingsSummary()).toContain('1 Blocked');
    });

    it('unlocks exam metadata, status, and questions on executed exams and locks questions only when submissions exist', () => {
        const { component } = loadComponent();

        const executedUnlocked = {
            id: 'exec-1',
            status: 'executed',
            nonce: null,
            examDraft: {
                actionId: 'exec-1',
                revision: 1,
                status: 'executed',
                createdExamId: 13,
                hasSubmissions: false,
                examStatus: 'draft',
                title: 'Quiz: Queues',
                questions: [
                    {
                        text: 'Q1',
                        type: 'true_false',
                        points: 1,
                        options: [
                            { text: 'True', is_correct: true },
                            { text: 'False', is_correct: false },
                        ],
                    },
                ],
            },
        };
        component.aiActions = [executedUnlocked];
        component.openExamPreview(executedUnlocked);
        expect(component.canEditExamDraft).toBe(true);
        expect(component.canEditExamQuestions).toBe(true);

        component.addExamQuestion('identification');
        expect(component.examEditor?.questions).toHaveLength(2);
        expect(component.examDraftDirty).toBe(true);

        const executedSubmitted = {
            id: 'exec-2',
            status: 'executed',
            nonce: null,
            examDraft: {
                actionId: 'exec-2',
                revision: 2,
                status: 'executed',
                createdExamId: 14,
                hasSubmissions: true,
                examStatus: 'published',
                title: 'Midterm',
                questions: [
                    {
                        text: 'Live Q',
                        type: 'true_false',
                        points: 1,
                        options: [
                            { text: 'True', is_correct: true },
                            { text: 'False', is_correct: false },
                        ],
                    },
                ],
            },
        };
        component.aiActions = [executedSubmitted];
        component.openExamPreview(executedSubmitted);
        expect(component.canEditExamDraft).toBe(true);
        expect(component.canEditExamQuestions).toBe(false);

        component.addExamQuestion('essay');
        expect(component.examEditor?.questions).toHaveLength(1);
    });

    it('supports identification alternatives, enumeration items, matching pairs, and follow-up update actions', () => {
        const { component } = loadComponent();

        const pendingAction = {
            id: 'exec-all-types',
            actionType: 'create_exam',
            status: 'pending',
            nonce: 'n'.repeat(64),
            examDraft: {
                actionId: 'exec-all-types',
                actionType: 'create_exam',
                revision: 1,
                status: 'pending',
                examStatus: 'draft',
                title: 'Comprehensive Exam',
                questions: [],
            },
        };
        component.aiActions = [pendingAction];
        component.syncExamPreviewAfterActionsLoaded();
        expect(component.examPreviewOpen).toBe(true);

        // Add identification + alternative answer
        component.addExamQuestion('identification');
        component.addAcceptedAnswer(0);
        expect(
            component.examEditor?.questions[0].accepted_answers,
        ).toHaveLength(1);
        component.removeAcceptedAnswer(0, 0);
        expect(
            component.examEditor?.questions[0].accepted_answers,
        ).toHaveLength(0);

        // Add enumeration + add item (default 2 items -> 3 items = 3 pts)
        component.addExamQuestion('enumeration');
        component.addEnumerationItem(1);
        expect(
            component.examEditor?.questions[1].enumeration_items,
        ).toHaveLength(3);
        expect(
            component.questionPoints(component.examEditor?.questions[1]),
        ).toBe(3);

        // Add matching + add pair (default 2 pairs -> 3 pairs = 3 pts)
        component.addExamQuestion('matching');
        component.addMatchingPair(2);
        expect(component.examEditor?.questions[2].matching_items).toHaveLength(
            3,
        );
        expect(
            component.questionPoints(component.examEditor?.questions[2]),
        ).toBe(3);
        expect(
            component.pairAnswersForStudent(component.examEditor?.questions[2])
                .length,
        ).toBeGreaterThanOrEqual(2);

        // Total points: 1 (id) + 3 (enum) + 3 (matching) = 7
        expect(component.computedExamTotalPoints()).toBe(7);
        const parts = component.computedStudentParts();
        expect(parts.map((p: { title: string }) => p.title)).toEqual([
            'Part 1: Identification',
            'Part 2: Enumeration',
            'Part 3: Matching Type',
        ]);

        // Unseen auto-approved update_exam action switches preview to the latest revision
        const followUpUpdate = {
            id: 'upd-1',
            actionType: 'update_exam',
            status: 'executed',
            nonce: null,
            examDraft: {
                actionId: 'upd-1',
                actionType: 'update_exam',
                targetExamId: 13,
                createdExamId: 13,
                revision: 2,
                status: 'executed',
                examStatus: 'published',
                title: 'Comprehensive Exam',
                questions: [
                    {
                        text: 'Revised Q1',
                        type: 'multiple_choice',
                        points: 2,
                        options: [
                            { text: 'A', is_correct: true },
                            { text: 'B', is_correct: false },
                        ],
                    },
                ],
            },
        };
        component.aiActions = [followUpUpdate, pendingAction];
        component.syncExamPreviewAfterActionsLoaded();
        expect(component.examPreviewActionId).toBe('upd-1');
        expect(component.examEditor?.questions[0].text).toBe('Revised Q1');
        expect(component.canEditExamDraft).toBe(true);
    });

    it('hydrates initialMessages synchronously on init and guards selectSession against welcome-screen flash and stale responses', async () => {
        const fetchMock = vi.fn().mockImplementation(async (url: string) => {
            if (url.includes('/api/ai-actions')) {
                return { ok: true, json: async () => ({ data: [] }) };
            }
            return { ok: true, json: async () => ({ data: [] }) };
        });
        vi.stubGlobal('fetch', fetchMock);

        const { component } = loadComponent({
            initialActiveSession: {
                id: 42,
                uuid: 'uuid-42',
                title: 'Existing Chat',
                mode: 'solo',
                bot: null,
                participantBotIds: [],
            },
            initialMessages: [
                {
                    id: 1,
                    role: 'user',
                    content: 'Hello Echo',
                    activitySteps: [],
                    attachments: [],
                },
                {
                    id: 2,
                    role: 'assistant',
                    content: 'Hi Admin!',
                    activitySteps: [],
                    attachments: [],
                },
            ],
        });
        component.$watch = vi.fn();
        component.$nextTick = (cb: () => void) => cb();
        component.$refs = {};
        component.scrollToBottom = vi.fn();
        component.init();

        expect(component.isLoadingSession).toBe(false);
        expect(component.messages).toHaveLength(2);
        expect(component.messages[0].content).toBe('Hello Echo');
        expect(
            fetchMock.mock.calls.some((call) =>
                String(call[0]).includes('/messages'),
            ),
        ).toBe(false);

        // Switching sessions sets isLoadingSession synchronously before messages clear,
        // and drops stale out-of-order responses when a second switch starts immediately.
        let resolveFirst!: (value: unknown) => void;
        let resolveSecond!: (value: unknown) => void;
        const switchFetch = vi.fn((url: string) => {
            if (url.includes('/api/chats/u-101/messages')) {
                return new Promise((resolve) => {
                    resolveFirst = resolve;
                });
            }
            if (url.includes('/api/chats/u-102/messages')) {
                return new Promise((resolve) => {
                    resolveSecond = resolve;
                });
            }
            return Promise.resolve({
                ok: true,
                json: async () => ({ data: [] }),
            });
        });
        vi.stubGlobal('fetch', switchFetch);

        const firstPromise = component.selectSession(
            { id: 101, uuid: 'u-101', title: 'First' },
            false,
        );
        expect(component.isLoadingSession).toBe(true);
        expect(component.messages).toHaveLength(0);

        const secondPromise = component.selectSession(
            { id: 102, uuid: 'u-102', title: 'Second' },
            false,
        );
        expect(component.isLoadingSession).toBe(true);

        resolveSecond({
            ok: true,
            json: async () => ({
                session: { id: 102, uuid: 'u-102', title: 'Second' },
                data: [{ id: 20, role: 'user', content: 'Second session msg' }],
            }),
        });
        await secondPromise;
        expect(component.isLoadingSession).toBe(false);
        expect(
            component.messages.map((m: { content: string }) => m.content),
        ).toEqual(['Second session msg']);

        resolveFirst({
            ok: true,
            json: async () => ({
                session: { id: 101, uuid: 'u-101', title: 'First' },
                data: [{ id: 10, role: 'user', content: 'Stale first msg' }],
            }),
        });
        await firstPromise;
        expect(
            component.messages.map((m: { content: string }) => m.content),
        ).toEqual(['Second session msg']);
        vi.unstubAllGlobals();
    });

    it('supports slash commands, @mentions, edit-and-rerun, feedback, model switching, style preferences, and artifact canvas', async () => {
        const { component } = loadComponent({
            isSuperAdmin: true,
            availableModels: [
                {
                    id: 'gemini-3.5-flash',
                    label: 'Gemini 3.5 Flash',
                    tier: 'Balanced',
                },
                {
                    id: 'gemini-2.5-pro',
                    label: 'Gemini 2.5 Pro',
                    tier: 'Reasoning',
                },
            ],
            workspaceSections: [
                { id: 5, name: 'BSCS 3A', schoolLevel: 'college' },
            ],
            workspaceStudents: [
                { id: 11, name: 'Angeline Cabrera', sectionIds: [5] },
            ],
        });
        component.$nextTick = (cb: () => void) => cb();
        component.$refs = {};

        // Slash command prefills composer without sending
        component.inputMessage = '/ann';
        component.handleComposerInput({ target: { selectionStart: 4 } });
        expect(component.composerMenuOpen).toBe(true);
        expect(component.composerMenuMode).toBe('slash');
        expect(component.composerMenuItems[0].command).toBe('/announcement');
        component.selectComposerMenuItem(component.composerMenuItems[0]);
        expect(component.inputMessage).toContain('announcement');
        expect(component.composerMenuOpen).toBe(false);

        // Local @mention filters workspace sections/students
        component.inputMessage = 'Check @BSCS';
        component.handleComposerInput({ target: { selectionStart: 11 } });
        expect(component.composerMenuOpen).toBe(true);
        expect(component.composerMenuMode).toBe('mention');
        expect(component.composerMenuItems[0].insertText).toBe(
            '@Section "BSCS 3A"',
        );
        component.selectComposerMenuItem(component.composerMenuItems[0]);
        expect(component.inputMessage).toContain('@Section "BSCS 3A" ');

        // Edit & re-run truncates downstream messages and passes editMessageId
        const sendSpy = vi.fn().mockResolvedValue(undefined);
        component.sendMessage = sendSpy;
        component.messages = [
            { id: 1, role: 'user', content: 'Original question' },
            { id: 2, role: 'assistant', content: 'Original answer' },
        ];
        component.startEditMessage(0);
        component.editingMessageText = 'Updated question';
        component.submitEditedMessage(0);
        expect(component.messages).toHaveLength(0);
        expect(sendSpy).toHaveBeenCalledWith('Updated question', false, {
            editMessageId: 1,
            truncateFromIndex: 0,
        });

        // Artifact preview opens announcement draft cleanly and closes exam preview
        component.examPreviewOpen = true;
        component.openArtifactPreview({
            id: 'act-ann-1',
            status: 'pending',
            nonce: 'n'.repeat(64),
            artifactDraft: {
                kind: 'announcement',
                title: 'Midterm Schedule',
                description: 'Exams start Monday.',
                link: null,
                revision: 1,
            },
        });
        expect(component.examPreviewOpen).toBe(false);
        expect(component.artifactPreviewOpen).toBe(true);
        expect(component.artifactEditor.title).toBe('Midterm Schedule');
    });
});

describe('composer slash menu', () => {
    it('ships templates with bracketed placeholders instead of empty holes', () => {
        const { component } = loadComponent();

        component.slashCommands.forEach(
            (command: { command: string; template: string }) => {
                expect(command.template.trim()).toBe(command.template);
                expect(command.template).not.toMatch(/\s{2,}/);
                expect(command.template).not.toMatch(/""/);

                const opens = (command.template.match(/\[/g) || []).length;
                const closes = (command.template.match(/\]/g) || []).length;

                expect(closes).toBe(opens);
            },
        );
    });

    it('leaves a selectable placeholder behind for the commands that need a subject', () => {
        const { component } = loadComponent();
        const placeholders = component.slashCommands
            .filter((command: { template: string }) =>
                command.template.includes('['),
            )
            .map((command: { template: string }) =>
                command.template.slice(
                    command.template.indexOf('['),
                    command.template.indexOf(']') + 1,
                ),
            );

        expect(placeholders).toEqual(
            expect.arrayContaining([
                '[section]',
                '[title]',
                '[name]',
                '[assignment]',
            ]),
        );
    });

    it('finds the first placeholder at or after the insertion point', () => {
        const { component } = loadComponent();
        const template =
            'Create an assignment titled [title] worth [points] points due [due date].';

        const first = component.findPlaceholderRange(template, 0);
        expect(template.slice(first.start, first.end)).toBe('[title]');

        const second = component.findPlaceholderRange(template, first.end);
        expect(template.slice(second.start, second.end)).toBe('[points]');

        expect(
            component.findPlaceholderRange(
                'Give me a workspace pulse check.',
                0,
            ),
        ).toBeNull();
        expect(component.findPlaceholderRange('[unclosed', 0)).toBeNull();
    });

    it('clamps the menu height to the space above the composer', () => {
        const { component } = loadComponent();
        const at = (top: number) => ({
            getBoundingClientRect: () => ({ top }),
        });

        expect(component.measureComposerMenuSpace(at(192))).toBe(116);
        expect(component.measureComposerMenuSpace(at(900))).toBe(224);
        expect(component.measureComposerMenuSpace(at(0))).toBe(224);
        expect(component.measureComposerMenuSpace(null)).toBe(224);
        expect(component.composerMenuMaxHeight).toBe(224);
    });
});

describe('study deck draft preview canvas', () => {
    it('manages studyDeckDraft preview state, inline card edits, cloze masking, and student flip state', () => {
        const { component } = loadComponent();
        const deckAction = {
            id: 'sd-act-1',
            status: 'pending',
            nonce: 'n'.repeat(64),
            studyDeckDraft: {
                actionId: 'sd-act-1',
                revision: 1,
                status: 'pending',
                title: 'TCP/IP Study Deck',
                subject: 'Networking',
                description: 'Core protocol concepts',
                deckStatus: 'draft',
                sectionIds: [1],
                newCardsPerDay: 20,
                reviewsPerDay: 100,
                cardCount: 2,
                practiceCardCount: 1,
                cards: [
                    {
                        type: 'cloze',
                        front: 'HTTP runs on port {{c1::80}} by default.',
                        back: 'Plaintext web traffic.',
                        explanation: 'HTTPS uses 443.',
                    },
                    {
                        type: 'multiple_choice',
                        front: 'Which layer handles IP routing?',
                        back: 'Network Layer',
                        answer_text: 'A',
                        options: [
                            {
                                label: 'A',
                                text: 'Network Layer',
                                is_correct: true,
                            },
                            {
                                label: 'B',
                                text: 'Data Link Layer',
                                is_correct: false,
                            },
                        ],
                    },
                ],
            },
        };

        component.aiActions = [deckAction];
        component.openStudyDeckPreview(deckAction);

        expect(component.studyDeckPreviewOpen).toBe(true);
        expect(component.studyDeckEditor.title).toBe('TCP/IP Study Deck');
        expect(component.computedStudyDeckPracticeCount()).toBe(1);
        expect(
            component.studyDeckPreviewCardPrompt(
                component.activePreviewStudyCard,
            ),
        ).toBe('HTTP runs on port [...] by default.');
        expect(
            component.studyDeckPreviewCardAnswer(
                component.activePreviewStudyCard,
            ),
        ).toContain('HTTP runs on port 80 by default.');

        component.stepStudyDeckPreview(1);
        expect(component.studyDeckPreviewIndex).toBe(1);
        expect(
            component.studyDeckPreviewCardAnswer(
                component.activePreviewStudyCard,
            ),
        ).toBe('Network Layer');

        component.addStudyDeckCard('identification');
        expect(component.studyDeckEditor.cards).toHaveLength(3);
        expect(component.computedStudyDeckPracticeCount()).toBe(2);
        expect(component.studyDeckDraftDirty).toBe(true);
    });
});
