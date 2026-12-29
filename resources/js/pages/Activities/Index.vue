<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { Motion } from '@motionone/vue';
import axios from 'axios';
import {
    Calendar,
    Clock,
    CheckCircle2,
    Search,
    Lock,
    ArrowRight,
    Timer,
    ChevronLeft,
    ChevronRight,
    XCircle,
    CircleDashed,
    Zap,
    X,
    Layers,
    FileSpreadsheet,
    ClipboardList,
    GraduationCap,
    CirclePlay,
    Trophy,
    ListChecks,
} from 'lucide-vue-next';
import {
    ref,
    computed,
    watch,
    nextTick,
    onMounted,
    onBeforeUnmount,
    defineAsyncComponent,
} from 'vue';
import FoxCompanion from '@/components/FoxCompanion.vue';
import MascotEmptyState from '@/components/MascotEmptyState.vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';
import { Button } from '@/components/ui/button';
import { DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { getLenis } from '@/composables/useLenis';
import { useMobile } from '@/composables/useMobile';
import AppLayout from '@/layouts/AppLayout.vue';
import { hasReviewAnswer } from '@/lib/examReview';
import type { TourStep } from '@/lib/onboarding';
import { hasPageMountedBefore } from '@/lib/page-mount-state';
import { show as examsShow } from '@/routes/exams';
import type { BreadcrumbItem } from '@/types';
import ActivityRecordSheet from './Partials/ActivityRecordSheet.vue';

const AssignmentsTab = defineAsyncComponent(
    () => import('./Partials/AssignmentsTab.vue'),
);

// ─── Types ──────────────────────────────────────────────────────────────────
interface ExamSubmission {
    id: number;
    exam_part_id: number;
    answers?: any[];
    status: string;
    score: string;
}
interface ExamPart {
    id: number;
    title: string;
    instructions: string | null;
    type: string;
    questions: any[] | null;
    points: number;
}
interface Exam {
    id: number;
    uuid?: string;
    title: string;
    description: string;
    exam_date: string;
    duration_minutes: number;
    status: string;
    url: string | null;
    parts: ExamPart[];
    // Computed server-side while the answer-heavy questions are still loaded.
    max_points?: number;
    submitted_parts_count?: number;
    total_parts?: number;
    is_locked?: boolean;
    has_submissions?: boolean;
    results_available?: boolean;
    submissions?: ExamSubmission[];
    section_name?: string;
    season_name?: string;
    exam_date_iso?: string;
    // Schedule window; cards use these to show Starts / Opens / Ends instead
    // of relying on the (still admin-controlled) DB status alone.
    starts_at_iso?: string | null;
    ends_at_iso?: string | null;
    is_open_now?: boolean;
    is_upcoming?: boolean;
    has_ended?: boolean;
    // The set of the exam this student was handed (null until they open it).
    set?: { id: number; title: string } | null;
}
interface SeasonGroup {
    seasonName: string;
    exams: Exam[];
}

interface ActivityScore {
    id: number;
    title: string;
    section_name: string | null;
    score: number | null;
    submitted: boolean;
    state: 'completed' | 'in_progress' | 'open' | 'closed' | 'draft';
}
interface ScoreGroup {
    seasonName: string;
    exams: ActivityScore[];
}

const props = defineProps<{
    examsBySeason: SeasonGroup[];
    examPagination?: { hasMore: boolean; nextCursor: string | null };
    sectionTabs: { key: string; label: string; count: number }[];
    hubStats: {
        exams: { total: number; pending: number; completed: number };
    };
    activityScores?: ScoreGroup[];
    activityRecordEnabled?: boolean;
    assignments?: any[];
    initialTab?: string;
}>();

// ─── Polling + Visibility (reuse exam pattern) ──────────────────────────────
const { stop: stopPoll, start: startPoll } = usePoll(
    10000,
    {
        only: [
            'examsBySeason',
            'hubStats',
            'sectionTabs',
            'activityScores',
            'activityRecordEnabled',
        ],
    },
    { autoStart: false },
);
const refreshHub = () =>
    router.reload({
        only: [
            'examsBySeason',
            'hubStats',
            'sectionTabs',
            'activityScores',
            'activityRecordEnabled',
        ],
    });
const handleVisibilityChange = () => {
    if (!document.hidden) refreshHub();
};
onMounted(() => {
    startPoll();
    if (hasPageMountedBefore('activities') && !document.hidden) refreshHub();
    document.addEventListener('visibilitychange', handleVisibilityChange);
});
onBeforeUnmount(() => {
    stopPoll();
    document.removeEventListener('visibilitychange', handleVisibilityChange);
});

// ─── Local exam pagination state (for Exams tab load more) ──────────────────
const examGroups = ref<SeasonGroup[]>(
    props.examsBySeason.map((g) => ({ ...g, exams: [...g.exams] })),
);
const examCursor = ref<string | null>(props.examPagination?.nextCursor ?? null);
const hasLoadedMoreExams = ref(false);
const hasMoreExams = ref(props.examPagination?.hasMore ?? false);
const isLoadingMoreExams = ref(false);

const mergeExamGroups = (incoming: SeasonGroup[], prepend = false) => {
    const merged = new Map<string, Exam[]>();
    for (const group of examGroups.value)
        merged.set(group.seasonName, [...group.exams]);
    for (const group of incoming) {
        const existing = merged.get(group.seasonName) ?? [];
        const incomingIds = new Set(group.exams.map((e) => e.id));
        merged.set(
            group.seasonName,
            prepend
                ? [
                      ...group.exams,
                      ...existing.filter((e) => !incomingIds.has(e.id)),
                  ]
                : [
                      ...existing,
                      ...group.exams.filter(
                          (e) => !existing.some((c) => c.id === e.id),
                      ),
                  ],
        );
    }
    const preferredOrder = [
        ...incoming.map((g) => g.seasonName),
        ...examGroups.value.map((g) => g.seasonName),
    ];
    examGroups.value = [...new Set(preferredOrder)].map((name) => ({
        seasonName: name,
        exams: merged.get(name) ?? [],
    }));
};
watch(
    () => props.examsBySeason,
    (groups) => {
        if (!hasLoadedMoreExams.value) {
            examGroups.value = groups.map((g) => ({
                ...g,
                exams: [...g.exams],
            }));
            hasMoreExams.value = props.examPagination?.hasMore ?? false;
            examCursor.value = props.examPagination?.nextCursor ?? null;
        } else {
            mergeExamGroups(groups, true);
        }
    },
);
const loadMoreExams = async () => {
    if (!hasMoreExams.value || isLoadingMoreExams.value) return;
    isLoadingMoreExams.value = true;
    try {
        const res = await axios.get('/api/activities', {
            params: { cursor: examCursor.value },
        });
        // if response shape is examPage, use it
        if (res.data.data) {
            mergeExamGroups(res.data.data ?? []);
            examCursor.value = res.data.meta?.nextCursor ?? null;
            hasMoreExams.value = Boolean(res.data.meta?.hasMore);
        }
        hasLoadedMoreExams.value = true;
    } catch {
        // try legacy endpoint
        try {
            const res2 = await axios.get('/api/exams', {
                params: { cursor: examCursor.value },
            });
            mergeExamGroups(res2.data.data ?? []);
            hasLoadedMoreExams.value = true;
            examCursor.value = res2.data.meta?.nextCursor ?? null;
            hasMoreExams.value = Boolean(res2.data.meta?.hasMore);
        } catch (e) {
            console.error('Failed to load more exams', e);
        }
    } finally {
        isLoadingMoreExams.value = false;
    }
};

// ─── Filters ────────────────────────────────────────────────────────────────
type ExamStatusFilter = 'all' | 'open' | 'completed' | 'closed';

const activeSection = ref('all');
const activeStatus = ref<ExamStatusFilter>('all');
const searchQuery = ref('');

const isExamCompleted = (e: Exam): boolean => {
    const total = e.total_parts ?? e.parts?.length ?? 0;
    const submitted = e.submitted_parts_count ?? e.submissions?.length ?? 0;

    return total > 0 && submitted >= total;
};

const examStatusBucket = (e: Exam): 'open' | 'completed' | 'closed' => {
    if (isExamCompleted(e)) return 'completed';
    if (e.status === 'closed' || e.has_ended) return 'closed';

    return 'open';
};

const statusFilterCounts = computed(() => {
    const section = activeSection.value;
    const counts = { all: 0, open: 0, completed: 0, closed: 0 };

    for (const sg of examGroups.value) {
        for (const e of sg.exams) {
            if (section !== 'all' && (e.section_name ?? '') !== section) {
                continue;
            }
            counts.all++;
            counts[examStatusBucket(e)]++;
        }
    }

    return counts;
});

const statusFilterOptions = computed<
    Array<{ key: ExamStatusFilter; label: string; count: number }>
>(() => [
    { key: 'all', label: 'All', count: statusFilterCounts.value.all },
    { key: 'open', label: 'Open', count: statusFilterCounts.value.open },
    {
        key: 'completed',
        label: 'Completed',
        count: statusFilterCounts.value.completed,
    },
    { key: 'closed', label: 'Closed', count: statusFilterCounts.value.closed },
]);

const hasActiveExamFilters = computed(
    () =>
        searchQuery.value.trim() !== '' ||
        activeSection.value !== 'all' ||
        activeStatus.value !== 'all',
);

const clearExamFilters = () => {
    searchQuery.value = '';
    activeSection.value = 'all';
    activeStatus.value = 'all';
};

const filteredExamsBySeason = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const section = activeSection.value;
    const status = activeStatus.value;
    return examGroups.value
        .map((sg) => ({
            seasonName: sg.seasonName,
            exams: sg.exams.filter((e) => {
                if (section !== 'all' && (e.section_name ?? '') !== section) {
                    return false;
                }
                if (status !== 'all' && examStatusBucket(e) !== status) {
                    return false;
                }
                if (!q) return true;
                return (
                    e.title.toLowerCase().includes(q) ||
                    e.description?.toLowerCase().includes(q)
                );
            }),
        }))
        .filter((sg) => sg.exams.length > 0);
});

// The section tabs describe the *whole* catalogue (`hubSummary`), but the
// grid only holds the pages loaded so far. Clicking a tab whose exams all sit
// past the last loaded page used to land on "No exams found" even though the
// tab badge counted those exams. Keep pulling pages while the current section
// filter matches nothing yet and the catalogue still has pages — stop as soon
// as a card appears or the pages are exhausted. An active search query is
// left to the user: auto-loading while a query is typed would race the
// keystrokes and could loop over unrelated pages.
watch([filteredExamsBySeason, activeSection, hasMoreExams], () => {
    if (searchQuery.value.trim() !== '') return;
    const shown = filteredExamsBySeason.value.reduce(
        (n, sg) => n + sg.exams.length,
        0,
    );
    if (shown === 0) loadMoreExams();
});

// ─── Calendar deep link (?exam=12) ─────────────────────────────────────────
// The student calendar points every exam here instead of at `/exams/{id}`, so
// a calendar click never drops a student straight into the paper view that
// lists every part before they have started. The hub answers "which exam?"
// itself: pull pages until the card exists (the grid is cursor-paginated, so a
// deadline can sit past page one), then scroll to it and pulse an outline.
const DEEP_LINK_MAX_PAGES = 8;
const DEEP_LINK_HIGHLIGHT_MS = 2400;

const examIdFromUrl = (url: string): number | null => {
    const raw = new URLSearchParams(url.split('?')[1] ?? '').get('exam');
    const id = Number(raw);
    return Number.isInteger(id) && id > 0 ? id : null;
};

