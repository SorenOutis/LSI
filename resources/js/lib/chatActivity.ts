export type PillDotColor = 'violet' | 'slate' | 'emerald' | 'amber' | 'blue';

export interface ChatActivityPill {
    dot: PillDotColor;
    code?: string | null;
    label: string;
    tag?: string | null;
    url?: string | null;
}

export interface ChatActivityStep {
    id: string;
    tool?: string;
    icon: string;
    label: string;
    badge?: string | null;
    status: 'running' | 'completed' | 'failed';
    pills?: ChatActivityPill[];
}

interface ToolMeta {
    icon: string;
    label: string;
    write?: boolean;
}

const TOOL_DESCRIPTIONS: Record<string, ToolMeta> = {
    // Student tools (ToolNameResolver uses class_basename)
    UserInfoTool: { icon: 'users', label: 'Reading your study profile' },
    AssignmentsTool: { icon: 'file-text', label: 'Checking your assignments' },
    UpcomingExamsTool: {
        icon: 'calendar',
        label: 'Checking upcoming exams',
    },
    ExamResultsTool: { icon: 'chart', label: 'Reviewing your exam results' },
    GradesTool: { icon: 'chart', label: 'Checking your subject grades' },
    ProgressTool: {
        icon: 'trophy',
        label: 'Checking your level, XP & streak',
    },
    LessonsTool: { icon: 'book', label: 'Checking your course lessons' },
    StudentRecommendationsTool: {
        icon: 'sparkles',
        label: 'Building your study recommendations',
    },
    StudyTool: {
        icon: 'book',
        label: 'Checking your study decks & due cards',
    },
    AnnouncementsTool: {
        icon: 'megaphone',
        label: 'Reading school announcements',
    },
    ClaimDailyXpTool: {
        icon: 'trophy',
        label: 'Claiming your daily XP reward',
    },
    // Admin tools (when teachers/admins chat on /chats)
    workspace_overview: {
        icon: 'chart',
        label: 'Reviewing workspace overview',
    },
    admin_recommendations: {
        icon: 'sparkles',
        label: 'Analyzing workspace priorities',
    },
    students: { icon: 'users', label: 'Looking up enrolled students' },
    exams_admin: {
        icon: 'calendar',
        label: 'Checking exams in the workspace',
    },
    assignments_admin: {
        icon: 'file-text',
        label: 'Checking workspace assignments',
    },
    announcements_admin: {
        icon: 'megaphone',
        label: 'Reading school announcements',
    },
    study_decks_admin: {
        icon: 'book',
        label: 'Checking workspace study decks',
    },
    research_topic: { icon: 'globe', label: 'Researching the topic' },
    read_url: { icon: 'globe', label: 'Reading the page' },
    create_exam: {
        icon: 'pen',
        label: 'Preparing the exam draft',
        write: true,
    },
    create_study_deck: {
        icon: 'pen',
        label: 'Preparing study deck draft',
        write: true,
    },
    update_study_deck: {
        icon: 'pen',
        label: 'Preparing study deck updates',
        write: true,
    },
    delete_study_deck: {
        icon: 'shield',
        label: 'Preparing study deck removal',
        write: true,
    },
    create_assignment: {
        icon: 'pen',
        label: 'Preparing the assignment draft',
        write: true,
    },
    post_announcement: {
        icon: 'megaphone',
        label: 'Drafting the announcement',
        write: true,
    },
    generate_exam_questions: {
        icon: 'pen',
        label: 'Drafting exam questions & answer key',
        write: true,
    },
};

const truncate = (value: string, max = 38): string => {
    const clean = value.trim();
    return clean.length > max ? `${clean.slice(0, max - 1).trimEnd()}…` : clean;
};

export function formatThinkingTimer(
    elapsedMs: number,
    active: boolean,
): string {
    const safeMs = Math.max(100, Number(elapsedMs) || 100);
    if (active) {
        return safeMs < 10000
            ? `${(safeMs / 1000).toFixed(1)}s`
            : `${Math.round(safeMs / 1000)}s`;
    }

    return `${Math.max(1, Math.round(safeMs / 1000))}s`;
}

export function describeToolStep(
    toolName: string,
    rawArgs?: unknown,
): {
    icon: string;
    label: string;
    badge: string | null;
    write: boolean;
    pills: ChatActivityPill[];
} {
    let args: Record<string, unknown> = {};
    if (typeof rawArgs === 'string') {
        try {
            args = JSON.parse(rawArgs) as Record<string, unknown>;
        } catch {
            args = {};
        }
    } else if (rawArgs && typeof rawArgs === 'object') {
        args = rawArgs as Record<string, unknown>;
    }

    const meta = TOOL_DESCRIPTIONS[toolName] ?? {
        icon: 'sparkles',
        label: `Checking ${toolName
            .replace(/Tool$/, '')
            .replace(/([a-z])([A-Z])/g, '$1 $2')
            .replace(/_/g, ' ')
            .toLowerCase()}`,
        write: false,
    };

    const pills: ChatActivityPill[] = [];

    if (
        toolName === 'research_topic' &&
        typeof args.topic === 'string' &&
        args.topic.trim()
    ) {
        pills.push({
            dot: 'slate',
            code: 'WEB',
            label: truncate(args.topic),
        });
    } else if (
        toolName === 'read_url' &&
        typeof args.url === 'string' &&
        args.url.trim()
    ) {
        let host = args.url.trim();
        try {
            host = new URL(args.url).hostname || host;
        } catch {
            // Keep the raw URL when it is not parseable.
        }
        pills.push({
            dot: 'slate',
            code: 'URL',
            label: truncate(host),
        });
    } else if (meta.write) {
        const title = args.title || args.name;
        if (typeof title === 'string' && title.trim()) {
            pills.push({
                dot: 'amber',
                label: truncate(title),
                tag: 'Needs review',
            });
        }
    }

    return {
        icon: meta.icon,
        label: meta.label,
        badge: meta.write ? 'Needs review' : null,
        write: Boolean(meta.write),
        pills,
    };
}

