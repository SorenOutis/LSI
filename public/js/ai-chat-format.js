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

    let workspaceEntities = [];

    const setWorkspaceEntities = (list) => {
        if (!Array.isArray(list)) {
            workspaceEntities = [];
            return;
        }
        workspaceEntities = list
            .filter((item) => item && typeof item.label === 'string' && item.label.trim().length >= 4 && typeof item.url === 'string' && item.url.startsWith('/'))
            .sort((a, b) => b.label.length - a.label.length);
    };

    const escapeRegExp = (str) => String(str).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

    const linkWorkspaceEntities = (htmlChunk) => {
        if (!workspaceEntities.length || !htmlChunk) return htmlChunk;

        const segments = htmlChunk.split(/(<[^>]+>)/g);
        let insideAnchorOrCode = 0;

        for (let i = 0; i < segments.length; i++) {
            const seg = segments[i];
            if (!seg) continue;

            if (seg.startsWith('<')) {
                if (/^<(?:a|code)\b/i.test(seg)) insideAnchorOrCode++;
                else if (/^<\/(?:a|code)>/i.test(seg)) insideAnchorOrCode = Math.max(0, insideAnchorOrCode - 1);
                continue;
            }

            if (insideAnchorOrCode > 0) continue;

            let text = seg;
            const tokens = [];
            for (const entity of workspaceEntities) {
                const escapedLabel = escapeHtml(entity.label.trim());
                if (escapedLabel.length < 4) continue;
                const regex = new RegExp(`(^|[^\\w@])(${escapeRegExp(escapedLabel)})(?=$|[^\\w])`, 'g');
                text = text.replace(regex, (_m, prefix, matchedText) => {
                    const idx = tokens.length;
                    const safeUrl = escapeHtml(entity.url);
                    const safeType = escapeHtml(entity.type || 'item');
                    tokens.push(
                        `<a href="${safeUrl}" target="_top" data-entity-type="${safeType}" class="echo-entity-pill inline-flex items-center gap-1 rounded-md border border-zinc-200/90 bg-zinc-100/80 px-1.5 py-0.5 text-[0.88em] font-medium text-zinc-800 no-underline transition hover:border-amber-500/50 hover:bg-amber-500/10 hover:text-amber-800 dark:border-zinc-700/80 dark:bg-zinc-800/80 dark:text-zinc-200 dark:hover:border-amber-400/40 dark:hover:text-amber-300">${matchedText}</a>`
                    );
                    return `${prefix}\u0001EN${idx}\u0001`;
                });
            }
            if (tokens.length > 0) {
                text = text.replace(/\u0001EN(\d+)\u0001/g, (_m, idx) => tokens[Number(idx)] ?? '');
                segments[i] = text;
            }
        }

        return segments.join('');
    };

    const formatInline = (escapedLine) => {
        const inlineCodes = [];
        let out = String(escapedLine ?? '').replace(/`([^`]+)`/g, (_m, code) => {
            const idx = inlineCodes.length;
            inlineCodes.push(
                `<code class="echo-md-code rounded-md bg-zinc-200/70 px-1.5 py-0.5 font-mono text-[0.875em] text-zinc-900 dark:bg-zinc-800 dark:text-amber-300">${code}</code>`
            );
            return `\u0001IC${idx}\u0001`;
        });

        // Bold + Italic, Bold, Italic, Strikethrough
        out = out.replace(/\*\*\*([^*]+)\*\*\*/g, '<strong class="font-semibold text-zinc-950 dark:text-white"><em class="italic">$1</em></strong>');
        out = out.replace(/\*\*([^*]+)\*\*/g, '<strong class="font-semibold text-zinc-950 dark:text-white">$1</strong>');
        out = out.replace(/\*([^*]+)\*/g, '<em class="italic">$1</em>');
        out = out.replace(/~~([^~]+)~~/g, '<del class="text-zinc-400 line-through dark:text-zinc-500">$1</del>');

        // Safe links (internal /... links target _top so embedded drawer navigates parent)
        out = out.replace(/\[([^\]]+)\]\(([^)]+)\)/g, (_m, label, url) => {
            const schemeCheck = url.replace(/[\x00-\x20]+/g, '').toLowerCase();
            if (schemeCheck.startsWith('javascript:') || schemeCheck.startsWith('data:') || schemeCheck.startsWith('vbscript:')) {
                return label;
            }
            const isInternal = url.startsWith('/');
            const targetAttr = isInternal ? 'target="_top"' : 'target="_blank" rel="noopener noreferrer"';
            return `<a href="${url}" ${targetAttr} class="font-medium text-amber-600 underline decoration-amber-500/40 underline-offset-2 transition hover:text-amber-700 dark:text-amber-400 dark:hover:text-amber-300">${label}</a>`;
        });

        out = linkWorkspaceEntities(out);
        out = out.replace(/\u0001IC(\d+)\u0001/g, (_m, idx) => inlineCodes[Number(idx)] ?? '');

        return out;
    };

    const isTableLine = (trimmed) => trimmed.startsWith('|') && trimmed.endsWith('|') && trimmed.length > 1;
    const isTableSeparator = (trimmed) => /^\|[\s:-]+(?:\|[\s:-]+)*\|$/.test(trimmed);

    const buildTableHtml = (rows) => {
        if (!rows.length) return '';
        const parseCells = (row) => row.slice(1, -1).split('|').map((c) => formatInline(c.trim()));
        const headers = parseCells(rows[0]);
        let startIdx = 1;
        if (rows[1] && isTableSeparator(rows[1])) {
            startIdx = 2;
        }

        let html = '<div class="my-3 overflow-x-auto rounded-xl border border-zinc-200/80 bg-white/70 dark:border-zinc-800 dark:bg-zinc-900/50">';
        html += '<table class="min-w-full divide-y divide-zinc-200/80 text-xs sm:text-[13px] dark:divide-zinc-800">';
        html += '<thead class="bg-zinc-100/70 dark:bg-zinc-800/70"><tr>';
        headers.forEach((cell) => {
            html += `<th class="px-3.5 py-2 text-left font-semibold text-zinc-900 dark:text-zinc-100">${cell}</th>`;
        });
        html += '</tr></thead><tbody class="divide-y divide-zinc-200/60 dark:divide-zinc-800/70">';

        for (let r = startIdx; r < rows.length; r++) {
            const cells = parseCells(rows[r]);
            html += '<tr>';
            cells.forEach((cell) => {
                html += `<td class="px-3.5 py-2 text-zinc-700 dark:text-zinc-300">${cell}</td>`;
            });
            html += '</tr>';
        }
        html += '</tbody></table></div>';
        return html;
    };

    const formatMarkdown = (raw) => {
        if (!raw) return '';

        const normalized = String(raw).replace(/\r\n?/g, '\n');

        // 1. Protect fenced code blocks (plus trailing unclosed streaming fence) before escaping/parsing remaining blocks.
        const codeBlocks = [];
        const renderCodeBlock = (lang, code) => {
            const safeLang = escapeHtml(lang || 'code');
            const trimmedCode = String(code ?? '').replace(/\n$/, '');
            const safeCode = escapeHtml(trimmedCode);
            const idx = codeBlocks.length;
            codeBlocks.push(
                `<div class="my-3 overflow-hidden rounded-xl border border-zinc-200/90 bg-zinc-950 text-zinc-100 dark:border-zinc-800">`
                + `<div class="flex items-center justify-between border-b border-zinc-800/80 px-3.5 py-1.5 font-mono text-[11px] text-zinc-400">`
                + `<span>${safeLang}</span>`
                + `<button type="button" class="cursor-pointer text-zinc-400 transition hover:text-white" data-code="${safeCode}" onclick="navigator.clipboard?.writeText(this.getAttribute('data-code'));const s=this;s.textContent='Copied';setTimeout(()=>{s.textContent='Copy'},1500)">Copy</button>`
                + `</div><pre class="overflow-x-auto p-3.5 font-mono text-xs leading-relaxed"><code>${safeCode}</code></pre></div>`
            );
            return `\n\u0001CB${idx}\u0001\n`;
        };

        let withPlaceholders = normalized.replace(/```([a-zA-Z0-9_-]*)\n([\s\S]*?)```/g, (_match, lang, code) => renderCodeBlock(lang, code));
        withPlaceholders = withPlaceholders.replace(/```([a-zA-Z0-9_-]*)\n([\s\S]*)$/, (_match, lang, code) => renderCodeBlock(lang, code));

        // 2. Escape remaining raw HTML cleanly.
        const escaped = escapeHtml(withPlaceholders);
        const lines = escaped.split('\n');
        const blocks = [];
        let i = 0;

        while (i < lines.length) {
            const rawLine = lines[i];
            const trimmed = rawLine.trim();

            if (trimmed === '') {
                i++;
                continue;
            }

            const cbMatch = trimmed.match(/^\u0001CB(\d+)\u0001$/);
            if (cbMatch) {
                blocks.push(codeBlocks[Number(cbMatch[1])] ?? '');
                i++;
                continue;
            }

            // Horizontal rule
            if (/^(?:---+|\*\*\*+)$/.test(trimmed)) {
                blocks.push('<hr class="my-4 border-zinc-200/80 dark:border-zinc-800" />');
                i++;
                continue;
            }

            // Headings (# to ####)
            const headingMatch = rawLine.match(/^\s{0,3}(#{1,4})\s+(.*)$/);
            if (headingMatch) {
                const level = headingMatch[1].length;
                const tag = level === 1 ? 'h2' : (level === 2 ? 'h3' : (level === 3 ? 'h4' : 'h5'));
                const cls = level === 1
                    ? 'text-lg font-bold tracking-tight text-zinc-950 dark:text-white'
                    : (level === 2
                        ? 'text-base font-semibold tracking-tight text-zinc-950 dark:text-white'
                        : 'text-[14.5px] font-semibold text-zinc-900 dark:text-zinc-100');
                blocks.push(`<${tag} class="${cls}">${formatInline(headingMatch[2].trim())}</${tag}>`);
                i++;
                continue;
            }

            // Pipe table block
            if (isTableLine(trimmed)) {
                const tableRows = [];
                while (i < lines.length && isTableLine(lines[i].trim())) {
                    tableRows.push(lines[i].trim());
                    i++;
                }
                blocks.push(buildTableHtml(tableRows));
                continue;
            }

            // Blockquote block (note '>' was escaped to '&gt;')
            if (/^\s*&gt;\s?/.test(rawLine)) {
                const quoteLines = [];
                while (i < lines.length && /^\s*&gt;\s?/.test(lines[i])) {
                    quoteLines.push(formatInline(lines[i].replace(/^\s*&gt;\s?/, '')));
                    i++;
                }
                blocks.push(
                    `<blockquote class="my-2.5 border-s-2 border-amber-500/70 bg-zinc-100/70 py-1.5 ps-3.5 pe-3 text-[13.5px] text-zinc-600 dark:bg-zinc-900/70 dark:text-zinc-300">${quoteLines.join('<br/>')}</blockquote>`
                );
                continue;
            }

            // Unordered list (tolerates single blank lines between loose list items)
            if (/^\s*(?:[-*]|•)\s+/.test(rawLine)) {
                const items = [];
                while (i < lines.length) {
                    const cur = lines[i];
                    if (/^\s*(?:[-*]|•)\s+/.test(cur)) {
                        items.push(`<li>${formatInline(cur.replace(/^\s*(?:[-*]|•)\s+/, ''))}</li>`);
                        i++;
                    } else if (cur.trim() === '' && i + 1 < lines.length && /^\s*(?:[-*]|•)\s+/.test(lines[i + 1])) {
                        i++;
                    } else {
                        break;
                    }
                }
                blocks.push(`<ul class="echo-md-ul">${items.join('')}</ul>`);
                continue;
            }

            // Ordered list (tolerates single blank lines between loose numbered items)
            if (/^\s*\d+[.)]\s+/.test(rawLine)) {
                const items = [];
                while (i < lines.length) {
                    const cur = lines[i];
                    if (/^\s*\d+[.)]\s+/.test(cur)) {
                        items.push(`<li>${formatInline(cur.replace(/^\s*\d+[.)]\s+/, ''))}</li>`);
                        i++;
                    } else if (cur.trim() === '' && i + 1 < lines.length && /^\s*\d+[.)]\s+/.test(lines[i + 1])) {
                        i++;
                    } else {
                        break;
                    }
                }
                blocks.push(`<ol class="echo-md-ol">${items.join('')}</ol>`);
                continue;
            }

            // Paragraph block until next blank line or structural block start
            const paraLines = [];
            while (i < lines.length) {
                const cur = lines[i];
                const curTrim = cur.trim();
                if (
                    curTrim === ''
                    || /^\u0001CB(\d+)\u0001$/.test(curTrim)
                    || /^(?:---+|\*\*\*+)$/.test(curTrim)
                    || /^\s{0,3}(#{1,4})\s+/.test(cur)
                    || isTableLine(curTrim)
                    || /^\s*&gt;\s?/.test(cur)
                    || /^\s*(?:[-*]|•)\s+/.test(cur)
                    || /^\s*\d+[.)]\s+/.test(cur)
                ) {
                    break;
                }
                paraLines.push(formatInline(cur));
                i++;
            }
            if (paraLines.length > 0) {
                blocks.push(`<p class="echo-md-p">${paraLines.join('<br/>')}</p>`);
            }
        }

        return blocks.join('\n');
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
        study_decks_admin: { icon: 'book', label: 'Checking workspace study decks', write: false },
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
        create_study_deck: { icon: 'pen', label: 'Preparing study deck draft', write: true },
        update_study_deck: { icon: 'pen', label: 'Preparing study deck updates', write: true },
        delete_study_deck: { icon: 'shield', label: 'Preparing study deck removal', write: true },
        manage_maintenance: { icon: 'shield', label: 'Preparing maintenance mode review', write: true },
        export_report: { icon: 'file-text', label: 'Preparing downloadable report', write: true },
        create_document: { icon: 'file-text', label: 'Drafting document', write: true },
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

        if (toolName === 'workspace_overview' && decoded && typeof decoded === 'object' && !Array.isArray(decoded)) {
            const pills = [];
            if (typeof decoded.students === 'number') {
                pills.push({ dot: 'violet', code: 'STU', label: `${decoded.students} student${decoded.students === 1 ? '' : 's'}`, tag: null });
            }
            if (Array.isArray(decoded.sections)) {
                pills.push({ dot: 'slate', code: 'SEC', label: `${decoded.sections.length} section${decoded.sections.length === 1 ? '' : 's'}`, tag: null });
            }
            if (decoded.exams && typeof decoded.exams.total === 'number') {
                pills.push({ dot: 'blue', code: 'EXAM', label: `${decoded.exams.total} exam${decoded.exams.total === 1 ? '' : 's'}`, tag: `${decoded.exams.published ?? 0} live` });
            }
            return pills;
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

        if (toolName === 'study_decks_admin' && decoded && Array.isArray(decoded.decks)) {
            return decoded.decks.slice(0, 2)
                .filter((row) => row && row.title)
                .map((row) => ({
                    dot: 'amber',
                    code: 'DECK',
                    label: truncate(row.title, 32),
                    tag: typeof row.cards_count === 'number' ? `${row.cards_count} cards` : (row.status || null),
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

    const resolvePillHref = (pill, entities = workspaceEntities) => {
        if (!pill) return null;
        if (pill.code === 'STU') return '/admin/users';
        if (pill.code === 'SEC') return '/admin/sections';
        if (pill.code === 'EXAM') return '/admin/exams';

        const label = String(pill.label || '').trim().toLowerCase();
        if (!label || !Array.isArray(entities)) return null;

        const match = entities.find((e) => e && String(e.label || '').trim().toLowerCase() === label);
        return match ? match.url : null;
    };

    const extractMessageArtifact = (raw) => {
        const text = String(raw || '').trim();
        if (!text) return null;

        const csvMatch = text.match(/```(csv)\n([\s\S]*?)```/i);
        if (csvMatch && csvMatch[2].split('\n').filter((l) => l.trim() !== '').length >= 3) {
            return {
                kind: 'csv',
                title: 'Exported CSV Table',
                content: csvMatch[2].trim(),
                extension: 'csv',
            };
        }

        const headingMatch = text.match(/^#{1,3}\s+(.+)$/m);
        const lines = text.split('\n').filter((l) => l.trim() !== '');
        const hasTable = /^\|.+\|$/m.test(text);

        if ((headingMatch && (hasTable || lines.length >= 10)) || lines.length >= 16) {
            return {
                kind: hasTable ? 'table' : 'document',
                title: headingMatch ? headingMatch[1].replace(/[*_`]/g, '').trim() : 'Generated Draft',
                content: text,
                extension: 'md',
            };
        }

        return null;
    };

    window.EchoChat = {
        escapeHtml,
        formatMarkdown,
        createSseParser,
        describeToolStep,
        extractResultPills,
        formatElapsed,
        setWorkspaceEntities,
        resolvePillHref,
        extractMessageArtifact,
    };
})();