// The card a deep link just revealed. Outlined rather than ringed: app.css
// pins `box-shadow` on `.exam-card` with !important, and Tailwind's ring
// utilities paint with box-shadow — a ring would be wiped out.
const highlightedExamId = ref<number | null>(null);
const hubRoot = ref<HTMLElement | null>(null);
let highlightTimer: ReturnType<typeof setTimeout> | null = null;
let followedDeepLinkUrl: string | null = null;

// ─── Workspace Tabs ───────────────────────────────────────────────────────────
type TabKey = 'exams' | 'assignments';
const initialTab: TabKey =
    props.initialTab === 'assignments' ? props.initialTab : 'exams';
const activeTab = ref<TabKey>(initialTab);

const setTab = (tab: TabKey) => {
    activeTab.value = tab;
    if (typeof window !== 'undefined') {
        const url = new URL(window.location.href);
        if (tab === 'exams') {
            url.searchParams.delete('tab');
        } else {
            url.searchParams.set('tab', tab);
        }
        window.history.replaceState({}, '', url.toString());
    }
};

const isExamLoaded = (id: number) =>
    examGroups.value.some((group) =>
        group.exams.some((exam) => exam.id === id),
    );

const followDeepLink = async (url: string) => {
    const id = examIdFromUrl(url);
    // Inertia fires `navigate` for the initial page load as well, and following
    // the same URL twice would scroll and flash the card again for no reason.
    if (id === null || url === followedDeepLinkUrl) return;
    followedDeepLinkUrl = url;

    activeTab.value = 'exams';

    // Filters left over from an earlier visit would hide the very card the link
    // asked for, so start from the whole catalogue.
    activeSection.value = 'all';
    searchQuery.value = '';

    // Bounded on purpose: one calendar click must not turn into an endless
    // paging loop over a large catalogue.
    let pagesPulled = 0;
    while (
        !isExamLoaded(id) &&
        hasMoreExams.value &&
        pagesPulled < DEEP_LINK_MAX_PAGES
    ) {
        pagesPulled += 1;
        await loadMoreExams();
    }

    await nextTick();
    // Scoped to the hub root rather than `document`: ids are unique per exam,
    // but a query from the page root cannot pick up a stale card left behind by
    // another visit.
    const card = hubRoot.value?.querySelector<HTMLElement>(`#exam-card-${id}`);
    if (!card) return;

    highlightedExamId.value = id;
    card.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (highlightTimer) clearTimeout(highlightTimer);
    highlightTimer = setTimeout(() => {
        highlightedExamId.value = null;
        highlightTimer = null;
    }, DEEP_LINK_HIGHLIGHT_MS);
};

let stopDeepLinkListener: (() => void) | null = null;
onMounted(() => {
    const urlParams = new URLSearchParams(window.location.search);
    const tabParam = urlParams.get('tab');
    if (tabParam === 'assignments' || tabParam === 'exams') {
        activeTab.value = tabParam;
    } else if (tabParam === 'record') {
        showScoresDrawer.value = true;
    }
    // Read the address bar rather than the Inertia page prop: on a full page
    // load (SSR included) the listener below has not been registered yet.
    followDeepLink(window.location.pathname + window.location.search);
    stopDeepLinkListener = router.on('navigate', (event) =>
        followDeepLink(event.detail.page.url),
    );
});
onBeforeUnmount(() => {
    stopDeepLinkListener?.();
    if (highlightTimer) clearTimeout(highlightTimer);
});

// ─── Activity Record drawer ────────────────────────────────────────────────
const showScoresDrawer = ref(false);
// Match the review modal: stop Lenis while the sheet is open so the page
// behind it cannot scroll.
watch(showScoresDrawer, (open) => {
    if (open) getLenis()?.stop();
    else getLenis()?.start();
});

// ─── Exam helpers (minimal copy from Exam.vue) ──────────────────────────────
const formatScheduleDate = (iso?: string | null) => {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return d.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const getExamTimeInfo = (exam: Exam) => {
    // Scheduled exams show their open/close window first. Legacy exams without
    // a schedule keep the old countdown behaviour.
    if (exam.has_ended) {
        return {
            label: exam.ends_at_iso
                ? `Closed · ended ${formatScheduleDate(exam.ends_at_iso)}`
                : 'Closed',
            color: 'text-[#CB7676]',
            isOverdue: false,
        };
    }

    if (exam.status === 'closed' && !exam.has_submissions) {
        return {
            label: 'Closed',
            color: 'text-[#CB7676]',
            isOverdue: false,
        };
    }

    if (exam.is_upcoming && exam.starts_at_iso) {
        return {
            label: `Starts ${formatScheduleDate(exam.starts_at_iso)}`,
            color: 'text-[#E0AF68]',
            isOverdue: false,
        };
    }

    if (exam.is_open_now) {
        return {
            label: exam.ends_at_iso
                ? `Ends ${formatScheduleDate(exam.ends_at_iso)}`
                : 'Open',
            color: 'text-brand',
            isOverdue: false,
        };
    }

    return getLegacyExamTimeInfo(exam);
};

const getLegacyExamTimeInfo = (exam: Exam) => {
    if (!exam.exam_date && !exam.exam_date_iso) {
        return {
            label: 'No deadline',
            color: 'text-muted-foreground',
            isOverdue: false,
        };
    }
    const dateStr = exam.exam_date_iso || exam.exam_date;
    const d = new Date(dateStr);
    if (Number.isNaN(d.getTime()))
        return {
            label: 'Invalid',
            color: 'text-muted-foreground',
            isOverdue: false,
        };
    if (exam.is_locked) {
        if (exam.status === 'closed' && !exam.has_submissions)
            return {
                label: 'Closed',
                color: 'text-[#CB7676]',
                isOverdue: false,
            };
        return {
            label: `Done ${d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })}`,
            color: 'text-[#4D9375]',
            isOverdue: false,
        };
    }
    const diff = d.getTime() - Date.now();
    if (diff < 0)
        return { label: 'Overdue', color: 'text-[#CB7676]', isOverdue: true };
    const days = Math.floor(diff / 86400000);
    const hours = Math.floor((diff % 86400000) / 3600000);
    if (days > 0)
        return {
            label: `${days}d ${hours}h left`,
            color: 'text-[#E0AF68]',
            isOverdue: false,
        };
    const mins = Math.floor((diff % 3600000) / 60000);
    return {
        label: `${hours}h ${mins}m left`,
        color: 'text-[#CB7676]',
        isOverdue: false,
    };
};
const getStatusBadgeInfo = (exam: Exam) => {
    const total = exam.total_parts ?? exam.parts?.length ?? 0;
    const submitted =
        exam.submitted_parts_count ?? exam.submissions?.length ?? 0;
    const allDone = total > 0 && submitted >= total;
    if (allDone)
        return {
            label: 'Completed',
            color: 'text-emerald-700 dark:text-emerald-400',
            dot: 'bg-emerald-500',
        };
    if (exam.status === 'closed' || exam.has_ended)
        return {
            label: 'Closed',
            color: 'text-muted-foreground',
            dot: 'bg-muted-foreground/50',
        };
    if (exam.is_upcoming)
        return {
            label: 'Upcoming',
            color: 'text-sky-700 dark:text-sky-400',
            dot: 'bg-sky-500',
        };
    if (exam.is_locked)
        return {
            label: 'In progress',
            color: 'text-amber-700 dark:text-amber-400',
            dot: 'bg-amber-500',
        };
    if (exam.status === 'published')
        return {
            label: 'Open',
            color: 'text-emerald-700 dark:text-emerald-400',
            dot: 'bg-emerald-500',
        };
    return {
        label: 'Draft',
        color: 'text-muted-foreground',
        dot: 'bg-muted-foreground/50',
    };
};
const getCardStatusClass = (exam: Exam) => {
    const total = exam.total_parts ?? exam.parts?.length ?? 0;
    const submitted =
        exam.submitted_parts_count ?? exam.submissions?.length ?? 0;
    const allDone = total > 0 && submitted >= total;
    const dateStr = exam.exam_date_iso || exam.exam_date;
    if (dateStr && !exam.is_locked) {
        const dd = new Date(dateStr);
        if (!Number.isNaN(dd.getTime()) && dd.getTime() < Date.now())
            return 'border-l-[#CB7676]/40 hover:border-l-[#CB7676]/60';
    }
    if (allDone) return 'border-l-[#4D9375]/40 hover:border-l-[#4D9375]/60';
    return 'border-l-primary/20 hover:border-l-primary/40';
};

/**
 * Status key for the card's left accent stripe, rendered as `data-accent`.
 *
 * `resources/css/app.css` restyles `.exam-theme-page .exam-card` with an
 * unlayered `border: 1px solid … !important` shorthand, which also resets
 * `border-left-width` / `border-left-color`. Tailwind's `border-l-[3px]` and
 * `border-l-[#4D9375]/40` utilities live in `@layer utilities` without
 * `!important`, so they lose that cascade and every card came out with the
 * same flat neutral edge. A data attribute the stylesheet can target is the
 * only hook that survives the shorthand — and unlike `:style` it does not
 * collide with the `style` prop `Motion` declares.
 */
const getCardAccent = (exam: Exam): 'overdue' | 'done' | 'open' => {
    const total = exam.total_parts ?? exam.parts?.length ?? 0;
    const submitted =
        exam.submitted_parts_count ?? exam.submissions?.length ?? 0;
    const allDone = total > 0 && submitted >= total;
    const dateStr = exam.exam_date_iso || exam.exam_date;
    if (dateStr && !exam.is_locked) {
        const dd = new Date(dateStr);
        if (!Number.isNaN(dd.getTime()) && dd.getTime() < Date.now())
            return 'overdue';
    }
    return allDone ? 'done' : 'open';
};
const getProgressPercent = (exam: Exam) => {
    if (!exam.total_parts) return 0;
    return ((exam.submitted_parts_count ?? 0) / exam.total_parts) * 100;
};
const hasSubmitted = (exam: Exam) =>
    exam.has_submissions ?? (exam.submissions?.length ?? 0) > 0;
const canReviewResults = (exam: Exam) =>
    exam.results_available ??
    ((exam.status === 'closed' || exam.has_ended) && hasSubmitted(exam));
const isAwaitingClose = (exam: Exam) =>
    !canReviewResults(exam) && hasSubmitted(exam) && exam.is_locked === true;

// ─── Schedule window gate ───────────────────────────────────────────────────
// The server computes is_open_now / is_upcoming / has_ended against
// `starts_at` / `ends_at` (see ActivityHubController::examPage) and the hub
// re-polls every 10s, so a card unlocks on its own once the window opens.
// The fallbacks mirror Exams/Show.vue: a legacy payload (old cached page
// props) carrying none of the flags behaves like a published exam that is
// open, so a missing field never locks a student out.
const isUpcoming = (exam: Exam) => exam.is_upcoming ?? false;
const isOpenNow = (exam: Exam) =>
    exam.is_open_now ??
    (exam.status === 'published' && !isUpcoming(exam) && !exam.has_ended);
/**
 * Whether the card may take the student into the exam right now. Anything
 * that is locked (done / closed / ended) or has not opened yet is a dead end
 * on the exam page anyway — the server rejects start / save / submit outside
 * the window — so the hub must not offer a live "Start" for it.
 */
const canStart = (exam: Exam) =>
    !exam.is_locked && !isUpcoming(exam) && isOpenNow(exam);
/** The card is interactive when it can either start the exam or review it. */
const isCardInteractive = (exam: Exam) =>
    canStart(exam) || canReviewResults(exam);

// ─── Exam overview + resume ─────────────────────────────────────────────────
// Read from the merged local groups (not the initial props) so a student who
// loaded older pages still gets the right "pick up where you left off" card.
const allExams = computed(() => examGroups.value.flatMap((s) => s.exams));

/** The open exam a student should pick up first: in-progress beats fresh. */
const nextExam = computed<Exam | null>(() => {
    const open = allExams.value.filter((exam) => canStart(exam));
    if (open.length === 0) return null;

    return [...open].sort((a, b) => {
        const aStarted = (a.submitted_parts_count ?? 0) > 0 ? 0 : 1;
        const bStarted = (b.submitted_parts_count ?? 0) > 0 ? 0 : 1;
        if (aStarted !== bStarted) return aStarted - bStarted;

        const aEnds = a.ends_at_iso
            ? new Date(a.ends_at_iso).getTime()
            : Infinity;
        const bEnds = b.ends_at_iso
            ? new Date(b.ends_at_iso).getTime()
            : Infinity;
        return aEnds - bEnds;
    })[0];
});

const formatPoints = (value: number): string =>
    Number.isInteger(value)
        ? String(value)
        : String(Math.round(value * 10) / 10);

const examScore = (exam: Exam): number =>
    (exam.submissions ?? []).reduce(
        (sum, submission) => sum + (Number(submission.score) || 0),
        0,
    );

const examMaxPoints = (exam: Exam): number => {
    if (typeof exam.max_points === 'number') {
        return exam.max_points;
    }

    // Fallback for cached page props served during a rolling deploy, before
    // the server started sending `max_points`.
    return (exam.parts ?? []).reduce((sum, part) => {
        const questions = part.questions ?? [];

        if (questions.length === 0) {
            return sum;
        }

        return (
            sum +
            questions.reduce(
                (partSum, question) => partSum + (Number(question.points) || 1),
                0,
            )
        );
    }, 0);
};

const examScoreLabel = (exam: Exam): string => {
    const score = examScore(exam);
    const max = examMaxPoints(exam);

    return max > 0
        ? `${formatPoints(score)}/${formatPoints(max)} pts`
        : `${formatPoints(score)} pts`;
};

const getExamActionLabel = (exam: Exam): string => {
    if (canReviewResults(exam)) return 'Review results';
    if (isAwaitingClose(exam)) return 'Awaiting results';
    if (canStart(exam))
        return (exam.submitted_parts_count ?? 0) > 0
            ? 'Resume exam'
            : 'Start exam';
    if (isUpcoming(exam)) return 'Opens soon';
    return 'Closed';
};

/** Compact part-by-part progress rail for the hub card. */
const getPartSegments = (exam: Exam): boolean[] => {
    const total = exam.total_parts ?? exam.parts?.length ?? 0;
    const submitted = exam.submitted_parts_count ?? 0;
    return Array.from(
        { length: Math.min(total, 24) },
        (_, index) => index < submitted,
    );
};

// ─── Review modal (exams) ───────────────────────────────────────────────────
const showReviewModal = ref(false);
const selectedExamForReview = ref<Exam | null>(null);
const selectedPartId = ref<number | null>(null);
const selectedQuestionIndex = ref(0);
const isLoadingReview = ref(false);
const { isMobile } = useMobile();
const scrollRef = ref<HTMLElement | null>(null);
let scrollTimer: ReturnType<typeof setTimeout> | null = null;
function showScrollbar() {
    if (!scrollRef.value) return;
    scrollRef.value.classList.add('scrolling');
    if (scrollTimer) clearTimeout(scrollTimer);
    scrollTimer = setTimeout(
        () => scrollRef.value?.classList.remove('scrolling'),
        1500,
    );
}
const answersRevealed = computed(
    () =>
        selectedExamForReview.value !== null &&
        (selectedExamForReview.value.status === 'closed' ||
            selectedExamForReview.value.has_ended) &&
        hasSubmitted(selectedExamForReview.value),
);

// ─── Review filters + summary ───────────────────────────────────────────────
type ReviewFilter = 'all' | 'correct' | 'incorrect' | 'unanswered';
const reviewFilter = ref<ReviewFilter>('all');
const reviewFilterOptions: { value: ReviewFilter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'correct', label: 'Correct' },
    { value: 'incorrect', label: 'Incorrect' },
    { value: 'unanswered', label: 'Unanswered' },
];