export function extractResultPills(
    toolName: string,
    rawResult?: string,
): ChatActivityPill[] {
    if (!rawResult || typeof rawResult !== 'string') return [];
    const trimmed = rawResult.trim();
    if (!trimmed.startsWith('{') && !trimmed.startsWith('[')) return [];

    let decoded: unknown;
    try {
        decoded = JSON.parse(trimmed);
    } catch {
        return [];
    }

    if (
        toolName === 'workspace_overview' &&
        decoded &&
        typeof decoded === 'object' &&
        !Array.isArray(decoded)
    ) {
        const overview = decoded as {
            students?: unknown;
            sections?: unknown[];
            exams?: { total?: unknown; published?: unknown };
        };
        const pills: ChatActivityPill[] = [];
        if (typeof overview.students === 'number') {
            pills.push({
                dot: 'violet',
                code: 'STU',
                label: `${overview.students} student${overview.students === 1 ? '' : 's'}`,
            });
        }
        if (Array.isArray(overview.sections)) {
            pills.push({
                dot: 'slate',
                code: 'SEC',
                label: `${overview.sections.length} section${overview.sections.length === 1 ? '' : 's'}`,
            });
        }
        if (overview.exams && typeof overview.exams.total === 'number') {
            pills.push({
                dot: 'blue',
                code: 'EXAM',
                label: `${overview.exams.total} exam${overview.exams.total === 1 ? '' : 's'}`,
                tag: `${Number(overview.exams.published ?? 0)} live`,
            });
        }
        return pills;
    }

    if (
        (toolName === 'AssignmentsTool' || toolName === 'assignments_admin') &&
        Array.isArray(decoded)
    ) {
        return decoded
            .slice(0, 2)
            .filter((item): item is Record<string, unknown> =>
                Boolean(item && typeof item === 'object' && item.title),
            )
            .map((item) => ({
                dot: item.submitted ? 'emerald' : 'amber',
                code:
                    typeof item.course === 'string' && item.course
                        ? truncate(item.course, 12)
                        : null,
                label: truncate(String(item.title), 32),
                tag: item.submitted ? 'Submitted' : 'Pending',
            }));
    }

    if (
        (toolName === 'UpcomingExamsTool' || toolName === 'exams_admin') &&
        Array.isArray(decoded)
    ) {
        return decoded
            .slice(0, 2)
            .filter((item): item is Record<string, unknown> =>
                Boolean(item && typeof item === 'object' && item.title),
            )
            .map((item) => ({
                dot: 'blue',
                code:
                    typeof item.section === 'string' && item.section
                        ? truncate(item.section, 14)
                        : 'EXAM',
                label: truncate(String(item.title), 32),
                tag: item.status ? String(item.status) : null,
            }));
    }

    if (
        toolName === 'ProgressTool' &&
        decoded &&
        typeof decoded === 'object' &&
        !Array.isArray(decoded)
    ) {
        const row = decoded as Record<string, unknown>;
        if (row.system_level !== undefined) {
            return [
                {
                    dot: 'violet',
                    code: `LV ${Number(row.system_level) || 1}`,
                    label: `${Number(row.total_xp) || 0} XP`,
                    tag:
                        row.streak_days !== undefined
                            ? `${Number(row.streak_days) || 0}d streak`
                            : null,
                },
            ];
        }
    }

    if (
        toolName === 'UserInfoTool' &&
        decoded &&
        typeof decoded === 'object' &&
        !Array.isArray(decoded)
    ) {
        const row = decoded as Record<string, unknown>;
        if (typeof row.name === 'string' && row.name) {
            return [
                {
                    dot: 'violet',
                    code: `LV ${Number(row.system_level) || 1}`,
                    label: truncate(row.name, 28),
                    tag: 'you',
                },
            ];
        }
    }

    if (
        toolName === 'students' &&
        decoded &&
        typeof decoded === 'object' &&
        !Array.isArray(decoded)
    ) {
        const row = decoded as { students?: Array<Record<string, unknown>> };
        if (Array.isArray(row.students)) {
            return row.students
                .slice(0, 3)
                .filter((s) => s && typeof s.name === 'string')
                .map((s) => ({
                    dot: 'violet',
                    code:
                        Array.isArray(s.sections) && s.sections[0]
                            ? truncate(String(s.sections[0]), 14)
                            : 'STU',
                    label: truncate(String(s.name), 28),
                    tag: s.system_level ? `Lv ${s.system_level}` : null,
                }));
        }
    }

    return [];
}
