    <script>
        function registerAdminAiChat() {
            if (!window.Alpine) return;
            // livewire:navigated fires on every SoftNavigation; re-registering
            // the same Alpine.data name every time is wasteful and Alpine
            // warns about duplicates.
            if (window.adminAiChatRegistered) return;
            window.adminAiChatRegistered = true;
            window.Alpine.data('adminAiChat', (config) => ({
                csrfToken: config.csrfToken,
                provider: config.provider,
                providerLabel: config.providerLabel,
                modelName: config.modelName,
                availableModels: Array.isArray(config.availableModels) ? config.availableModels : [],
                isSuperAdmin: Boolean(config.isSuperAdmin),
                pdfDocumentsEnabled: Boolean(config.pdfDocumentsEnabled),
                modelMenuOpen: false,
                modelSwitching: false,
                customModelInput: '',
                userPreferences: config.userPreferences || { responseStyle: 'balanced', customInstructions: '' },
                styleMenuOpen: false,
                styleDraft: null,
                preferencesSaving: false,
                preferencesSavedMessage: null,
                preferencesError: null,
                workspaceEntities: Array.isArray(config.workspaceEntities) ? config.workspaceEntities : [],
                aiSettingsUrl: config.aiSettingsUrl || '/admin/ai-settings',
                workspace: config.workspace,
                adminUser: config.adminUser,
                botPicker: config.botPicker || { coordinator: null, specialists: [] },
                selectedBot: '',
                teamBotIds: [],
                activeSessionMode: 'solo',
                activeBotId: null,
                sessions: config.initialSessions || [],
                initialActiveSession: config.initialActiveSession || null,
                initialMessages: Array.isArray(config.initialMessages) ? config.initialMessages : null,
                isLoadingSession: false,
                _sessionLoadSeq: 0,
                workspaceStats: config.workspaceStats || {},
                workspaceSections: config.workspaceSections || [],
                workspaceStudents: config.workspaceStudents || [],

                // Attachments & drag/drop state
                attachments: [],
                isDragging: false,
                dragDepth: 0,
                attachmentError: null,
                attachmentErrorTimer: null,

                // Start with the history sidebar closed on phones and in the
                // installed app — it covers the whole chat there. Desktop
                // browsers keep it open.
                sidebarOpen: typeof window !== 'undefined'
                    ? window.innerWidth >= 768 && ! window.matchMedia('(display-mode: standalone)').matches
                    : true,
                pinnedToBottom: true,
                copiedMessageId: null,
                speakingContent: null,
                showNewMessages: false,
                searchQuery: '',
                searchResults: [],
                activeSessionId: config.initialActiveSession ? config.initialActiveSession.id : null,
                activeSessionUuid: config.initialActiveSession ? config.initialActiveSession.uuid : null,
                linkCopied: false,
                messages: [],
                aiActions: [],
                inputMessage: '',
                isStreaming: false,
                abortController: null,
                actionLoading: {},
                expirationNow: Date.now(),
                continuationActionId: null,
                continuationInterval: null,
                continuationCountdown: 0,
                continuationFollowUp: '',

                isListening: false,
                voiceSupported: (typeof window !== 'undefined' && ('webkitSpeechRecognition' in window || 'SpeechRecognition' in window)),
                voiceRecognition: null,
                voiceError: null,
                voiceErrorTimer: null,
                isSpeaking: false,

                examPreviewOpen: false,
                examPreviewActionId: null,
                examPreviewTab: 'key',
                examEditor: null,
                examDraftDirty: false,
                examSaving: false,
                examSaveMessage: null,
                examSaveError: null,
                seenExamActionIds: [],
                advancedExamSettingsOpen: false,
                blockedStudentSearch: '',

                studyDeckPreviewOpen: false,
                studyDeckPreviewActionId: null,
                studyDeckPreviewTab: 'key',
                studyDeckPreviewIndex: 0,
                studyDeckPreviewFlipped: false,
                studyDeckEditor: null,
                studyDeckDraftDirty: false,
                studyDeckSaving: false,
                studyDeckSaveMessage: null,
                studyDeckSaveError: null,
                seenStudyDeckActionIds: [],

                isEmbedded: new URLSearchParams(window.location.search).has('embed'),

                autoApprove: false,
                autoApprovedActionIds: [],
                autoStepCount: 0,

                editingMessageIndex: null,
                editingMessageText: '',

                composerMenuOpen: false,
                composerMenuMode: 'slash',
                composerMenuItems: [],
                composerMenuIndex: 0,
                composerMenuMaxHeight: 224,
                _composerTriggerInfo: null,
                _mentionTimer: null,
                slashCommands: [
                    { key: 'quiz', command: '/quiz', label: 'Draft Quiz', description: 'Create a draft quiz with questions', template: 'Create a 20-minute draft quiz for [section] with 5 multiple-choice questions.' },
                    { key: 'flashcards', command: '/flashcards', label: 'Draft Study Deck', description: 'Create a spaced-repetition flashcard deck', template: 'Create a study deck titled [title] for [subject] with 6 mixed flashcards (multiple choice, cloze, true/false, and identification).' },
                    { key: 'announcement', command: '/announcement', label: 'Post Announcement', description: 'Draft a student announcement', template: 'Draft an announcement for students about [topic].' },
                    { key: 'assignment', command: '/assignment', label: 'Create Assignment', description: 'Stage a new assignment', template: 'Create an assignment titled [title] worth [points] points due [due date].' },
                    { key: 'overview', command: '/overview', label: 'Workspace Pulse', description: 'Students, sections & exams summary', template: 'Give me a quick overview of students, active sections, exams, and pending grading.' },
                    { key: 'students', command: '/students', label: 'Lookup Student', description: 'Search enrolled students', template: 'Look up student [name].' },
                    { key: 'at-risk', command: '/at-risk', label: 'At-Risk Students', description: 'Flag students needing support', template: 'Show students who may be at risk or falling behind in this workspace.' },
                    { key: 'grades', command: '/grades', label: 'Review Submissions', description: 'List pending exam submissions', template: 'List submissions waiting for review across my published exams.' },
                    { key: 'rubric', command: '/rubric', label: 'Draft Rubric', description: 'Generate a structured grading rubric', template: 'Create a structured grading rubric table in Markdown for [assignment].' },
                ],

                artifactPreviewOpen: false,
                artifactPreviewActionId: null,
                artifactPreviewTab: 'edit',
                artifactEditor: null,
                artifactDirty: false,
                artifactSaving: false,
                artifactSaveMessage: null,
                artifactSaveError: null,
                activeMessageArtifact: null,
                seenArtifactActionIds: [],

                _streamRafId: null,
                _pendingStreamText: null,
                _pendingStreamTargetIndex: null,

                init() {
                    if (window.EchoChat && typeof window.EchoChat.setWorkspaceEntities === 'function') {
                        window.EchoChat.setWorkspaceEntities(this.workspaceEntities || []);
                    }
                    this.isListening = false;
                    this.isStreaming = false;
                    this.voiceError = null;
                    this.isSpeaking = false;
                    this.speakingContent = null;

                    try {
                        this.autoApprove = window.localStorage.getItem('echoAi.autoApprove') === '1';
                    } catch (e) {
                        this.autoApprove = false;
                    }

                    this.bindEmbedMessaging();

                    const rememberSession = () => {
                        try {
                            const identifier = this.activeSessionUuid || (this.activeSessionId ? String(this.activeSessionId) : '');

                            if (identifier) {
                                window.localStorage.setItem('echoAiChatHead.session', identifier);
                            } else {
                                window.localStorage.removeItem('echoAiChatHead.session');
                            }
                        } catch (e) {}
                    };

                    this.$watch('activeSessionUuid', rememberSession);
                    this.$watch('activeSessionId', rememberSession);

                    this.$nextTick(() => {
                        if (this.$refs.welcomeComposerInput && !this.activeSessionId) {
                            this.$refs.welcomeComposerInput.focus();
                        }
                    });

                    // Keep approval-window countdowns fresh while a card is open.
                    if (this.expirationTimer) {
                        clearInterval(this.expirationTimer);
                    }
                    this.expirationTimer = setInterval(() => {
                        this.expirationNow = Date.now();
                    }, 30000);

                    const urlParams = new URLSearchParams(window.location.search);
                    const requestedParam = urlParams.get('c') || urlParams.get('session');

                    if (this.initialActiveSession && Array.isArray(this.initialMessages)) {
                        this.activeSessionId = this.initialActiveSession.id;
                        this.activeSessionUuid = this.initialActiveSession.uuid || null;
                        this.activeSessionMode = this.initialActiveSession.mode || 'solo';
                        this.activeBotId = this.initialActiveSession.bot ? this.initialActiveSession.bot.id : null;
                        this.teamBotIds = Array.isArray(this.initialActiveSession.participantBotIds)
                            ? [...this.initialActiveSession.participantBotIds]
                            : [];
                        this.messages = this.mapServerMessages(this.initialMessages);
                        this.scrollToBottom(true);
                        this.$nextTick(() => {
                            if (this.$refs.composerInput) {
                                this.$refs.composerInput.focus();
                            }
                        });
                        this.loadAiActions(this.activeSessionId).then(() => {
                            this.associateActionsWithMessages();
                        });
                    } else if (this.initialActiveSession) {
                        this.selectSession(this.initialActiveSession, false);
                    } else if (requestedParam && requestedParam !== 'undefined' && requestedParam !== 'null') {
                        this.selectSession(requestedParam, false);
                    }

                    window.addEventListener('popstate', this._popStateHandler = () => {
                        if (this.isStreaming) return;
                        const currentParams = new URLSearchParams(window.location.search);
                        const targetUuid = currentParams.get('c') || currentParams.get('session');

                        if (targetUuid && targetUuid !== 'undefined' && targetUuid !== 'null') {
                            if (this.activeSessionUuid !== targetUuid && String(this.activeSessionId) !== String(targetUuid)) {
                                this.selectSession(targetUuid, false);
                            }
                        } else {
                            if (this.activeSessionId !== null || this.activeSessionUuid !== null) {
                                this._sessionLoadSeq++;
                                this.isLoadingSession = false;
                                this.activeSessionId = null;
                                this.activeSessionUuid = null;
                                this.messages = [];
                                this.aiActions = [];
                                this.inputMessage = '';
                                this.$nextTick(() => {
                                    if (this.$refs.welcomeComposerInput) {
                                        this.$refs.welcomeComposerInput.focus();
                                    }
                                });
                            }
                        }
                    });
                },

                destroy() {
                    if (this.expirationTimer) {
                        clearInterval(this.expirationTimer);
                        this.expirationTimer = null;
                    }
                    if (this.searchTimer) {
                        clearTimeout(this.searchTimer);
                        this.searchTimer = null;
                    }
                    if (this.streamingTimer) {
                        clearInterval(this.streamingTimer);
                        this.streamingTimer = null;
                    }
                    if (this.continuationInterval) {
                        clearInterval(this.continuationInterval);
                        this.continuationInterval = null;
                    }
                    if (this.voiceErrorTimer) {
                        clearTimeout(this.voiceErrorTimer);
                        this.voiceErrorTimer = null;
                    }
                    if (this.attachmentErrorTimer) {
                        clearTimeout(this.attachmentErrorTimer);
                        this.attachmentErrorTimer = null;
                    }
                    if (this._mentionTimer) {
                        clearTimeout(this._mentionTimer);
                        this._mentionTimer = null;
                    }
                    if (this._streamRafId && typeof cancelAnimationFrame === 'function') {
                        cancelAnimationFrame(this._streamRafId);
                        this._streamRafId = null;
                    }
                    (this.attachments || []).forEach((att) => {
                        if (att.url) {
                            try { URL.revokeObjectURL(att.url); } catch (e) {}
                        }
                    });
                    if (this.abortController) {
                        try {
                            this.abortController.abort();
                        } catch (e) {
                            // Already aborted.
                        }
                        this.abortController = null;
                    }
                    if (this._popStateHandler) {
                        window.removeEventListener('popstate', this._popStateHandler);
                        this._popStateHandler = null;
                    }
                    this.stopVoice();
                    this.stopSpeaking();
                },

                get timeOfDayGreeting() {
                    const hour = new Date().getHours();
                    if (hour >= 5 && hour < 12) return 'Good morning';
                    if (hour >= 12 && hour < 17) return 'Good afternoon';
                    if (hour >= 17 && hour < 22) return 'Good evening';
                    return 'Working late';
                },

                get currentDateFormatted() {
                    return new Intl.DateTimeFormat('en-US', {
                        weekday: 'long',
                        month: 'short',
                        day: 'numeric'
                    }).format(new Date());
                },

                get greetingSubtext() {
                    const stats = this.workspaceStats || {};
                    const parts = [];

                    if (stats.sections > 0) {
                        parts.push(stats.sections + (stats.sections === 1 ? ' section' : ' sections'));
                    }
                    if (stats.students > 0) {
                        parts.push(stats.students + (stats.students === 1 ? ' student' : ' students'));
                    }
                    if (stats.pendingApprovals > 0) {
                        parts.push(stats.pendingApprovals + (stats.pendingApprovals === 1 ? ' approval waiting' : ' approvals waiting'));
                    }

                    if (parts.length > 0) {
                        return parts.join(' · ');
                    }

                    return 'Ask Echo about exams, grades, submissions, or announcements.';
                },

                get firstName() {
                    if (this.adminUser && this.adminUser.first_name) {
                        return this.adminUser.first_name;
                    }
                    const raw = (this.adminUser && this.adminUser.name) ? this.adminUser.name : '';
                    const fallback = raw.trim().split(/\s+/)[0];
                    return fallback || 'Admin';
                },

                get timeGreeting() {
                    return this.timeOfDayGreeting;
                },

                get greetingLine() {
                    return this.firstName
                        ? `${this.timeGreeting}, ${this.firstName}`
                        : this.timeGreeting;
                },

                get filteredSessions() {
                    const q = this.searchQuery.trim().toLowerCase();
                    if (!q) {
                        return this.sessions;
                    }
                    const localMatches = this.sessions.filter(s => (s.title || '').toLowerCase().includes(q));
                    const serverMatches = (this.searchResults || []).filter(s => !localMatches.some(l => String(l.id) === String(s.id)));
                    return [...localMatches, ...serverMatches];
                },

                searchTimer: null,

                fetchSearchResults() {
                    const q = this.searchQuery.trim();
                    if (this.searchTimer) {
                        clearTimeout(this.searchTimer);
                    }
                    if (q.length < 2) {
                        this.searchResults = [];
                        return;
                    }
                    this.searchTimer = setTimeout(async () => {
                        try {
                            const res = await fetch('/api/chats/search?q=' + encodeURIComponent(q), {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                            });
                            if (res.ok) {
                                const data = await res.json();
                                this.searchResults = data.data || [];
                            }
                        } catch (e) {}
                    }, 300);
                },

                get groupedSessions() {
                    const today = [];
                    const yesterday = [];
                    const previousWeek = [];
                    const older = [];

                    const now = new Date();
                    const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
                    const startOfYesterday = startOfToday - (24 * 60 * 60 * 1000);
                    const startOf7Days = startOfToday - (7 * 24 * 60 * 1000);

                    this.filteredSessions.forEach(session => {
                        const time = session.updated_at ? new Date(session.updated_at).getTime() : 0;
                        if (time >= startOfToday) {
                            today.push(session);
                        } else if (time >= startOfYesterday) {
                            yesterday.push(session);
                        } else if (time >= startOf7Days) {
                            previousWeek.push(session);
                        } else {
                            older.push(session);
                        }
                    });

                    return { today, yesterday, previousWeek, older };
                },

                mapServerMessages(rawList) {
                    return (Array.isArray(rawList) ? rawList : []).map(m => {
                        const rawSteps = Array.isArray(m.activitySteps) ? m.activitySteps : [];
                        const hasToolSteps = rawSteps.length > 0;
                        const hasSavedTrace = m.role === 'assistant' && (hasToolSteps || Boolean(m.thinking) || Boolean(m.thinkingMs));
                        const resolvedSteps = hasToolSteps
                            ? rawSteps
                            : (hasSavedTrace ? this.buildCompletedConversationalSteps() : []);
                        return {
                            id: m.id,
                            role: m.role,
                            content: m.content,
                            attachments: Array.isArray(m.attachments) ? m.attachments : [],
                            feedback: m.feedback || null,
                            feedbackNote: m.feedbackNote || null,
                            thinking: m.thinking || null,
                            thinkingMs: m.thinkingMs || (hasSavedTrace ? 1 : null),
                            thinkingOpen: false,
                            traceOpen: hasToolSteps || Boolean(m.thinking),
                            typing: false,
                            createdAt: m.createdAt || null,
                            actionIds: [],
                            activity: hasSavedTrace ? {
                                title: 'Completed',
                                status: 'completed',
                                hasToolCalls: hasToolSteps,
                                hasStaging: false,
                                steps: resolvedSteps,
                            } : null,
                        };
                    });
                },

                async selectSession(target, updateUrl = true) {
                    if (this.isStreaming) return;
                    if (!target || target === 'undefined' || target === 'null') return;

                    let session = null;
                    let identifier = target;

                    if (typeof target === 'object' && target !== null) {
                        session = target;
                        identifier = target.uuid || target.id;
                    } else if (target) {
                        session = this.sessions.find(s => s.uuid === target || String(s.id) === String(target));
                        identifier = target;
                    }

                    if (!identifier || identifier === 'undefined' || identifier === 'null') return;

                    const seq = ++this._sessionLoadSeq;
                    if (typeof window !== 'undefined' && window.innerWidth < 768) {
                        this.sidebarOpen = false;
                    }

                    if (session) {
                        this.activeSessionId = session.id;
                        this.activeSessionUuid = session.uuid || null;
                        this.activeSessionMode = session.mode || 'solo';
                        this.activeBotId = session.bot ? session.bot.id : null;
                        this.teamBotIds = Array.isArray(session.participantBotIds) ? [...session.participantBotIds] : [];
                    } else {
                        if (typeof identifier === 'number' || (typeof identifier === 'string' && /^\d+$/.test(identifier))) {
                            this.activeSessionId = parseInt(identifier, 10);
                            this.activeSessionUuid = null;
                        } else {
                            this.activeSessionId = null;
                            this.activeSessionUuid = String(identifier);
                        }
                    }

                    const urlParam = this.activeSessionUuid || (this.activeSessionId ? String(this.activeSessionId) : null) || (identifier ? String(identifier) : null);
                    if (updateUrl && urlParam && urlParam !== 'undefined' && urlParam !== 'null') {
                        const url = new URL(window.location.href);
                        url.searchParams.set('c', urlParam);
                        url.searchParams.delete('session');
                        window.history.pushState({ sessionUuid: urlParam }, '', url.toString());
                    }

                    this.isLoadingSession = true;
                    this.messages = [];
                    this.aiActions = [];
                    this.resetExamPreviewState();
                    this.resetStudyDeckPreviewState();
                    this.resetArtifactPreviewState();
                    this.cancelEditMessage();
                    this.closeComposerMenu();

                    try {
                        const res = await fetch(`/api/chats/${identifier}/messages`, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        });
                        if (seq !== this._sessionLoadSeq) return;

                        if (res.ok) {
                            const data = await res.json();
                            if (seq !== this._sessionLoadSeq) return;

                            if (data.session) {
                                this.activeSessionId = data.session.id;
                                this.activeSessionUuid = data.session.uuid;
                                if (!this.sessions.some(s => s.id === data.session.id)) {
                                    this.sessions.unshift({
                                        id: data.session.id,
                                        uuid: data.session.uuid,
                                        title: data.session.title || 'New chat',
                                        updated_at: data.session.updated_at,
                                        updated_at_human: data.session.updated_at_human || 'recently'
                                    });
                                }
                            }

                            this.messages = this.mapServerMessages(data.data || []);
                            this.scrollToBottom(true);
                            this.$nextTick(() => {
                                if (this.$refs.composerInput) {
                                    this.$refs.composerInput.focus();
                                }
                            });
                        }
                        await this.loadAiActions(this.activeSessionId || identifier);
                        if (seq !== this._sessionLoadSeq) return;
                        this.associateActionsWithMessages();
                    } catch (e) {
                        console.error('Error loading session messages:', e);
                    } finally {
                        if (seq === this._sessionLoadSeq) {
                            this.isLoadingSession = false;
                        }
                    }
                },

                newChat() {
                    if (this.isStreaming) return;
                    this._sessionLoadSeq++;
                    this.isLoadingSession = false;
                    this.activeSessionId = null;
                    this.activeSessionUuid = null;
                    this.messages = [];
                    this.aiActions = [];
                    this.resetExamPreviewState();
                    this.resetStudyDeckPreviewState();
                    this.resetArtifactPreviewState();
                    this.cancelEditMessage();
                    this.closeComposerMenu();
                    this.inputMessage = '';

                    const url = new URL(window.location.href);
                    url.searchParams.delete('c');
                    url.searchParams.delete('session');
                    const cleanUrl = url.pathname + (url.search ? url.search : '');
                    window.history.pushState({}, '', cleanUrl);

                    this.$nextTick(() => {
                        if (this.$refs.welcomeComposerInput) {
                            this.$refs.welcomeComposerInput.focus();
                        }
                    });
                },

                async createChatSession() {
                    try {
                        const payload = {};
                        if (this.selectedBot === 'team') {
                            if (!Array.isArray(this.teamBotIds) || this.teamBotIds.length === 0) {
                                alert('Choose at least one specialist for a team chat.');
                                return null;
                            }
                            payload.mode = 'group';
                            payload.participant_bot_ids = this.teamBotIds.map((id) => parseInt(id, 10));
                        } else if (this.selectedBot) {
                            payload.bot_id = parseInt(this.selectedBot, 10);
                        }

                        const res = await fetch('/api/chats', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify(payload)
                        });
                        if (!res.ok) {
                            const error = await res.json().catch(() => null);
                            alert((error && (error.message || (error.errors && Object.values(error.errors).flat().join(' ')))) || 'Could not create the chat session.');
                            return null;
                        }
                        const json = await res.json();
                        const newSession = {
                            id: json.session.id,
                            uuid: json.session.uuid,
                            title: 'New chat',
                            updated_at: new Date().toISOString(),
                            updated_at_human: 'just now'
                        };
                        this.sessions.unshift(newSession);
                        this.activeSessionId = newSession.id;
                        this.activeSessionUuid = newSession.uuid;

                        const url = new URL(window.location.href);
                        url.searchParams.set('c', newSession.uuid || newSession.id);
                        url.searchParams.delete('session');
                        window.history.pushState({ sessionUuid: newSession.uuid || newSession.id }, '', url.toString());

                        return newSession.id;
                    } catch (e) {
                        console.error('Error creating new chat session:', e);
                    }
                    return null;
                },

                async confirmDeleteSession(sessionId) {
                    if (!confirm('Are you sure you want to delete this conversation?')) return;
                    try {
                        const res = await fetch(`/api/chats/${sessionId}`, {
                            method: 'DELETE',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        });
                        if (res.ok) {
                            this.sessions = this.sessions.filter(s => s.id !== sessionId);
                            if (this.activeSessionId === sessionId) {
                                if (this.sessions.length > 0) {
                                    this.selectSession(this.sessions[0]);
                                } else {
                                    this.newChat();
                                }
                            }
                        }
                    } catch (e) {
                        console.error('Error deleting session:', e);
                    }
                },

                async copyConversationLink(item = null) {
                    const targetUuid = (item && (item.uuid || item.id)) || this.activeSessionUuid || this.activeSessionId;
                    if (!targetUuid) return;

                    const url = new URL(window.location.href);
                    url.searchParams.set('c', targetUuid);
                    url.searchParams.delete('session');
                    const fullUrl = url.toString();

                    try {
                        if (navigator.clipboard && window.isSecureContext) {
                            await navigator.clipboard.writeText(fullUrl);
                        } else {
                            const textarea = document.createElement('textarea');
                            textarea.value = fullUrl;
                            textarea.style.position = 'fixed';
                            textarea.style.left = '-9999px';
                            document.body.appendChild(textarea);
                            textarea.select();
                            document.execCommand('copy');
                            document.body.removeChild(textarea);
                        }

                        this.linkCopied = true;
                        setTimeout(() => {
                            this.linkCopied = false;
                        }, 2000);
                    } catch (err) {
                        console.error('Failed to copy link:', err);
                    }
                },

                async loadAiActions(sessionId) {
                    const sid = sessionId || this.activeSessionId;
                    if (!sid) return;
                    try {
                        const res = await fetch(`/api/ai-actions?session_id=${sid}`, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        });
                        if (res.ok) {
                            const data = await res.json();
                            const existingMap = new Map((this.aiActions || []).map(a => [a.id, a]));
                            this.aiActions = (data.data || []).map(action => {
                                const existing = existingMap.get(action.id);
                                return {
                                    ...action,
                                    _loading: existing?._loading ?? false,
                                    _inlineAnswer: existing?._inlineAnswer || '',
                                    _collapsed: existing?._collapsed ?? false
                                };
                            });
                            this.syncExamPreviewAfterActionsLoaded();
                            this.syncStudyDeckPreviewAfterActionsLoaded();
                            this.syncArtifactPreviewAfterActionsLoaded();
                        }
                    } catch (e) {
                        console.error('Error loading AI actions:', e);
                    }
                },

                associateActionsWithMessages() {
                    if (!this.messages.length || !this.aiActions.length) return;

                    const assistantMessages = [];
                    for (let i = 0; i < this.messages.length; i++) {
                        if (this.messages[i].role === 'assistant') {
                            let prevUserTime = null;
                            for (let u = i - 1; u >= 0; u--) {
                                if (this.messages[u].role === 'user' && this.messages[u].createdAt) {
                                    const parsed = Date.parse(this.messages[u].createdAt);
                                    if (!isNaN(parsed)) {
                                        prevUserTime = parsed;
                                        break;
                                    }
                                }
                            }

                            let nextUserTime = null;
                            for (let u = i + 1; u < this.messages.length; u++) {
                                if (this.messages[u].role === 'user' && this.messages[u].createdAt) {
                                    const parsed = Date.parse(this.messages[u].createdAt);
                                    if (!isNaN(parsed)) {
                                        nextUserTime = parsed;
                                        break;
                                    }
                                }
                            }

                            const rawMsgTime = this.messages[i].createdAt;
                            const parsedMsgTime = rawMsgTime ? Date.parse(rawMsgTime) : null;
                            const msgTime = (parsedMsgTime !== null && !isNaN(parsedMsgTime)) ? parsedMsgTime : null;

                            assistantMessages.push({
                                msg: this.messages[i],
                                index: i,
                                msgTime: msgTime,
                                startTime: prevUserTime ?? (msgTime ? msgTime - 60000 : null),
                                endTime: nextUserTime ?? Infinity,
                            });
                        }
                    }

                    if (!assistantMessages.length) return;

                    assistantMessages.forEach(am => {
                        am.msg.actionIds = am.msg.actionIds || [];
                    });

                    const assignedActionIds = new Set();
                    this.messages.forEach(m => {
                        if (m.actionIds) {
                            m.actionIds.forEach(id => assignedActionIds.add(id));
                        }
                    });

                    this.aiActions.forEach(action => {
                        if (assignedActionIds.has(action.id)) return;

                        const rawActionTime = action.createdAt;
                        const parsedActionTime = rawActionTime ? Date.parse(rawActionTime) : null;
                        const actionTime = (parsedActionTime !== null && !isNaN(parsedActionTime)) ? parsedActionTime : null;
                        let matched = null;

                        if (actionTime !== null) {
                            matched = assistantMessages.find(am => {
                                const start = am.startTime ?? 0;
                                const end = am.endTime ?? Infinity;
                                return actionTime >= (start - 10000) && actionTime < end;
                            });
                        }

                        if (!matched && actionTime !== null) {
                            let closest = null;
                            let minDiff = Infinity;
                            assistantMessages.forEach(am => {
                                if (am.msgTime !== null) {
                                    const diff = Math.abs(actionTime - am.msgTime);
                                    if (diff < minDiff) {
                                        minDiff = diff;
                                        closest = am;
                                    }
                                }
                            });
                            matched = closest;
                        }

                        if (!matched) {
                            matched = assistantMessages[assistantMessages.length - 1];
                        }

                        if (matched) {
                            if (!matched.msg.actionIds) {
                                matched.msg.actionIds = [];
                            }
                            if (!matched.msg.actionIds.includes(action.id)) {
                                matched.msg.actionIds.push(action.id);
                            }
                            assignedActionIds.add(action.id);
                        }
                    });
                },

                getActionsForMessage(msg, index) {
                    if (msg.role !== 'assistant') return [];
                    if (msg.action) return [msg.action];

                    if (msg.actionIds && msg.actionIds.length > 0) {
                        return this.aiActions.filter(a => msg.actionIds.includes(a.id));
                    }

                    // Fallback: If this is the last assistant message and there are actions not claimed by any message
                    const isLastAssistant = !this.messages.slice(index + 1).some(m => m.role === 'assistant');
                    if (isLastAssistant && this.aiActions.length > 0) {
                        const assignedIds = new Set();
                        this.messages.forEach(m => {
                            if (m.actionIds) {
                                m.actionIds.forEach(id => assignedIds.add(id));
                            }
                        });
                        return this.aiActions.filter(a => !assignedIds.has(a.id));
                    }

                    return [];
                },

                sendAdjustment(action) {
                    if (!action) return;
                    const text = (action._inlineAnswer || '').trim();
                    if (!text || this.isStreaming) return;

                    action._inlineAnswer = '';
                    this.sendMessage(text);
                },

                formatDuration(secs) {
                    if (!secs || secs < 0) return '0:01';
                    const mins = Math.floor(secs / 60);
                    const rem = secs % 60;
                    return `${mins}:${rem < 10 ? '0' : ''}${rem}`;
                },

                expiresInLabel(action) {
                    if (!action?.expiresAt) return null;
                    const remainingMs = new Date(action.expiresAt).getTime() - this.expirationNow;
                    if (remainingMs <= 0) return null;
                    const minutes = Math.max(1, Math.ceil(remainingMs / 60000));
                    return 'Approval window: ' + minutes + ' min left';
                },

                isLikelyAgentTask(text) {
                    if (!text) return false;
                    const lower = text.toLowerCase();
                    const keywords = [
                        'exam', 'test', 'quiz', 'assign', 'grade', 'student',
                        'course', 'section', 'announc', 'material', 'task',
                        'xp', 'create', 'delete', 'update', 'research', 'generate',
                        'add', 'make', 'draft', 'award', 'curriculum'
                    ];
                    return keywords.some(k => lower.includes(k));
                },

                deriveTaskTitle(text) {
                    if (!text) return 'Echo is preparing your request';
                    const lower = text.toLowerCase();
                    if (lower.includes('exam') || lower.includes('quiz') || lower.includes('test')) {
                        return 'Preparing: Create exam';
                    }
                    if (lower.includes('assignment') || lower.includes('homework')) {
                        return 'Preparing: Create assignment';
                    }
                    if (lower.includes('announc')) {
                        return 'Preparing: Post announcement';
                    }
                    if (lower.includes('course')) {
                        return 'Preparing: Course operation';
                    }
                    if (lower.includes('section')) {
                        return 'Preparing: Create class section';
                    }
                    if (lower.includes('xp') || lower.includes('gamif') || lower.includes('award')) {
                        return 'Preparing: Student XP award';
                    }
                    if (lower.includes('research') || lower.includes('curriculum')) {
                        return 'Autonomous research & analysis';
                    }
                    return 'Echo is preparing your request';
                },

                traceSteps(msg) {
                    return (msg && msg.activity && Array.isArray(msg.activity.steps)) ? msg.activity.steps : [];
                },

                hasTrace(msg) {
                    if (!msg) return false;
                    return Boolean(msg.typing || msg.thinking || (msg.activity && Array.isArray(msg.activity.steps) && msg.activity.steps.length > 0));
                },

                buildCompletedConversationalSteps(attachedFiles = []) {
                    return this.buildInitialTraceSteps(false, attachedFiles).map((step) => (
                        step.id === 'analyze'
                            ? {
                                id: 'finish',
                                icon: 'sparkles',
                                label: 'Adding the finishing touches',
                                status: 'completed',
                                pills: [],
                            }
                            : { ...step, status: 'completed' }
                    ));
                },

                buildInitialTraceSteps(hasLikelyTask, attachedFiles = []) {
                    const adminLabel = this.firstName || 'Admin';
                    const specialists = (this.botPicker && Array.isArray(this.botPicker.specialists))
                        ? this.botPicker.specialists
                        : [];
                    const pills = [];
                    let contextStep = null;

                    if (this.selectedBot === 'team' || this.activeSessionMode === 'group') {
                        pills.push({ dot: 'violet', code: 'AD', label: adminLabel, tag: 'you' });
                        (this.teamBotIds || []).slice(0, 3).forEach((id) => {
                            const bot = specialists.find((b) => String(b.id) === String(id));
                            if (bot) {
                                pills.push({ dot: 'slate', code: 'AI', label: bot.name, tag: null });
                            }
                        });
                        contextStep = {
                            id: 'context',
                            icon: 'users',
                            label: pills.length + ' here now',
                            status: 'completed',
                            pills: pills,
                        };
                    } else if (this.selectedBot || this.activeBotId) {
                        const targetId = this.selectedBot || this.activeBotId;
                        const bot = specialists.find((b) => String(b.id) === String(targetId));
                        pills.push({ dot: 'violet', code: 'AD', label: adminLabel, tag: 'you' });
                        if (bot) {
                            pills.push({ dot: 'slate', code: 'AI', label: bot.name, tag: null });
                        }
                        contextStep = {
                            id: 'context',
                            icon: 'users',
                            label: pills.length + ' here now',
                            status: 'completed',
                            pills: pills,
                        };
                    } else {
                        pills.push({
                            dot: 'violet',
                            code: 'WS',
                            label: this.workspace?.name || 'Active Workspace',
                            tag: adminLabel + ' · you',
                        });
                        contextStep = {
                            id: 'context',
                            icon: 'users',
                            label: 'Reading workspace context',
                            status: 'completed',
                            pills: pills,
                        };
                    }

                    const attachmentSteps = (attachedFiles || []).map((att, idx) => ({
                        id: 'att_' + idx,
                        icon: att.kind === 'image' ? 'image' : 'file-text',
                        label: att.kind === 'image' ? ('Placing ' + att.name) : ('Reading ' + att.name),
                        status: 'completed',
                        pills: [],
                    }));

                    return [
                        contextStep,
                        ...attachmentSteps,
                        {
                            id: 'analyze',
                            icon: 'sparkles',
                            label: hasLikelyTask ? 'Planning workspace steps' : 'Thinking through your request',
                            status: 'running',
                            startTime: Date.now(),
                            pills: [],
                        },
                    ];
                },

                handleToolCallEvent(target, event) {
                    if (!target) return;
                    if (!target.activity) {
                        target.activity = {
                            title: 'Running your request',
                            status: 'running',
                            startedAt: Date.now(),
                            collapsed: false,
                            hasToolCalls: true,
                            hasStaging: false,
                            steps: this.buildInitialTraceSteps(true).slice(0, 1),
                        };
                    } else {
                        target.activity.hasToolCalls = true;
                        // Remove placeholder analyze step once real tool calls arrive
                        target.activity.steps = target.activity.steps.filter(s => s.id !== 'analyze');
                    }

                    // Mark previous running step as completed
                    const prevRunning = target.activity.steps.find(s => s.status === 'running');
                    if (prevRunning) {
                        prevRunning.status = 'completed';
                    }

                    const toolName = event.tool_name || 'agent_tool';
                    const described = window.EchoChat?.describeToolStep
                        ? window.EchoChat.describeToolStep(toolName, event.arguments)
                        : {
                            icon: 'sparkles',
                            label: 'Checking ' + String(toolName).replace(/_/g, ' '),
                            badge: null,
                            write: false,
                            pills: [],
                        };

                    if (described.write) {
                        target.activity.hasStaging = true;
                    }

                    target.activity.steps.push({
                        id: event.tool_id || (toolName + '_' + Date.now()),
                        tool: toolName,
                        icon: described.icon,
                        label: described.label,
                        badge: described.badge,
                        status: 'running',
                        startTime: Date.now(),
                        pills: described.pills || [],
                    });
                    target.traceOpen = true;
                    this.scrollToBottom();
                },

                handleToolResultEvent(target, event, sessionId) {
                    if (!target) return;
                    const toolName = event.tool_name || '';

                    if (target.activity && target.activity.steps) {
                        const step = [...target.activity.steps].reverse().find(s => s.tool === toolName && s.status === 'running')
                            || target.activity.steps.find(s => s.status === 'running');
                        if (step) {
                            step.status = event.successful === false ? 'failed' : 'completed';
                            const resultPills = window.EchoChat?.extractResultPills
                                ? window.EchoChat.extractResultPills(toolName, event.result)
                                : [];
                            if (resultPills.length > 0) {
                                const existing = Array.isArray(step.pills) ? step.pills : [];
                                step.pills = [...existing, ...resultPills].slice(0, 4);
                            }
                        }
                    }

                    const isStagingTool = [
                        'create_exam', 'update_exam', 'delete_exam',
                        'create_assignment', 'update_assignment', 'delete_assignment',
                        'create_course', 'update_course', 'delete_course',
                        'create_section', 'update_section', 'delete_section',
                        'create_user', 'update_user', 'delete_user', 'reset_user_password',
                        'post_announcement', 'update_announcement', 'delete_announcement',
                        'create_learning_material', 'delete_learning_material',
                        'create_activity_task', 'delete_activity_task',
                        'award_student_xp', 'record_grade', 'update_grade', 'delete_grade',
                        'grade_submission', 'record_activity_task_score',
                        'generate_exam_questions', 'manage_maintenance', 'export_report',
                        'create_document',
                        'create_study_deck', 'update_study_deck', 'delete_study_deck'
                    ].includes(toolName);

                    if (isStagingTool) {
                        if (target.activity) {
                            target.activity.status = 'needs_approval';
                        }
                        const beforeActionIds = new Set((this.aiActions || []).map(a => a.id));
                        this.loadAiActions(sessionId).then(() => {
                            (this.aiActions || []).forEach(a => {
                                if (!beforeActionIds.has(a.id)) {
                                    target.actionIds = target.actionIds || [];
                                    if (!target.actionIds.includes(a.id)) {
                                        target.actionIds.push(a.id);
                                    }
                                }
                            });
                            this.associateActionsWithMessages();
                        });
                    }
                },

                async approveAction(action) {
                    if (!action) return;
                    if (!action.nonce) {
                        action.error = action.status === 'pending'
                            ? 'The approval window has expired. Please ask Echo to prepare it again.'
                            : ('This action has already been ' + (action.status || 'processed') + '.');
                        return;
                    }
                    action._loading = true;
                    this.actionLoading[action.id] = true;
                    action.error = null;

                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const res = await fetch(`/api/ai-actions/${action.id}/approve`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({ nonce: action.nonce })
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && data.data) {
                            action.status = data.data.status;
                            action.result = data.data.result;
                            action.error = null;
                            const inList = this.aiActions.find(a => a.id === action.id);
                            if (inList) {
                                inList.status = data.data.status;
                                inList.result = data.data.result;
                                inList.examDraft = data.data.examDraft || inList.examDraft;
                                inList.studyDeckDraft = data.data.studyDeckDraft || inList.studyDeckDraft;
                            }
                            action.examDraft = data.data.examDraft || action.examDraft;
                            action.studyDeckDraft = data.data.studyDeckDraft || action.studyDeckDraft;
                            if (this.examPreviewActionId === action.id) {
                                this.syncExamEditorFromAction(action, true);
                            }
                            if (this.studyDeckPreviewActionId === action.id) {
                                this.syncStudyDeckEditorFromAction(action, true);
                            }
                            this.handleActionApproved(action);
                        } else {
                            action.error = res.status === 409
                                ? 'This action was already resolved, likely in another tab. Refresh to see the latest state.'
                                : (data.message || ('Execution failed (HTTP ' + res.status + ')'));
                            if (data.data?.status) {
                                action.status = data.data.status;
                            }
                        }
                    } catch (e) {
                        action.error = e.message || 'Execution error';
                        console.error('approveAction error:', e);
                    } finally {
                        action._loading = false;
                        this.actionLoading[action.id] = false;
                    }
                },

                handleActionApproved(action) {
                    if (!this.autoApprove || !action || this.autoStepCount >= 5) {
                        return;
                    }
                    if (!this.hasRemainingMultiStepWork(action)) {
                        return;
                    }

                    this.autoStepCount += 1;
                    this.continuationActionId = action.id;
                    this.continuationInterval = setTimeout(() => {
                        this.continuationInterval = null;
                        this.manualContinue(action, true);
                    }, 900);
                },

                cancelAutoProceed() {
                    if (this.continuationInterval) {
                        clearTimeout(this.continuationInterval);
                        this.continuationInterval = null;
                    }
                    this.continuationActionId = null;
                    this.continuationCountdown = 0;
                    this.continuationFollowUp = '';
                },

                hasRemainingMultiStepWork(action) {
                    if (!action || action.status !== 'executed') return false;
                    const assistantMsg = (this.messages || []).find(
                        (m) => m.role === 'assistant' && Array.isArray(m.actionIds) && m.actionIds.includes(action.id)
                    );
                    if (!assistantMsg) return false;

                    const msgIndex = this.messages.indexOf(assistantMsg);
                    const hasLaterAssistant = this.messages.slice(msgIndex + 1).some((m) => m.role === 'assistant');
                    if (hasLaterAssistant) return false;

                    const assistantText = (assistantMsg.content || '').toLowerCase();
                    let userText = '';
                    for (let i = msgIndex - 1; i >= 0; i--) {
                        if (this.messages[i]?.role === 'user') {
                            userText = (this.messages[i].content || '').toLowerCase();
                            break;
                        }
                    }

                    const modelSignalsMore = /\b(next step|once (?:you )?approv|after (?:you )?approv|then i(?:'ll| will) |step 2\b|second step|once that's created|once created,?\s*i)\b/i.test(assistantText);
                    const userChained = /\b(and then|after that|followed by|step 1\b|then (?:create|post|add|generate|assign|record|send|publish))\b/i.test(userText) && this.autoStepCount === 0;

                    return modelSignalsMore || userChained;
                },

                toggleAutoApprove() {
                    this.autoApprove = !this.autoApprove;
                    try {
                        window.localStorage.setItem('echoAi.autoApprove', this.autoApprove ? '1' : '0');
                    } catch (e) {}

                    if (this.autoApprove && !this.isStreaming) {
                        this.processAutoApproveQueue();
                    } else if (!this.autoApprove) {
                        this.cancelAutoProceed();
                    }
                },

                async processAutoApproveQueue() {
                    if (!this.autoApprove || this.isStreaming) return;
                    const candidates = (this.aiActions || []).filter(
                        (a) => a
                            && a.status === 'pending'
                            && a.nonce
                            && a.impact?.level !== 'high'
                            && !a._loading
                            && !this.autoApprovedActionIds.includes(a.id)
                    );

                    for (const action of candidates) {
                        if (!this.autoApprove) break;
                        this.autoApprovedActionIds.push(action.id);
                        await this.approveAction(action);
                    }
                },

                manualContinue(action, isAutoContinuation = false) {
                    if (!action || this.isStreaming) return;
                    this.cancelAutoProceed();
                    const followUpText = `Approved: ${action.result || action.title}. Please proceed immediately with the next steps from my previous request.`;
                    this.sendMessage(followUpText, isAutoContinuation);
                },

                async rejectAction(action) {
                    if (!action) return;
                    if (!action.nonce) {
                        action.error = action.status === 'pending'
                            ? 'The approval window has expired. Please ask Echo to prepare it again.'
                            : ('This action has already been ' + (action.status || 'processed') + '.');
                        return;
                    }
                    action._loading = true;
                    this.actionLoading[action.id] = true;
                    action.error = null;

                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const res = await fetch(`/api/ai-actions/${action.id}/reject`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({ nonce: action.nonce })
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && data.data) {
                            action.status = data.data.status;
                            action.error = null;
                            const inList = this.aiActions.find(a => a.id === action.id);
                            if (inList) {
                                inList.status = data.data.status;
                                inList.examDraft = data.data.examDraft || inList.examDraft;
                                inList.studyDeckDraft = data.data.studyDeckDraft || inList.studyDeckDraft;
                            }
                            action.examDraft = data.data.examDraft || action.examDraft;
                            action.studyDeckDraft = data.data.studyDeckDraft || action.studyDeckDraft;
                            if (this.examPreviewActionId === action.id) {
                                this.syncExamEditorFromAction(action, true);
                            }
                            if (this.studyDeckPreviewActionId === action.id) {
                                this.syncStudyDeckEditorFromAction(action, true);
                            }
                        } else {
                            action.error = res.status === 409
                                ? 'This action was already resolved, likely in another tab. Refresh to see the latest state.'
                                : (data.message || ('Rejection failed (HTTP ' + res.status + ')'));
                            if (data.data?.status) {
                                action.status = data.data.status;
                            }
                        }
                    } catch (e) {
                        action.error = e.message || 'Rejection error';
                        console.error('rejectAction error:', e);
                    } finally {
                        action._loading = false;
                        this.actionLoading[action.id] = false;
                    }
                },

                activeComposerTextarea() {
                    try {
                        const inputs = Array.from(document.querySelectorAll('textarea[x-model="inputMessage"]') || []);
                        const visible = inputs.find((el) => el.offsetParent !== null);

                        if (visible) {
                            return visible;
                        }

                        if (inputs.length > 0) {
                            return inputs[0];
                        }
                    } catch (e) {
                        // Fall back to Alpine refs when the DOM query is unavailable.
                    }

                    return this.$refs?.composerInput || this.$refs?.welcomeComposerInput || null;
                },

                prefillPrompt(prompt) {
                    if (this.isStreaming) return;
                    this.inputMessage = prompt;
                    this.$nextTick(() => {
                        const input = this.activeComposerTextarea();
                        if (!input) return;
                        this.autoGrowTextarea({ target: input });
                        input.focus();
                        input.setSelectionRange(input.value.length, input.value.length);
                    });
                },

                showAttachmentError(message) {
                    this.attachmentError = message;
                    if (this.attachmentErrorTimer) clearTimeout(this.attachmentErrorTimer);
                    this.attachmentErrorTimer = setTimeout(() => {
                        this.attachmentError = null;
                    }, 4000);
                },

                addFiles(fileList) {
                    if (!fileList) return;
                    const files = Array.from(fileList);
                    if (files.length === 0) return;

                    const remaining = 4 - this.attachments.length;
                    if (remaining <= 0) {
                        this.showAttachmentError('You can attach up to 4 files at once.');
                        return;
                    }

                    const maxBytes = 5 * 1024 * 1024;
                    const rejected = [];

                    for (const file of files.slice(0, remaining)) {
                        if (file.size > maxBytes) {
                            rejected.push(`${file.name} is larger than 5 MB.`);
                            continue;
                        }
                        const isImage = (file.type || '').startsWith('image/');
                        this.attachments.push({
                            file,
                            name: file.name,
                            size: file.size,
                            mime: file.type || 'application/octet-stream',
                            kind: isImage ? 'image' : 'document',
                            url: isImage ? URL.createObjectURL(file) : null,
                        });
                    }

                    if (files.length > remaining) {
                        rejected.push('Maximum 4 attachments per message.');
                    }
                    if (rejected.length > 0) {
                        this.showAttachmentError(rejected.join(' '));
                    }
                },

                removeAttachment(index) {
                    const target = this.attachments[index];
                    if (target && target.url) {
                        try { URL.revokeObjectURL(target.url); } catch (e) {}
                    }
                    this.attachments.splice(index, 1);
                },

                handleDrop(event) {
                    this.dragDepth = 0;
                    this.isDragging = false;
                    if (event?.dataTransfer?.files?.length) {
                        this.addFiles(event.dataTransfer.files);
                    }
                },

                handlePaste(event) {
                    const items = event?.clipboardData?.items;
                    if (!items) return;
                    const files = [];
                    for (let i = 0; i < items.length; i++) {
                        if (items[i].kind === 'file') {
                            const file = items[i].getAsFile();
                            if (file) files.push(file);
                        }
                    }
                    if (files.length > 0) {
                        event.preventDefault();
                        this.addFiles(files);
                    }
                },

                isErrorReply(msg) {
                    if (!msg || msg.role !== 'assistant' || msg.typing || !msg.content) return false;
                    return msg.content.includes('Sorry, something went wrong. Please try again in a moment.')
                        || msg.content.includes('Echo encountered an issue');
                },

                retryFromError(assistantIndex) {
                    if (this.isStreaming) return;
                    for (let i = assistantIndex - 1; i >= 0; i--) {
                        if (this.messages[i]?.role === 'user' && this.messages[i]?.content) {
                            this.sendMessage(this.messages[i].content);
                            return;
                        }
                    }
                },

                regenerateReply(assistantIndex) {
                    if (this.isStreaming) return;
                    for (let i = assistantIndex - 1; i >= 0; i--) {
                        const candidate = this.messages[i];
                        if (candidate?.role === 'user' && candidate?.content) {
                            const promptText = candidate.content;
                            const editId = candidate.id || null;
                            this.messages = this.messages.slice(0, i);
                            this.sendMessage(promptText, false, {
                                editMessageId: editId,
                                truncateFromIndex: i,
                                regenerate: !editId,
                            });
                            return;
                        }
                    }
                },

                followUpPrompts(msg, assistantIndex) {
                    if (!msg || msg.role !== 'assistant' || !msg.content) return [];
                    const prevUser = (() => {
                        for (let i = (assistantIndex ?? this.messages.length) - 1; i >= 0; i--) {
                            if (this.messages[i]?.role === 'user') return (this.messages[i].content || '').toLowerCase();
                        }
                        return '';
                    })();

                    const documentRequest = /\b(lesson plan|module pack|handout|worksheet|rubric|exam paper|study guide|syllabus|cheat sheet|deck|presentation|slides?|tracker|grade ?book|grade sheet|reports?)\b/.test(prevUser);
                    const asksFormat = /\b(docx|pptx|xlsx|pdf|word|powerpoint|excel|format)\b/i.test(msg.content)
                        && msg.content.includes('?');

                    if (documentRequest && asksFormat) {
                        const options = [
                            { label: 'Word document (.docx)', prompt: 'Make it a Word document (.docx).' },
                            { label: 'PowerPoint deck (.pptx)', prompt: 'Make it a PowerPoint deck (.pptx).' },
                            { label: 'Excel workbook (.xlsx)', prompt: 'Make it an Excel workbook (.xlsx).' },
                        ];

                        if (this.pdfDocumentsEnabled) {
                            options.push({ label: 'PDF (.pdf)', prompt: 'Make it a PDF (.pdf).' });
                        }

                        return options;
                    }

                    if (/\b(exam|quiz|test)\b/.test(prevUser)) {
                        return [
                            { label: 'Review submissions pending grading', prompt: 'List submissions waiting for review across my published exams.' },
                            { label: 'Draft exam notice for students', prompt: 'Draft an announcement reminding students about our upcoming exam schedule and rules.' },
                        ];
                    }
                    if (/\b(student|grade|score|section|submission)\b/.test(prevUser)) {
                        return [
                            { label: 'Check students needing support', prompt: 'Show students who may be at risk or falling behind in this workspace.' },
                            { label: 'Compare section performance', prompt: 'Compare quiz and assignment performance across active sections.' },
                        ];
                    }
                    return [
                        { label: 'Give me a workspace pulse check', prompt: 'Give me a quick overview of students, active sections, exams, and pending grading.' },
                        { label: 'Draft a quick quiz', prompt: 'Create a 20-minute draft quiz with 5 multiple-choice questions for one of my sections.' },
                    ];
                },

                async sendMessage(explicitText = null, isAutoContinuation = false, options = {}) {
                    this.cancelAutoProceed();
                    this.closeComposerMenu();
                    if (!isAutoContinuation) {
                        this.autoStepCount = 0;
                    }
                    if (explicitText !== null) {
                        this.inputMessage = explicitText;
                    }
                    const attachedFiles = explicitText === null ? [...this.attachments] : [];
                    const rawText = this.inputMessage.trim();
                    const text = rawText || (attachedFiles.length > 0 ? 'Please review the attached file(s).' : '');
                    if (!text || this.isStreaming) return;

                    if (!this.activeSessionId) {
                        const createdId = await this.createChatSession();
                        if (!createdId) return;
                    }

                    const sessionId = this.activeSessionId;
                    this.inputMessage = '';
                    if (explicitText === null) {
                        this.attachments = [];
                    }
                    if (this.$refs.composerInput) {
                        this.$refs.composerInput.style.height = 'auto';
                    }
                    if (this.$refs.welcomeComposerInput) {
                        this.$refs.welcomeComposerInput.style.height = 'auto';
                    }

                    this.stopSpeaking();
                    this.stopVoice();

                    // Append user message
                    this.messages.push({
                        role: 'user',
                        content: text,
                        attachments: attachedFiles.map((att) => ({
                            name: att.name,
                            size: att.size,
                            mime: att.mime,
                            kind: att.kind,
                            url: att.url,
                        })),
                        typing: false,
                        createdAt: new Date().toISOString()
                    });

                    // Update session title locally if new
                    const activeSession = this.sessions.find(s => s.id === sessionId);
                    if (activeSession && (activeSession.title === 'New chat' || !activeSession.title)) {
                        activeSession.title = text.length > 50 ? text.substring(0, 50) + '...' : text;
                    }

                    const hasLikelyTask = this.isLikelyAgentTask(text);
                    const assistantIndex = this.messages.push({
                        role: 'assistant',
                        content: '',
                        thinking: null,
                        thinkingOpen: true,
                        traceOpen: true,
                        hasAttachments: attachedFiles.length > 0,
                        thinkingStartedAt: Date.now(),
                        thinkingMs: null,
                        elapsedSeconds: 0,
                        elapsedLabel: '0.1s',
                        typing: true,
                        createdAt: new Date().toISOString(),
                        actionIds: [],
                        activity: {
                            title: this.deriveTaskTitle(text),
                            status: 'running',
                            startedAt: Date.now(),
                            collapsed: false,
                            hasToolCalls: false,
                            hasStaging: false,
                            steps: this.buildInitialTraceSteps(hasLikelyTask, attachedFiles),
                        }
                    }) - 1;

                    if (this.streamingTimer) {
                        clearInterval(this.streamingTimer);
                    }
                    this.streamingTimer = setInterval(() => {
                        const target = this.messages[assistantIndex];
                        if (target && target.typing && !target.content) {
                            const started = target.thinkingStartedAt || Date.now();
                            const elapsedMs = Math.max(100, Date.now() - started);
                            target.elapsedSeconds = Math.max(1, Math.round(elapsedMs / 1000));
                            target.elapsedLabel = window.EchoChat?.formatElapsed
                                ? window.EchoChat.formatElapsed(elapsedMs, true)
                                : (elapsedMs < 10000 ? (elapsedMs / 1000).toFixed(1) + 's' : Math.round(elapsedMs / 1000) + 's');
                        }
                    }, 100);

                    this.isStreaming = true;
                    this.scrollToBottom(true);

                    this.$nextTick(() => {
                        if (this.$refs.composerInput) {
                            this.$refs.composerInput.focus();
                        }
                    });

                    this.abortController = new AbortController();
                    const existingActionIds = new Set((this.aiActions || []).map(a => a.id));

                    try {
                        let fetchBody;
                        const fetchHeaders = {
                            'Accept': 'text/event-stream',
                            'X-CSRF-TOKEN': this.csrfToken,
                            'X-Requested-With': 'XMLHttpRequest'
                        };

                        if (attachedFiles.length > 0) {
                            const formData = new FormData();
                            formData.append('message', text);
                            if (options.editMessageId) formData.append('edit_message_id', String(options.editMessageId));
                            if (options.truncateFromIndex !== undefined && options.truncateFromIndex !== null) {
                                formData.append('truncate_from_index', String(options.truncateFromIndex));
                            }
                            if (options.regenerate) formData.append('regenerate', '1');
                            attachedFiles.forEach((att) => {
                                if (att.file) {
                                    formData.append('attachments[]', att.file, att.name);
                                }
                            });
                            fetchBody = formData;
                        } else {
                            fetchHeaders['Content-Type'] = 'application/json';
                            const jsonBody = { message: text };
                            if (options.editMessageId) jsonBody.edit_message_id = options.editMessageId;
                            if (options.truncateFromIndex !== undefined && options.truncateFromIndex !== null) {
                                jsonBody.truncate_from_index = options.truncateFromIndex;
                            }
                            if (options.regenerate) jsonBody.regenerate = true;
                            fetchBody = JSON.stringify(jsonBody);
                        }

                        const response = await fetch(`/api/chats/${sessionId}/stream`, {
                            method: 'POST',
                            headers: fetchHeaders,
                            body: fetchBody,
                            signal: this.abortController.signal
                        });

                        if (!response.ok) {
                            throw new Error('Chat service returned HTTP ' + response.status);
                        }

                        const reader = response.body.getReader();
                        const decoder = new TextDecoder();
                        const sseParser = window.EchoChat.createSseParser();
                        let assistantText = '';
                        let streamDone = false;

                        while (!streamDone) {
                            const { done, value } = await reader.read();
                            if (done) break;

                            for (const payload of sseParser.push(decoder.decode(value, { stream: true }))) {
                                if (payload === '[DONE]') {
                                    streamDone = true;
                                    break;
                                }

                                try {
                                    const event = JSON.parse(payload);
                                    const target = this.messages[assistantIndex];

                                    if (event.type === 'tool_call') {
                                        this.handleToolCallEvent(target, event);
                                    } else if (event.type === 'tool_result') {
                                        this.handleToolResultEvent(target, event, sessionId);
                                    } else if (event.type === 'reasoning_delta' && event.delta) {
                                        if (!target.thinking) {
                                            target.thinking = '';
                                            target.thinkingOpen = true;
                                            target.thinkingStartedAt = Date.now();
                                        }
                                        target.thinking += event.delta;
                                        this.scrollToBottom();
                                    } else if (event.type === 'text_delta' && event.delta) {
                                        if (target.thinkingStartedAt && !target.thinkingMs) {
                                            target.thinkingMs = Math.max(1, Math.round((Date.now() - target.thinkingStartedAt) / 1000));
                                            target.thinkingOpen = false;
                                        }
                                        if (target.activity && target.activity.steps) {
                                            target.activity.steps.forEach(s => {
                                                if (s.status === 'running') {
                                                    s.status = 'completed';
                                                }
                                            });
                                            if (!target.activity.steps.some(s => s.id === 'finish')) {
                                                target.activity.steps = target.activity.steps.filter(s => s.id !== 'analyze');
                                                target.activity.steps.push({
                                                    id: 'finish',
                                                    icon: 'sparkles',
                                                    label: 'Adding the finishing touches',
                                                    status: 'completed',
                                                    pills: [],
                                                });
                                            }
                                        }
                                        assistantText += event.delta;
                                        this.scheduleStreamRender(assistantIndex, assistantText);
                                    } else if (event.type === 'session_meta') {
                                        if (event.title) {
                                            const sRow = this.sessions.find((s) => s.id === sessionId);
                                            if (sRow) sRow.title = event.title;
                                        }
                                        const userIdx = assistantIndex - 1;
                                        if (event.user_message_id && this.messages[userIdx] && this.messages[userIdx].role === 'user') {
                                            this.messages[userIdx].id = event.user_message_id;
                                        }
                                        if (event.assistant_message_id && target) {
                                            target.id = event.assistant_message_id;
                                        }
                                    }
                                } catch (e) {
                                    // Ignore non-json or delta parse errors
                                }
                            }
                        }
                    } catch (err) {
                        if (err.name !== 'AbortError') {
                            this.messages[assistantIndex].content += '\n\n*(Echo encountered an issue: ' + (err.message || 'connection failed') + ')*';
                        }
                    } finally {
                        this.flushStreamRender();
                        if (this.streamingTimer) {
                            clearInterval(this.streamingTimer);
                            this.streamingTimer = null;
                        }
                        const target = this.messages[assistantIndex];
                        if (target) {
                            target.typing = false;
                            target.thinkingMs = target.thinkingMs || Math.max(1, Math.round((Date.now() - (target.thinkingStartedAt || Date.now())) / 1000));
                            if (target.activity) {
                                target.activity.steps = target.activity.steps
                                    .filter(s => s.id !== 'analyze')
                                    .map(s => (s.status === 'running' ? { ...s, status: 'completed' } : s));
                                if (!target.activity.steps.some(s => s.id === 'finish')) {
                                    target.activity.steps.push({
                                        id: 'finish',
                                        icon: 'sparkles',
                                        label: 'Adding the finishing touches',
                                        status: 'completed',
                                        pills: [],
                                    });
                                }
                            }
                        }
                        this.isStreaming = false;
                        this.abortController = null;
                        await this.loadAiActions(sessionId);
                        if (target) {
                            (this.aiActions || []).forEach(a => {
                                if (!existingActionIds.has(a.id)) {
                                    target.actionIds = target.actionIds || [];
                                    if (!target.actionIds.includes(a.id)) {
                                        target.actionIds.push(a.id);
                                    }
                                }
                            });
                        }
                        this.associateActionsWithMessages();
                        if (target && target.activity) {
                            const targetActions = this.getActionsForMessage(target, assistantIndex);
                            if (targetActions.length > 0) {
                                target.activity.status = 'needs_approval';
                                target.activity.hasStaging = true;
                            } else {
                                target.activity.status = 'completed';
                                if (!target.activity.hasToolCalls && !target.thinking && targetActions.length === 0 && !target.hasAttachments) {
                                    target.traceOpen = false;
                                }
                            }
                        }
                        this.scrollToBottom();
                        if (this.autoApprove) {
                            await this.processAutoApproveQueue();
                        }
                    }
                },

                stopStreaming() {
                    this.stopSpeaking();
                    if (this.streamingTimer) {
                        clearInterval(this.streamingTimer);
                        this.streamingTimer = null;
                    }
                    if (this.abortController) {
                        this.abortController.abort();
                        this.isStreaming = false;
                    }
                },

                handleKeyDown(event) {
                    if (this.composerMenuOpen && this.composerMenuItems.length > 0) {
                        if (event.key === 'ArrowDown') {
                            event.preventDefault();
                            this.composerMenuIndex = (this.composerMenuIndex + 1) % this.composerMenuItems.length;
                            return;
                        }
                        if (event.key === 'ArrowUp') {
                            event.preventDefault();
                            this.composerMenuIndex = (this.composerMenuIndex - 1 + this.composerMenuItems.length) % this.composerMenuItems.length;
                            return;
                        }
                        if (event.key === 'Tab' || (event.key === 'Enter' && !event.shiftKey)) {
                            event.preventDefault();
                            const item = this.composerMenuItems[this.composerMenuIndex] || this.composerMenuItems[0];
                            if (item) {
                                this.selectComposerMenuItem(item);
                            }
                            return;
                        }
                        if (event.key === 'Escape') {
                            event.preventDefault();
                            this.closeComposerMenu();
                            return;
                        }
                    }

                    if (event.key === 'Enter') {
                        if (event.shiftKey) {
                            // Shift + Enter: create a newline and expand textarea height
                            this.$nextTick(() => this.autoGrowTextarea(event));
                            return;
                        }

                        if (event.isComposing) {
                            return;
                        }

                        // Plain Enter: submit the message without adding a newline
                        event.preventDefault();
                        this.sendMessage();
                    }
                },

                autoGrowTextarea(event) {
                    this.cancelAutoProceed();
                    const el = event?.target || event;
                    if (!el || !el.style) return;
                    el.style.height = 'auto';
                    el.style.height = Math.min(el.scrollHeight, 180) + 'px';
                },

                handleScroll() {
                    const container = this.$refs.messageContainer;
                    if (!container) return;
                    const nearBottom = container.scrollHeight - container.scrollTop - container.clientHeight < 80;
                    this.pinnedToBottom = nearBottom;
                    if (nearBottom) {
                        this.showNewMessages = false;
                    }
                },

                scrollToBottom(force = false) {
                    if (!force && !this.pinnedToBottom) {
                        this.showNewMessages = true;
                        return;
                    }
                    this.$nextTick(() => {
                        const container = this.$refs.messageContainer;
                        if (container) {
                            container.scrollTop = container.scrollHeight;
                            this.showNewMessages = false;
                        }
                    });
                },

                copyText(text) {
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(text);
                    }
                },

                toggleVoice() {
                    if (this.isStreaming) return;

                    const SpeechRecognition = typeof window !== 'undefined'
                        ? (window.SpeechRecognition || window.webkitSpeechRecognition)
                        : null;

                    if (!SpeechRecognition) {
                        this.voiceError = 'Voice dictation requires Google Chrome, Microsoft Edge, Safari, or Opera with Web Speech support.';
                        return;
                    }

                    if (this.isListening) {
                        this.stopVoice();
                        return;
                    }

                    this.startVoice();
                },

                async startVoice() {
                    this.voiceError = null;
                    const SpeechRecognition = typeof window !== 'undefined'
                        ? (window.SpeechRecognition || window.webkitSpeechRecognition)
                        : null;

                    if (!SpeechRecognition) {
                        this.voiceError = 'Voice dictation is not supported in this browser.';
                        return;
                    }

                    // Microphone access is only grantable on secure origins.
                    if (typeof window !== 'undefined' && window.isSecureContext === false) {
                        this.voiceError = 'Microphone access needs a secure (HTTPS) page. Please open the site over HTTPS, then tap the mic again.';
                        return;
                    }

                    // Ask the browser for microphone permission first. This shows the
                    // permission prompt (and confirms a mic exists) before speech
                    // recognition starts — without it, browsers just fire a
                    // confusing `not-allowed` error and dictation never begins.
                    if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                        try {
                            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                            stream.getTracks().forEach((track) => track.stop());
                        } catch (err) {
                            const name = err && err.name ? err.name : '';

                            if (name === 'NotAllowedError' || name === 'SecurityError') {
                                this.voiceError = 'Microphone access was denied. Tap the lock/tune icon in the address bar → Permissions → Microphone → Allow (on Android, also allow microphone access for the browser in system settings), then tap the mic again.';
                            } else if (name === 'NotFoundError' || name === 'OverconstrainedError') {
                                this.voiceError = 'No microphone was found on this device. Connect or enable a microphone, then try again.';
                            } else if (name === 'NotReadableError' || name === 'AbortError') {
                                this.voiceError = 'Your microphone is busy in another app or tab. Close it and try again.';
                            } else {
                                this.voiceError = 'Could not access the microphone. Check your browser and system microphone permissions, then try again.';
                            }

                            if (this.voiceErrorTimer) {
                                clearTimeout(this.voiceErrorTimer);
                            }
                            this.voiceErrorTimer = setTimeout(() => { this.voiceError = null; }, 10000);
                            this.isListening = false;
                            return;
                        }
                    }

                    try {
                        const rec = new SpeechRecognition();
                        rec.continuous = false;
                        rec.interimResults = true;
                        rec.lang = 'en-US';

                        let baseText = (this.inputMessage || '').trim();

                        rec.onstart = () => {
                            this.isListening = true;
                            this.voiceError = null;
                            baseText = (this.inputMessage || '').trim();
                        };

                        rec.onresult = (event) => {
                            let interim = '';
                            let finalTranscript = '';

                            for (let i = event.resultIndex; i < event.results.length; ++i) {
                                if (event.results[i].isFinal) {
                                    finalTranscript += event.results[i][0].transcript;
                                } else {
                                    interim += event.results[i][0].transcript;
                                }
                            }

                            const spoken = (finalTranscript || interim).trim();
                            if (spoken) {
                                this.inputMessage = baseText ? (baseText + ' ' + spoken) : spoken;
                                this.$nextTick(() => {
                                    if (this.$refs.composerInput) {
                                        this.autoGrowTextarea({ target: this.$refs.composerInput });
                                    }
                                    if (this.$refs.welcomeComposerInput) {
                                        this.autoGrowTextarea({ target: this.$refs.welcomeComposerInput });
                                    }
                                });
                            }
                        };

                        rec.onerror = (event) => {
                            console.warn('Speech recognition error:', event.error);
                            if (event.error === 'no-speech') {
                                this.isListening = false;
                                return;
                            }

                            if (event.error === 'not-allowed' || event.error === 'service-not-allowed') {
                                this.voiceError = 'Microphone access was denied or is unavailable (private/incognito windows can disable dictation). Allow microphone access for this site — address bar lock icon → Permissions → Microphone → Allow — then tap the mic again.';
                            } else if (event.error === 'network') {
                                this.voiceError = 'Speech service network error. Please verify your internet connection.';
                            } else if (event.error === 'audio-capture') {
                                this.voiceError = 'No audio captured. Make sure a working microphone is connected and enabled on this device, then try again.';
                            } else {
                                this.voiceError = 'Dictation error: ' + event.error;
                            }

                            if (this.voiceErrorTimer) {
                                clearTimeout(this.voiceErrorTimer);
                            }
                            this.voiceErrorTimer = setTimeout(() => { this.voiceError = null; }, 8000);
                            this.isListening = false;
                        };

                        rec.onend = () => {
                            this.isListening = false;
                        };

                        this.voiceRecognition = rec;
                        rec.start();
                    } catch (e) {
                        console.error('Speech recognition start failed:', e);
                        this.voiceError = 'Could not start microphone dictation.';
                        this.isListening = false;
                    }
                },

                stopVoice() {
                    if (this.voiceRecognition) {
                        try {
                            this.voiceRecognition.stop();
                        } catch (e) {}
                    }
                    this.isListening = false;
                },

                speakText(text) {
                    if (typeof window === 'undefined' || !window.speechSynthesis) return;

                    if (this.isSpeaking && this.speakingContent === text) {
                        window.speechSynthesis.cancel();
                        this.isSpeaking = false;
                        this.speakingContent = null;
                        return;
                    }

                    const clean = (text || '')
                        .replace(/```[\s\S]*?```/g, 'Code block omitted.')
                        .replace(/`([^`]+)`/g, '$1')
                        .replace(/\*\*([^*]+)\*\*/g, '$1')
                        .replace(/\*([^*]+)\*/g, '$1')
                        .replace(/#+\s+/g, '')
                        .replace(/\[([^\]]+)\]\([^)]+\)/g, '$1')
                        .replace(/[|>\-_~]/g, ' ')
                        .replace(/\s+/g, ' ')
                        .trim();

                    if (!clean) return;

                    const utterance = new SpeechSynthesisUtterance(clean);
                    utterance.rate = 1.05;
                    utterance.pitch = 1.0;

                    utterance.onstart = () => {
                        this.isSpeaking = true;
                        this.speakingContent = text;
                    };
                    utterance.onend = () => {
                        this.isSpeaking = false;
                        this.speakingContent = null;
                    };
                    utterance.onerror = () => {
                        this.isSpeaking = false;
                        this.speakingContent = null;
                    };

                    window.speechSynthesis.cancel();
                    window.speechSynthesis.speak(utterance);
                },

                stopSpeaking() {
                    if (typeof window !== 'undefined' && window.speechSynthesis) {
                        window.speechSynthesis.cancel();
                        this.isSpeaking = false;
                        this.speakingContent = null;
                    }
                },

                // Exam Draft Canvas & Inline Editor -----------------------------
                get latestExamAction() {
                    return (this.aiActions || []).find((a) => Boolean(a && a.examDraft)) || null;
                },

                get activeExamAction() {
                    if (this.examPreviewActionId) {
                        const match = (this.aiActions || []).find((a) => a && a.id === this.examPreviewActionId && a.examDraft);
                        if (match) return match;
                    }
                    return this.latestExamAction;
                },

                get canEditExamDraft() {
                    const action = this.activeExamAction;
                    if (!action) return false;
                    if (action.status === 'pending') return Boolean(action.nonce);
                    return action.status === 'executed' && Boolean(action.examDraft?.createdExamId || action.examDraft?.targetExamId);
                },

                get canEditExamQuestions() {
                    if (!this.canEditExamDraft) return false;
                    const action = this.activeExamAction;
                    if (action?.status === 'executed' && this.examEditor?.hasSubmissions) {
                        return false;
                    }
                    return true;
                },

                resetExamPreviewState() {
                    this.examPreviewOpen = false;
                    this.examPreviewActionId = null;
                    this.examPreviewTab = 'key';
                    this.examEditor = null;
                    this.examDraftDirty = false;
                    this.examSaving = false;
                    this.examSaveMessage = null;
                    this.examSaveError = null;
                    this.seenExamActionIds = [];
                    this.advancedExamSettingsOpen = false;
                    this.blockedStudentSearch = '';
                    this.autoApprovedActionIds = [];
                    this.autoStepCount = 0;
                },

                cloneExamDraft(draft) {
                    if (!draft) return null;
                    const questions = (Array.isArray(draft.questions) ? draft.questions : []).map((q, idx) => ({
                        _uid: 'q_' + idx + '_' + Math.random().toString(36).slice(2, 7),
                        text: q.text || '',
                        type: q.type || 'multiple_choice',
                        points: Math.max(1, parseInt(q.points, 10) || 1),
                        correct_answer: q.correct_answer || '',
                        grading_method: q.grading_method || 'ai',
                        accepted_answers: (Array.isArray(q.accepted_answers) ? q.accepted_answers : []).map((a) => ({
                            answer: a.answer || '',
                        })),
                        answer_count: (parseInt(q.answer_count, 10) || 0) > 0 ? parseInt(q.answer_count, 10) : null,
                        enumeration_items: (Array.isArray(q.enumeration_items) ? q.enumeration_items : []).map((e) => ({
                            answer: e.answer || '',
                            points: Math.max(1, parseInt(e.points, 10) || 1),
                        })),
                        blanks: (Array.isArray(q.blanks) ? q.blanks : []).map((b) => ({
                            answer: b.answer || '',
                            points: Math.max(1, parseInt(b.points, 10) || 1),
                            accepted_answers: Array.isArray(b.accepted_answers) ? b.accepted_answers : [],
                        })),
                        sequence_items: (Array.isArray(q.sequence_items) ? q.sequence_items : []).map((s) => ({
                            text: s.text || '',
                            points: Math.max(1, parseInt(s.points, 10) || 1),
                        })),
                        matching_items: (Array.isArray(q.matching_items) ? q.matching_items : []).map((m) => ({
                            prompt: m.prompt || '',
                            answer: m.answer || '',
                            points: Math.max(1, parseInt(m.points, 10) || 1),
                        })),
                        options: (Array.isArray(q.options) ? q.options : []).map((o) => ({
                            text: o.text || '',
                            is_correct: Boolean(o.is_correct),
                        })),
                    }));
                    return {
                        ...draft,
                        sectionId: draft.sectionId ?? null,
                        sectionLabel: draft.sectionLabel || 'All sections',
                        gradingComponent: draft.gradingComponent || '',
                        examStatus: draft.examStatus || 'draft',
                        url: draft.url || '',
                        xpRewardsEnabled: draft.xpRewardsEnabled !== undefined ? Boolean(draft.xpRewardsEnabled) : true,
                        completionXp: draft.completionXp ?? 10,
                        onTimeXp: draft.onTimeXp ?? 5,
                        accuracyXpEnabled: draft.accuracyXpEnabled !== undefined ? Boolean(draft.accuracyXpEnabled) : true,
                        setsCount: draft.setsCount ?? 1,
                        setTitle: draft.setTitle || '',
                        blockedUserIds: Array.isArray(draft.blockedUserIds) ? [...draft.blockedUserIds] : [],
                        blockedCount: draft.blockedCount ?? 0,
                        examDateInput: draft.examDateInput || '',
                        endsAtInput: draft.endsAtInput || '',
                        hasSubmissions: Boolean(draft.hasSubmissions),
                        questions,
                    };
                },

                syncExamEditorFromAction(action, force = false) {
                    if (!action || !action.examDraft) return;
                    const sameAction = this.examPreviewActionId === action.id;
                    const sameRev = this.examEditor && this.examEditor.revision === action.examDraft.revision && this.examEditor.status === action.status;
                    if (!force && sameAction && sameRev && this.examDraftDirty) {
                        return;
                    }
                    this.examPreviewActionId = action.id;
                    this.examEditor = this.cloneExamDraft(action.examDraft);
                    this.examDraftDirty = false;
                    this.examSaveError = null;
                    if (
                        (this.examEditor.setsCount || 1) > 1
                        || (this.examEditor.blockedUserIds || []).length > 0
                        || Boolean(this.examEditor.url)
                        || this.examEditor.xpRewardsEnabled === false
                    ) {
                        this.advancedExamSettingsOpen = true;
                    }
                },

                updateExamSection(rawId) {
                    if (!this.examEditor || !this.canEditExamDraft) return;
                    const numericId = rawId !== '' && rawId !== null ? parseInt(rawId, 10) : null;
                    this.examEditor.sectionId = Number.isNaN(numericId) ? null : numericId;
                    if (this.examEditor.sectionId) {
                        const sec = (this.workspaceSections || []).find((s) => Number(s.id) === Number(this.examEditor.sectionId));
                        this.examEditor.sectionLabel = sec ? `${sec.name} (#${sec.id})` : ('Section #' + this.examEditor.sectionId);
                    } else {
                        this.examEditor.sectionLabel = 'All sections';
                    }
                    this.markExamDirty();
                },

                filteredBlockedStudentOptions() {
                    const students = Array.isArray(this.workspaceStudents) ? this.workspaceStudents : [];
                    const selectedSectionId = this.examEditor?.sectionId ? Number(this.examEditor.sectionId) : null;
                    const blocked = Array.isArray(this.examEditor?.blockedUserIds) ? this.examEditor.blockedUserIds : [];
                    const q = (this.blockedStudentSearch || '').trim().toLowerCase();

                    return students.filter((stu) => {
                        const isBlocked = blocked.includes(stu.id);
                        const inSection = !selectedSectionId
                            || isBlocked
                            || (Array.isArray(stu.sectionIds) && stu.sectionIds.includes(selectedSectionId));
                        if (!inSection) return false;
                        return q === '' || (stu.name || '').toLowerCase().includes(q);
                    });
                },

                toggleBlockedStudent(studentId) {
                    if (!this.examEditor || !this.canEditExamDraft) return;
                    const current = Array.isArray(this.examEditor.blockedUserIds) ? [...this.examEditor.blockedUserIds] : [];
                    const idx = current.indexOf(studentId);
                    if (idx >= 0) {
                        current.splice(idx, 1);
                    } else {
                        current.push(studentId);
                    }
                    this.examEditor.blockedUserIds = current;
                    this.examEditor.blockedCount = current.length;
                    this.markExamDirty();
                },

                examSettingsSummary() {
                    if (!this.examEditor) return 'Defaults';
                    const xpText = this.examEditor.xpRewardsEnabled === false ? 'XP Off' : 'XP On';
                    const setsCount = Math.max(1, parseInt(this.examEditor.setsCount, 10) || 1);
                    const setsText = setsCount === 1 ? '1 Set' : (setsCount + ' Sets');
                    const blockedCount = (this.examEditor.blockedUserIds || []).length;
                    const blockedText = blockedCount + ' Blocked';
                    return `${xpText} · ${setsText} · ${blockedText}`;
                },

                formatPreviewDateTime(val) {
                    if (!val) return '';
                    const parsed = new Date(val);
                    if (Number.isNaN(parsed.getTime())) return val;
                    return parsed.toLocaleString(undefined, {
                        month: 'short',
                        day: 'numeric',
                        year: 'numeric',
                        hour: 'numeric',
                        minute: '2-digit',
                    });
                },

                syncExamPreviewAfterActionsLoaded() {
                    const examActions = (this.aiActions || []).filter((a) => a && a.examDraft);
                    if (examActions.length === 0) return;

                    const hadSeenAny = this.seenExamActionIds.length > 0;
                    const unseenPending = examActions.find(
                        (a) => a.status === 'pending' && !this.seenExamActionIds.includes(a.id)
                    );
                    const unseenUpdated = examActions.find(
                        (a) => a.status !== 'rejected' && !this.seenExamActionIds.includes(a.id)
                    );

                    examActions.forEach((a) => {
                        if (!this.seenExamActionIds.includes(a.id)) {
                            this.seenExamActionIds.push(a.id);
                        }
                    });

                    if (unseenPending) {
                        this.openExamPreview(unseenPending);
                        return;
                    }

                    if (hadSeenAny && unseenUpdated) {
                        this.openExamPreview(unseenUpdated);
                        return;
                    }

                    if (this.examPreviewActionId) {
                        const current = examActions.find((a) => a.id === this.examPreviewActionId);
                        if (current) {
                            this.syncExamEditorFromAction(current, false);
                        }
                    }
                },

                openExamPreview(action) {
                    const target = action && action.examDraft ? action : this.latestExamAction;
                    if (!target || !target.examDraft) return;
                    this.artifactPreviewOpen = false;
                    this.studyDeckPreviewOpen = false;
                    this.syncExamEditorFromAction(target, false);
                    this.examPreviewOpen = true;
                    if (typeof window !== 'undefined' && window.innerWidth < 1360) {
                        this.sidebarOpen = false;
                    }
                },

                closeExamPreview() {
                    this.examPreviewOpen = false;
                },

                toggleExamPreview() {
                    if (this.examPreviewOpen) {
                        this.closeExamPreview();
                    } else {
                        this.openExamPreview(this.activeExamAction);
                    }
                },

                markExamDirty() {
                    this.examDraftDirty = true;
                    this.examSaveMessage = null;
                    this.examSaveError = null;
                },

                resetExamEditor() {
                    const action = this.activeExamAction;
                    if (!action) return;
                    this.syncExamEditorFromAction(action, true);
                    this.examSaveMessage = null;
                    this.examSaveError = null;
                },

                addExamQuestion(type = 'multiple_choice') {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const item = {
                        _uid: 'q_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6),
                        text: '',
                        type,
                        points: type === 'essay' ? 5 : (type === 'enumeration' || type === 'matching' ? 2 : 1),
                        correct_answer: '',
                        grading_method: 'ai',
                        accepted_answers: [],
                        answer_count: null,
                        enumeration_items: [],
                        matching_items: [],
                        blanks: [],
                        sequence_items: [],
                        options: [],
                    };
                    if (type === 'multiple_choice') {
                        item.options = [
                            { text: 'Choice A', is_correct: true },
                            { text: 'Choice B', is_correct: false },
                            { text: 'Choice C', is_correct: false },
                            { text: 'Choice D', is_correct: false },
                        ];
                    } else if (type === 'true_false') {
                        item.options = [
                            { text: 'True', is_correct: true },
                            { text: 'False', is_correct: false },
                        ];
                    } else if (type === 'enumeration') {
                        item.enumeration_items = [
                            { answer: 'Item 1', points: 1 },
                            { answer: 'Item 2', points: 1 },
                        ];
                    } else if (type === 'matching') {
                        item.matching_items = [
                            { prompt: 'Term A', answer: 'Definition A', points: 1 },
                            { prompt: 'Term B', answer: 'Definition B', points: 1 },
                        ];
                    } else if (type === 'fill_in_blanks') {
                        item.blanks = [
                            { answer: 'Answer 1', points: 1, accepted_answers: [] },
                            { answer: 'Answer 2', points: 1, accepted_answers: [] },
                        ];
                    } else if (type === 'sequencing') {
                        item.sequence_items = [
                            { text: 'Step 1', points: 1 },
                            { text: 'Step 2', points: 1 },
                        ];
                    }
                    this.examEditor.questions.push(item);
                    this.markExamDirty();
                },

                removeExamQuestion(qIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    this.examEditor.questions.splice(qIdx, 1);
                    this.markExamDirty();
                },

                moveExamQuestion(qIdx, dir) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const targetIdx = qIdx + dir;
                    const list = this.examEditor.questions;
                    if (targetIdx < 0 || targetIdx >= list.length) return;
                    const [moved] = list.splice(qIdx, 1);
                    list.splice(targetIdx, 0, moved);
                    this.markExamDirty();
                },

                changeExamQuestionType(qIdx, newType) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q || q.type === newType) return;
                    q.type = newType;
                    q.correct_answer = '';
                    q.accepted_answers = [];
                    q.options = [];
                    q.enumeration_items = [];
                    q.answer_count = null;
                    q.matching_items = [];
                    q.blanks = [];
                    q.sequence_items = [];

                    if (newType === 'true_false') {
                        q.options = [
                            { text: 'True', is_correct: true },
                            { text: 'False', is_correct: false },
                        ];
                    } else if (newType === 'multiple_choice') {
                        q.options = [
                            { text: 'Choice A', is_correct: true },
                            { text: 'Choice B', is_correct: false },
                            { text: 'Choice C', is_correct: false },
                            { text: 'Choice D', is_correct: false },
                        ];
                    } else if (newType === 'enumeration') {
                        q.enumeration_items = [
                            { answer: 'Item 1', points: 1 },
                            { answer: 'Item 2', points: 1 },
                        ];
                    } else if (newType === 'matching') {
                        q.matching_items = [
                            { prompt: 'Term A', answer: 'Definition A', points: 1 },
                            { prompt: 'Term B', answer: 'Definition B', points: 1 },
                        ];
                    } else if (newType === 'fill_in_blanks') {
                        q.blanks = [
                            { answer: 'Answer 1', points: 1, accepted_answers: [] },
                            { answer: 'Answer 2', points: 1, accepted_answers: [] },
                        ];
                    } else if (newType === 'sequencing') {
                        q.sequence_items = [
                            { text: 'Step 1', points: 1 },
                            { text: 'Step 2', points: 1 },
                        ];
                    } else if (newType === 'identification') {
                        q.accepted_answers = [];
                    } else if (newType === 'essay' && !q.grading_method) {
                        q.grading_method = 'ai';
                    }

                    this.markExamDirty();
                },

                addAcceptedAnswer(qIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q) return;
                    q.accepted_answers = Array.isArray(q.accepted_answers) ? q.accepted_answers : [];
                    if (q.accepted_answers.length >= 20) return;
                    q.accepted_answers.push({ answer: '' });
                    this.markExamDirty();
                },

                removeAcceptedAnswer(qIdx, aIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q || !Array.isArray(q.accepted_answers)) return;
                    q.accepted_answers.splice(aIdx, 1);
                    this.markExamDirty();
                },

                addEnumerationItem(qIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q) return;
                    q.enumeration_items = Array.isArray(q.enumeration_items) ? q.enumeration_items : [];
                    if (q.enumeration_items.length >= 30) return;
                    q.enumeration_items.push({ answer: 'Item ' + (q.enumeration_items.length + 1), points: 1 });
                    this.markExamDirty();
                },

                removeEnumerationItem(qIdx, eIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q || !Array.isArray(q.enumeration_items) || q.enumeration_items.length <= 1) return;
                    q.enumeration_items.splice(eIdx, 1);
                    this.markExamDirty();
                },

                addExamBlank(qIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q) return;
                    q.blanks = Array.isArray(q.blanks) ? q.blanks : [];
                    if (q.blanks.length >= 30) return;
                    q.blanks.push({ answer: 'Answer ' + (q.blanks.length + 1), points: 1, accepted_answers: [] });
                    this.markExamDirty();
                },

                removeExamBlank(qIdx, bIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q || !Array.isArray(q.blanks) || q.blanks.length <= 1) return;
                    q.blanks.splice(bIdx, 1);
                    this.markExamDirty();
                },

                addExamStep(qIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q) return;
                    q.sequence_items = Array.isArray(q.sequence_items) ? q.sequence_items : [];
                    if (q.sequence_items.length >= 30) return;
                    q.sequence_items.push({ text: 'Step ' + (q.sequence_items.length + 1), points: 1 });
                    this.markExamDirty();
                },

                removeExamStep(qIdx, sIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q || !Array.isArray(q.sequence_items) || q.sequence_items.length <= 2) return;
                    q.sequence_items.splice(sIdx, 1);
                    this.markExamDirty();
                },

                addMatchingPair(qIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q) return;
                    q.matching_items = Array.isArray(q.matching_items) ? q.matching_items : [];
                    if (q.matching_items.length >= 30) return;
                    q.matching_items.push({ prompt: 'Term ' + String.fromCharCode(65 + q.matching_items.length), answer: 'Match', points: 1 });
                    this.markExamDirty();
                },

                removeMatchingPair(qIdx, mIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q || !Array.isArray(q.matching_items) || q.matching_items.length <= 1) return;
                    q.matching_items.splice(mIdx, 1);
                    this.markExamDirty();
                },

                addQuestionOption(qIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q) return;
                    q.options = Array.isArray(q.options) ? q.options : [];
                    if (q.options.length >= 8) return;
                    const letter = String.fromCharCode(65 + q.options.length);
                    q.options.push({ text: 'Choice ' + letter, is_correct: q.options.length === 0 });
                    this.markExamDirty();
                },

                removeQuestionOption(qIdx, oIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q || !Array.isArray(q.options) || q.options.length <= 2) return;
                    q.options.splice(oIdx, 1);
                    if (!q.options.some((o) => o.is_correct)) {
                        q.options[0].is_correct = true;
                    }
                    this.markExamDirty();
                },

                toggleCorrectOption(qIdx, oIdx) {
                    if (!this.examEditor || !this.canEditExamQuestions) return;
                    const q = this.examEditor.questions[qIdx];
                    if (!q || !Array.isArray(q.options) || !q.options[oIdx]) return;
                    q.options.forEach((opt, idx) => {
                        opt.is_correct = idx === oIdx;
                    });
                    this.markExamDirty();
                },

                setTrueFalseAnswer(qIdx, oIdx) {
                    this.toggleCorrectOption(qIdx, oIdx);
                },

                questionPoints(q) {
                    if (!q) return 1;

                    const itemPoints = (items) => (Array.isArray(items) ? items : [])
                        .map((item) => Math.max(1, parseInt(item.points, 10) || 1));

                    if (q.type === 'enumeration' && Array.isArray(q.enumeration_items) && q.enumeration_items.length > 0) {
                        const all = itemPoints(q.enumeration_items).sort((a, b) => b - a);
                        const slots = Math.min(all.length, Math.max(1, parseInt(q.answer_count, 10) || all.length));
                        return Math.max(1, all.slice(0, slots).reduce((acc, points) => acc + points, 0));
                    }
                    if (q.type === 'matching' && Array.isArray(q.matching_items) && q.matching_items.length > 0) {
                        return Math.max(1, itemPoints(q.matching_items).reduce((acc, points) => acc + points, 0));
                    }
                    if (q.type === 'fill_in_blanks' && Array.isArray(q.blanks) && q.blanks.length > 0) {
                        return Math.max(1, itemPoints(q.blanks).reduce((acc, points) => acc + points, 0));
                    }
                    if (q.type === 'sequencing' && Array.isArray(q.sequence_items) && q.sequence_items.length > 0) {
                        return Math.max(1, itemPoints(q.sequence_items).reduce((acc, points) => acc + points, 0));
                    }
                    return Math.max(1, parseInt(q.points, 10) || 1);
                },

                pairAnswersForStudent(item) {
                    if (!item || !Array.isArray(item.matching_items)) return [];
                    return [...new Set(
                        item.matching_items
                            .map((pair) => (pair.answer || '').trim())
                            .filter(Boolean)
                    )].sort((a, b) => a.localeCompare(b));
                },

                computedExamTotalPoints() {
                    if (!this.examEditor || !Array.isArray(this.examEditor.questions)) return 0;
                    return this.examEditor.questions.reduce((sum, q) => sum + this.questionPoints(q), 0);
                },

                computedStudentParts() {
                    if (!this.examEditor || !Array.isArray(this.examEditor.questions)) return [];
                    const labels = {
                        multiple_choice: 'Multiple Choice',
                        true_false: 'True/False',
                        identification: 'Identification',
                        enumeration: 'Enumeration',
                        matching: 'Matching Type',
                        fill_in_blanks: 'Fill in the Blanks',
                        sequencing: 'Sequencing',
                        essay: 'Essay',
                    };
                    const order = [];
                    const buckets = {};
                    let runningNumber = 1;

                    this.examEditor.questions.forEach((q) => {
                        const type = q.type || 'multiple_choice';
                        if (!buckets[type]) {
                            buckets[type] = [];
                            order.push(type);
                        }
                        buckets[type].push({
                            ...q,
                            number: runningNumber++,
                            points: this.questionPoints(q),
                        });
                    });

                    return order.map((type, idx) => {
                        const label = labels[type] || 'Questions';
                        const items = buckets[type];
                        const totalPoints = items.reduce((sum, item) => sum + item.points, 0);
                        return {
                            partNumber: idx + 1,
                            type,
                            title: 'Part ' + (idx + 1) + ': ' + label,
                            instructions: 'Answer all ' + label + ' questions.',
                            totalPoints,
                            questions: items,
                        };
                    });
                },

                async saveExamDraft() {
                    const action = this.activeExamAction;
                    if (!this.canEditExamDraft || !this.examEditor) return false;
                    const title = (this.examEditor.title || '').trim();
                    if (!title) {
                        this.examSaveError = 'Exam title cannot be empty.';
                        return false;
                    }
                    const invalidQ = (this.examEditor.questions || []).find((q) => !(q.text || '').trim());
                    if (invalidQ) {
                        this.examSaveError = 'Every question must have non-empty question text.';
                        return false;
                    }

                    this.examSaving = true;
                    this.examSaveError = null;
                    this.examSaveMessage = null;

                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const payload = {
                            nonce: action.nonce || null,
                            title,
                            description: this.examEditor.description || null,
                            term: (this.examEditor.term || '').trim() || null,
                            section_id: this.examEditor.sectionId ? Number(this.examEditor.sectionId) : null,
                            grading_component: this.examEditor.gradingComponent || null,
                            status: this.examEditor.examStatus || 'draft',
                            url: (this.examEditor.url || '').trim() || null,
                            xp_rewards_enabled: Boolean(this.examEditor.xpRewardsEnabled),
                            completion_xp: Math.min(100, Math.max(0, parseInt(this.examEditor.completionXp, 10) || 0)),
                            on_time_xp: Math.min(100, Math.max(0, parseInt(this.examEditor.onTimeXp, 10) || 0)),
                            accuracy_xp_enabled: Boolean(this.examEditor.accuracyXpEnabled),
                            sets_count: Math.min(26, Math.max(1, parseInt(this.examEditor.setsCount, 10) || 1)),
                            set_title: (this.examEditor.setTitle || '').trim() || null,
                            blocked_user_ids: Array.isArray(this.examEditor.blockedUserIds) ? this.examEditor.blockedUserIds : [],
                            duration_minutes: Math.min(600, Math.max(5, parseInt(this.examEditor.durationMinutes, 10) || 60)),
                            exam_date: this.examEditor.examDateInput || null,
                            ends_at: (this.examEditor.endsAtInput || '').trim(),
                            questions: (this.examEditor.questions || []).map((q) => ({
                                text: (q.text || '').trim(),
                                type: q.type || 'multiple_choice',
                                points: this.questionPoints(q),
                                correct_answer: (q.correct_answer || '').trim() || null,
                                grading_method: q.type === 'essay' ? (q.grading_method || 'ai') : undefined,
                                accepted_answers: q.type === 'identification'
                                    ? (q.accepted_answers || [])
                                        .filter((a) => (a.answer || '').trim() !== '')
                                        .map((a) => ({ answer: a.answer.trim() }))
                                    : undefined,
                                answer_count: q.type === 'enumeration' && (parseInt(q.answer_count, 10) || 0) > 0
                                    ? Math.min((q.enumeration_items || []).length, parseInt(q.answer_count, 10))
                                    : undefined,
                                enumeration_items: q.type === 'enumeration'
                                    ? (q.enumeration_items || [])
                                        .filter((e) => (e.answer || '').trim() !== '')
                                        .map((e) => ({ answer: e.answer.trim(), points: Math.min(100, Math.max(1, parseInt(e.points, 10) || 1)) }))
                                    : undefined,
                                blanks: q.type === 'fill_in_blanks'
                                    ? (q.blanks || [])
                                        .filter((b) => (b.answer || '').trim() !== '')
                                        .map((b) => ({
                                            answer: b.answer.trim(),
                                            accepted_answers: (b.accepted_answers || []).filter((a) => (a || '').trim() !== ''),
                                            points: Math.min(100, Math.max(1, parseInt(b.points, 10) || 1)),
                                        }))
                                    : undefined,
                                sequence_items: q.type === 'sequencing'
                                    ? (q.sequence_items || [])
                                        .filter((s) => (s.text || '').trim() !== '')
                                        .map((s) => ({ text: s.text.trim(), points: Math.min(100, Math.max(1, parseInt(s.points, 10) || 1)) }))
                                    : undefined,
                                matching_items: q.type === 'matching'
                                    ? (q.matching_items || [])
                                        .filter((m) => (m.prompt || '').trim() !== '' && (m.answer || '').trim() !== '')
                                        .map((m) => ({
                                            prompt: m.prompt.trim(),
                                            answer: m.answer.trim(),
                                            points: Math.min(100, Math.max(1, parseInt(m.points, 10) || 1)),
                                        }))
                                    : undefined,
                                options: (q.type === 'multiple_choice' || q.type === 'true_false')
                                    ? (q.options || [])
                                        .filter((o) => (o.text || '').trim() !== '')
                                        .map((o) => ({ text: o.text.trim(), is_correct: Boolean(o.is_correct) }))
                                    : [],
                            })),
                        };

                        const res = await fetch(`/api/ai-actions/${action.id}/draft`, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify(payload),
                        });

                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || !data.data) {
                            this.examSaveError = data.message || ('Could not save draft changes (HTTP ' + res.status + ').');
                            if (data.data) {
                                Object.assign(action, data.data);
                            }
                            return false;
                        }

                        const updated = data.data;
                        const idx = (this.aiActions || []).findIndex((a) => a.id === updated.id);
                        if (idx >= 0) {
                            this.aiActions[idx] = {
                                ...this.aiActions[idx],
                                ...updated,
                            };
                        }
                        this.syncExamEditorFromAction(updated, true);
                        this.examSaveMessage = 'Saved v' + (updated.examDraft?.revision || 2);
                        setTimeout(() => {
                            this.examSaveMessage = null;
                        }, 3000);
                        return true;
                    } catch (e) {
                        this.examSaveError = e.message || 'Could not save draft changes.';
                        return false;
                    } finally {
                        this.examSaving = false;
                    }
                },

                async approveExamFromPreview() {
                    const action = this.activeExamAction;
                    if (!action) return;
                    if (this.examDraftDirty) {
                        const saved = await this.saveExamDraft();
                        if (!saved) return;
                    }
                    const freshAction = this.activeExamAction;
                    await this.approveAction(freshAction);
                },

                scheduleStreamRender(index, text) {
                    this._pendingStreamTargetIndex = index;
                    this._pendingStreamText = text;
                    if (typeof requestAnimationFrame !== 'function') {
                        this.flushStreamRender();
                        return;
                    }
                    if (this._streamRafId) return;
                    this._streamRafId = requestAnimationFrame(() => {
                        this._streamRafId = null;
                        this.flushStreamRender();
                    });
                },

                flushStreamRender() {
                    if (this._streamRafId && typeof cancelAnimationFrame === 'function') {
                        cancelAnimationFrame(this._streamRafId);
                        this._streamRafId = null;
                    }
                    if (this._pendingStreamTargetIndex !== null && this._pendingStreamText !== null) {
                        const target = this.messages[this._pendingStreamTargetIndex];
                        if (target) {
                            target.content = this._pendingStreamText;
                            this.scrollToBottom();
                        }
                    }
                    this._pendingStreamTargetIndex = null;
                    this._pendingStreamText = null;
                },

                async selectModel(modelId) {
                    const clean = String(modelId || '').trim();
                    if (!clean || !this.isSuperAdmin || this.modelSwitching) return;
                    this.modelSwitching = true;
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const res = await fetch('/api/chats/preferences/model', {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ model: clean }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && data.model) {
                            this.modelName = data.model;
                            if (Array.isArray(data.availableModels)) {
                                this.availableModels = data.availableModels;
                            }
                            this.customModelInput = '';
                            this.modelMenuOpen = false;
                        }
                    } catch (e) {
                        console.error('Model switch failed:', e);
                    } finally {
                        this.modelSwitching = false;
                    }
                },

                async saveUserPreferences() {
                    if (this.preferencesSaving) return;
                    this.preferencesSaving = true;
                    this.preferencesError = null;
                    this.preferencesSavedMessage = null;
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const res = await fetch('/api/chats/preferences', {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                response_style: this.userPreferences.responseStyle || 'balanced',
                                custom_instructions: this.userPreferences.customInstructions || '',
                            }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            this.preferencesError = (data.errors && Object.values(data.errors).flat().join(' ')) || data.message || 'Could not save preferences.';
                            return;
                        }
                        if (data.preferences) {
                            this.userPreferences = data.preferences;
                        }
                        this.preferencesSavedMessage = 'Saved';
                        setTimeout(() => { this.preferencesSavedMessage = null; }, 2500);
                    } catch (e) {
                        this.preferencesError = e.message || 'Could not save preferences.';
                    } finally {
                        this.preferencesSaving = false;
                    }
                },

                startEditMessage(index) {
                    const msg = this.messages[index];
                    if (!msg || msg.role !== 'user' || this.isStreaming) return;
                    this.editingMessageIndex = index;
                    this.editingMessageText = msg.content || '';
                },

                cancelEditMessage() {
                    this.editingMessageIndex = null;
                    this.editingMessageText = '';
                },

                submitEditedMessage(index) {
                    const msg = this.messages[index];
                    const nextText = (this.editingMessageText || '').trim();
                    if (!msg || !nextText || this.isStreaming) return;
                    const editId = msg.id || null;
                    this.cancelEditMessage();
                    this.messages = this.messages.slice(0, index);
                    this.sendMessage(nextText, false, {
                        editMessageId: editId,
                        truncateFromIndex: index,
                    });
                },

                async submitMessageFeedback(msg, rating, note = null) {
                    if (!msg || !msg.id || !this.activeSessionId) return;
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const res = await fetch(`/api/chats/${this.activeSessionId}/messages/${msg.id}/feedback`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                feedback: rating,
                                feedback_note: note,
                            }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && data.data) {
                            msg.feedback = data.data.feedback;
                            msg.feedbackNote = data.data.feedbackNote;
                        }
                    } catch (e) {
                        console.error('Feedback error:', e);
                    }
                },

                handleComposerInput(event) {
                    const el = event?.target;
                    const value = String(this.inputMessage || '');
                    const cursor = el && typeof el.selectionStart === 'number' ? el.selectionStart : value.length;
                    const beforeCursor = value.slice(0, cursor);

                    this.composerMenuMaxHeight = this.measureComposerMenuSpace(el);

                    const slashMatch = beforeCursor.match(/(?:^|\s)(\/[a-z0-9_-]*)$/i);
                    if (slashMatch) {
                        const query = slashMatch[1].slice(1).toLowerCase();
                        const startOffset = cursor - slashMatch[1].length;
                        this._composerTriggerInfo = { mode: 'slash', start: startOffset, end: cursor };
                        const items = this.slashCommands.filter((c) => c.command.slice(1).includes(query) || c.label.toLowerCase().includes(query));
                        this.composerMenuMode = 'slash';
                        this.composerMenuItems = items;
                        this.composerMenuIndex = 0;
                        this.composerMenuOpen = items.length > 0;
                        return;
                    }

                    const mentionMatch = beforeCursor.match(/(?:^|\s)(@[^\s@"]*)$/);
                    if (mentionMatch) {
                        const query = mentionMatch[1].slice(1);
                        const startOffset = cursor - mentionMatch[1].length;
                        this._composerTriggerInfo = { mode: 'mention', start: startOffset, end: cursor };
                        this.composerMenuMode = 'mention';
                        this.populateLocalMentions(query);
                        this.fetchRemoteMentions(query);
                        return;
                    }

                    this.closeComposerMenu();
                },

                populateLocalMentions(query) {
                    const q = String(query || '').trim().toLowerCase();
                    const local = [];
                    (this.workspaceSections || []).forEach((s) => {
                        if (!q || s.name.toLowerCase().includes(q)) {
                            local.push({
                                type: 'section',
                                id: s.id,
                                label: s.name,
                                subtitle: 'Section',
                                insertText: '@' + 'Section "' + s.name + '"',
                                url: `/admin/sections/${s.id}/edit`,
                            });
                        }
                    });
                    (this.workspaceStudents || []).forEach((stu) => {
                        if (!q || stu.name.toLowerCase().includes(q)) {
                            local.push({
                                type: 'student',
                                id: stu.id,
                                label: stu.name,
                                subtitle: 'Student',
                                insertText: '@' + 'Student "' + stu.name + '"',
                                url: `/admin/users/${stu.id}`,
                            });
                        }
                    });
                    this.composerMenuItems = local.slice(0, 8);
                    this.composerMenuIndex = 0;
                    this.composerMenuOpen = this.composerMenuItems.length > 0;
                },

                fetchRemoteMentions(query) {
                    if (this._mentionTimer) clearTimeout(this._mentionTimer);
                    this._mentionTimer = setTimeout(async () => {
                        try {
                            const res = await fetch('/api/chats/mentions?q=' + encodeURIComponent(query || ''), {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            if (!res.ok || !this._composerTriggerInfo || this._composerTriggerInfo.mode !== 'mention') return;
                            const data = await res.json();
                            if (Array.isArray(data.data) && data.data.length > 0) {
                                this.composerMenuItems = data.data;
                                this.composerMenuIndex = 0;
                                this.composerMenuOpen = true;
                            }
                        } catch (e) {}
                    }, 180);
                },

                selectComposerMenuItem(item) {
                    if (!item) return;
                    const trigger = this._composerTriggerInfo;
                    const isSlash = this.composerMenuMode === 'slash';
                    let insertedAt = 0;

                    if (isSlash) {
                        const replacement = item.template || '';
                        if (trigger && trigger.start > 0) {
                            const raw = String(this.inputMessage || '');
                            insertedAt = trigger.start;
                            this.inputMessage = raw.slice(0, trigger.start) + replacement + raw.slice(trigger.end);
                        } else {
                            this.inputMessage = replacement;
                        }
                    } else {
                        const raw = String(this.inputMessage || '');
                        const insert = (item.insertText || ('@' + item.label)) + ' ';
                        if (trigger) {
                            this.inputMessage = raw.slice(0, trigger.start) + insert + raw.slice(trigger.end);
                        } else {
                            this.inputMessage = raw + insert;
                        }
                    }

                    const placeholder = isSlash ? this.findPlaceholderRange(this.inputMessage, insertedAt) : null;

                    this.closeComposerMenu();
                    this.$nextTick(() => {
                        const input = this.activeComposerTextarea();

                        if (!input) {
                            return;
                        }

                        this.autoGrowTextarea({ target: input });
                        input.focus();

                        if (placeholder && typeof input.setSelectionRange === 'function') {
                            this.applyComposerPlaceholderSelection(input, placeholder);
                        }
                    });
                },

                applyComposerPlaceholderSelection(input, placeholder, frames = 0) {
                    // x-model rewrites the textarea after the reactive update and parks the caret at the end,
                    // so re-assert the selection for a few frames until it sticks.
                    const expected = this.inputMessage;

                    if (!input.isConnected || input.value !== expected) {
                        return;
                    }

                    input.setSelectionRange(placeholder.start, placeholder.end);

                    const stuck = input.selectionStart === placeholder.start && input.selectionEnd === placeholder.end;

                    if (stuck || frames >= 4) {
                        return;
                    }

                    const schedule = typeof requestAnimationFrame === 'function' ? requestAnimationFrame : (cb) => setTimeout(cb, 16);
                    schedule(() => this.applyComposerPlaceholderSelection(input, placeholder, frames + 1));
                },

                postToParent(type) {
                    try {
                        if (window.parent && window.parent !== window) {
                            window.parent.postMessage({ type }, window.location.origin);
                        }
                    } catch (e) {}
                },

                bindEmbedMessaging() {
                    if (! this.isEmbedded) {
                        return;
                    }

                    document.addEventListener('keydown', (event) => {
                        if (event.key === 'Escape') {
                            if (this.composerMenuOpen || this.artifactPreviewOpen || this.examPreviewOpen || this.studyDeckPreviewOpen || this.advancedExamSettingsOpen) {
                                return;
                            }

                            this.postToParent('echo-copilot:close');

                            return;
                        }

                        if ((event.metaKey || event.ctrlKey) && String(event.key).toLowerCase() === 'j') {
                            event.preventDefault();
                            this.postToParent('echo-copilot:toggle');
                        }
                    });
                },

                measureComposerMenuSpace(anchor) {
                    const rect = anchor && typeof anchor.getBoundingClientRect === 'function' ? anchor.getBoundingClientRect() : null;
                    const top = rect && rect.top > 0 ? rect.top : 480;

                    return Math.max(96, Math.min(224, Math.round(top - 76)));
                },

                findPlaceholderRange(text, from = 0) {
                    const value = String(text || '');
                    const start = value.indexOf('[', Math.max(0, from));

                    if (start === -1) {
                        return null;
                    }

                    const end = value.indexOf(']', start + 1);

                    if (end === -1) {
                        return null;
                    }

                    return { start, end: end + 1 };
                },

                closeComposerMenu() {
                    this.composerMenuOpen = false;
                    this.composerMenuItems = [];
                    this.composerMenuIndex = 0;
                    this._composerTriggerInfo = null;
                },

                pillHref(pill) {
                    if (!pill || !window.EchoChat || typeof window.EchoChat.resolvePillHref !== 'function') {
                        return null;
                    }
                    return window.EchoChat.resolvePillHref(pill, this.workspaceEntities || []);
                },

                getMessageArtifact(msg) {
                    if (!msg || msg.role !== 'assistant' || !msg.content) return null;
                    if (!window.EchoChat || typeof window.EchoChat.extractMessageArtifact !== 'function') return null;
                    return window.EchoChat.extractMessageArtifact(msg.content);
                },

                openMessageArtifact(msg) {
                    const artifact = this.getMessageArtifact(msg);
                    if (!artifact) return;
                    this.examPreviewOpen = false;
                    this.studyDeckPreviewOpen = false;
                    this.artifactPreviewActionId = null;
                    this.activeMessageArtifact = artifact;
                    this.artifactEditor = { ...artifact, revision: 1 };
                    this.artifactPreviewTab = 'edit';
                    this.artifactDirty = false;
                    this.artifactSaveMessage = null;
                    this.artifactSaveError = null;
                    this.artifactPreviewOpen = true;
                },

                get latestArtifactAction() {
                    return (this.aiActions || []).find((a) => Boolean(a && a.artifactDraft)) || null;
                },

                get activeArtifactAction() {
                    if (this.artifactPreviewActionId) {
                        const match = (this.aiActions || []).find((a) => a && a.id === this.artifactPreviewActionId && a.artifactDraft);
                        if (match) return match;
                    }
                    return this.artifactPreviewActionId ? null : this.latestArtifactAction;
                },

                get canEditArtifactDraft() {
                    const action = this.activeArtifactAction;
                    if (!action) return false;
                    if (action.status === 'pending') return Boolean(action.nonce);
                    return action.status === 'executed';
                },

                resetArtifactPreviewState() {
                    this.artifactPreviewOpen = false;
                    this.artifactPreviewActionId = null;
                    this.artifactPreviewTab = 'edit';
                    this.artifactEditor = null;
                    this.artifactDirty = false;
                    this.artifactSaving = false;
                    this.artifactSaveMessage = null;
                    this.artifactSaveError = null;
                    this.activeMessageArtifact = null;
                    this.seenArtifactActionIds = [];
                },

                syncArtifactPreviewAfterActionsLoaded() {
                    const actions = (this.aiActions || []).filter((a) => a && a.artifactDraft);
                    if (actions.length === 0) return;

                    const unseenPending = actions.find((a) => a.status === 'pending' && !this.seenArtifactActionIds.includes(a.id));
                    actions.forEach((a) => {
                        if (!this.seenArtifactActionIds.includes(a.id)) {
                            this.seenArtifactActionIds.push(a.id);
                        }
                    });

                    if (unseenPending && !this.examPreviewOpen && !this.studyDeckPreviewOpen) {
                        this.openArtifactPreview(unseenPending);
                    }
                },

                openArtifactPreview(action) {
                    const target = action && action.artifactDraft ? action : this.latestArtifactAction;
                    if (!target || !target.artifactDraft) return;
                    this.examPreviewOpen = false;
                    this.studyDeckPreviewOpen = false;
                    this.activeMessageArtifact = null;
                    this.artifactPreviewActionId = target.id;
                    this.artifactEditor = { ...target.artifactDraft };
                    this.artifactPreviewTab = target.artifactDraft.kind === 'report' ? 'edit' : 'edit';
                    this.artifactDirty = false;
                    this.artifactSaveMessage = null;
                    this.artifactSaveError = null;
                    this.artifactPreviewOpen = true;
                    if (typeof window !== 'undefined' && window.innerWidth < 1360) {
                        this.sidebarOpen = false;
                    }
                },

                closeArtifactPreview() {
                    this.artifactPreviewOpen = false;
                },

                toggleArtifactPreview() {
                    if (this.artifactPreviewOpen) {
                        this.closeArtifactPreview();
                    } else if (this.latestArtifactAction) {
                        this.openArtifactPreview(this.latestArtifactAction);
                    } else if (this.activeMessageArtifact) {
                        this.artifactPreviewOpen = true;
                    }
                },

                async saveArtifactDraft() {
                    const action = this.activeArtifactAction;
                    if (!action || !this.canEditArtifactDraft || !this.artifactEditor) return false;
                    const title = (this.artifactEditor.title || '').trim();
                    if (!title) {
                        this.artifactSaveError = 'Title cannot be empty.';
                        return false;
                    }
                    this.artifactSaving = true;
                    this.artifactSaveError = null;
                    this.artifactSaveMessage = null;
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const payload = {
                            nonce: action.nonce || null,
                            title,
                            description: this.artifactEditor.description || null,
                            link: this.artifactEditor.link || null,
                            max_score: this.artifactEditor.maxScore || null,
                            due_date: this.artifactEditor.dueDateInput || null,
                        };
                        const res = await fetch(`/api/ai-actions/${action.id}/artifact-draft`, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify(payload),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || !data.data) {
                            this.artifactSaveError = data.message || ('Could not save draft (HTTP ' + res.status + ').');
                            return false;
                        }
                        const updated = data.data;
                        const idx = (this.aiActions || []).findIndex((a) => a.id === updated.id);
                        if (idx >= 0) {
                            this.aiActions[idx] = { ...this.aiActions[idx], ...updated };
                        }
                        if (updated.artifactDraft) {
                            this.artifactEditor = { ...updated.artifactDraft };
                        }
                        this.artifactDirty = false;
                        this.artifactSaveMessage = 'Saved v' + (updated.artifactDraft?.revision || 2);
                        setTimeout(() => { this.artifactSaveMessage = null; }, 3000);
                        return true;
                    } catch (e) {
                        this.artifactSaveError = e.message || 'Could not save draft.';
                        return false;
                    } finally {
                        this.artifactSaving = false;
                    }
                },

                async approveArtifactFromPreview() {
                    const action = this.activeArtifactAction;
                    if (!action) return;
                    if (this.artifactDirty) {
                        const saved = await this.saveArtifactDraft();
                        if (!saved) return;
                    }
                    await this.approveAction(action);
                    const fresh = (this.aiActions || []).find((a) => a.id === action.id);
                    if (fresh && fresh.artifactDraft) {
                        this.artifactEditor = { ...fresh.artifactDraft };
                    }
                },

                artifactCopyContent() {
                    if (!this.artifactEditor) return '';
                    if (this.artifactEditor.kind === 'announcement' || this.artifactEditor.kind === 'assignment') {
                        return (this.artifactEditor.title || '') + '\n\n' + (this.artifactEditor.description || '');
                    }
                    return this.artifactEditor.content || this.artifactEditor.summary || '';
                },

                downloadCurrentArtifact() {
                    if (!this.artifactEditor) return;
                    const ext = this.artifactEditor.extension || 'md';
                    const content = this.artifactCopyContent();
                    const slug = String(this.artifactEditor.title || 'artifact').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'artifact';
                    const blob = new Blob([content], { type: ext === 'csv' ? 'text/csv;charset=utf-8;' : 'text/markdown;charset=utf-8;' });
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = slug + '.' + ext;
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    URL.revokeObjectURL(url);
                },

                // Study Deck Draft Canvas & Inline Editor -----------------------
                get latestStudyDeckAction() {
                    return (this.aiActions || []).find((a) => Boolean(a && a.studyDeckDraft)) || null;
                },

                get activeStudyDeckAction() {
                    if (this.studyDeckPreviewActionId) {
                        const match = (this.aiActions || []).find((a) => a && a.id === this.studyDeckPreviewActionId && a.studyDeckDraft);
                        if (match) return match;
                    }
                    return this.latestStudyDeckAction;
                },

                get canEditStudyDeckDraft() {
                    const action = this.activeStudyDeckAction;
                    if (!action) return false;
                    if (action.status === 'pending') return Boolean(action.nonce);
                    return action.status === 'executed' && Boolean(action.studyDeckDraft?.createdDeckId || action.studyDeckDraft?.targetDeckId);
                },

                get activePreviewStudyCard() {
                    const cards = Array.isArray(this.studyDeckEditor?.cards) ? this.studyDeckEditor.cards : [];
                    if (cards.length === 0) return null;
                    const idx = Math.max(0, Math.min(this.studyDeckPreviewIndex, cards.length - 1));
                    return cards[idx] || null;
                },

                resetStudyDeckPreviewState() {
                    this.studyDeckPreviewOpen = false;
                    this.studyDeckPreviewActionId = null;
                    this.studyDeckPreviewTab = 'key';
                    this.studyDeckPreviewIndex = 0;
                    this.studyDeckPreviewFlipped = false;
                    this.studyDeckEditor = null;
                    this.studyDeckDraftDirty = false;
                    this.studyDeckSaving = false;
                    this.studyDeckSaveMessage = null;
                    this.studyDeckSaveError = null;
                    this.seenStudyDeckActionIds = [];
                },

                cloneStudyDeckDraft(draft) {
                    if (!draft) return null;
                    const cards = (Array.isArray(draft.cards) ? draft.cards : []).map((c, idx) => ({
                        _uid: 'sd_' + idx + '_' + Math.random().toString(36).slice(2, 7),
                        id: c.id || null,
                        type: c.type || 'basic',
                        front: c.front || '',
                        back: c.back || '',
                        answer_text: c.answer_text || '',
                        explanation: c.explanation || '',
                        tags: Array.isArray(c.tags) ? [...c.tags] : [],
                        options: Array.isArray(c.options)
                            ? c.options.map((o) => ({
                                label: o.label || '',
                                text: o.text || '',
                                is_correct: Boolean(o.is_correct),
                            }))
                            : [],
                    }));

                    return {
                        ...draft,
                        title: draft.title || '',
                        subject: draft.subject || '',
                        description: draft.description || '',
                        deckStatus: draft.deckStatus || 'draft',
                        sectionIds: Array.isArray(draft.sectionIds) ? draft.sectionIds.map((id) => Number(id)) : [],
                        newCardsPerDay: Math.max(1, parseInt(draft.newCardsPerDay, 10) || 20),
                        reviewsPerDay: Math.max(5, parseInt(draft.reviewsPerDay, 10) || 100),
                        cards,
                    };
                },

                syncStudyDeckEditorFromAction(action, force = false) {
                    if (!action || !action.studyDeckDraft) return;
                    const sameAction = this.studyDeckPreviewActionId === action.id;
                    const sameRev = this.studyDeckEditor
                        && this.studyDeckEditor.revision === action.studyDeckDraft.revision
                        && this.studyDeckEditor.status === action.status;
                    if (!force && sameAction && sameRev && this.studyDeckDraftDirty) {
                        return;
                    }
                    this.studyDeckPreviewActionId = action.id;
                    this.studyDeckEditor = this.cloneStudyDeckDraft(action.studyDeckDraft);
                    this.studyDeckDraftDirty = false;
                    this.studyDeckSaveError = null;
                    if (this.studyDeckPreviewIndex >= (this.studyDeckEditor?.cards?.length || 1)) {
                        this.studyDeckPreviewIndex = 0;
                    }
                    this.studyDeckPreviewFlipped = false;
                },

                syncStudyDeckPreviewAfterActionsLoaded() {
                    const deckActions = (this.aiActions || []).filter((a) => a && a.studyDeckDraft);
                    if (deckActions.length === 0) return;

                    const hadSeenAny = this.seenStudyDeckActionIds.length > 0;
                    const unseenPending = deckActions.find(
                        (a) => a.status === 'pending' && !this.seenStudyDeckActionIds.includes(a.id)
                    );
                    const unseenUpdated = deckActions.find(
                        (a) => a.status !== 'rejected' && !this.seenStudyDeckActionIds.includes(a.id)
                    );

                    deckActions.forEach((a) => {
                        if (!this.seenStudyDeckActionIds.includes(a.id)) {
                            this.seenStudyDeckActionIds.push(a.id);
                        }
                    });

                    if (unseenPending) {
                        this.openStudyDeckPreview(unseenPending);
                        return;
                    }

                    if (hadSeenAny && unseenUpdated) {
                        this.openStudyDeckPreview(unseenUpdated);
                        return;
                    }

                    if (this.studyDeckPreviewActionId) {
                        const current = deckActions.find((a) => a.id === this.studyDeckPreviewActionId);
                        if (current) {
                            this.syncStudyDeckEditorFromAction(current, false);
                        }
                    }
                },

                openStudyDeckPreview(action) {
                    const target = action && action.studyDeckDraft ? action : this.latestStudyDeckAction;
                    if (!target || !target.studyDeckDraft) return;
                    this.examPreviewOpen = false;
                    this.artifactPreviewOpen = false;
                    this.syncStudyDeckEditorFromAction(target, false);
                    this.studyDeckPreviewOpen = true;
                    if (typeof window !== 'undefined' && window.innerWidth < 1360) {
                        this.sidebarOpen = false;
                    }
                },

                closeStudyDeckPreview() {
                    this.studyDeckPreviewOpen = false;
                },

                toggleStudyDeckPreview() {
                    if (this.studyDeckPreviewOpen) {
                        this.closeStudyDeckPreview();
                    } else {
                        this.openStudyDeckPreview(this.activeStudyDeckAction);
                    }
                },

                markStudyDeckDirty() {
                    this.studyDeckDraftDirty = true;
                    this.studyDeckSaveMessage = null;
                    this.studyDeckSaveError = null;
                },

                resetStudyDeckEditor() {
                    const action = this.activeStudyDeckAction;
                    if (!action) return;
                    this.syncStudyDeckEditorFromAction(action, true);
                    this.studyDeckSaveMessage = null;
                    this.studyDeckSaveError = null;
                },

                toggleStudyDeckSection(sectionId) {
                    if (!this.studyDeckEditor || !this.canEditStudyDeckDraft) return;
                    const id = Number(sectionId);
                    const current = Array.isArray(this.studyDeckEditor.sectionIds) ? [...this.studyDeckEditor.sectionIds] : [];
                    const idx = current.indexOf(id);
                    if (idx >= 0) {
                        current.splice(idx, 1);
                    } else {
                        current.push(id);
                    }
                    this.studyDeckEditor.sectionIds = current;
                    this.markStudyDeckDirty();
                },

                computedStudyDeckPracticeCount() {
                    const cards = Array.isArray(this.studyDeckEditor?.cards) ? this.studyDeckEditor.cards : [];
                    return cards.filter((c) => ['multiple_choice', 'true_false', 'identification'].includes(c.type)).length;
                },

                addStudyDeckCard(type = 'basic') {
                    if (!this.studyDeckEditor || !this.canEditStudyDeckDraft) return;
                    const item = {
                        _uid: 'sd_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6),
                        id: null,
                        type,
                        front: type === 'cloze' ? 'HTTP runs on port {' + '{c1::80}} by default.' : '',
                        back: type === 'true_false' ? 'True' : '',
                        answer_text: type === 'true_false' ? 'True' : '',
                        explanation: '',
                        tags: [],
                        options: type === 'multiple_choice'
                            ? [
                                { label: 'A', text: '', is_correct: true },
                                { label: 'B', text: '', is_correct: false },
                                { label: 'C', text: '', is_correct: false },
                                { label: 'D', text: '', is_correct: false },
                            ]
                            : (type === 'true_false'
                                ? [
                                    { label: 'A', text: 'True', is_correct: true },
                                    { label: 'B', text: 'False', is_correct: false },
                                ]
                                : []),
                    };
                    this.studyDeckEditor.cards.push(item);
                    this.markStudyDeckDirty();
                },

                changeStudyDeckCardType(index, newType) {
                    const card = this.studyDeckEditor?.cards?.[index];
                    if (!card || !this.canEditStudyDeckDraft) return;
                    card.type = newType;
                    if (newType === 'multiple_choice' && (!Array.isArray(card.options) || card.options.length < 2)) {
                        card.options = [
                            { label: 'A', text: card.back || '', is_correct: true },
                            { label: 'B', text: '', is_correct: false },
                            { label: 'C', text: '', is_correct: false },
                            { label: 'D', text: '', is_correct: false },
                        ];
                    } else if (newType === 'true_false') {
                        const isFalse = String(card.answer_text || '').toLowerCase() === 'false';
                        card.options = [
                            { label: 'A', text: 'True', is_correct: !isFalse },
                            { label: 'B', text: 'False', is_correct: isFalse },
                        ];
                        card.answer_text = isFalse ? 'False' : 'True';
                        card.back = card.answer_text;
                    }
                    this.markStudyDeckDirty();
                },

                moveStudyDeckCard(index, delta) {
                    const cards = this.studyDeckEditor?.cards;
                    if (!Array.isArray(cards) || !this.canEditStudyDeckDraft) return;
                    const nextIndex = index + delta;
                    if (nextIndex < 0 || nextIndex >= cards.length) return;
                    const [moved] = cards.splice(index, 1);
                    cards.splice(nextIndex, 0, moved);
                    this.markStudyDeckDirty();
                },

                removeStudyDeckCard(index) {
                    const cards = this.studyDeckEditor?.cards;
                    if (!Array.isArray(cards) || !this.canEditStudyDeckDraft || cards.length <= 1) return;
                    cards.splice(index, 1);
                    if (this.studyDeckPreviewIndex >= cards.length) {
                        this.studyDeckPreviewIndex = Math.max(0, cards.length - 1);
                    }
                    this.markStudyDeckDirty();
                },

                addStudyDeckOption(cardIndex) {
                    const card = this.studyDeckEditor?.cards?.[cardIndex];
                    if (!card || !this.canEditStudyDeckDraft) return;
                    card.options = Array.isArray(card.options) ? card.options : [];
                    if (card.options.length >= 6) return;
                    const label = String.fromCharCode(65 + card.options.length);
                    card.options.push({ label, text: '', is_correct: false });
                    this.markStudyDeckDirty();
                },

                removeStudyDeckOption(cardIndex, optIndex) {
                    const card = this.studyDeckEditor?.cards?.[cardIndex];
                    if (!card || !Array.isArray(card.options) || card.options.length <= 2) return;
                    const wasCorrect = Boolean(card.options[optIndex]?.is_correct);
                    card.options.splice(optIndex, 1);
                    if (wasCorrect && card.options.length > 0) {
                        card.options[0].is_correct = true;
                    }
                    this.markStudyDeckDirty();
                },

                setStudyDeckCorrectOption(cardIndex, optIndex) {
                    const card = this.studyDeckEditor?.cards?.[cardIndex];
                    if (!card || !Array.isArray(card.options) || !this.canEditStudyDeckDraft) return;
                    card.options.forEach((opt, i) => {
                        opt.is_correct = i === optIndex;
                    });
                    const chosen = card.options[optIndex];
                    if (chosen) {
                        card.answer_text = String.fromCharCode(65 + optIndex);
                        card.back = chosen.text || '';
                    }
                    this.markStudyDeckDirty();
                },

                setStudyDeckTrueFalse(cardIndex, isTrue) {
                    const card = this.studyDeckEditor?.cards?.[cardIndex];
                    if (!card || !this.canEditStudyDeckDraft) return;
                    card.options = [
                        { label: 'A', text: 'True', is_correct: Boolean(isTrue) },
                        { label: 'B', text: 'False', is_correct: !isTrue },
                    ];
                    card.answer_text = isTrue ? 'True' : 'False';
                    card.back = card.answer_text;
                    this.markStudyDeckDirty();
                },

                maskStudyDeckCloze(raw) {
                    return String(raw || '')
                        .replace(/\{\{c\d+::(.*?)(?:::(.*?))?\}\}/gs, (_m, _ans, hint) => `[${(hint || '').trim() || '...'}]`)
                        .replace(/\{\{(?!c\d+::)([^{}]+?)\}\}/g, '[...]');
                },

                revealStudyDeckCloze(raw) {
                    return String(raw || '')
                        .replace(/\{\{c\d+::(.*?)(?:::(.*?))?\}\}/gs, '$1')
                        .replace(/\{\{(?!c\d+::)([^{}]+?)\}\}/g, '$1');
                },

                studyDeckPreviewCardPrompt(card) {
                    if (!card) return '';
                    return card.type === 'cloze' ? this.maskStudyDeckCloze(card.front) : (card.front || '');
                },

                studyDeckPreviewCardAnswer(card) {
                    if (!card) return '';
                    if (card.type === 'cloze') {
                        const revealed = this.revealStudyDeckCloze(card.front);
                        return card.back ? (revealed + '\n\n' + card.back) : revealed;
                    }
                    if (card.type === 'multiple_choice' || card.type === 'true_false') {
                        const correct = (card.options || []).find((o) => o && o.is_correct);
                        if (correct && correct.text) return correct.text;
                    }
                    if (card.type === 'identification' && card.answer_text) {
                        return String(card.answer_text).replace(/\|/g, ' or ');
                    }
                    return card.back || card.answer_text || '';
                },

                stepStudyDeckPreview(delta) {
                    const total = (this.studyDeckEditor?.cards || []).length;
                    if (total === 0) return;
                    const next = Math.max(0, Math.min(total - 1, this.studyDeckPreviewIndex + delta));
                    this.studyDeckPreviewIndex = next;
                    this.studyDeckPreviewFlipped = false;
                },

                async saveStudyDeckDraft() {
                    const action = this.activeStudyDeckAction;
                    if (!action || !this.canEditStudyDeckDraft || !this.studyDeckEditor) return false;
                    const title = (this.studyDeckEditor.title || '').trim();
                    if (!title) {
                        this.studyDeckSaveError = 'Deck title cannot be empty.';
                        return false;
                    }

                    const cards = (this.studyDeckEditor.cards || [])
                        .filter((c) => c && String(c.front || '').trim() !== '')
                        .map((c) => {
                            const entry = {
                                type: c.type || 'basic',
                                front: String(c.front || '').trim(),
                                back: String(c.back || '').trim() || null,
                                answer_text: String(c.answer_text || '').trim() || null,
                                explanation: String(c.explanation || '').trim() || null,
                                tags: Array.isArray(c.tags) ? c.tags : [],
                            };
                            if (c.id) {
                                entry.id = Number(c.id);
                            }
                            if (c.type === 'multiple_choice' || c.type === 'true_false') {
                                entry.options = (c.options || [])
                                    .filter((o) => o && String(o.text || '').trim() !== '')
                                    .map((o) => ({
                                        text: String(o.text || '').trim(),
                                        is_correct: Boolean(o.is_correct),
                                    }));
                            }
                            return entry;
                        });

                    if (cards.length === 0) {
                        this.studyDeckSaveError = 'Add at least 1 flashcard with a prompt before saving.';
                        return false;
                    }

                    this.studyDeckSaving = true;
                    this.studyDeckSaveError = null;
                    this.studyDeckSaveMessage = null;

                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrfToken;
                        const payload = {
                            nonce: action.nonce || null,
                            title,
                            subject: String(this.studyDeckEditor.subject || '').trim() || null,
                            description: String(this.studyDeckEditor.description || '').trim() || null,
                            status: this.studyDeckEditor.deckStatus || 'draft',
                            section_ids: Array.isArray(this.studyDeckEditor.sectionIds) ? this.studyDeckEditor.sectionIds : [],
                            new_cards_per_day: Math.max(1, parseInt(this.studyDeckEditor.newCardsPerDay, 10) || 20),
                            reviews_per_day: Math.max(5, parseInt(this.studyDeckEditor.reviewsPerDay, 10) || 100),
                            cards,
                        };

                        const res = await fetch(`/api/ai-actions/${action.id}/study-deck-draft`, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify(payload),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || !data.data) {
                            this.studyDeckSaveError = data.message || ('Could not save draft (HTTP ' + res.status + ').');
                            return false;
                        }

                        const updated = data.data;
                        const idx = (this.aiActions || []).findIndex((a) => a.id === updated.id);
                        if (idx >= 0) {
                            this.aiActions[idx] = { ...this.aiActions[idx], ...updated };
                        }
                        if (updated.studyDeckDraft) {
                            this.syncStudyDeckEditorFromAction(updated, true);
                        }
                        this.studyDeckDraftDirty = false;
                        this.studyDeckSaveMessage = updated.status === 'executed' ? 'Study deck updated.' : 'Draft saved.';
                        return true;
                    } catch (e) {
                        this.studyDeckSaveError = e.message || 'Network error while saving draft.';
                        return false;
                    } finally {
                        this.studyDeckSaving = false;
                    }
                },

                async approveStudyDeckFromPreview() {
                    const action = this.activeStudyDeckAction;
                    if (!action) return;
                    if (this.studyDeckDraftDirty) {
                        const saved = await this.saveStudyDeckDraft();
                        if (!saved) return;
                    }
                    const latest = (this.aiActions || []).find((a) => a.id === action.id) || action;
                    await this.approveAction(latest);
                },

                // Rendering lives in /js/ai-chat-format.js (window.EchoChat) so
                // it can be unit-tested; keep this thin delegate because the
                // templates bind x-html="formatMarkdown(msg.content)".
                formatMarkdown(raw) {
                    return window.EchoChat ? window.EchoChat.formatMarkdown(raw) : '';
                }
            }));
        }

        if (window.Alpine) {
            registerAdminAiChat();
        } else {
            document.addEventListener('alpine:init', registerAdminAiChat);
        }
        document.addEventListener('livewire:init', registerAdminAiChat);
        document.addEventListener('livewire:navigated', registerAdminAiChat);
    </script>