const reviewRowsForPart = (part: ExamPart) => {
    const exam = selectedExamForReview.value;
    const answers = exam
        ? getSubmissionForPart(exam, part.id)?.answers
        : undefined;

    return (part.questions ?? []).map((question, qIndex) => {
        const answer = getAnswerForQuestion(answers, qIndex + 1);
        const answerObject = getAnswerObjectForQuestion(answers, qIndex + 1);
        const answered = hasReviewAnswer(answer);

        return {
            question,
            qIndex,
            answer,
            answerObject,
            answered,
            correct:
                answersRevealed.value &&
                isAnswerCorrect(question, answer, answerObject),
        };
    });
};

const filteredReviewRows = (part: ExamPart) => {
    const rows = reviewRowsForPart(part);

    if (reviewFilter.value === 'correct') {
        return rows.filter((row) => row.correct);
    }
    if (reviewFilter.value === 'incorrect') {
        return rows.filter((row) => row.answered && !row.correct);
    }
    if (reviewFilter.value === 'unanswered') {
        return rows.filter((row) => !row.answered);
    }

    return rows;
};

const reviewFilterCount = (filter: ReviewFilter): number => {
    const part = selectedExamForReview.value?.parts.find(
        (p) => p.id === selectedPartId.value,
    );
    if (!part) return 0;

    const rows = reviewRowsForPart(part);

    if (filter === 'correct') return rows.filter((row) => row.correct).length;
    if (filter === 'incorrect') {
        return rows.filter((row) => row.answered && !row.correct).length;
    }
    if (filter === 'unanswered') {
        return rows.filter((row) => !row.answered).length;
    }
    return rows.length;
};

const reviewSummary = computed(() => {
    const exam = selectedExamForReview.value;

    if (!exam) {
        return {
            total: 0,
            correct: 0,
            incorrect: 0,
            unanswered: 0,
            score: 0,
            possible: 0,
            percent: 0,
        };
    }

    let correct = 0;
    let incorrect = 0;
    let unanswered = 0;
    let total = 0;

    for (const part of exam.parts) {
        for (const row of reviewRowsForPart(part)) {
            total++;
            if (!row.answered) unanswered++;
            else if (row.correct) correct++;
            else incorrect++;
        }
    }

    const score = (exam.submissions ?? []).reduce(
        (sum, submission) => sum + (Number(submission.score) || 0),
        0,
    );
    const possible =
        exam.max_points ??
        exam.parts.reduce(
            (sum, part) =>
                sum +
                (part.questions ?? []).reduce(
                    (partSum, question) =>
                        partSum + (Number(question.points) || 1),
                    0,
                ),
            0,
        );

    return {
        total,
        correct,
        incorrect,
        unanswered,
        score,
        possible,
        percent: possible > 0 ? Math.round((score / possible) * 100) : 0,
    };
});

const selectedPartQuestions = computed(() => {
    const part = selectedExamForReview.value?.parts.find(
        (p) => p.id === selectedPartId.value,
    );

    return part ? filteredReviewRows(part) : [];
});
const canGoToPrevQuestion = computed(() => selectedQuestionIndex.value > 0);
const canGoToNextQuestion = computed(
    () => selectedQuestionIndex.value < selectedPartQuestions.value.length - 1,
);
const scrollReviewToTop = () => {
    nextTick(() => {
        scrollRef.value?.scrollTo({ top: 0, behavior: 'smooth' });
        const wrapper = scrollRef.value?.parentElement;
        if (wrapper && wrapper !== scrollRef.value)
            wrapper.scrollTo({ top: 0, behavior: 'smooth' });
    });
};
const goToPrevQuestion = () => {
    if (!canGoToPrevQuestion.value) return;
    selectedQuestionIndex.value--;
    scrollReviewToTop();
};
const goToNextQuestion = () => {
    if (!canGoToNextQuestion.value) return;
    selectedQuestionIndex.value++;
    scrollReviewToTop();
};
watch(selectedPartId, () => {
    selectedQuestionIndex.value = 0;
    scrollReviewToTop();
});
watch(reviewFilter, () => {
    selectedQuestionIndex.value = 0;
    scrollReviewToTop();
});
watch(showReviewModal, async (open) => {
    if (open) {
        // Desktop: reka-ui's DialogOverlay locks body scroll itself. Setting
        // body overflow here first would make reka snapshot 'hidden' as the
        // "previous" value and restore it when the dialog closes — permanently
        // scroll-locking the page. Only the custom mobile bottom sheet (which
        // has no reka overlay) needs a manual lock.
        if (isMobile.value) document.body.style.overflow = 'hidden';
        getLenis()?.stop();
        await nextTick();
        await new Promise((r) => requestAnimationFrame(r));
        scrollRef.value?.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
        if (isMobile.value) document.body.style.overflow = '';
        getLenis()?.start();
    }
});
const openReview = async (exam: Exam) => {
    if (!canReviewResults(exam) || isLoadingReview.value) return;
    selectedExamForReview.value = exam;
    selectedPartId.value = exam.parts.length > 0 ? exam.parts[0].id : null;
    selectedQuestionIndex.value = 0;
    reviewFilter.value = 'all';
    showReviewModal.value = true;
    const alreadyLoaded =
        exam.parts.some((p) => (p.questions?.length ?? 0) > 0) &&
        (exam.submissions ?? []).some((s) => Array.isArray(s.answers));
    if (alreadyLoaded) return;
    isLoadingReview.value = true;
    try {
        const res = await axios.get(`/exams/${exam.id}/review`);
        const reviewedExam = res.data.exam as Exam;
        selectedExamForReview.value = {
            ...exam,
            ...reviewedExam,
            submissions: res.data.submissions ?? [],
        };
        selectedPartId.value = reviewedExam.parts?.[0]?.id ?? null;
    } catch (e) {
        console.error(e);
        showReviewModal.value = false;
    } finally {
        isLoadingReview.value = false;
    }
};
const openExam = (exam: Exam) => {
    if (exam.is_locked) {
        if (canReviewResults(exam)) openReview(exam);
        return;
    }
    // Not open yet (or otherwise not accepting answers): the whole card is a
    // button, so guard here too — not just on the "Start" control.
    if (!canStart(exam)) return;
    if (exam.url) {
        window.open(exam.url, '_blank', 'noopener');
        return;
    }
    router.visit(examsShow(String(exam.uuid ?? exam.id)).url);
};
const handleReviewFromRecord = (examId: number) => {
    const found = allExams.value.find((e) => e.id === examId);
    if (found) {
        showScoresDrawer.value = false;
        openReview(found);
    } else {
        openReview({ id: examId, parts: [] } as any);
    }
};
const handleOpenExamFromRecord = (examId: number) => {
    const found = allExams.value.find((e) => e.id === examId);
    showScoresDrawer.value = false;
    if (found) {
        openExam(found);
    } else {
        router.visit(examsShow(String(examId)).url);
    }
};
const getSubmissionForPart = (exam: Exam, partId: number) =>
    exam.submissions?.find((s) => s.exam_part_id === partId);
const getAnswerObjectForQuestion = (answers: any, questionNumber: number) => {
    let parsed = answers;
    if (typeof answers === 'string') {
        try {
            parsed = JSON.parse(answers);
        } catch {
            return null;
        }
    }
    if (!Array.isArray(parsed)) return null;
    return parsed.find((a: any) => a.question_number === questionNumber);
};
const getAnswerForQuestion = (answers: any, questionNumber: number) => {
    const entry = getAnswerObjectForQuestion(answers, questionNumber);
    return entry ? entry.answer : null;
};
const normalizeReviewText = (value: any) =>
    String(value ?? '')
        .toLowerCase()
        .trim()
        .replace(/[^\w\s]/g, '')
        .replace(/\s+/g, ' ');
