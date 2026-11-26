/**
 * Shared Echo chat rendering helpers.
 *
 * Extracted from the admin chat Alpine component so the markdown formatter,
 * HTML escaper, SSE frame parser, and activity-trace presenters can be
 * unit-tested with Vitest instead of only existing inside a Blade-inlined
 * Alpine factory.
 */
(function () {
    if (window.EchoChat) return;

    const escapeHtml = (raw) => String(raw ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const formatMarkdown = (raw) => {
        if (!raw) return '';
        let text = escapeHtml(raw);

        // Code blocks with copy button
        text = text.replace(/```([a-zA-Z0-9_-]*)\n([\s\S]*?)```/g, (match, lang, code) => {
            return `<div class="my-3 rounded-xl border border-zinc-200 bg-zinc-900 text-zinc-100 p-3 font-mono text-xs overflow-x-auto dark:border-white/10"><div class="flex justify-between items-center text-[10px] text-zinc-400 pb-2 border-b border-zinc-800"><span>${lang || 'code'}</span><button type="button" class="hover:text-white" data-code="${code}" onclick="navigator.clipboard.writeText(this.getAttribute('data-code'))">Copy</button></div><pre class="pt-2"><code>${code}</code></pre></div>`;
        });

        // Inline code
        text = text.replace(/`([^`]+)`/g, '<code class="rounded bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 font-mono text-xs text-amber-700 dark:text-amber-400">$1</code>');

        // Headers
        text = text.replace(/^### (.*$)/gim, '<h4 class="text-xs font-bold text-zinc-900 dark:text-white mt-3 mb-1">$1</h4>');
        text = text.replace(/^## (.*$)/gim, '<h3 class="text-sm font-bold text-zinc-900 dark:text-white mt-4 mb-1.5">$1</h3>');
        text = text.replace(/^# (.*$)/gim, '<h2 class="text-base font-extrabold text-zinc-900 dark:text-white mt-4 mb-2">$1</h2>');

        // Bold & Italic
        text = text.replace(/\*\*([^*]+)\*\*/g, '<strong class="font-semibold text-zinc-900 dark:text-white">$1</strong>');
        text = text.replace(/\*([^*]+)\*/g, '<em class="italic">$1</em>');

        // Blockquotes
        text = text.replace(/^\> (.*$)/gim, '<blockquote class="border-s-2 border-amber-500 ps-3 my-2 text-xs italic text-zinc-500 dark:text-zinc-400">$1</blockquote>');

        // Unordered list
        text = text.replace(/^\s*[-*]\s+(.*)$/gim, '<li class="ms-4 list-disc text-xs leading-relaxed">$1</li>');

        // Tables
        if (text.includes('|')) {
            const lines = text.split('\n');
            let inTable = false;
            let tableHtml = '';
            const outputLines = [];

            for (let i = 0; i < lines.length; i++) {
                const line = lines[i].trim();
                if (line.startsWith('|') && line.endsWith('|')) {
                    const cells = line.slice(1, -1).split('|').map((c) => c.trim());
                    if (!inTable) {
                        inTable = true;
                        tableHtml = '<div class="my-3 overflow-x-auto rounded-xl border border-zinc-200 dark:border-white/10"><table class="min-w-full text-xs divide-y divide-zinc-200 dark:divide-white/10"><thead class="bg-zinc-50 dark:bg-zinc-800"><tr>';
                        cells.forEach((c) => { tableHtml += `<th class="px-3 py-2 text-left font-semibold text-zinc-900 dark:text-white">${c}</th>`; });
                        tableHtml += '</tr></thead><tbody class="divide-y divide-zinc-200 dark:divide-white/5">';
                    } else if (line.includes('---')) {
                        // Skip separator line
                    } else {
                        tableHtml += '<tr>';
                        cells.forEach((c) => { tableHtml += `<td class="px-3 py-2 text-zinc-700 dark:text-zinc-300">${c}</td>`; });
                        tableHtml += '</tr>';
                    }
                } else {
                    if (inTable) {
                        inTable = false;
                        tableHtml += '</tbody></table></div>';
                        outputLines.push(tableHtml);
                    }
                    outputLines.push(lines[i]);
                }
            }
            if (inTable) {
                tableHtml += '</tbody></table></div>';
                outputLines.push(tableHtml);
            }
            text = outputLines.join('\n');
        }

        // Links
        text = text.replace(/\[([^\]]+)\]\(([^)]+)\)/g, (match, label, url) => {
            const schemeCheck = url.replace(/[\x00-\x20]+/g, '').toLowerCase();
            if (schemeCheck.startsWith('javascript:') || schemeCheck.startsWith('data:') || schemeCheck.startsWith('vbscript:')) {
                return label;
            }
            return `<a href="${url}" target="_blank" rel="noopener noreferrer" class="text-amber-600 underline dark:text-amber-400 hover:text-amber-700">${label}</a>`;
        });

        // Line breaks
        text = text.replace(/\n\n/g, '<div class="h-2"></div>');
        text = text.replace(/\n/g, '<br/>');

        return text;
    };

    /**
     * Incremental parser for `text/event-stream` frames. `push()` returns the
     * `data:` payloads completed by the received chunk; multi-line data is
     * joined with newlines, comments/other fields are ignored, and CRLF
     * streams are normalized to LF.
     */
    const createSseParser = () => {
        let buffer = '';

        return {
            push(chunk) {
                buffer += String(chunk ?? '').replace(/\r\n/g, '\n');

                const payloads = [];
                let boundary;

                while ((boundary = buffer.indexOf('\n\n')) !== -1) {
                    const frame = buffer.slice(0, boundary);
                    buffer = buffer.slice(boundary + 2);

                    const dataLines = frame
                        .split('\n')
                        .filter((line) => line.startsWith('data:'))
                        .map((line) => line.replace(/^data:\s?/, ''));

                    if (dataLines.length > 0) {
                        payloads.push(dataLines.join('\n'));
                    }
                }

                return payloads;
            },
            reset() {
                buffer = '';
            },
        };
    };

    const TOOL_DESCRIPTIONS = {
        workspace_overview: { icon: 'chart', label: 'Reviewing workspace overview', write: false },
        students: { icon: 'users', label: 'Looking up enrolled students', write: false },
        user_activity: { icon: 'chart', label: 'Checking student activity', write: false },
        at_risk_students: { icon: 'users', label: 'Checking students needing support', write: false },
        section_performance: { icon: 'chart', label: 'Analyzing section performance', write: false },
        leaderboard: { icon: 'trophy', label: 'Checking leaderboard standings', write: false },
        ai_action_log: { icon: 'shield', label: 'Checking recent approval history', write: false },
        support_tickets: { icon: 'file-text', label: 'Reading support tickets', write: false },
        exams_admin: { icon: 'calendar', label: 'Checking exams in the workspace', write: false },
        courses_admin: { icon: 'book', label: 'Reading workspace courses', write: false },
        sections_admin: { icon: 'users', label: 'Checking class sections', write: false },
        assignments_admin: { icon: 'file-text', label: 'Checking workspace assignments', write: false },
        announcements_admin: { icon: 'megaphone', label: 'Reading school announcements', write: false },
        materials_admin: { icon: 'book', label: 'Reading learning materials', write: false },
        research_topic: { icon: 'globe', label: 'Researching the topic', write: false },
        activity_tasks_admin: { icon: 'file-text', label: 'Checking activity tasks', write: false },
        submissions_to_grade: { icon: 'file-text', label: 'Reviewing submissions to grade', write: false },
        grades_admin: { icon: 'chart', label: 'Reviewing student grades', write: false },
        daily_report: { icon: 'file-text', label: 'Reading the daily report', write: false },
        list_workspaces: { icon: 'globe', label: 'Checking available workspaces', write: false },
        platform_counts: { icon: 'chart', label: 'Checking platform totals', write: false },
        failed_jobs: { icon: 'shield', label: 'Checking background job health', write: false },
        generate_exam_questions: { icon: 'pen', label: 'Drafting exam questions & answer key', write: true },
        create_exam: { icon: 'pen', label: 'Preparing the exam draft', write: true },
        update_exam: { icon: 'pen', label: 'Preparing exam updates', write: true },
        delete_exam: { icon: 'shield', label: 'Preparing exam removal for review', write: true },
        manage_exam_blocks: { icon: 'shield', label: 'Preparing exam access updates', write: true },
        record_grade: { icon: 'pen', label: 'Preparing the grade record', write: true },
        update_grade: { icon: 'pen', label: 'Preparing grade updates', write: true },
        delete_grade: { icon: 'shield', label: 'Preparing grade removal for review', write: true },
        grade_submission: { icon: 'pen', label: 'Preparing submission score & feedback', write: true },
        create_user: { icon: 'users', label: 'Preparing new user account', write: true },
        update_user: { icon: 'users', label: 'Preparing user profile updates', write: true },
        reset_user_password: { icon: 'shield', label: 'Preparing password reset', write: true },
        delete_user: { icon: 'shield', label: 'Preparing account removal for review', write: true },
        send_notification: { icon: 'megaphone', label: 'Preparing notification', write: true },
        create_section: { icon: 'users', label: 'Preparing new class section', write: true },
        update_section: { icon: 'users', label: 'Preparing section updates', write: true },
        delete_section: { icon: 'shield', label: 'Preparing section removal for review', write: true },
        create_course: { icon: 'book', label: 'Preparing new course', write: true },
        update_course: { icon: 'book', label: 'Preparing course updates', write: true },
        delete_course: { icon: 'shield', label: 'Preparing course removal for review', write: true },
        post_announcement: { icon: 'megaphone', label: 'Drafting the announcement', write: true },
        update_announcement: { icon: 'megaphone', label: 'Preparing announcement updates', write: true },
        delete_announcement: { icon: 'shield', label: 'Preparing announcement removal', write: true },
        create_assignment: { icon: 'pen', label: 'Preparing the assignment draft', write: true },
        update_assignment: { icon: 'pen', label: 'Preparing assignment updates', write: true },
        delete_assignment: { icon: 'shield', label: 'Preparing assignment removal', write: true },
        create_learning_material: { icon: 'book', label: 'Preparing learning material', write: true },
        update_learning_material: { icon: 'book', label: 'Preparing material updates', write: true },
        delete_learning_material: { icon: 'shield', label: 'Preparing material removal', write: true },
        create_activity_task: { icon: 'pen', label: 'Preparing activity task', write: true },
        update_activity_task: { icon: 'pen', label: 'Preparing activity task updates', write: true },
        delete_activity_task: { icon: 'shield', label: 'Preparing activity task removal', write: true },
        record_activity_task_score: { icon: 'pen', label: 'Preparing activity task scores', write: true },
        award_student_xp: { icon: 'trophy', label: 'Preparing student XP reward', write: true },
        season_admin: { icon: 'trophy', label: 'Preparing season configuration', write: true },
        manage_badges_rewards: { icon: 'trophy', label: 'Preparing badges & rewards update', write: true },
        reply_support_ticket: { icon: 'pen', label: 'Drafting support ticket reply', write: true },
        manage_lesson: { icon: 'book', label: 'Preparing lesson updates', write: true },
        manage_lesson_quiz: { icon: 'pen', label: 'Preparing lesson quiz updates', write: true },
        manage_maintenance: { icon: 'shield', label: 'Preparing maintenance mode review', write: true },
        export_report: { icon: 'file-text', label: 'Preparing downloadable report', write: true },
        delegate_to_bot: { icon: 'users', label: 'Handing off to a specialist', write: false },
        remember_bot_memory: { icon: 'sparkles', label: 'Saving workspace memory', write: false },
    };

    const truncate = (str, max = 40) => {
        const s = String(str ?? '').trim();
        return s.length > max ? `${s.slice(0, max - 1).trimEnd()}…` : s;
    };

    const describeToolStep = (toolName, rawArgs) => {
        let args = {};
        try {
            args = typeof rawArgs === 'string' ? JSON.parse(rawArgs) : (rawArgs || {});
        } catch {
            args = {};
        }

        const meta = TOOL_DESCRIPTIONS[toolName] || {
            icon: 'sparkles',
            label: `Checking ${String(toolName || 'workspace').replace(/_/g, ' ')}`,
            write: false,
        };

        const pills = [];
        let label = meta.label;

        if (toolName === 'research_topic' && args.topic) {
            label = 'Researching the topic';
            pills.push({ dot: 'slate', code: 'WIKI', label: truncate(args.topic, 38), tag: null });
        } else if (toolName === 'delegate_to_bot' && args.bot) {
            pills.push({ dot: 'blue', code: 'BOT', label: truncate(String(args.bot).replace(/[-_]/g, ' '), 32), tag: 'queued' });
        } else if (meta.write) {
            const draftTitle = args.title || args.name || args.subject;
            if (draftTitle) {
                pills.push({ dot: 'amber', code: null, label: truncate(draftTitle, 38), tag: 'Needs review' });
            }
        }

        return {
            icon: meta.icon,
            label,
            badge: meta.write ? 'Needs review' : null,
            write: meta.write,
            pills,
        };
    };

    const extractResultPills = (toolName, rawResult) => {
        if (!rawResult || typeof rawResult !== 'string') return [];
        const trimmed = rawResult.trim();
        if (!trimmed.startsWith('{') && !trimmed.startsWith('[')) return [];

        let decoded;
        try {
            decoded = JSON.parse(trimmed);
        } catch {
            return [];
        }

        if (toolName === 'students' && decoded && Array.isArray(decoded.students)) {
            return decoded.students.slice(0, 3)
                .filter((s) => s && s.name)
                .map((s) => ({
                    dot: 'violet',
                    code: Array.isArray(s.sections) && s.sections[0] ? truncate(s.sections[0], 14) : 'STU',
                    label: truncate(s.name, 28),
                    tag: s.system_level ? `Lv ${s.system_level}` : null,
                }));
        }

        if ((toolName === 'exams_admin' || toolName === 'assignments_admin') && Array.isArray(decoded)) {
            return decoded.slice(0, 2)
                .filter((row) => row && row.title)
                .map((row) => ({
                    dot: toolName === 'exams_admin' ? 'blue' : 'emerald',
                    code: row.section ? truncate(row.section, 14) : null,
                    label: truncate(row.title, 32),
                    tag: row.status ? String(row.status) : null,
                }));
        }

        return [];
    };

    const formatElapsed = (ms, active) => {
        const safeMs = Math.max(100, Number(ms) || 100);
        if (active) {
            return safeMs < 10000
                ? `${(safeMs / 1000).toFixed(1)}s`
                : `${Math.round(safeMs / 1000)}s`;
        }
        return `${Math.max(1, Math.round(safeMs / 1000))}s`;
    };

    window.EchoChat = {
        escapeHtml,
        formatMarkdown,
        createSseParser,
        describeToolStep,
        extractResultPills,
        formatElapsed,
    };
})();