const submittedAnswerList = (part: ExamPart, questionIndex: number): any[] => {
    if (!selectedExamForReview.value) return [];

    const answer = getAnswerForQuestion(
        getSubmissionForPart(selectedExamForReview.value, part.id)?.answers,
        questionIndex + 1,
    );

    return Array.isArray(answer) ? answer : [];
};
const submittedAnswerLabel = (value: any): string =>
    value === null || value === undefined || String(value).trim() === ''
        ? 'No answer'
        : String(value);
const sequenceReviewText = (question: any, stepIndex: any): string => {
    const item = (question.sequence_items ?? []).find(
        (step: any) => Number(step.index) === Number(stepIndex),
    );

    return item?.text ?? 'Unknown step';
};
const orderedSequenceItems = (question: any): any[] =>
    [...(question.sequence_items ?? [])].sort(
        (a: any, b: any) => Number(a.index) - Number(b.index),
    );
const isAnswerCorrect = (
    question: any,
    submittedAnswer: any,
    answerObject: any = null,
) => {
    if (submittedAnswer === null || submittedAnswer === undefined) return false;
    if (question.type === 'multiple_choice' || question.type === 'true_false') {
        const correctIndex = question.options?.findIndex(
            (opt: any) => opt.is_correct,
        );
        return parseInt(submittedAnswer) === correctIndex;
    } else if (question.type === 'identification') {
        const correctAnswers = [
            question.correct_answer,
            ...(question.accepted_answers ?? []),
        ]
            .filter(Boolean)
            .map(normalizeReviewText);

        return correctAnswers.includes(normalizeReviewText(submittedAnswer));
    } else if (question.type === 'enumeration') {
        const submitted = Array.isArray(submittedAnswer) ? submittedAnswer : [];
        const items = question.enumeration_items ?? [];
        const slots = Number(question.enumeration_answer_count) || items.length;
        const used = new Set<number>();
        let matched = 0;

        for (const value of submitted) {
            const normalized = normalizeReviewText(value);

            if (normalized === '') continue;

            const index = items.findIndex(
                (item: any, itemIndex: number) =>
                    !used.has(itemIndex) &&
                    normalizeReviewText(item.answer) === normalized,
            );

            if (index !== -1) {
                used.add(index);
                matched++;
            }
        }

        return slots > 0 && matched >= slots;
    } else if (question.type === 'matching') {
        const submitted = Array.isArray(submittedAnswer) ? submittedAnswer : [];
        const items = question.matching_items ?? [];

        return (
            items.length > 0 &&
            items.every((item: any) => {
                const value = submitted[Number(item.index)];

                return (
                    value !== undefined &&
                    normalizeReviewText(value) ===
                        normalizeReviewText(item.answer)
                );
            })
        );
    } else if (question.type === 'fill_in_blanks') {
        const submitted = Array.isArray(submittedAnswer) ? submittedAnswer : [];
        const blanks = question.blanks ?? [];

        if (blanks.length === 0 || submitted.length === 0) return false;

        return blanks.every((blank: any, index: number) => {
            const accepted = [blank.answer, ...(blank.accepted_answers ?? [])]
                .filter(Boolean)
                .map(normalizeReviewText);

            return accepted.includes(normalizeReviewText(submitted[index]));
        });
    } else if (question.type === 'sequencing') {
        const submitted = Array.isArray(submittedAnswer) ? submittedAnswer : [];
        const items = question.sequence_items ?? [];

        return (
            items.length > 0 &&
            submitted.length === items.length &&
            submitted.every(
                (value: any, index: number) =>
                    Number(value) === Number(items[index]?.index),
            )
        );
    } else if (question.type === 'essay') {
        return (answerObject?.ai_score ?? 0) > 0;
    }
    return false;
};

// ─── Breadcrumbs ────────────────────────────────────────────────────────────
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Activity Hub', href: '/activities' },
];

// ─── Tour ───────────────────────────────────────────────────────────────────
const activitiesTourSteps: TourStep[] = [
    {
        id: 'welcome',
        title: 'Welcome to Activity Hub',
        body: 'A focused place to review your exams, deadlines, and results.',
    },
    {
        id: 'search',
        target: 'hub-search',
        title: 'Search everything',
        body: 'Find an exam by title or description instantly.',
    },
    {
        id: 'sections',
        target: 'hub-sections',
        title: 'Filter by section',
        body: 'If you are in multiple sections, filter activities per section.',
    },
];
</script>

<template>
    <Head title="Activity Hub" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            ref="hubRoot"
            class="student-ui activities-ui-page mobile-ui-page exam-theme-page relative flex flex-col gap-3 overflow-x-hidden bg-background p-3 pb-24 perspective-[1000px] sm:gap-5 sm:p-6 sm:pb-12 md:p-8"
        >
            <!-- Mobile Header -->
            <section
                class="space-y-3 md:hidden"
                aria-label="Activities overview"
            >
                <div class="flex items-start justify-between gap-3">
                    <FoxCompanion
                        v-if="filteredExamsBySeason.length > 0"
                        class="min-w-0 flex-1"
                        mascot="activities"
                        :size="72"
                        message="Choose a challenge and make it count."
                        label="Show activities fox message"
                        compact
                        :initially-open="false"
                    >
                        <div class="min-w-0">
                            <span class="mobile-dashboard-kicker"
                                >Your activities</span
                            >
                            <h1 class="mobile-dashboard-title">Activity Hub</h1>
                        </div>
                    </FoxCompanion>
                    <div v-else class="min-w-0 flex-1">
                        <span class="mobile-dashboard-kicker"
                            >Your activities</span
                        >
                        <h1 class="mobile-dashboard-title">Activity Hub</h1>
                    </div>
                    <Button
                        v-if="activityRecordEnabled !== false"
                        type="button"
                        variant="outline"
                        class="h-11 shrink-0 items-center gap-2 rounded-full border-border/50 bg-card px-3 text-xs font-semibold text-foreground hover:bg-muted"
                        @click="showScoresDrawer = true"
                    >
                        <FileSpreadsheet class="h-4 w-4 text-brand" />
                        Record
                    </Button>
                </div>
                <p class="text-sm leading-relaxed text-muted-foreground">
                    Review your exams, deadlines, and results.
                </p>
            </section>

            <!-- Header -->
            <Motion
                class="mobile-existing-header space-y-2"
                :initial="{ opacity: 0, y: 20 }"
                :animate="{ opacity: 1, y: 0 }"
                :transition="{ duration: 0.8, easing: [0.16, 1, 0.3, 1] }"
            >
                <div class="flex items-start justify-between gap-3 sm:gap-4">
                    <FoxCompanion
                        v-if="filteredExamsBySeason.length > 0"
                        class="min-w-0 flex-1"
                        mascot="activities"
                        :size="96"
                        message="Choose a challenge and make it count."
                        label="Show activities fox message"
                        compact
                        :initially-open="false"
                    >
                        <div class="min-w-0">
                            <h1
                                class="dash-title text-[22px] text-foreground sm:text-[34px]"
                            >
                                Activity Hub
                            </h1>
                            <p
                                class="mt-0.5 text-[13px] text-muted-foreground sm:mt-1 sm:text-[17px]"
                            >
                                Review your exams, deadlines, and results.
                            </p>
                        </div>
                    </FoxCompanion>
                    <div v-else class="min-w-0 flex-1">
                        <h1
                            class="dash-title text-[22px] text-foreground sm:text-[34px]"
                        >
                            Activity Hub
                        </h1>
                        <p
                            class="mt-0.5 text-[13px] text-muted-foreground sm:mt-1 sm:text-[17px]"
                        >
                            Review your exams, deadlines, and results.
                        </p>
                    </div>
                    <Button
                        v-if="activityRecordEnabled !== false"
                        type="button"
                        variant="outline"
                        class="h-11 shrink-0 items-center gap-2 rounded-full border-border/80 bg-card px-4 text-sm font-semibold text-foreground hover:bg-muted sm:h-10 sm:px-5 dark:border-white/10 dark:bg-[#111113] dark:hover:bg-white/[0.06]"
                        @click="showScoresDrawer = true"
                    >
                        <FileSpreadsheet class="h-4 w-4 text-brand" />
                        Activity Record
                    </Button>
                </div>
            </Motion>

            <!-- ─── Workspace Tabs ───────────────────────────────────────────── -->
            <div
                class="no-scrollbar -mx-3 flex items-center gap-2 overflow-x-auto border-b border-border/50 px-3 pb-3 sm:-mx-6 sm:px-6 md:-mx-8 md:px-8"
            >
                <button
                    type="button"
                    @click="setTab('exams')"
                    class="dash-btn inline-flex items-center gap-2 border px-4 py-2 text-sm font-semibold transition"
                    :class="
                        activeTab === 'exams'
                            ? 'border-transparent bg-foreground text-background shadow-xs'
                            : 'border-border/80 bg-card text-muted-foreground hover:bg-muted hover:text-foreground dark:border-white/[0.08] dark:bg-[#111113] dark:hover:bg-white/[0.06]'
                    "
                >
                    <GraduationCap class="h-4 w-4" />
                    <span>Exams</span>
                    <span
                        class="flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-semibold tabular-nums"
                        :class="
                            activeTab === 'exams'
                                ? 'bg-background/20 text-background'
                                : 'bg-muted text-muted-foreground dark:bg-white/[0.08]'
                        "
                    >
                        {{ props.hubStats.exams.total }}
                    </span>
                </button>

                <button
                    type="button"
                    @click="setTab('assignments')"
                    class="dash-btn inline-flex items-center gap-2 border px-4 py-2 text-sm font-semibold transition"
                    :class="
                        activeTab === 'assignments'
                            ? 'border-transparent bg-foreground text-background shadow-xs'
                            : 'border-border/80 bg-card text-muted-foreground hover:bg-muted hover:text-foreground dark:border-white/[0.08] dark:bg-[#111113] dark:hover:bg-white/[0.06]'
                    "
                >
                    <ClipboardList class="h-4 w-4" />
                    <span>Assignments</span>
                    <span
                        v-if="assignments && assignments.length > 0"
                        class="flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-semibold tabular-nums"
                        :class="
                            activeTab === 'assignments'
                                ? 'bg-background/20 text-background'
                                : 'bg-muted text-muted-foreground dark:bg-white/[0.08]'
                        "
                    >
                        {{ assignments.length }}
                    </span>
                </button>
            </div>

            <!-- ─── Content ──────────────────────────────────────────────────── -->

            <!-- Exams tab -->
            <div v-show="activeTab === 'exams'" class="space-y-3 sm:space-y-5">
                <!-- Overview -->
                <section
                    data-test="exam-overview-stats"
                    aria-label="Exam overview"
                    class="grid grid-cols-3 gap-2 sm:gap-3"
                >
                    <div
                        class="surface-card flex min-w-0 items-center gap-1.5 px-2.5 py-2.5 sm:gap-2.5 sm:px-4 sm:py-3"
                    >
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-brand/10 text-brand sm:h-9 sm:w-9 sm:rounded-xl"
                        >
                            <GraduationCap class="h-3.5 w-3.5 sm:h-4 sm:w-4" />
                        </span>
                        <div class="min-w-0">
                            <p
                                class="text-base leading-none font-black tabular-nums sm:text-xl"
                            >
                                {{ props.hubStats.exams.total }}
                            </p>
                            <p
                                class="mt-0.5 text-[10px] leading-tight font-semibold text-muted-foreground sm:text-[11px]"
                            >
                                Exams
                            </p>
                        </div>
                    </div>
                    <div
                        class="surface-card flex min-w-0 items-center gap-1.5 px-2.5 py-2.5 sm:gap-2.5 sm:px-4 sm:py-3"
                    >
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-amber-500/10 text-amber-500 sm:h-9 sm:w-9 sm:rounded-xl"
                        >
                            <ListChecks class="h-3.5 w-3.5 sm:h-4 sm:w-4" />
                        </span>
                        <div class="min-w-0">
                            <p
                                class="text-base leading-none font-black tabular-nums sm:text-xl"
                            >
                                {{ props.hubStats.exams.pending }}
                            </p>
                            <p
                                class="mt-0.5 text-[10px] leading-tight font-semibold text-muted-foreground sm:text-[11px]"
                            >
                                To do
                            </p>
                        </div>
                    </div>
                    <div
                        class="surface-card flex min-w-0 items-center gap-1.5 px-2.5 py-2.5 sm:gap-2.5 sm:px-4 sm:py-3"
                    >
                        <span
                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-600 sm:h-9 sm:w-9 sm:rounded-xl"
                        >
                            <Trophy class="h-3.5 w-3.5 sm:h-4 sm:w-4" />
                        </span>
                        <div class="min-w-0">
                            <p
                                class="text-base leading-none font-black tabular-nums sm:text-xl"
                            >
                                {{ props.hubStats.exams.completed }}
                            </p>
                            <p
                                class="mt-0.5 text-[10px] leading-tight font-semibold text-muted-foreground sm:text-[11px]"
                            >
                                Completed
                            </p>
                        </div>
                    </div>
                </section>

                <!-- Continue where you left off -->
                <button
                    v-if="nextExam"
                    type="button"
                    data-test="exam-continue-card"
                    class="group relative w-full overflow-hidden rounded-2xl border border-border/70 bg-card p-4 text-left transition-colors hover:border-foreground/25 sm:p-5"
                    @click="openExam(nextExam)"
                >
                    <div class="flex items-start gap-3">
                        <span
                            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand/10 text-brand sm:h-11 sm:w-11"
                        >
                            <CirclePlay class="h-5 w-5" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs font-medium text-brand">
                                {{
                                    (nextExam.submitted_parts_count ?? 0) > 0
                                        ? 'Pick up where you left off'
                                        : 'Next up'
                                }}
                            </p>
                            <p
                                class="mt-0.5 truncate text-[15px] font-bold text-foreground sm:text-base"
                            >
                                {{ nextExam.title }}
                            </p>
                            <p
                                class="mt-0.5 truncate text-xs text-muted-foreground"
                            >
                                {{ nextExam.section_name || 'Exam' }} ·
                                {{ getExamTimeInfo(nextExam).label }}
                            </p>
                            <div class="mt-2 flex items-center gap-2">
                                <div class="flex flex-1 gap-1">
                                    <span
                                        v-for="(done, index) in getPartSegments(
                                            nextExam,
                                        )"
                                        :key="index"
                                        class="h-1.5 flex-1 rounded-full"
                                        :class="
                                            done ? 'bg-brand' : 'bg-brand/15'
                                        "
                                    ></span>
                                </div>
                                <span
                                    class="shrink-0 text-[11px] font-semibold text-muted-foreground tabular-nums"
                                >
                                    {{ nextExam.submitted_parts_count ?? 0 }}/{{
                                        nextExam.total_parts
                                    }}
                                </span>
                            </div>
                        </div>
                        <span
                            class="hidden shrink-0 items-center gap-1 self-center rounded-xl bg-brand px-3.5 py-2 text-xs font-bold text-white sm:inline-flex"
                        >
                            {{ getExamActionLabel(nextExam) }}
                            <ArrowRight class="h-3.5 w-3.5" />
                        </span>
                        <span
                            class="inline-flex shrink-0 items-center gap-1 self-center rounded-xl bg-brand px-3 py-1.5 text-xs font-bold text-white sm:hidden"
                        >
                            {{
                                (nextExam.submitted_parts_count ?? 0) > 0
                                    ? 'Continue'
                                    : 'Start'
                            }}
                            <ArrowRight class="h-3.5 w-3.5" />
                        </span>
                    </div>
                </button>

                <!-- Search -->
                <div
                    class="activities-mobile-search relative"
                    data-tour="hub-search"
                >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground/50 sm:left-4 sm:h-5 sm:w-5"
                    />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Search exams..."
                        class="min-h-11 w-full rounded-full border border-border/50 bg-card py-2 pr-4 pl-10 text-[16px] outline-none placeholder:text-muted-foreground/50 focus:border-brand/40 focus:ring-2 focus:ring-brand/20 sm:py-3 sm:pl-12"
                    />
                    <button
                        v-if="searchQuery"
                        @click="searchQuery = ''"
                        class="absolute top-1/2 right-3 -translate-y-1/2 rounded-full p-1 text-muted-foreground/60 hover:bg-muted hover:text-foreground sm:right-4"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <!-- Status Filter Pills -->
                <div
                    v-if="statusFilterCounts.all > 0"
                    class="grid grid-cols-2 gap-1.5 sm:inline-flex sm:flex-wrap sm:items-center sm:gap-2"
                    role="group"
                    aria-label="Filter exams by status"
                >
                    <button
                        v-for="opt in statusFilterOptions"
                        :key="opt.key"
                        type="button"
                        :aria-pressed="activeStatus === opt.key"
                        @click="activeStatus = opt.key"
                        class="inline-flex min-h-9 items-center justify-center gap-1.5 rounded-full border px-3 text-xs font-semibold transition-colors sm:justify-start"
                        :class="
                            activeStatus === opt.key
                                ? 'border-foreground bg-foreground text-background'
                                : 'border-border/60 bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                    >
                        <span>{{ opt.label }}</span>
                        <span
                            class="rounded-full px-1.5 py-0.5 text-[11px] tabular-nums"
                            :class="
                                activeStatus === opt.key
                                    ? 'bg-background/20 text-background'
                                    : 'bg-muted text-muted-foreground'
                            "
                        >
                            {{ opt.count }}
                        </span>
                    </button>
                </div>

                <!-- Section Tabs -->
                <div
                    v-if="sectionTabs.length > 1"
                    data-tour="hub-sections"
                    class="no-scrollbar sticky top-0 z-20 -mx-3 flex items-center gap-2 overflow-x-auto border-b border-transparent bg-background/95 px-3 pt-1.5 pb-2 sm:gap-3 sm:pt-2 sm:pb-3 md:-mx-8 md:px-8"
                >
                    <button
                        v-for="sec in sectionTabs"
                        :key="sec.key"
                        @click="activeSection = sec.key"
                        class="dash-btn flex shrink-0 items-center gap-2 border px-4 text-left"
                        :class="
                            activeSection === sec.key
                                ? 'border-transparent bg-brand text-white'
                                : 'border-border/50 bg-card text-muted-foreground hover:bg-muted'
                        "
                    >
                        <span
                            class="text-sm font-medium"
                            :class="
                                activeSection === sec.key
                                    ? 'text-white'
                                    : 'text-muted-foreground'
                            "
                            >{{ sec.label }}</span
                        >
                        <span
                            class="flex h-6 min-w-6 items-center justify-center rounded-full px-2 text-[13px] font-semibold"
                            :class="
                                activeSection === sec.key
                                    ? 'bg-white/20 text-white'
                                    : 'bg-muted/50 text-muted-foreground'
                            "
                            >{{ sec.count }}</span
                        >
                    </button>
                </div>

                <template v-if="filteredExamsBySeason.length > 0">
                    <Motion
                        v-for="(seasonGroup, sIdx) in filteredExamsBySeason"
                        :key="sIdx"
                        :initial="{ opacity: 0, y: 30 }"
                        :animate="{ opacity: 1, y: 0 }"
                        :transition="{
                            duration: 0.8,
                            easing: [0.16, 1, 0.3, 1],
                            delay: sIdx * 0.08,
                        }"
                        class="space-y-3 sm:space-y-5"
                    >
                        <div
                            class="mb-0.5 flex items-center gap-2 sm:mb-1 sm:gap-3"
                        >
                            <div class="flex items-center gap-2">
                                <Calendar
                                    class="h-4 w-4 text-primary sm:h-5 sm:w-5"
                                />
                                <h2
                                    class="dash-title text-[15px] text-foreground sm:text-[20px]"
                                >
                                    {{ seasonGroup.seasonName }}
                                </h2>
                            </div>
                            <div
                                class="h-px flex-1 bg-gradient-to-r from-border/60 to-transparent"
                            />
                            <span
                                class="text-xs font-medium text-muted-foreground tabular-nums"
                                >{{ seasonGroup.exams.length }}
                                {{
                                    seasonGroup.exams.length === 1
                                        ? 'exam'
                                        : 'exams'
                                }}</span
                            >
                        </div>
                        <div
                            class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 sm:gap-4 xl:grid-cols-3"
                        >
                            <Motion
                                v-for="(exam, eIdx) in seasonGroup.exams"
                                :id="`exam-card-${exam.id}`"
                                :key="exam.id"
                                :initial="{ opacity: 0, y: 20 }"
                                :animate="{ opacity: 1, y: 0 }"
                                :transition="{
                                    duration: 0.5,
                                    easing: [0.16, 1, 0.3, 1],
                                    delay: eIdx * 0.05,
                                }"
                                class="exam-card flex min-h-[6.25rem] min-w-0 flex-col justify-between rounded-xl border border-l-[3px] bg-card p-3 transition-colors duration-200 sm:min-h-[7.5rem] sm:rounded-[1.25rem] sm:p-5"
                                :class="[
                                    isCardInteractive(exam)
                                        ? 'cursor-pointer hover:bg-muted/30'
                                        : 'cursor-default',
                                    getCardStatusClass(exam),
                                    highlightedExamId === exam.id
                                        ? 'outline-2 outline-offset-2 outline-brand'
                                        : '',
                                ]"
                                :data-accent="getCardAccent(exam)"
                                @click="openExam(exam)"
                            >
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="flex-1">
                                        <div
                                            class="mb-2 flex items-center justify-between gap-2"
                                        >
                                            <div
                                                class="flex min-w-0 items-center gap-2 text-xs"
                                            >
                                                <span
                                                    class="inline-flex shrink-0 items-center gap-1.5 font-semibold"
                                                    :class="
                                                        getStatusBadgeInfo(exam)
                                                            .color
                                                    "
                                                >
                                                    <span
                                                        class="h-1.5 w-1.5 rounded-full"
                                                        :class="
                                                            getStatusBadgeInfo(
                                                                exam,
                                                            ).dot
                                                        "
                                                    ></span>
                                                    {{
                                                        getStatusBadgeInfo(exam)
                                                            .label
                                                    }}
                                                </span>
                                                <span
                                                    v-if="exam.section_name"
                                                    aria-hidden="true"
                                                    class="text-muted-foreground/40"
                                                    >·</span
                                                >
                                                <span
                                                    v-if="exam.section_name"
                                                    class="truncate text-[11px] font-medium text-muted-foreground"
                                                >
                                                    {{ exam.section_name }}
                                                </span>
                                            </div>
                                            <span
                                                v-if="canReviewResults(exam)"
                                                class="shrink-0 text-xs font-semibold text-emerald-700 tabular-nums dark:text-emerald-400"
                                            >
                                                {{ examScoreLabel(exam) }}
                                            </span>
                                        </div>
                                        <div class="flex-1 space-y-1.5">
                                            <h2
                                                class="line-clamp-2 text-[16px] leading-tight font-semibold tracking-tight text-foreground sm:text-[17px]"
                                            >
                                                {{ exam.title }}
                                            </h2>

                                            <!-- Which version of the exam this
                                             student was handed. Populated once
                                             they open the exam. -->
                                            <div
                                                v-if="exam.set?.title"
                                                class="flex items-center gap-1.5"
                                            >
                                                <span
                                                    class="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground"
                                                >
                                                    <Layers
                                                        class="h-3 w-3 text-muted-foreground/70"
                                                    />
                                                    {{ exam.set.title }}
                                                </span>
                                            </div>
                                            <p
                                                class="line-clamp-2 text-[14px] leading-relaxed text-muted-foreground sm:text-[15px]"
                                            >
                                                {{ exam.description }}
                                            </p>
                                            <div
                                                v-if="
                                                    exam.total_parts &&
                                                    exam.total_parts > 0
                                                "
                                                class="space-y-1.5 pt-1.5"
                                            >
                                                <div
                                                    class="flex items-center justify-between text-[11px] font-semibold"
                                                >
                                                    <span
                                                        :class="
                                                            (exam.submitted_parts_count ??
                                                                0) > 0
                                                                ? 'text-emerald-700 dark:text-emerald-400'
                                                                : 'text-muted-foreground'
                                                        "
                                                        >{{
                                                            exam.submitted_parts_count ??
                                                            0
                                                        }}/{{
                                                            exam.total_parts
                                                        }}
                                                        parts</span
                                                    >
                                                    <span
                                                        v-if="
                                                            (exam.submitted_parts_count ??
                                                                0) >=
                                                            (exam.total_parts ??
                                                                0)
                                                        "
                                                        class="text-emerald-700 dark:text-emerald-400"
                                                        >Completed</span
                                                    >
                                                    <span
                                                        v-else-if="
                                                            hasSubmitted(exam)
                                                        "
                                                        class="text-emerald-700 dark:text-emerald-400"
                                                        >Submitted</span
                                                    >
                                                    <span
                                                        v-else-if="
                                                            exam.has_ended ||
                                                            exam.status ===
                                                                'closed'
                                                        "
                                                        class="text-muted-foreground"
                                                        >Not attempted</span
                                                    >
                                                    <span
                                                        v-else-if="
                                                            isUpcoming(exam)
                                                        "
                                                        class="text-amber-600"
                                                        >Not started</span
                                                    >
                                                    <span
                                                        v-else
                                                        class="text-muted-foreground tabular-nums"
                                                        >{{
                                                            Math.round(
                                                                getProgressPercent(
                                                                    exam,
                                                                ),
                                                            )
                                                        }}%</span
                                                    >
                                                </div>
                                                <div
                                                    class="flex gap-1"
                                                    aria-hidden="true"
                                                >
                                                    <span
                                                        v-for="(
                                                            done, pIdx
                                                        ) in getPartSegments(
                                                            exam,
                                                        )"
                                                        :key="pIdx"
                                                        class="h-1.5 flex-1 rounded-full transition-colors"
                                                        :class="
                                                            done
                                                                ? 'bg-emerald-500'
                                                                : exam.is_locked
                                                                  ? 'bg-muted'
                                                                  : 'bg-brand/15'
                                                        "
                                                    ></span>
                                                </div>
                                            </div>
                                            <div
                                                class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-1.5 text-[11px] text-muted-foreground"
                                            >
                                                <span
                                                    class="inline-flex items-center gap-1"
                                                >
                                                    <Clock class="h-3 w-3" />
                                                    {{ exam.duration_minutes }}
                                                    min
                                                </span>
                                                <span
                                                    class="inline-flex min-w-0 items-center gap-1"
                                                >
                                                    <Timer
                                                        class="h-3 w-3 shrink-0"
                                                        :class="
                                                            getExamTimeInfo(
                                                                exam,
                                                            ).color
                                                        "
                                                    />
                                                    <span
                                                        class="truncate font-semibold"
                                                        :class="
                                                            getExamTimeInfo(
                                                                exam,
                                                            ).color
                                                        "
                                                        >{{
                                                            getExamTimeInfo(
                                                                exam,
                                                            ).label
                                                        }}</span
                                                    >
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <ArrowRight
                                        v-if="isCardInteractive(exam)"
                                        class="h-5 w-5 shrink-0 text-muted-foreground/50 sm:hidden"
                                    />
                                    <Lock
                                        v-else-if="
                                            isAwaitingClose(exam) ||
                                            isUpcoming(exam)
                                        "
                                        class="h-4 w-4 shrink-0 text-muted-foreground/50 sm:hidden"
                                    />
                                </div>
                                <div
                                    v-if="
                                        canReviewResults(exam) ||
                                        isAwaitingClose(exam) ||
                                        isUpcoming(exam) ||
                                        canStart(exam)
                                    "
                                    class="mt-auto pt-3"
                                >
                                    <button
                                        v-if="canReviewResults(exam)"
                                        type="button"
                                        class="flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-brand px-3 text-[13px] font-semibold text-white transition-colors hover:bg-brand/90"
                                        @click.stop="openReview(exam)"
                                    >
                                        Review results
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        v-else-if="isAwaitingClose(exam)"
                                        type="button"
                                        disabled
                                        class="flex h-9 w-full cursor-not-allowed items-center justify-center gap-1.5 rounded-lg bg-muted/30 text-[13px] font-medium text-muted-foreground"
                                        @click.stop
                                    >
                                        <Lock class="h-3.5 w-3.5" /> Results
                                        locked
                                    </button>
                                    <!-- Scheduled but not open yet: no way in until starts_at. -->
                                    <button
                                        v-else-if="!canStart(exam)"
                                        type="button"
                                        disabled
                                        :title="
                                            exam.starts_at_iso
                                                ? `This exam opens on ${formatScheduleDate(exam.starts_at_iso)}.`
                                                : 'This exam is not accepting answers right now.'
                                        "
                                        class="flex h-9 w-full cursor-not-allowed items-center justify-center gap-1.5 rounded-lg bg-muted/30 text-[13px] font-medium text-muted-foreground"
                                        @click.stop
                                    >
                                        <Lock class="h-3.5 w-3.5" />
                                        {{
                                            exam.starts_at_iso
                                                ? `Opens ${formatScheduleDate(exam.starts_at_iso)}`
                                                : 'Not yet open'
                                        }}
                                    </button>
                                    <a
                                        v-else-if="exam.url"
                                        :href="exam.url"
                                        target="_blank"
                                        rel="noopener"
                                        class="flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-brand px-3 text-[13px] font-semibold text-white transition-colors hover:bg-brand/90"
                                        @click.stop
                                        >{{ getExamActionLabel(exam) }}
                                        <ArrowRight class="h-3.5 w-3.5"
                                    /></a>
                                    <Link
                                        v-else
                                        :href="
                                            examsShow(
                                                String(exam.uuid ?? exam.id),
                                            ).url
                                        "
                                        class="flex h-9 w-full items-center justify-center gap-1.5 rounded-lg bg-brand px-3 text-[13px] font-semibold text-white transition-colors hover:bg-brand/90"
                                        @click.stop
                                        >{{ getExamActionLabel(exam) }}
                                        <ArrowRight class="h-3.5 w-3.5"
                                    /></Link>
                                </div>
                            </Motion>
                        </div>
                    </Motion>
                    <div v-if="hasMoreExams" class="flex justify-center py-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="min-w-44 rounded-xl"
                            :disabled="isLoadingMoreExams"
                            @click="loadMoreExams"
                            >{{
                                isLoadingMoreExams
                                    ? 'Loading…'
                                    : 'Load more exams'
                            }}</Button
                        >
                    </div>
                </template>
                <div v-else class="surface-card border-dashed pb-6">
                    <MascotEmptyState
                        mascot="activities"
                        title="No activities here yet"
                        description="There’s nothing to show for this search or filter right now. Try a different filter — new exams and games will pop up here when they go live."
                    />
                    <div
                        v-if="hasActiveExamFilters"
                        class="-mt-2 flex justify-center"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-10 rounded-full px-4 text-xs font-semibold"
                            @click="clearExamFilters"
                        >
                            Clear filters
                        </Button>
                    </div>
                </div>
            </div>

            <!-- Assignments tab -->
            <div v-if="activeTab === 'assignments'">
                <AssignmentsTab :assignments="assignments" />
            </div>
        </div>

        <OnboardingTour
            tour-id="activities-hub"
            :steps="activitiesTourSteps"
            :can-start="!showReviewModal && !showScoresDrawer"
            :start-delay="900"
        />
    </AppLayout>

    <!-- Exam Review Modal (reused) -->
    <ResponsiveModal
        :open="showReviewModal"
        custom-header
        content-class="exam-review-modal flex flex-col overflow-hidden sm:max-h-[85vh] sm:max-w-[1000px]"
        @close="showReviewModal = false"
    >
        <template #header>
            <div class="flex items-center justify-between gap-4">
                <div class="min-w-0 space-y-0.5">
                    <span class="text-xs font-medium text-primary"
                        >Your Results</span
                    >
                    <DialogTitle class="text-lg font-bold text-foreground">{{
                        selectedExamForReview?.title
                    }}</DialogTitle>
                    <DialogDescription class="text-xs text-muted-foreground"
                        >Your answers, the correct answer, and
                        feedback.</DialogDescription
                    >
                </div>
                <div class="flex shrink-0 items-center gap-3">
                    <div v-if="!isLoadingReview" class="text-right">
                        <p
                            class="text-[10px] font-bold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Score
                        </p>
                        <p
                            class="text-xl leading-none font-black text-foreground tabular-nums"
                        >
                            {{ formatPoints(reviewSummary.score)
                            }}<span
                                class="text-xs font-semibold text-muted-foreground"
                                >/{{
                                    formatPoints(reviewSummary.possible)
                                }}</span
                            >
                        </p>
                        <p
                            class="text-[10px] font-bold text-emerald-700 tabular-nums dark:text-emerald-400"
                        >
                            {{ reviewSummary.percent }}%
                        </p>
                    </div>
                    <div
                        v-else
                        class="h-9 w-14 animate-pulse rounded-md bg-muted"
                        aria-hidden="true"
                    />
                </div>
            </div>
        </template>

        <div
            v-if="
                selectedExamForReview && selectedExamForReview.parts.length > 1
            "
            class="flex flex-wrap items-center gap-1.5 border-b border-border/50 bg-muted/5 px-6 py-2.5"
        >
            <button
                v-for="part in selectedExamForReview.parts"
                :key="part.id"
                @click="selectedPartId = part.id"
                class="flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-[11px] font-medium transition-all"
                :class="
                    selectedPartId === part.id
                        ? 'bg-primary text-primary-foreground shadow-sm'
                        : 'bg-muted/30 text-muted-foreground hover:bg-muted/50 hover:text-foreground'
                "
            >
                <span>{{ part.title }}</span>
                <span
                    v-if="getSubmissionForPart(selectedExamForReview, part.id)"
                    class="h-1.5 w-1.5 rounded-full bg-[#4D9375]"
                />
            </button>
        </div>

        <div
            ref="scrollRef"
            @scroll="showScrollbar"
            data-lenis-prevent
            class="custom-scrollbar min-h-0 sm:flex-1 sm:overflow-y-auto sm:overscroll-contain"
        >
            <div
                v-if="isLoadingReview"
                class="flex min-h-64 flex-col items-center justify-center gap-3 p-8 text-center"
            >
                <Timer class="h-7 w-7 animate-pulse text-primary" />
                <p class="text-sm font-medium text-muted-foreground">
                    Loading your review…
                </p>
            </div>
            <div v-else-if="selectedExamForReview" class="space-y-8 p-4 sm:p-6">
                <!-- Result summary -->
                <div v-if="answersRevealed" class="space-y-3">
                    <div class="grid grid-cols-3 gap-2">
                        <div
                            class="rounded-xl border border-emerald-500/20 bg-emerald-500/[0.06] px-3 py-2.5"
                        >
                            <p
                                class="text-[10px] font-bold tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
                            >
                                Correct
                            </p>
                            <p
                                class="text-lg leading-tight font-black text-emerald-700 tabular-nums dark:text-emerald-400"
                            >
                                {{ reviewSummary.correct }}
                            </p>
                        </div>
                        <div
                            class="rounded-xl border border-amber-500/20 bg-amber-500/[0.06] px-3 py-2.5"
                        >
                            <p
                                class="text-[10px] font-bold tracking-wide text-amber-700 uppercase dark:text-amber-400"
                            >
                                Incorrect
                            </p>
                            <p
                                class="text-lg leading-tight font-black text-amber-700 tabular-nums dark:text-amber-400"
                            >
                                {{ reviewSummary.incorrect }}
                            </p>
                        </div>
                        <div
                            class="rounded-xl border border-border/60 bg-muted/20 px-3 py-2.5"
                        >
                            <p
                                class="text-[10px] font-bold tracking-wide text-muted-foreground uppercase"
                            >
                                Unanswered
                            </p>
                            <p
                                class="text-lg leading-tight font-black text-foreground tabular-nums"
                            >
                                {{ reviewSummary.unanswered }}
                            </p>
                        </div>
                    </div>

                    <div
                        class="no-scrollbar flex items-center gap-1.5 overflow-x-auto"
                        role="group"
                        aria-label="Filter reviewed questions"
                    >
                        <button
                            v-for="option in reviewFilterOptions"
                            :key="option.value"
                            type="button"
                            :aria-pressed="reviewFilter === option.value"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-[11px] font-semibold transition-colors"
                            :class="
                                reviewFilter === option.value
                                    ? 'bg-foreground text-background'
                                    : 'bg-muted/40 text-muted-foreground hover:bg-muted hover:text-foreground'
                            "
                            @click="reviewFilter = option.value"
                        >
                            {{ option.label }}
                            <span
                                class="rounded px-1 text-[10px] tabular-nums"
                                :class="
                                    reviewFilter === option.value
                                        ? 'bg-background/20'
                                        : 'bg-background/60 text-muted-foreground'
                                "
                            >
                                {{ reviewFilterCount(option.value) }}
                            </span>
                        </button>
                    </div>
                </div>

                <Motion
                    v-for="part in selectedExamForReview.parts"
                    :key="part.id"
                    v-show="selectedPartId === part.id"
                    :initial="{ opacity: 0, y: 10 }"
                    :animate="{ opacity: 1, y: 0 }"
                    :transition="{ duration: 0.4, easing: [0.16, 1, 0.3, 1] }"
                    class="space-y-4"
                >
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-semibold text-foreground">
                            {{ part.title }}
                        </h3>
                        <span
                            v-if="
                                getSubmissionForPart(
                                    selectedExamForReview,
                                    part.id,
                                )
                            "
                            class="rounded-lg bg-muted/50 px-3 py-1 text-[11px] font-semibold text-foreground tabular-nums"
                            >Score:
                            {{
                                getSubmissionForPart(
                                    selectedExamForReview,
                                    part.id,
                                )?.score
                            }}
                            /
                            {{
                                part.questions?.reduce(
                                    (acc, q) => acc + (parseInt(q.points) || 1),
                                    0,
                                )
                            }}</span
                        >
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <Motion
                            v-for="(
                                { question, qIndex, answered, correct }, fIndex
                            ) in filteredReviewRows(part)"
                            :key="qIndex"
                            v-show="
                                !isMobile || fIndex === selectedQuestionIndex
                            "
                            :initial="{ opacity: 0, y: 15 }"
                            :animate="{ opacity: 1, y: 0 }"
                            :transition="{
                                duration: 0.4,
                                delay: fIndex * 0.05,
                                easing: [0.16, 1, 0.3, 1],
                            }"
                            class="question-card relative overflow-hidden rounded-xl border p-5 transition-all"
                            :class="
                                !answersRevealed
                                    ? 'border-border/50 bg-card/40'
                                    : !answered
                                      ? 'border-border/60 bg-muted/20'
                                      : correct
                                        ? 'border-[#4D9375]/30 bg-[#4D9375]/[0.02]'
                                        : 'border-[#CB7676]/30 bg-[#CB7676]/[0.02]'
                            "
                        >
                            <div class="question-reveal-content space-y-3">
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="text-[11px] font-medium text-muted-foreground"
                                            >#{{ qIndex + 1 }}</span
                                        ><span
                                            class="rounded-md bg-muted/50 px-2 py-0.5 text-[10px] font-medium text-muted-foreground"
                                            >{{
                                                question.type.replace('_', ' ')
                                            }}</span
                                        >
                                    </div>
                                    <div
                                        class="flex items-center gap-1.5 text-[11px] font-medium"
                                    >
                                        <template v-if="answersRevealed">
                                            <CheckCircle2
                                                v-if="answered && correct"
                                                class="h-3.5 w-3.5 text-[#4D9375]"
                                            /><CircleDashed
                                                v-else-if="!answered"
                                                class="h-3.5 w-3.5 text-muted-foreground"
                                            /><CheckCircle2
                                                v-else-if="
                                                    question.type === 'essay'
                                                "
                                                class="h-3.5 w-3.5 text-muted-foreground"
                                            /><XCircle
                                                v-else
                                                class="h-3.5 w-3.5 text-[#CB7676]"
                                            />
                                            <span
                                                :class="
                                                    !answered ||
                                                    question.type === 'essay'
                                                        ? 'text-muted-foreground'
                                                        : correct
                                                          ? 'text-[#4D9375]'
                                                          : 'text-[#CB7676]'
                                                "
                                                >{{
                                                    question.type === 'essay'
                                                        ? answered
                                                            ? 'Reviewed'
                                                            : 'Unanswered'
                                                        : !answered
                                                          ? 'Unanswered'
                                                          : correct
                                                            ? 'Correct'
                                                            : 'Incorrect'
                                                }}</span
                                            >
                                        </template>
                                        <template v-else
                                            ><CheckCircle2
                                                class="h-3.5 w-3.5 text-muted-foreground/40"
                                            /><span
                                                class="text-muted-foreground/60"
                                                >Submitted</span
                                            ></template
                                        >
                                    </div>
                                </div>
                                <p
                                    class="text-sm leading-relaxed font-medium text-foreground"
                                >
                                    {{ question.text }}
                                </p>
                                <img
                                    v-if="question.image_url"
                                    :src="question.image_url"
                                    :alt="`Question ${qIndex + 1} image`"
                                    class="max-h-64 w-full rounded-lg border border-border/40 bg-background object-contain"
                                />
                                <div
                                    v-if="
                                        question.type === 'multiple_choice' ||
                                        question.type === 'true_false'
                                    "
                                    class="space-y-1.5"
                                >
                                    <div
                                        v-for="(
                                            option, oIndex
                                        ) in question.options"
                                        :key="oIndex"
                                        class="flex items-center justify-between rounded-lg border p-2.5 text-sm transition-all"
                                        :class="
                                            !answersRevealed
                                                ? parseInt(
                                                      getAnswerForQuestion(
                                                          getSubmissionForPart(
                                                              selectedExamForReview,
                                                              part.id,
                                                          )?.answers,
                                                          qIndex + 1,
                                                      ),
                                                  ) === oIndex
                                                    ? 'border-border/60 bg-muted/40'
                                                    : 'border-border/40 bg-muted/10 opacity-50'
                                                : option.is_correct
                                                  ? 'border-[#4D9375]/50 bg-[#4D9375]/10'
                                                  : parseInt(
                                                          getAnswerForQuestion(
                                                              getSubmissionForPart(
                                                                  selectedExamForReview,
                                                                  part.id,
                                                              )?.answers,
                                                              qIndex + 1,
                                                          ),
                                                      ) === oIndex
                                                    ? 'border-[#CB7676]/50 bg-[#CB7676]/10'
                                                    : 'border-border/50 bg-muted/20 opacity-60'
                                        "
                                    >
                                        <span class="text-sm">{{
                                            option.text
                                        }}</span
                                        ><span
                                            v-if="
                                                parseInt(
                                                    getAnswerForQuestion(
                                                        getSubmissionForPart(
                                                            selectedExamForReview,
                                                            part.id,
                                                        )?.answers,
                                                        qIndex + 1,
                                                    ),
                                                ) === oIndex
                                            "
                                            class="ml-2 rounded-md bg-foreground/10 px-2 py-0.5 text-[10px] font-semibold text-foreground"
                                            >Your answer</span
                                        >
                                    </div>
                                </div>
                                <div
                                    v-else-if="
                                        question.type === 'identification'
                                    "
                                    class="space-y-2"
                                >
                                    <div
                                        class="rounded-lg border border-border/50 bg-muted/20 p-3"
                                    >
                                        <span
                                            class="text-[10px] font-medium text-muted-foreground"
                                            >Your answer</span
                                        >
                                        <p
                                            class="mt-1 text-sm font-semibold"
                                            :class="
                                                answersRevealed &&
                                                isAnswerCorrect(
                                                    question,
                                                    getAnswerForQuestion(
                                                        getSubmissionForPart(
                                                            selectedExamForReview,
                                                            part.id,
                                                        )?.answers,
                                                        qIndex + 1,
                                                    ),
                                                )
                                                    ? 'text-[#4D9375]'
                                                    : 'text-foreground'
                                            "
                                        >
                                            {{
                                                getAnswerForQuestion(
                                                    getSubmissionForPart(
                                                        selectedExamForReview,
                                                        part.id,
                                                    )?.answers,
                                                    qIndex + 1,
                                                ) || 'No answer'
                                            }}
                                        </p>
                                    </div>
                                    <div
                                        v-if="
                                            answersRevealed &&
                                            question.correct_answer
                                        "
                                        class="rounded-lg border border-[#4D9375]/30 bg-[#4D9375]/5 p-3"
                                    >
                                        <span
                                            class="text-[10px] font-medium text-[#4D9375]"
                                            >Correct answer</span
                                        >
                                        <p
                                            class="mt-1 text-sm font-semibold text-[#4D9375]"
                                        >
                                            {{ question.correct_answer }}
                                        </p>
                                    </div>
                                </div>
                                <div
                                    v-else-if="question.type === 'enumeration'"
                                    class="space-y-2"
                                >
                                    <div
                                        class="rounded-lg border border-border/50 bg-muted/20 p-3"
                                    >
                                        <span
                                            class="text-[10px] font-medium text-muted-foreground"
                                            >Your answers</span
                                        >
                                        <ul class="mt-1 space-y-1">
                                            <li
                                                v-for="(
                                                    value, valueIndex
                                                ) in submittedAnswerList(
                                                    part,
                                                    qIndex,
                                                )"
                                                :key="valueIndex"
                                                class="text-sm font-medium text-foreground"
                                            >
                                                {{ valueIndex + 1 }}.
                                                {{
                                                    submittedAnswerLabel(value)
                                                }}
                                            </li>
                                            <li
                                                v-if="
                                                    submittedAnswerList(
                                                        part,
                                                        qIndex,
                                                    ).length === 0
                                                "
                                                class="text-sm text-muted-foreground"
                                            >
                                                No answer
                                            </li>
                                        </ul>
                                    </div>
                                    <div
                                        v-if="answersRevealed"
                                        class="rounded-lg border border-[#4D9375]/30 bg-[#4D9375]/5 p-3"
                                    >
                                        <span
                                            class="text-[10px] font-medium text-[#4D9375]"
                                            >Accepted answers</span
                                        >
                                        <ul class="mt-1 space-y-0.5">
                                            <li
                                                v-for="item in question.enumeration_items"
                                                :key="item.answer"
                                                class="text-sm text-[#4D9375]"
                                            >
                                                {{ item.answer }}
                                                <span
                                                    class="text-[10px] text-muted-foreground"
                                                    >{{ item.points }} pts</span
                                                >
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                                <div
                                    v-else-if="question.type === 'matching'"
                                    class="space-y-2"
                                >
                                    <div
                                        v-for="(
                                            item, itemIndex
                                        ) in question.matching_items"
                                        :key="itemIndex"
                                        class="rounded-lg border border-border/50 bg-muted/20 p-3"
                                    >
                                        <div
                                            class="flex items-start justify-between gap-3"
                                        >
                                            <span
                                                class="text-sm font-medium text-foreground"
                                                >{{ item.prompt }}</span
                                            >
                                            <span
                                                class="max-w-[55%] text-right text-sm text-muted-foreground"
                                                >{{
                                                    submittedAnswerLabel(
                                                        submittedAnswerList(
                                                            part,
                                                            qIndex,
                                                        )[item.index],
                                                    )
                                                }}</span
                                            >
                                        </div>
                                        <p
                                            v-if="
                                                answersRevealed && item.answer
                                            "
                                            class="mt-1 text-[11px] text-[#4D9375]"
                                        >
                                            Correct: {{ item.answer }}
                                        </p>
                                    </div>
                                </div>
                                <div
                                    v-else-if="
                                        question.type === 'fill_in_blanks'
                                    "
                                    class="space-y-2"
                                >
                                    <div
                                        v-for="(
                                            blank, blankIndex
                                        ) in question.blanks"
                                        :key="blankIndex"
                                        class="rounded-lg border border-border/50 bg-muted/20 p-3"
                                    >
                                        <span
                                            class="text-[10px] font-medium text-muted-foreground"
                                            >Blank {{ blankIndex + 1 }}</span
                                        >
                                        <p
                                            class="mt-1 text-sm font-semibold text-foreground"
                                        >
                                            {{
                                                submittedAnswerLabel(
                                                    submittedAnswerList(
                                                        part,
                                                        qIndex,
                                                    )[blankIndex],
                                                )
                                            }}
                                        </p>
                                        <p
                                            v-if="
                                                answersRevealed && blank.answer
                                            "
                                            class="mt-1 text-[11px] text-[#4D9375]"
                                        >
                                            Correct: {{ blank.answer }}
                                            <span
                                                v-if="
                                                    (
                                                        blank.accepted_answers ??
                                                        []
                                                    ).length > 0
                                                "
                                                class="text-muted-foreground"
                                            >
                                                (also accepted:
                                                {{
                                                    (
                                                        blank.accepted_answers ??
                                                        []
                                                    ).join(', ')
                                                }})
                                            </span>
                                        </p>
                                    </div>
                                </div>
                                <div
                                    v-else-if="question.type === 'sequencing'"
                                    class="space-y-1.5"
                                >
                                    <div
                                        v-for="(
                                            stepIndex, position
                                        ) in submittedAnswerList(part, qIndex)"
                                        :key="position"
                                        class="rounded-lg border border-border/50 bg-muted/20 p-2.5 text-xs"
                                    >
                                        <span
                                            class="font-medium text-foreground"
                                            >{{ position + 1 }}.
                                            {{
                                                sequenceReviewText(
                                                    question,
                                                    stepIndex,
                                                )
                                            }}</span
                                        >
                                    </div>
                                    <div
                                        v-if="
                                            submittedAnswerList(part, qIndex)
                                                .length === 0
                                        "
                                        class="text-sm text-muted-foreground"
                                    >
                                        No answer
                                    </div>
                                    <div
                                        v-if="answersRevealed"
                                        class="rounded-lg border border-[#4D9375]/30 bg-[#4D9375]/5 p-3"
                                    >
                                        <span
                                            class="text-[10px] font-medium text-[#4D9375]"
                                            >Correct order</span
                                        >
                                        <ol class="mt-1 space-y-0.5">
                                            <li
                                                v-for="(
                                                    item, orderIndex
                                                ) in orderedSequenceItems(
                                                    question,
                                                )"
                                                :key="item.index"
                                                class="text-sm text-[#4D9375]"
                                            >
                                                {{ orderIndex + 1 }}.
                                                {{ item.text }}
                                            </li>
                                        </ol>
                                    </div>
                                </div>
                                <div
                                    v-else-if="question.type === 'essay'"
                                    class="space-y-3"
                                >
                                    <div
                                        class="rounded-lg border border-border/50 bg-muted/20 p-3"
                                    >
                                        <span
                                            class="text-[10px] font-medium text-muted-foreground"
                                            >Your response</span
                                        >
                                        <p
                                            data-lenis-prevent
                                            @wheel.stop
                                            class="custom-scrollbar mt-1 text-sm leading-relaxed whitespace-pre-wrap text-foreground sm:max-h-52 sm:overflow-y-auto"
                                        >
                                            {{
                                                getAnswerForQuestion(
                                                    getSubmissionForPart(
                                                        selectedExamForReview,
                                                        part.id,
                                                    )?.answers,
                                                    qIndex + 1,
                                                ) || 'No response submitted'
                                            }}
                                        </p>
                                    </div>
                                    <div
                                        v-if="
                                            getAnswerObjectForQuestion(
                                                getSubmissionForPart(
                                                    selectedExamForReview,
                                                    part.id,
                                                )?.answers,
                                                qIndex + 1,
                                            )?.ai_score !== undefined
                                        "
                                        class="rounded-lg border border-primary/20 bg-primary/5 p-3"
                                    >
                                        <div
                                            class="flex items-center justify-between gap-2"
                                        >
                                            <div
                                                class="flex items-center gap-1.5"
                                            >
                                                <Zap
                                                    class="h-3.5 w-3.5 text-primary"
                                                /><span
                                                    class="text-[11px] font-medium text-primary"
                                                    >AI Feedback</span
                                                >
                                            </div>
                                            <span
                                                class="rounded-md bg-primary/10 px-2 py-0.5 text-[11px] font-semibold text-primary tabular-nums"
                                                >Score:
                                                {{
                                                    getAnswerObjectForQuestion(
                                                        getSubmissionForPart(
                                                            selectedExamForReview,
                                                            part.id,
                                                        )?.answers,
                                                        qIndex + 1,
                                                    )?.ai_score
                                                }}
                                                / {{ question.points }}</span
                                            >
                                        </div>
                                        <p
                                            v-if="
                                                getAnswerObjectForQuestion(
                                                    getSubmissionForPart(
                                                        selectedExamForReview,
                                                        part.id,
                                                    )?.answers,
                                                    qIndex + 1,
                                                )?.ai_feedback
                                            "
                                            data-lenis-prevent
                                            @wheel.stop
                                            class="custom-scrollbar mt-2 text-sm leading-relaxed text-foreground/80 sm:max-h-52 sm:overflow-y-auto"
                                        >
                                            {{
                                                getAnswerObjectForQuestion(
                                                    getSubmissionForPart(
                                                        selectedExamForReview,
                                                        part.id,
                                                    )?.answers,
                                                    qIndex + 1,
                                                )?.ai_feedback
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </Motion>
                    </div>
                </Motion>

                <div
                    v-if="selectedPartQuestions.length === 0"
                    class="rounded-2xl border border-dashed border-border/60 bg-muted/10 p-8 text-center"
                >
                    <p class="text-sm font-semibold text-foreground">
                        No questions match this filter
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Nothing to review here — try another filter.
                    </p>
                    <button
                        type="button"
                        class="mt-3 rounded-lg bg-foreground px-3.5 py-2 text-xs font-semibold text-background"
                        @click="reviewFilter = 'all'"
                    >
                        Show all questions
                    </button>
                </div>
            </div>
        </div>

        <template #footer>
            <Button
                variant="secondary"
                @click="showReviewModal = false"
                class="w-full rounded-lg px-4 py-2 text-xs font-medium sm:w-auto"
                >Close</Button
            >
            <div
                v-if="isMobile && selectedPartQuestions.length > 1"
                class="flex w-full items-center justify-between gap-2"
            >
                <button
                    @click="goToPrevQuestion"
                    :disabled="!canGoToPrevQuestion"
                    class="flex items-center gap-1.5 rounded-lg border border-border/40 px-3 py-2 text-[11px] font-bold text-muted-foreground transition-all enabled:hover:border-primary/40 enabled:hover:text-primary disabled:opacity-30"
                >
                    <ChevronLeft class="h-3.5 w-3.5" /> Prev
                </button>
                <span
                    class="text-[11px] font-black tracking-widest text-muted-foreground/60 uppercase"
                    >{{ selectedQuestionIndex + 1 }} /
                    {{ selectedPartQuestions.length }}</span
                >
                <button
                    @click="goToNextQuestion"
                    :disabled="!canGoToNextQuestion"
                    class="flex items-center gap-1.5 rounded-lg border border-border/40 px-3 py-2 text-[11px] font-bold text-muted-foreground transition-all enabled:hover:border-primary/40 enabled:hover:text-primary disabled:opacity-30"
                >
                    Next <ChevronRight class="h-3.5 w-3.5" />
                </button>
            </div>
            <div
                v-if="
                    !isMobile &&
                    selectedExamForReview &&
                    selectedExamForReview.parts.length > 1
                "
                class="flex items-center gap-2"
            >
                <button
                    v-if="
                        selectedExamForReview.parts.findIndex(
                            (p) => p.id === selectedPartId,
                        ) > 0
                    "
                    @click="
                        selectedPartId =
                            selectedExamForReview.parts[
                                selectedExamForReview.parts.findIndex(
                                    (p) => p.id === selectedPartId,
                                ) - 1
                            ].id
                    "
                    class="rounded-lg border border-border/50 bg-muted/30 px-4 py-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-primary/10 hover:text-primary"
                >
                    Previous
                </button>
                <button
                    v-if="
                        selectedExamForReview.parts.findIndex(
                            (p) => p.id === selectedPartId,
                        ) <
                        selectedExamForReview.parts.length - 1
                    "
                    @click="
                        selectedPartId =
                            selectedExamForReview.parts[
                                selectedExamForReview.parts.findIndex(
                                    (p) => p.id === selectedPartId,
                                ) + 1
                            ].id
                    "
                    class="rounded-lg bg-primary px-5 py-2 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                >
                    Next
                </button>
            </div>
        </template>
    </ResponsiveModal>

    <!-- Activity Record drawer — complete breakdown of activities, terms, scores, and missed tasks -->
    <ActivityRecordSheet
        :open="showScoresDrawer"
        :groups="(activityScores as any) ?? []"
        @update:open="showScoresDrawer = $event"
        @review="handleReviewFromRecord"
        @open-exam="handleOpenExamFromRecord"
    />
</template>

<style scoped>
@reference "../../../css/app.css";
.custom-scrollbar {
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--color-primary) 30%, transparent)
        transparent;
    scroll-behavior: smooth;
}
.custom-scrollbar::-webkit-scrollbar {
    width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: color-mix(in srgb, var(--color-primary) 15%, transparent);
    border-radius: 12px;
    border: 1px solid transparent;
    background-clip: padding-box;
    transition: background-color 0.6s ease;
}
.custom-scrollbar.scrolling::-webkit-scrollbar-thumb,
.custom-scrollbar:hover::-webkit-scrollbar-thumb,
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: color-mix(in srgb, var(--color-primary) 35%, transparent);
}
.custom-scrollbar.scrolling::-webkit-scrollbar-thumb:active,
.custom-scrollbar::-webkit-scrollbar-thumb:active {
    background: color-mix(in srgb, var(--color-primary) 55%, transparent);
}
.custom-scrollbar::-webkit-scrollbar-button {
    display: none;
}
.overscroll-contain {
    overscroll-behavior: contain;
}
.question-card:hover .question-reveal-overlay {
    opacity: 0 !important;
}
.question-card:hover .question-reveal-content {
    filter: none !important;
}
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
</style>
