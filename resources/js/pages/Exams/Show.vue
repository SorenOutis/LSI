<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { Motion } from '@motionone/vue';
import axios from 'axios';
import gsap from 'gsap';
import {
    Calendar,
    Clock,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
    ChevronDown,
    Check,
    CheckCircle2,
    FileText,
    ArrowRight,
    Layers,
    ListChecks,
    Lock,
    Flag,
    Zap,
    AlertCircle,
    Trophy,
    Grid3x3,
    X,
    Maximize,
    HelpCircle,
} from 'lucide-vue-next';
import { onMounted, onUnmounted, ref, computed, reactive, watch } from 'vue';

import FoxCompanion from '@/components/FoxCompanion.vue';
import PageSkeleton from '@/components/PageSkeleton.vue';

import { useMdBreakpoint } from '@/composables/useBreakpoint';
import { useLoader } from '@/composables/useLoader';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';

const { isVisible: isLoaderVisible } = useLoader();

// Drives which question layout mounts below (see the MOBILE / DESKTOP
// question blocks). Mirrors Tailwind's `md:` breakpoint exactly (the same
// boundary the old `block md:hidden` / `hidden md:grid` CSS toggle used),
// seeded synchronously so there's no first-paint flash.
const { isMdUp } = useMdBreakpoint();
const isBooted = ref(false);

type AnswerValue = string | number | Array<string | number> | null;

interface Question {
    text: string;
    type: string;
    type_label?: string;
    type_description?: string | null;
    image_url?: string | null;
    enumeration_items?: { points: number }[] | null;
    enumeration_answer_count?: number | null;
    blanks?: { index: number; points: number }[] | null;
    sequence_items?:
        | { id: string; index?: number; text: string; points: number }[]
        | null;
    matching_items?: { index: number; prompt: string; points: number }[] | null;
    matching_options?: { value: string; text: string }[] | null;
    // The answer key is stripped server-side while an exam is in progress and
    // is only present once the exam is closed (review mode). Never rely on it
    // here — this screen is used for *taking* the exam.
    options: { text: string; is_correct?: boolean }[] | null;
    correct_answer?: string | null;
    points: number;
}

interface ExamPart {
    id: number;
    title: string;
    instructions: string | null;
    type: string;
    questions: Question[] | null;
    points: number;
}

interface Exam {
    id: number;
    uuid?: string;
    title: string;
    description: string;
    exam_date: string;
    starts_at_iso?: string | null;
    ends_at_iso?: string | null;
    is_open_now?: boolean;
    is_upcoming?: boolean;
    has_ended?: boolean;
    duration_minutes: number;
    status: string;
    parts: ExamPart[];
    // The set of the exam this student was handed. Exams can ship as several
    // interchangeable sets; students only ever see the one they were given.
    set?: { id: number; title: string } | null;
    term?: string | null;
    section_name?: string | null;
}

interface ExamSubmissionSummary {
    status: string;
    score: number;
}

interface ExamXpAward {
    completion_xp: number;
    accuracy_xp: number;
    on_time_xp: number;
    total_xp: number;
    accuracy_percentage: number | null;
    accuracy_pending: boolean;
}

interface ExamAnswerDraft {
    answers: Array<{
        question_number: number;
        answer: AnswerValue;
    }>;
    saved_at: string | null;
}

interface ExamAnswersSavedEvent {
    exam_id: number;
    exam_part_id: number;
    question_numbers: number[];
    answered_count: number;
    saved_at: string;
}

const props = defineProps<{
    exam: Exam;
    submissions: Record<number, ExamSubmissionSummary>;
    submittedPartId?: number | null;
    // Server-anchored deadlines (ISO strings) for parts the student has started
    // but not yet submitted, keyed by part id. Used to resume the countdown
    // after a reload instead of resetting to a fresh `duration_minutes`.
    partDeadlines?: Record<number, string>;
    // Durable server drafts, keyed by part id. localStorage remains a fallback,
    // but these drafts survive a cleared cache or a different browser session.
    answerDrafts?: Record<number, ExamAnswerDraft>;
    xpAward?: ExamXpAward | null;
    realtimeChannel: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Activity Hub', href: '/activities' },
    { title: props.exam.title, href: `/exams/${props.exam.id}` },
];

const selectedPart = ref<ExamPart | null>(null);
const examStarted = ref(false);
const container = ref<HTMLElement | null>(null);

// ─── Scheduled window ──────────────────────────────────────────────────────
// The server sends is_open_now / is_upcoming / has_ended. The fallbacks keep
// legacy payloads (and old cached page props) working: a published exam with
// no schedule info stays open as before.
const examOpenNow = computed(
    () =>
        props.exam.is_open_now ??
        (props.exam.status === 'published' &&
            !props.exam.is_upcoming &&
            !props.exam.has_ended),
);
const examUpcoming = computed(() => props.exam.is_upcoming ?? false);
const examHasEnded = computed(
    () => props.exam.has_ended ?? props.exam.status === 'closed',
);
const canTakeExam = computed(() => examOpenNow.value && !examHasEnded.value);
const partsGridClass = computed(() => {
    const count = props.exam.parts.length;
    if (count <= 1) return 'grid-cols-1';
    if (count === 3) return 'grid-cols-1 lg:grid-cols-3';

    return 'grid-cols-1 lg:grid-cols-2';
});
const formatScheduleTime = (iso?: string | null) => {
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

const answers = reactive<Record<number, AnswerValue>>({}); // Store answers by question index
// Track submitted part IDs locally to handle stale server data after redirect
const locallySubmittedPartIds = ref(
    new Set<number>(Object.keys(props.submissions).map(Number)),
);
// Keep a client-side copy because the submit request can complete before an
// Inertia visit refreshes the page props. This prevents a saved part from
// briefly appearing as available again.
const localSubmissions = ref<Record<number, ExamSubmissionSummary>>(
    Object.fromEntries(
        Object.entries(props.submissions).map(([id, submission]) => [
            Number(id),
            { ...submission },
        ]),
    ),
);
const isSubmitting = ref(false);
const isFinalSubmitting = ref(false);
const showSuccessModal = ref(false);
const showXpModal = ref(false);
const xpAward = ref<ExamXpAward | null>(props.xpAward ?? null);
const isCalculatingScore = ref(false);
const isAwaitingTeacherReview = ref(false);
const successModalRef = ref<HTMLElement | null>(null);

const showStartModal = ref(false);
const startModalRef = ref<HTMLElement | null>(null);
const pendingPart = ref<ExamPart | null>(null);
const pendingIndex = ref<number | null>(null);
const isFullscreen = ref(false);
const showFullscreenLockout = ref(false);
const lockoutModalRef = ref<HTMLElement | null>(null);

const partsPendingCount = ref(0);
const displayedScore = ref(0); // For GSAP counter animation
const flaggedQuestions = ref<Set<number>>(new Set());
const partStartTime = ref<number | null>(null);
const estimatedFinishMinutes = ref<number | null>(null);
const lastSavedAt = ref<string | null>(null);
const answerSaveState = ref<'idle' | 'saving' | 'saved' | 'error'>('idle');
const pendingUnlockIndex = ref<number | null>(null);

const typedSequence = ref('');
const SECRET_COMMAND = 'blyat';
const isAdminBypass = ref(false);

const showUnansweredWarning = ref(false);
const unansweredWarningRef = ref<HTMLElement | null>(null);
const hasShownUnansweredWarning = ref(false);
const isTimeoutSubmission = ref(false);
const currentPartHasEssay = ref(false);
const gradingPollTimer = ref<ReturnType<typeof setTimeout> | null>(null);
// Incremented each time the poll is (re)started so a superseded in-flight
// poll can never re-arm itself and create a second parallel loop.
const gradingPollEpoch = ref(0);
// Shown when a part submission fails so the student knows the answers were
// NOT recorded and must retry — previously failures were silent, the part
// looked unanswered and the student re-answered everything.
const submitError = ref<string | null>(null);

const markAnswersSaved = (savedAt: string) => {
    const date = new Date(savedAt);
    lastSavedAt.value = Number.isNaN(date.getTime())
        ? savedAt
        : date.toLocaleTimeString([], {
              hour: '2-digit',
              minute: '2-digit',
              second: '2-digit',
          });

    if (answerSaveState.value !== 'saving') {
        answerSaveState.value = 'saved';
    }
};

// Pusher sends a private acknowledgement after each database commit. No
// answer text is included in the event payload.
useEcho<ExamAnswersSavedEvent>(
    props.realtimeChannel,
    'ExamAnswersSaved',
    (event) => {
        if (
            event.exam_id === props.exam.id &&
            event.exam_part_id === selectedPart.value?.id
        ) {
            markAnswersSaved(event.saved_at);
        }
    },
);

const isAnswerComplete = (answer: AnswerValue | undefined): boolean => {
    if (Array.isArray(answer)) {
        return (
            answer.length > 0 &&
            answer.every(
                (item) =>
                    item !== null &&
                    item !== undefined &&
                    (typeof item === 'number' || item.trim() !== ''),
            )
        );
    }

    return (
        answer !== undefined &&
        answer !== null &&
        (typeof answer !== 'string' || answer.trim() !== '')
    );
};

const unansweredCount = computed(() => {
    if (!selectedPart.value || !selectedPart.value.questions) return 0;

    let count = 0;
    selectedPart.value.questions.forEach((q, index) => {
        const answer = answers[index];
        if (!isAnswerComplete(answer)) {
            count++;
        }
    });
    return count;
});

const answeredCount = computed(() =>
    Math.max(
        (selectedPart.value?.questions?.length ?? 0) - unansweredCount.value,
        0,
    ),
);

const optionLetter = (index: number): string => String.fromCharCode(65 + index);

const essayWordCount = (qIndex: number): number => {
    const trimmed = textAnswer(qIndex).trim();
    return trimmed === '' ? 0 : trimmed.split(/\s+/).length;
};

const jumpToFirstUnanswered = (): void => {
    const questions = selectedPart.value?.questions ?? [];
    const idx = questions.findIndex((_, i) => !isAnswerComplete(answers[i]));
    if (idx === -1) return;

    mobileQuestionIndex.value = idx;
    visibleQuestionIndex.value = idx;
    showMobileProgress.value = false;
    scrollToQuestion(idx);
};

const totalQuestions = computed(() =>
    props.exam.parts.reduce((sum, p) => sum + (p.questions?.length ?? 0), 0),
);

const visibleQuestionIndex = ref(0);
const progressBoxRef = ref<HTMLElement | null>(null);

// ─── MOBILE: Swipe & Bottom Sheet ───────────────────────────
const mobileQuestionIndex = ref(0);
const showMobileProgress = ref(false);

// Reset mobile state when switching to a new part.
watch(selectedPart, () => {
    mobileQuestionIndex.value = 0;
    showMobileProgress.value = false;
});
const touchStartX = ref(0);
const touchEndX = ref(0);

function goToNextQuestion() {
    if (!selectedPart.value?.questions) return;
    const maxIndex = selectedPart.value.questions.length - 1;
    if (mobileQuestionIndex.value < maxIndex) {
        mobileQuestionIndex.value++;
        visibleQuestionIndex.value = mobileQuestionIndex.value;
        scrollToQuestion(mobileQuestionIndex.value);
    }
}

function goToPrevQuestion() {
    if (mobileQuestionIndex.value > 0) {
        mobileQuestionIndex.value--;
        visibleQuestionIndex.value = mobileQuestionIndex.value;
        scrollToQuestion(mobileQuestionIndex.value);
    }
}

function handleTouchStart(e: TouchEvent) {
    const target = e.target as HTMLElement;
    if (['INPUT', 'TEXTAREA'].includes(target.tagName)) return;
    touchStartX.value = e.changedTouches[0].screenX;
}

function handleTouchEnd(e: TouchEvent) {
    if (touchStartX.value === 0) return;
    touchEndX.value = e.changedTouches[0].screenX;
    const threshold = 50;
    const diff = touchStartX.value - touchEndX.value;
    if (Math.abs(diff) > threshold) {
        if (diff > 0) goToNextQuestion();
        else goToPrevQuestion();
    }
    touchStartX.value = 0;
}

const submitFromSheet = () => {
    showMobileProgress.value = false;
    submitPart();
};

// ─── LIVE TIMER LOGIC ───────────────────────────────────────
const timeLeftSeconds = ref(props.exam.duration_minutes * 60);
const timerInterval = ref<ReturnType<typeof setInterval> | null>(null);
const monitorHeartbeatInterval = ref<ReturnType<typeof setInterval> | null>(
    null,
);

const getAnsweredCount = () =>
    Object.values(answers).filter(
        (value) =>
            value !== undefined &&
            value !== null &&
            String(value).trim() !== '',
    ).length;

const sendMonitorProgress = async (
    status:
        | 'starting'
        | 'in_progress'
        | 'submitting'
        | 'finished' = 'in_progress',
) => {
    if (!examStarted.value && status === 'in_progress') {
        return;
    }

    try {
        await axios.post(
            `/exams/${props.exam.uuid ?? props.exam.id}/monitor-progress`,
            {
                status,
                exam_part_id: selectedPart.value?.id ?? null,
                submitted_parts_count: submittedPartsCount.value,
                current_part_answered_count: selectedPart.value
                    ? getAnsweredCount()
                    : 0,
                current_part_total_questions:
                    selectedPart.value?.questions?.length ?? 0,
            },
        );
    } catch {
        // Heartbeat failures should not interrupt the exam flow.
    }
};

const formattedTime = computed(() => {
    const mins = Math.floor(timeLeftSeconds.value / 60);
    const secs = timeLeftSeconds.value % 60;
    return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
});

// Whether this exam actually enforces a time limit. Guards the auto-submit so
// an untimed exam (no duration) never force-submits at 00:00.
const hasTimeLimit = computed(() => (props.exam.duration_minutes ?? 0) > 0);

// Apply an authoritative server deadline (ISO) to the local countdown.
const applyDeadline = (deadlineIso: string) => {
    const ms = new Date(deadlineIso).getTime() - Date.now();
    timeLeftSeconds.value = Math.max(0, Math.floor(ms / 1000));
};

// Sync the per-part countdown with the server clock. The server anchors
// `started_at` once and never resets it, so a page reload resumes the real
// remaining time instead of silently granting a fresh full duration.
const startServerClock = async () => {
    const partId = selectedPart.value?.id;
    if (!partId) return;

    // Instant resume: apply a deadline we already know from the show props so
    // the timer doesn't flash a full duration while the request is in flight.
    const known = props.partDeadlines?.[partId];
    if (known) applyDeadline(known);

    try {
        const { data } = await axios.post(
            `/exams/${props.exam.uuid ?? props.exam.id}/parts/${partId}/start`,
        );
        if (data?.deadline) applyDeadline(data.deadline);
    } catch {
        // Offline / server hiccup — fall back to a local full-duration
        // countdown so the student can keep working. The server stays the
        // source of truth for late-flagging when the part is submitted.
        if (!known) timeLeftSeconds.value = props.exam.duration_minutes * 60;
    }
};

const startTimer = () => {
    // Always (re)establish a clean per-part countdown. The old early-return
    // guard meant the timer never reset between parts, so the client ran one
    // continuous exam-long countdown while the server enforced a per-part
    // limit — the two definitions disagreed.
    if (timerInterval.value) {
        clearInterval(timerInterval.value);
        timerInterval.value = null;
    }
    partStartTime.value = Date.now();
    timerInterval.value = setInterval(() => {
        if (timeLeftSeconds.value > 0) {
            timeLeftSeconds.value--;
            calculatePace();
        } else {
            stopTimer();
            if (
                hasTimeLimit.value &&
                examStarted.value &&
                !isSubmitting.value
            ) {
                isTimeoutSubmission.value = true;
                submitPart(); // Auto-submit on timeout
            }
        }
    }, 1000);
};

const calculatePace = () => {
    if (!partStartTime.value || !selectedPart.value) return;

    const completedCount = answeredCount.value;
    if (completedCount === 0) {
        estimatedFinishMinutes.value = props.exam.duration_minutes;
        return;
    }

    const elapsedSeconds = (Date.now() - partStartTime.value) / 1000;
    const avgSecondsPerQuestion = elapsedSeconds / completedCount;

    // Estimate based on ALL questions in the exam, not just the current part

    const remainingQuestionsInPart =
        (selectedPart.value.questions?.length ?? 0) - completedCount;

    if (remainingQuestionsInPart > 0) {
        estimatedFinishMinutes.value = Math.ceil(
            (remainingQuestionsInPart * avgSecondsPerQuestion) / 60,
        );
    } else {
        estimatedFinishMinutes.value = 0;
    }
};

const overallProgress = computed(() => {
    if (props.exam.parts.length === 0) return 0;
    return (submittedPartsCount.value / props.exam.parts.length) * 100;
});

const partProgress = computed(() => {
    if (!selectedPart.value || !selectedPart.value.questions?.length) return 0;
    return (answeredCount.value / selectedPart.value.questions.length) * 100;
});

const stopTimer = () => {
    if (timerInterval.value) {
        clearInterval(timerInterval.value);
        timerInterval.value = null;
    }
};

// ─── CONFETTI CELEBRATION ──────────────────────────────────
// Creates a burst of confetti particles when all questions are answered
const burstConfetti = () => {
    const colors = [
        'var(--color-primary)',
        '#4D9375', // [#4D9375]
        '#E0AF68', // [#E0AF68]
        '#9D7CD8', // violet-400
        '#CB7676', // pink-400
        'var(--color-brand)',
        '#4D9375', // [#4D9375]
        'var(--color-brand)',
    ];

    const container = progressBoxRef.value;
    if (!container) return;

    const rect = container.getBoundingClientRect();
    const centerX = rect.left + rect.width / 2;
    const centerY = rect.top + rect.height / 2;

    // Create 50 confetti pieces
    for (let i = 0; i < 50; i++) {
        const el = document.createElement('div');
        const size = 6 + Math.random() * 6;
        const color = colors[Math.floor(Math.random() * colors.length)];
        const isCircle = Math.random() > 0.5;

        el.style.cssText = `
      position: fixed;
      z-index: 9999;
      pointer-events: none;
      width: ${isCircle ? size : size * 0.6}px;
      height: ${size}px;
      background: ${color};
      border-radius: ${isCircle ? '50%' : '2px'};
      left: ${centerX}px;
      top: ${centerY}px;
      opacity: 1;
    `;
        document.body.appendChild(el);

        const angle = -Math.PI / 2 + (Math.random() - 0.5) * Math.PI * 1.2;
        const velocity = 300 + Math.random() * 500;
        const vx = Math.cos(angle) * velocity;
        const vy = Math.sin(angle) * velocity;
        const rotation = Math.random() * 720 - 360;
        const gravity = 800;
        const duration = 1.2 + Math.random() * 0.8;

        gsap.to(el, {
            x: vx * 0.5,
            y: vy * 0.5 + 0.5 * gravity * 0.25,
            rotation: rotation,
            opacity: 0,
            scale: 0.3,
            duration: duration,
            ease: 'power2.out',
            onComplete: () => el.remove(),
        });
    }
};

// ─── ALL-ANSWERED CELEBRATION ──────────────────────────────────
// Watches for when all questions are answered and animates the progress box
watch(unansweredCount, (newCount, oldCount) => {
    if (oldCount > 0 && newCount === 0 && progressBoxRef.value) {
        burstConfetti();
        gsap.killTweensOf(progressBoxRef.value);
        gsap.fromTo(
            progressBoxRef.value,
            {
                scale: 1,
                borderColor: 'var(--color-border)',
                boxShadow: '0 0 0px rgba(var(--color-primary), 0)',
            },
            {
                scale: 1.02,
                borderColor: 'var(--color-primary)',
                boxShadow: '0 0 30px var(--color-primary)',
                duration: 1.2,
                ease: 'elastic.out(1, 0.4)',
                yoyo: true,
                repeat: 2,
                clearProps: 'borderColor,boxShadow,transform',
            },
        );

        // Also pulse the progress percentage
        const pctEl = progressBoxRef.value.querySelector('.progress-pct');
        if (pctEl) {
            gsap.fromTo(
                pctEl,
                { scale: 1, color: '' },
                {
                    scale: 1.3,
                    color: 'var(--color-primary)',
                    duration: 0.4,
                    ease: 'power2.out',
                    yoyo: true,
                    repeat: 5,
                },
            );
        }

        // Pulse the submit buttons to encourage submission
        const submitBtns = document.querySelectorAll('.submit-celebration-btn');
        submitBtns.forEach((btn) => {
            gsap.killTweensOf(btn);
            gsap.fromTo(
                btn,
                { scale: 1, boxShadow: '0 0 0px transparent' },
                {
                    scale: 1.05,
                    boxShadow: '0 0 25px var(--color-primary)',
                    duration: 0.8,
                    ease: 'power1.inOut',
                    yoyo: true,
                    repeat: -1,
                },
            );
        });
    }
});

// Stop the submit button pulse when user starts submitting
watch(isSubmitting, (submitting) => {
    if (submitting) {
        document.querySelectorAll('.submit-celebration-btn').forEach((btn) => {
            gsap.killTweensOf(btn);
            gsap.set(btn, { clearProps: 'transform,boxShadow' });
        });
    }
});

// Find the first unanswered question index (for the jump-to-unanswered button)
const firstUnansweredIndex = computed(() => {
    if (!selectedPart.value?.questions) return -1;
    return selectedPart.value.questions.findIndex(
        (_, i) => !isAnswerComplete(answers[i]),
    );
});

// Find the first flagged question index (for the review-flagged button)
const firstFlaggedIndex = computed(() => {
    if (flaggedQuestions.value.size === 0) return -1;
    return Math.min(...Array.from(flaggedQuestions.value));
});

// ─── PROGRESS NAVIGATOR LOGIC ──────────────────────────────────
const getQuestionStatus = (index: number) => {
    if (flaggedQuestions.value.has(index)) return 'flagged';
    return isAnswerComplete(answers[index]) ? 'answered' : 'pending';
};

const toggleFlag = (index: number) => {
    if (flaggedQuestions.value.has(index)) {
        flaggedQuestions.value.delete(index);
    } else {
        flaggedQuestions.value.add(index);
    }
    saveDraft();
};

// ─── AUTO-SAVE LOGIC ───────────────────────────────────────
const DRAFT_KEY_PREFIX = 'exam_draft_';

const getDraftKey = () =>
    `${DRAFT_KEY_PREFIX}${props.exam.id}_${selectedPart.value?.id}`;

const saveDraft = () => {
    if (!selectedPart.value) return;
    const draft = {
        answers: { ...answers },
        flagged: Array.from(flaggedQuestions.value),
        timestamp: Date.now(),
    };
    localStorage.setItem(getDraftKey(), JSON.stringify(draft));

    // Pulse animation for the local safety copy. The visible "saved" time is
    // only updated after the server confirms a durable database write.
    gsap.fromTo(
        '.sync-heartbeat',
        { scale: 1, opacity: 0.5 },
        {
            scale: 1.2,
            opacity: 1,
            duration: 0.3,
            yoyo: true,
            repeat: 1,
            ease: 'power2.out',
        },
    );
};

// Cycle to the next flagged question. If at the last flagged question, wrap to the first.
const jumpToNextFlagged = () => {
    const flagged = Array.from(flaggedQuestions.value).sort((a, b) => a - b);
    if (flagged.length === 0) return;

    // Find the current position among flagged questions, or start from the first
    const currentIdx = flagged.indexOf(visibleQuestionIndex.value);
    const nextIdx =
        currentIdx >= 0 && currentIdx < flagged.length - 1 ? currentIdx + 1 : 0;
    scrollToQuestion(flagged[nextIdx]);
};

const answerFingerprint = (answer: AnswerValue | undefined) =>
    JSON.stringify(answer);
const queuedAnswerFingerprints = new Map<number, string>();
const pendingAnswerChanges = new Map<
    number,
    { question_number: number; answer: AnswerValue }
>();
let answerSaveRequest: Promise<void> | null = null;
let answerSaveRetryTimeout: ReturnType<typeof setTimeout> | null = null;

const loadDraft = () => {
    if (!selectedPart.value) return;

    const serverDraft = props.answerDrafts?.[selectedPart.value.id];
    const serverSavedAt = serverDraft?.saved_at
        ? new Date(serverDraft.saved_at).getTime()
        : 0;

    for (const savedAnswer of serverDraft?.answers ?? []) {
        const questionIndex = Number(savedAnswer.question_number) - 1;
        if (questionIndex < 0) continue;

        answers[questionIndex] = savedAnswer.answer;
        queuedAnswerFingerprints.set(
            questionIndex,
            answerFingerprint(savedAnswer.answer),
        );
    }

    if (serverDraft?.saved_at) {
        markAnswersSaved(serverDraft.saved_at);
    }

    const saved = localStorage.getItem(getDraftKey());
    if (saved) {
        try {
            const draft = JSON.parse(saved) as {
                answers?: Record<number, AnswerValue>;
                flagged?: number[];
                timestamp?: number;
            };
            const localSavedAt = Number(draft.timestamp ?? 0);
            const isRecent = Date.now() - localSavedAt < 2 * 60 * 60 * 1000;

            if (isRecent) {
                // Server data is authoritative unless the local safety copy was
                // written later (for example, while the network was offline).
                if (!serverSavedAt || localSavedAt > serverSavedAt) {
                    Object.assign(answers, draft.answers ?? {});
                }
                flaggedQuestions.value = new Set(draft.flagged ?? []);
            }
        } catch (error) {
            console.error('Failed to load draft', error);
        }
    }

    // Remaining time is intentionally NOT restored from either draft. The
    // server-anchored deadline remains authoritative across reloads.
};

const clearDraft = () => {
    localStorage.removeItem(getDraftKey());
};

const collectChangedAnswers = () => {
    if (!selectedPart.value || !examStarted.value) return;

    for (const [rawIndex, answer] of Object.entries(answers)) {
        const questionIndex = Number(rawIndex);
        const fingerprint = answerFingerprint(answer);
        if (queuedAnswerFingerprints.get(questionIndex) === fingerprint) {
            continue;
        }

        queuedAnswerFingerprints.set(questionIndex, fingerprint);
        pendingAnswerChanges.set(questionIndex, {
            question_number: questionIndex + 1,
            answer,
        });
    }
};

const persistQueuedAnswers = (): Promise<void> => {
    if (answerSaveRequest) return answerSaveRequest;
    if (!selectedPart.value || pendingAnswerChanges.size === 0) {
        return Promise.resolve();
    }

    const partId = selectedPart.value.id;
    const batch = Array.from(pendingAnswerChanges.values());
    pendingAnswerChanges.clear();
    answerSaveState.value = 'saving';

    answerSaveRequest = (async () => {
        try {
            const { data } = await axios.put(
                `/exams/${props.exam.uuid ?? props.exam.id}/parts/${partId}/answers`,
                { answers: batch },
                { timeout: 10_000 },
            );

            if (data?.saved_at) {
                markAnswersSaved(data.saved_at);
            }
            answerSaveState.value = 'saved';
        } catch {
            // Keep the newest value for each question queued. The local draft
            // remains an immediate fallback while a transient outage recovers.
            for (const changedAnswer of batch) {
                const questionIndex = changedAnswer.question_number - 1;
                if (!pendingAnswerChanges.has(questionIndex)) {
                    pendingAnswerChanges.set(questionIndex, changedAnswer);
                }
            }
            answerSaveState.value = 'error';

            if (!answerSaveRetryTimeout) {
                answerSaveRetryTimeout = setTimeout(() => {
                    answerSaveRetryTimeout = null;
                    void persistQueuedAnswers();
                }, 3000);
            }
        }
    })().finally(() => {
        answerSaveRequest = null;

        if (
            pendingAnswerChanges.size > 0 &&
            answerSaveState.value !== 'error'
        ) {
            void persistQueuedAnswers();
        }
    });

    return answerSaveRequest;
};

const flushAnswerAutosave = async () => {
    if (saveDraftTimeout) {
        clearTimeout(saveDraftTimeout);
        saveDraftTimeout = null;
    }
    if (answerSaveRetryTimeout) {
        clearTimeout(answerSaveRetryTimeout);
        answerSaveRetryTimeout = null;
    }

    saveDraft();
    collectChangedAnswers();

    // A successful request may immediately start a second batch that arrived
    // while it was in flight. Wait until both the active request and queue are
    // empty so final submission cannot race the last autosave.
    while (answerSaveRequest || pendingAnswerChanges.size > 0) {
        const request = answerSaveRequest ?? persistQueuedAnswers();
        await request;

        if (answerSaveState.value === 'error') {
            break;
        }
    }
};

// ─── AUTO-SAVE ON ANSWER CHANGE ─────────────────────────────
let saveDraftTimeout: ReturnType<typeof setTimeout> | null = null;
watch(
    answers,
    () => {
        if (!selectedPart.value || !examStarted.value) return;

        // Queue changes immediately, then batch the database write after the
        // student pauses briefly. Requests are serialized to prevent an older
        // response from overwriting a newer answer.
        collectChangedAnswers();

        if (saveDraftTimeout) {
            clearTimeout(saveDraftTimeout);
        }
        saveDraftTimeout = setTimeout(() => {
            saveDraftTimeout = null;
            saveDraft();
            void persistQueuedAnswers();
        }, 500);
    },
    { deep: true },
);

// ─── INTEGRITY & ANTI-CHEATING ───────────────────────────────
const integrityWarnings = ref(0);
const showIntegrityAlert = ref(false);

const handleVisibilityChange = () => {
    if (
        (document.visibilityState === 'hidden' || !document.hasFocus()) &&
        examStarted.value
    ) {
        saveDraft();
        collectChangedAnswers();
        void persistQueuedAnswers();
    }

    if (isAdminBypass.value) return;

    if (
        (document.visibilityState === 'hidden' || !document.hasFocus()) &&
        examStarted.value
    ) {
        integrityWarnings.value++;
        showIntegrityAlert.value = true;

        // --- NEW: Trigger full lockout on Alt+Tab/Focus Loss ---
        showFullscreenLockout.value = true;

        // Stop the keyboard lock if it was active (re-entered on resume)
        if ('keyboard' in navigator && (navigator as any).keyboard.unlock) {
            (navigator as any).keyboard.unlock();
        }

        // Animate lockout modal
        setTimeout(() => {
            if (lockoutModalRef.value) {
                gsap.fromTo(
                    lockoutModalRef.value,
                    { opacity: 0, scale: 0.9, y: 50 },
                    {
                        opacity: 1,
                        scale: 1,
                        y: 0,
                        duration: 0.8,
                        ease: 'elastic.out(1, 0.7)',
                    },
                );
            }
        }, 10);

        // Auto-close alert after 5 seconds
        setTimeout(() => {
            showIntegrityAlert.value = false;
        }, 5000);
    }
};

const preventCheatingActions = (e: Event) => {
    if (examStarted.value) {
        e.preventDefault();
        return false;
    }
};

const submittedPartsCount = computed(
    () => Object.keys(localSubmissions.value).length,
);

const allPartsSubmitted = computed(
    () =>
        submittedPartsCount.value === props.exam.parts.length &&
        props.exam.parts.length > 0,
);

// Trigger unlock animation setup when progress changes
watch(submittedPartsCount, (newCount, oldCount) => {
    if (newCount > oldCount) {
        // Queue the next index for animation once we return to the list view
        pendingUnlockIndex.value = newCount;
    }
});

const totalScore = computed(() =>
    Object.values(localSubmissions.value).reduce(
        (sum, s) => sum + (Number(s.score) || 0),
        0,
    ),
);

const isExamPendingReview = computed(() =>
    Object.values(localSubmissions.value).some(
        (s) => s.status === 'pending_review',
    ),
);

const totalPossiblePoints = computed(() =>
    props.exam.parts.reduce(
        (sum, p) =>
            sum +
            (p.questions?.reduce(
                (qSum, q) => qSum + getQuestionMaxPoints(q, p.points ?? 1),
                0,
            ) ?? 0),
        0,
    ),
);

const remainingPartsCount = computed(
    () => props.exam.parts.length - submittedPartsCount.value,
);

const nextPartId = computed(() => {
    // The next part is the first one that hasn't been submitted and isn't locked
    const nextPart = props.exam.parts.find(
        (part, index) => !isPartSubmitted(part.id) && !isPartLocked(index),
    );
    return nextPart ? nextPart.id : null;
});

/** The part the primary "continue" action should open. */
const nextPart = computed(
    () => props.exam.parts.find((part) => part.id === nextPartId.value) ?? null,
);

const nextPartIndex = computed(() =>
    nextPart.value ? props.exam.parts.indexOf(nextPart.value) : -1,
);

const selectedPartIndex = computed(() => {
    const part = selectedPart.value;

    return part ? props.exam.parts.findIndex((p) => p.id === part.id) : -1;
});

const isPartSubmitted = (partId: number) => {
    return (
        locallySubmittedPartIds.value.has(partId) ||
        !!localSubmissions.value[partId]
    );
};

watch(
    () => props.submissions,
    (submissions) => {
        Object.entries(submissions).forEach(([id, submission]) => {
            const partId = Number(id);
            localSubmissions.value[partId] = { ...submission };
            locallySubmittedPartIds.value.add(partId);
        });
    },
    { deep: true },
);

const isPartLocked = (index: number) => {
    // Outside the schedule window the whole exam is locked, so every part
    // shows as unavailable rather than letting a student open the start modal
    // just to be rejected by the server.
    if (!canTakeExam.value) return true;
    if (index === 0) return false;
    const previousPart = props.exam.parts[index - 1];
    return !isPartSubmitted(previousPart.id);
};

const formatType = (type: string) => type.replace(/_/g, ' ');

const getQuestionTypeLabel = (question: Question) =>
    question.type_label ?? formatType(question.type);

const getQuestionMaxPoints = (question: Question, fallback = 1): number => {
    // The serializer grades every per-item type from the answer key, so its
    // computed total is authoritative for enumeration banks, blanks and
    // sequencing as well.
    if (typeof question.points === 'number' && question.points > 0) {
        return question.points;
    }

    if (question.type === 'enumeration') {
        const items = [...(question.enumeration_items ?? [])].sort(
            (a, b) => (b.points ?? 0) - (a.points ?? 0),
        );
        const slots = Math.min(
            items.length,
            question.enumeration_answer_count ?? items.length,
        );

        return items
            .slice(0, slots)
            .reduce((sum, item) => sum + (item.points ?? 0), 0);
    }

    if (question.type === 'matching') {
        return (question.matching_items ?? []).reduce(
            (sum, item) => sum + (item.points ?? 0),
            0,
        );
    }

    if (question.type === 'fill_in_blanks') {
        return (question.blanks ?? []).reduce(
            (sum, blank) => sum + (blank.points ?? 0),
            0,
        );
    }

    if (question.type === 'sequencing') {
        return (question.sequence_items ?? []).reduce(
            (sum, item) => sum + (item.points ?? 0),
            0,
        );
    }

    return question.points ?? fallback;
};

const getQuestionTypes = (part: ExamPart) => [
    ...new Set(part.questions?.map(getQuestionTypeLabel) ?? []),
];

/** Question types that are not already named in the part title. */
const partTypeSummary = (part: ExamPart): string[] => {
    const title = partTitleDisplay(part, 0).toLowerCase();

    return getQuestionTypes(part).filter(
        (type) => !title.includes(type.toLowerCase()),
    );
};

const partMaxPoints = (part: ExamPart): number => {
    return (
        part.questions?.reduce(
            (sum, q) => sum + getQuestionMaxPoints(q, part.points ?? 1),
            0,
        ) ?? 0
    );
};

const partTitleDisplay = (part: ExamPart, index: number): string => {
    if (!part.title || part.title.trim() === '') {
        return `Part ${index + 1}`;
    }
    return part.title;
};

const formatDateTime = (dateStr: string) => {
    if (!dateStr) return '';
    const date = new Date(dateStr);
    if (Number.isNaN(date.getTime())) return dateStr;
    return date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const selectPart = (part: ExamPart, index: number) => {
    // Prevent selecting if the exam is outside its window, part is already
    // submitted, or part is locked.
    if (!canTakeExam.value || isPartSubmitted(part.id) || isPartLocked(index)) {
        return;
    }

    pendingPart.value = part;
    pendingIndex.value = index;
    showStartModal.value = true;

    // Animate start confirmation modal
    setTimeout(() => {
        if (startModalRef.value) {
            gsap.fromTo(
                startModalRef.value,
                { opacity: 0, scale: 0.85, y: 30 },
                { opacity: 1, scale: 1, y: 0, duration: 0.6, ease: 'back.out' },
            );
        }
    }, 10);
};

const confirmStart = async () => {
    if (!pendingPart.value) return;

    try {
        await Promise.race([
            reEnterFullscreen(),
            new Promise((resolve) => setTimeout(resolve, 600)),
        ]);
    } catch (err) {
        console.warn('Fullscreen request failed:', err);
    }

    selectedPart.value = pendingPart.value;
    showStartModal.value = false;
    startPart();
};

const reEnterFullscreen = async () => {
    const element = document.documentElement;
    try {
        if (element.requestFullscreen) {
            await element.requestFullscreen();
        } else if ((element as any).webkitRequestFullscreen) {
            await (element as any).webkitRequestFullscreen();
        } else if ((element as any).msRequestFullscreen) {
            await (element as any).msRequestFullscreen();
        }

        // Try to lock keyboard if supported (Chromium only, requires user gesture)
        if ('keyboard' in navigator && (navigator as any).keyboard.lock) {
            await (navigator as any).keyboard.lock([
                'Escape',
                'F11',
                'Tab',
                'MetaLeft',
                'MetaRight',
                'AltLeft',
                'AltRight',
            ]);
        }

        isFullscreen.value = true;
        showFullscreenLockout.value = false;
    } catch (err) {
        console.warn('Fullscreen/Keyboard lock failed:', err);
    }
};

const handleFullscreenChange = () => {
    isFullscreen.value = !!document.fullscreenElement;

    // If they exit full screen while the exam is in progress
    if (!isFullscreen.value && isExamInProgress.value && !isAdminBypass.value) {
        showFullscreenLockout.value = true;
        integrityWarnings.value++;
        showIntegrityAlert.value = true;

        // Stop the keyboard lock if it was active
        if ('keyboard' in navigator && (navigator as any).keyboard.unlock) {
            (navigator as any).keyboard.unlock();
        }

        // Animate lockout modal
        setTimeout(() => {
            if (lockoutModalRef.value) {
                gsap.fromTo(
                    lockoutModalRef.value,
                    { opacity: 0, scale: 0.9, y: 50 },
                    {
                        opacity: 1,
                        scale: 1,
                        y: 0,
                        duration: 0.8,
                        ease: 'elastic.out(1, 0.7)',
                    },
                );
            }
        }, 10);

        setTimeout(() => {
            showIntegrityAlert.value = false;
        }, 5000);
    }
};

const handleBeforeUnload = (e: BeforeUnloadEvent) => {
    // Only guard while a part is actually open. The lobby is safe to leave:
    // submitted parts are saved and the exam can be resumed from the hub.
    const isExamInProgress = selectedPart.value !== null;
    if (isExamInProgress && !isSubmitting.value) {
        e.preventDefault();
        e.returnValue =
            'Assessment Protocol Active: You have not completed all parts of the exam. Exiting now will compromise your submission. Are you sure?';
        return e.returnValue;
    }
};

const textAnswer = (questionIndex: number): string => {
    const answer = answers[questionIndex];

    return typeof answer === 'string' || typeof answer === 'number'
        ? String(answer)
        : '';
};

const setTextAnswer = (questionIndex: number, event: Event) => {
    answers[questionIndex] = (event.target as HTMLTextAreaElement).value;
};

const getEnumerationAnswer = (
    questionIndex: number,
    itemIndex: number,
): string => {
    const answer = answers[questionIndex];

    return Array.isArray(answer) ? String(answer[itemIndex] ?? '') : '';
};

const setEnumerationAnswer = (
    questionIndex: number,
    itemIndex: number,
    event: Event,
) => {
    const input = event.target as HTMLInputElement;
    const current = Array.isArray(answers[questionIndex])
        ? [...answers[questionIndex]]
        : [];

    current[itemIndex] = input.value;
    answers[questionIndex] = current;
};

const getMatchingAnswer = (
    questionIndex: number,
    itemIndex: number,
): string => {
    const answer = answers[questionIndex];

    return Array.isArray(answer) ? String(answer[itemIndex] ?? '') : '';
};

const setMatchingAnswer = (
    questionIndex: number,
    itemIndex: number,
    event: Event,
) => {
    const select = event.target as HTMLSelectElement;
    const current = Array.isArray(answers[questionIndex])
        ? [...answers[questionIndex]]
        : [];

    current[itemIndex] = select.value;
    answers[questionIndex] = current;
};
// Enumeration questions may carry more accepted answers than the teacher
// wants the student to type. Only the required number of slots is rendered;
// the rest stay hidden in the answer key as an accepted-answer bank.
const enumerationSlots = (question: Question) => {
    const items = question.enumeration_items ?? [];
    const required = question.enumeration_answer_count ?? items.length;

    return items.slice(0, Math.max(0, Math.min(required, items.length)));
};

const getBlankAnswer = (questionIndex: number, blankIndex: number): string => {
    const answer = answers[questionIndex];

    return Array.isArray(answer) ? String(answer[blankIndex] ?? '') : '';
};

const setBlankAnswer = (
    questionIndex: number,
    blankIndex: number,
    event: Event,
) => {
    const input = event.target as HTMLInputElement;
    const current = Array.isArray(answers[questionIndex])
        ? [...answers[questionIndex]]
        : [];

    current[blankIndex] = input.value;
    answers[questionIndex] = current;
};

const getSequenceAnswer = (questionIndex: number): string[] => {
    const answer = answers[questionIndex];

    if (!Array.isArray(answer)) return [];

    return answer.map((value) => String(value)).filter((value) => value !== '');
};

const moveSequenceAnswer = (
    questionIndex: number,
    position: number,
    direction: -1 | 1,
) => {
    const current = getSequenceAnswer(questionIndex);
    const target = position + direction;

    if (target < 0 || target >= current.length) return;

    [current[position], current[target]] = [current[target], current[position]];
    answers[questionIndex] = current;
};

const sequenceItem = (question: Question, stepId: string) =>
    (question.sequence_items ?? []).find((item) => item.id === stepId) ?? null;

// Inline fill-in-the-blank markers become a visible underline in the stem;
// students type each missing word in the labeled inputs below the question.
const formatQuestionText = (question: Question): string =>
    question.type === 'fill_in_blanks'
        ? question.text.replace(/\[blank\]|\{\{blank\}\}|_{3,}/gi, '______')
        : question.text;

const initializeEnumerationAnswers = () => {
    selectedPart.value?.questions?.forEach((question, index) => {
        if (question.type !== 'enumeration') return;

        const itemCount = enumerationSlots(question).length;
        const current = answers[index];
        const values = Array.isArray(current)
            ? current
            : typeof current === 'string' && current.trim() !== ''
              ? [current]
              : [];

        answers[index] = Array.from(
            { length: itemCount },
            (_, itemIndex) => values[itemIndex] ?? '',
        );
    });
};

const initializeMatchingAnswers = () => {
    selectedPart.value?.questions?.forEach((question, index) => {
        if (question.type !== 'matching') return;

        const itemCount = question.matching_items?.length ?? 0;
        const current = answers[index];
        const values = Array.isArray(current)
            ? current
            : typeof current === 'string' && current.trim() !== ''
              ? [current]
              : [];

        answers[index] = Array.from({ length: itemCount }, (_, itemIndex) =>
            String(values[itemIndex] ?? ''),
        );
    });
};

const initializeBlankAnswers = () => {
    selectedPart.value?.questions?.forEach((question, index) => {
        if (question.type !== 'fill_in_blanks') return;

        const blankCount = question.blanks?.length ?? 0;
        const current = answers[index];
        const values = Array.isArray(current)
            ? current
            : typeof current === 'string' && current.trim() !== ''
              ? [current]
              : [];

        answers[index] = Array.from({ length: blankCount }, (_, blankIndex) =>
            String(values[blankIndex] ?? ''),
        );
    });
};

const initializeSequencingAnswers = () => {
    selectedPart.value?.questions?.forEach((question, index) => {
        if (question.type !== 'sequencing') return;

        const items = question.sequence_items ?? [];
        const current = answers[index];
        const isValidPermutation =
            Array.isArray(current) &&
            current.length === items.length &&
            new Set(current.map((value) => String(value))).size ===
                items.length &&
            current.every((value) =>
                items.some((item) => item.id === String(value)),
            );

        // Keep a restored draft order; only seed the shuffled order when the
        // saved answer is missing or no longer a complete permutation.
        if (!isValidPermutation) {
            answers[index] = items.map((item) => item.id);
        }
    });
};

const startPart = () => {
    // Reset state for the new part
    Object.keys(answers).forEach((key) => delete answers[Number(key)]);
    flaggedQuestions.value.clear();
    submitError.value = null;
    estimatedFinishMinutes.value = null;
    lastSavedAt.value = null;
    answerSaveState.value = 'idle';
    queuedAnswerFingerprints.clear();
    pendingAnswerChanges.clear();
    if (answerSaveRetryTimeout) {
        clearTimeout(answerSaveRetryTimeout);
        answerSaveRetryTimeout = null;
    }

    // Halt any countdown left over from a previous part before anchoring this
    // part's clock.
    stopTimer();

    examStarted.value = true;
    loadDraft(); // Load any saved progress
    initializeEnumerationAnswers();
    initializeMatchingAnswers();
    initializeBlankAnswers();
    initializeSequencingAnswers();
    void sendMonitorProgress('starting');

    // Anchor the per-part clock on the server, then run the countdown from the
    // authoritative deadline it returns.
    void startServerClock().finally(() => startTimer());

    setTimeout(() => {
        gsap.fromTo(
            '.question-card',
            {
                opacity: 0,
                y: 35,
                scale: 0.97,
                rotationX: -4,
                transformOrigin: 'center top',
            },
            {
                opacity: 1,
                y: 0,
                scale: 1,
                rotationX: 0,
                duration: 0.5,
                stagger: 0.08,
                ease: 'power3.out',
            },
        );
    }, 10);
};

const handleGlobalKeydown = (e: KeyboardEvent) => {
    const isExamInProgress =
        examStarted.value ||
        (submittedPartsCount.value > 0 && !allPartsSubmitted.value);

    // ─── ADMIN SECRET COMMAND (blyat) ───────────────────────
    // Track keys to detect secret command to exit/enter fullscreen
    if (isExamInProgress) {
        typedSequence.value += e.key.toLowerCase();
        if (typedSequence.value.includes(SECRET_COMMAND)) {
            typedSequence.value = '';
            isAdminBypass.value = !isAdminBypass.value;

            if (isAdminBypass.value) {
                // Admin entering bypass mode: Exit fullscreen
                if (document.exitFullscreen) {
                    document.exitFullscreen();
                }
            } else {
                // Admin exiting bypass mode: Re-enter fullscreen
                reEnterFullscreen();
            }
            return;
        }
        // Keep sequence short to avoid memory bloat
        if (typedSequence.value.length > 20) {
            typedSequence.value = typedSequence.value.slice(-10);
        }
    }

    // ─── ANTI-CHEATING ───────────────────────────────────────
    // If admin bypass is active, don't block anything or trigger alerts
    if (isAdminBypass.value) return;

    /**
     * SECURITY NOTE: Ctrl+Alt+Del is a hardware interrupt handled by the OS kernel.
     * No web browser can intercept or block it for security reasons.
     * Instead, we rely on the Focus Loss/Alt+Tab detection to log such events.
     */

    // Block Alt+Tab, Alt+Esc, Alt+F4, Windows Key (Meta), and generic Ctrl+Alt combos
    if (
        isExamInProgress &&
        (e.altKey || e.metaKey || (e.ctrlKey && e.altKey))
    ) {
        e.preventDefault();
        integrityWarnings.value++;
        showIntegrityAlert.value = true;
        setTimeout(() => {
            showIntegrityAlert.value = false;
        }, 3000);
        return;
    }

    // Block Ctrl+Shift+Esc (Task Manager)
    if (isExamInProgress && e.ctrlKey && e.shiftKey && e.key === 'Escape') {
        e.preventDefault();
        return;
    }

    // Block Windows Key (Meta) specifically
    if (isExamInProgress && e.key === 'Meta') {
        e.preventDefault();
        return;
    }

    // Block Alt key alone during exam
    if (isExamInProgress && e.key === 'Alt') {
        e.preventDefault();
        return;
    }

    // Block Tab key during exam (prevent focus shifting)
    if (isExamInProgress && e.key === 'Tab') {
        e.preventDefault();
        return;
    }

    // Block ESC key during exam to prevent exiting full screen
    if (isExamInProgress && e.key === 'Escape') {
        e.preventDefault();
        return;
    }

    // Block F5 and Ctrl+R during exam
    if (isExamInProgress && (e.key === 'F5' || (e.key === 'r' && e.ctrlKey))) {
        e.preventDefault();
        return;
    }

    if (!examStarted.value || isSubmitting.value) return;

    const activeElem = document.activeElement;
    const isInput =
        activeElem?.tagName === 'INPUT' || activeElem?.tagName === 'TEXTAREA';

    // Numbers 1-9 for picking MCQ options
    if (!isInput && /^[1-9]$/.test(e.key)) {
        // Only one of the mobile carousel / desktop grid question layouts is
        // ever mounted at a time (see the MOBILE/DESKTOP blocks below,
        // gated on isMdUp), so `.question-card` always resolves to real,
        // on-screen cards here. This used to also have to filter by
        // getClientRects().length because BOTH layouts were mounted
        // simultaneously (one merely display:none) — a hidden mobile card
        // could get targeted, silently failing to record the answer. Kept
        // the visibility filter anyway as cheap defense-in-depth.
        const cards = Array.from(
            document.querySelectorAll<HTMLElement>('.question-card'),
        ).filter((card) => card.getClientRects().length > 0);
        const middle = window.innerHeight / 2;

        // Closest card to the vertical center, picked with reduce so TS can
        // narrow the result (a closure-assigned `let` collapses to `never`).
        const bestCard = cards.reduce<{
            card: HTMLElement;
            distance: number;
        } | null>((best, card) => {
            const rect = card.getBoundingClientRect();
            const distance = Math.abs(rect.top + rect.height / 2 - middle);
            if (!best || distance < best.distance) {
                return { card, distance };
            }
            return best;
        }, null);

        if (bestCard) {
            const idMatch = /^q-(\d+)$/.exec(bestCard.card.id);
            if (idMatch) {
                const qIndex = parseInt(idMatch[1], 10);
                const optionIndex = parseInt(e.key, 10) - 1;
                const question = selectedPart.value?.questions?.[qIndex];
                if (
                    question &&
                    (question.type === 'multiple_choice' ||
                        question.type === 'true_false')
                ) {
                    if (
                        question.options &&
                        optionIndex < question.options.length
                    ) {
                        answers[qIndex] = optionIndex;
                    }
                }
            }
        }
    }

    // 'F' for Flagging
    if (!isInput && e.key.toLowerCase() === 'f') {
        // Same reasoning as the number shortcut above.
        const cards = Array.from(
            document.querySelectorAll<HTMLElement>('.question-card'),
        ).filter((card) => card.getClientRects().length > 0);
        const middle = window.innerHeight / 2;

        // Same closest-card selection as the number shortcut above.
        const bestCard = cards.reduce<{
            card: HTMLElement;
            distance: number;
        } | null>((best, card) => {
            const rect = card.getBoundingClientRect();
            const distance = Math.abs(rect.top + rect.height / 2 - middle);
            if (!best || distance < best.distance) {
                return { card, distance };
            }
            return best;
        }, null);

        if (bestCard) {
            const idMatch = /^q-(\d+)$/.exec(bestCard.card.id);
            if (idMatch) {
                toggleFlag(parseInt(idMatch[1], 10));
            }
        }
    }
};

const goBackToList = () => {
    selectedPart.value = null;
    examStarted.value = false;
};

const scrollToQuestion = (index: number) => {
    // Only one of the mobile carousel card (q-mobile-<i>) or the desktop
    // grid card (q-<i>) is ever mounted at a time (gated by isMdUp), so
    // whichever id exists is the one to target. Kept as a two-id lookup
    // (rather than branching on isMdUp here) so this still works
    // correctly across a live breakpoint change mid-scroll.
    const el =
        document.getElementById(`q-${index}`) ??
        document.getElementById(`q-mobile-${index}`) ??
        null;
    if (!el) return;

    // Force reactivity: set to -1 first so clicking an already-highlighted
    // number still triggers a re-render (Vue batches, no visual flash)
    visibleQuestionIndex.value = -1;
    visibleQuestionIndex.value = index;

    // Smooth scroll to the question card
    el.scrollIntoView({ behavior: 'smooth', block: 'start' });

    // Kill any existing GSAP tweens on this element to ensure a clean replay
    gsap.killTweensOf(el);

    // GSAP highlight pulse animation
    // Use individual outline properties instead of the shorthand to avoid
    // stale inline-style interference on repeated clicks
    gsap.fromTo(
        el,
        {
            scale: 1.03,
            outlineWidth: '3px',
            outlineStyle: 'solid',
            outlineColor: 'var(--color-primary)',
            outlineOffset: '2px',
        },
        {
            scale: 1,
            outlineWidth: '3px',
            outlineStyle: 'solid',
            outlineColor: 'transparent',
            outlineOffset: '2px',
            duration: 0.8,
            ease: 'power2.out',
            // Clear leftover inline styles after animation so next click starts clean
            clearProps:
                'outline,outlineWidth,outlineStyle,outlineColor,outlineOffset,transform',
        },
    );
};

const submitPart = async () => {
    if (!selectedPart.value) return;
    // Guard against re-entry while already submitting
    if (isSubmitting.value) return;

    // Smart Review Nudge - using custom modal to prevent fullscreen exit
    // Use computed unansweredCount which dynamically updates
    if (
        unansweredCount.value > 0 &&
        !isSubmitting.value &&
        !hasShownUnansweredWarning.value
    ) {
        showUnansweredWarning.value = true;
        hasShownUnansweredWarning.value = true;

        // Animate the warning modal
        setTimeout(() => {
            if (unansweredWarningRef.value) {
                gsap.fromTo(
                    unansweredWarningRef.value,
                    { opacity: 0, scale: 0.9, y: 20 },
                    {
                        opacity: 1,
                        scale: 1,
                        y: 0,
                        duration: 0.4,
                        ease: 'back.out',
                    },
                );
            }
        }, 10);

        return; // Wait for user interaction with custom modal
    }

    // If the warning modal is already visible, ignore the click
    if (showUnansweredWarning.value) return;

    submitError.value = null;
    isSubmitting.value = true;
    stopTimer(); // Stop countdown during submission to prevent auto-submit race condition
    isTimeoutSubmission.value = false; // Reset timeout flag if we are proceeding with submission
    void sendMonitorProgress('submitting');

    // Flush the latest answer batch before final submission. A failed autosave
    // never blocks the normal submit request; localStorage and the submit
    // payload remain independent safety paths.
    await flushAnswerAutosave();

    // Check if current part has essay
    currentPartHasEssay.value =
        selectedPart.value?.questions?.some((q) => q.type === 'essay') || false;
    isAwaitingTeacherReview.value = false;

    // Build detailed answers with question information
    const detailedAnswers = (selectedPart.value?.questions || []).map(
        (question, index) => ({
            question_number: index + 1,
            question_text: question.text,
            question_type: question.type,
            points: getQuestionMaxPoints(
                question,
                selectedPart.value?.points ?? 1,
            ),
            answer:
                answers[index] !== undefined && answers[index] !== null
                    ? answers[index]
                    : null,
        }),
    );

    router.post(
        `/exams/${props.exam.uuid ?? props.exam.id}/parts/${selectedPart.value.id}/submit`,
        {
            answers: detailedAnswers,
        },
        {
            onSuccess: (page) => {
                const submittedPartId = Number(selectedPart.value?.id);
                submitError.value = null;
                // Invalidate any prefetched/cached copies of the exam lists
                // (the sidebar prefetches /exams and /dashboard with a 30s
                // cache) so returning to either page reflects this submission
                // instead of re-serving the pre-submission snapshot.
                router.flush('/exams');
                router.flush('/dashboard');
                // Only mark the part submitted once the server confirms it —
                // marking it before the request used to leave the UI claiming
                // "submitted" while the server had nothing recorded.
                locallySubmittedPartIds.value.add(submittedPartId);
                localSubmissions.value[submittedPartId] = {
                    status: currentPartHasEssay.value
                        ? 'pending_review'
                        : 'submitted',
                    score: 0,
                };

                Object.entries(page.props.submissions ?? {}).forEach(
                    ([id, submission]) => {
                        localSubmissions.value[Number(id)] = { ...submission };
                        locallySubmittedPartIds.value.add(Number(id));
                    },
                );
                xpAward.value =
                    (page.props.xpAward as ExamXpAward | null) ?? xpAward.value;

                const effectiveCount = Object.keys(
                    localSubmissions.value,
                ).length;
                const freshSubmittedPartId = (page.props.submittedPartId ??
                    props.submittedPartId) as number | null;
                triggerSuccessModal(
                    props.exam.parts.length - effectiveCount,
                    freshSubmittedPartId ?? submittedPartId,
                );
            },
            // A request that dies (network drop, tab killed, server restart)
            // can leave isSubmitting stuck true — Inertia may not fire
            // onFinish for a request that never completes. Reset here so the
            // submit button can never spin forever.
            onError: (errors) => {
                isFinalSubmitting.value = false;
                isSubmitting.value = false;
                // Surface the failure instead of silently resetting: the
                // student must know their answers were NOT recorded, otherwise
                // they re-answer the whole part and lose work on retry.
                const messages = Object.values(errors ?? {}).filter(Boolean);
                submitError.value =
                    messages.length > 0
                        ? String(messages[0])
                        : 'Your answers could not be submitted. Please try again.';
            },
            onFinish: () => {
                isFinalSubmitting.value = false;
                isSubmitting.value = false;
            },
            // Increase timeout for LAN environments where AI might queue
            headers: {
                'X-Inertia-Timeout': '300000', // 5 minutes in milliseconds
            },
        },
    );
};

const closeUnansweredWarning = (proceed: boolean) => {
    if (unansweredWarningRef.value) {
        gsap.to(unansweredWarningRef.value, {
            opacity: 0,
            scale: 0.9,
            y: 20,
            duration: 0.3,
            ease: 'power2.in',
            onComplete: () => {
                showUnansweredWarning.value = false;
                isTimeoutSubmission.value = false;
                if (proceed) {
                    submitPart();
                } else {
                    hasShownUnansweredWarning.value = false; // Reset so it can show again if they click submit again
                }
            },
        });
    } else {
        showUnansweredWarning.value = false;
        isTimeoutSubmission.value = false;
        if (proceed) {
            submitPart();
        } else {
            hasShownUnansweredWarning.value = false; // Reset so it can show again if they click submit again
        }
    }
};

const animateDisplayedScore = (score: number) => {
    gsap.killTweensOf(displayedScore);
    gsap.to(displayedScore, {
        value: score,
        duration: 1.2,
        ease: 'none',
        onUpdate: () => {
            displayedScore.value = Math.floor(displayedScore.value);
        },
        onComplete: () => {
            displayedScore.value = score;
        },
    });
};

const startEssayGradingPoll = (partId: number) => {
    if (gradingPollTimer.value) clearTimeout(gradingPollTimer.value);
    gradingPollTimer.value = null;

    // Self-scheduling timeout (instead of setInterval) so a slow poll can
    // never stack overlapping requests, and we can back off on rate limits.
    const epoch = ++gradingPollEpoch.value;
    let delayMs = 2000;

    const checkStatus = async () => {
        try {
            const { data } = await axios.get(
                `/exams/${props.exam.uuid ?? props.exam.id}/parts/${partId}/status`,
                { timeout: 30_000 },
            );

            // We got a real response — resume the normal cadence in case a
            // previous rate-limit had us backing off.
            delayMs = 2000;

            if (data.xp_award) {
                xpAward.value = data.xp_award as ExamXpAward;
            }

            if (data.status !== 'not_submitted') {
                const submission = localSubmissions.value[partId] ?? {
                    status: 'pending_review',
                    score: 0,
                };
                submission.status = data.status;

                if (data.scored && data.score !== null) {
                    submission.score = Number(data.score);
                    localSubmissions.value[partId] = submission;
                    animateDisplayedScore(Number(totalScore.value) || 0);
                }

                if (data.awaiting_teacher_review) {
                    localSubmissions.value[partId] = submission;
                    isAwaitingTeacherReview.value = true;
                    isCalculatingScore.value = false;
                    return; // Done — the remaining manual essay needs a teacher.
                }

                if (data.scored && data.score !== null) {
                    isAwaitingTeacherReview.value = false;
                    isCalculatingScore.value = false;
                    return; // Done — automatic grading finished.
                }

                if (data.grading_failed) {
                    localSubmissions.value[partId] = submission;
                    isCalculatingScore.value = false;
                    return; // Done — the server flagged the submission.
                }
            }
            // A `not_submitted` response falls through and keeps polling.
        } catch (error) {
            // A 429 means we're polling faster than the middleware allows.
            // Back off instead of hammering: the old code kept firing every
            // 2s, re-triggering the limit and leaving the "Reviewing your
            // essay..." spinner stuck forever.
            if (axios.isAxiosError(error) && error.response?.status === 429) {
                delayMs = Math.min(delayMs * 2, 30_000);
            }
            // Other failures (network blips, worker restarts) keep polling at
            // the current cadence.
        }

        // Don't re-arm if this poll was superseded by a newer start.
        if (epoch === gradingPollEpoch.value) {
            gradingPollTimer.value = setTimeout(checkStatus, delayMs);
        }
    };

    void checkStatus();
};

const triggerSuccessModal = (
    remainingCount?: number,
    newSubmittedPartId?: number | null,
) => {
    const effectiveRemainingCount = remainingCount ?? remainingPartsCount.value;
    const effectiveSubmittedPartId =
        newSubmittedPartId ?? props.submittedPartId;

    hasShownUnansweredWarning.value = false;
    clearDraft();

    // Exit full screen mode only if ALL parts are completed
    if (effectiveRemainingCount === 0) {
        examStarted.value = false;

        if (document.fullscreenElement) {
            if (document.exitFullscreen) {
                document.exitFullscreen();
            } else if ((document as any).webkitExitFullscreen) {
                (document as any).webkitExitFullscreen();
            } else if ((document as any).msExitFullscreen) {
                (document as any).msExitFullscreen();
            }
        }
        isFullscreen.value = false;
        void sendMonitorProgress('finished');
    }

    // Show success modal
    showSuccessModal.value = true;
    partsPendingCount.value = effectiveRemainingCount;
    isFinalSubmitting.value = false;

    // Animate modal
    setTimeout(() => {
        if (successModalRef.value) {
            gsap.fromTo(
                successModalRef.value,
                { opacity: 0, scale: 0.85, y: 30 },
                {
                    opacity: 1,
                    scale: 1,
                    y: 0,
                    duration: 0.6,
                    ease: 'back.out',
                },
            );

            // If all parts are done OR the submitted part has an essay, animate the total score/AI assessment
            const hasEssayInSubmittedPart = currentPartHasEssay.value;

            if (partsPendingCount.value === 0 || hasEssayInSubmittedPart) {
                isCalculatingScore.value = true;
                displayedScore.value = 0;

                if (hasEssayInSubmittedPart && effectiveSubmittedPartId) {
                    startEssayGradingPoll(effectiveSubmittedPartId);
                } else {
                    isCalculatingScore.value = false;
                    animateDisplayedScore(Number(totalScore.value) || 0);
                }

                gsap.fromTo(
                    '.final-score-box',
                    { scale: 0.8, opacity: 0, y: 20 },
                    {
                        scale: 1,
                        opacity: 1,
                        y: 0,
                        duration: 1.2,
                        ease: 'elastic.out(1, 0.5)',
                    },
                );
            }

            // Bounce animation for checkmark
            gsap.fromTo(
                '.success-checkmark',
                { scale: 0, rotate: -180 },
                {
                    scale: 1,
                    rotate: 0,
                    duration: 0.8,
                    delay: 0.2,
                    ease: 'elastic.out(1.2, 0.4)',
                },
            );
        }
    }, 10);
};

const continueFromSuccess = () => {
    if (partsPendingCount.value === 0 && xpAward.value) {
        showSuccessModal.value = false;
        showXpModal.value = true;
        currentPartHasEssay.value = false;
        isAwaitingTeacherReview.value = false;
        return;
    }

    closeSuccessModal();
};

const closeXpModal = () => {
    showXpModal.value = false;
    router.visit('/exams');
};

const closeSuccessModal = () => {
    if (successModalRef.value) {
        gsap.to(successModalRef.value, {
            opacity: 0,
            scale: 0.85,
            y: 30,
            duration: 0.4,
            ease: 'power2.in',
            onComplete: () => {
                showSuccessModal.value = false;
                currentPartHasEssay.value = false;
                isAwaitingTeacherReview.value = false;

                // If all parts are completed, redirect to the exams list
                // Use partsPendingCount (correctly tracks via local submitted IDs) instead of allPartsSubmitted (stale server data)
                if (partsPendingCount.value === 0) {
                    router.visit('/exams');
                    return;
                }

                // Reset and go back to parts list
                Object.keys(answers).forEach(
                    (key) => delete answers[Number(key)],
                );
                goBackToList();

                // If there's a pending unlock, animate it now that we are back in the grid
                if (pendingUnlockIndex.value !== null) {
                    const nextIndex = pendingUnlockIndex.value;
                    pendingUnlockIndex.value = null; // Reset

                    setTimeout(() => {
                        const unlockedCard =
                            document.querySelectorAll('.exam-part-card')[
                                nextIndex
                            ];
                        if (unlockedCard) {
                            gsap.fromTo(
                                unlockedCard,
                                {
                                    x: -20,
                                    scale: 0.95,
                                    filter: 'brightness(0.5)',
                                },
                                {
                                    x: 0,
                                    scale: 1,
                                    filter: 'brightness(1)',
                                    duration: 1.2,
                                    ease: 'elastic.out(1, 0.4)',
                                },
                            );

                            // Animate the lock icon breaking away
                            const lockIcon =
                                unlockedCard.querySelector('.lucide-lock');
                            if (lockIcon) {
                                gsap.to(lockIcon, {
                                    rotate: 30,
                                    scale: 0,
                                    opacity: 0,
                                    duration: 0.6,
                                    delay: 0.1,
                                    onComplete: () => lockIcon.remove(),
                                });
                            }
                        }
                    }, 500); // Give Inertia/Vue a moment to render the grid
                }
            },
        });
    }
};

onMounted(() => {
    window.addEventListener('visibilitychange', handleVisibilityChange);
    window.addEventListener('blur', handleVisibilityChange);
    window.addEventListener('contextmenu', preventCheatingActions);
    window.addEventListener('copy', preventCheatingActions);
    window.addEventListener('paste', preventCheatingActions);
    window.addEventListener('keydown', handleGlobalKeydown);
    window.addEventListener('beforeunload', handleBeforeUnload);
    document.addEventListener('fullscreenchange', handleFullscreenChange);
    document.addEventListener('webkitfullscreenchange', handleFullscreenChange);
    document.addEventListener('mozfullscreenchange', handleFullscreenChange);
    document.addEventListener('MSFullscreenChange', handleFullscreenChange);

    // Sync isBooted with global loader
    if (!isLoaderVisible.value) {
        isBooted.value = true;
    }

    watch(
        isLoaderVisible,
        (visible) => {
            if (!visible) {
                isBooted.value = true;
            }
        },
        { immediate: true },
    );

    // If we landed here after submitting a part (from redirect), show the success modal
    if (props.submittedPartId) {
        currentPartHasEssay.value = Boolean(
            props.exam.parts
                .find((part) => part.id === props.submittedPartId)
                ?.questions?.some((question) => question.type === 'essay'),
        );
        // Pass current computed values explicitly for consistency
        triggerSuccessModal(remainingPartsCount.value, props.submittedPartId);
    }

    monitorHeartbeatInterval.value = setInterval(() => {
        if (isExamInProgress.value) {
            void sendMonitorProgress('in_progress');
        }
    }, 5000);
});

onUnmounted(() => {
    if (examStarted.value && selectedPart.value && !isSubmitting.value) {
        saveDraft();
        collectChangedAnswers();
        void persistQueuedAnswers();
    }

    window.removeEventListener('visibilitychange', handleVisibilityChange);
    window.removeEventListener('blur', handleVisibilityChange);
    window.removeEventListener('contextmenu', preventCheatingActions);
    window.removeEventListener('copy', preventCheatingActions);
    window.removeEventListener('paste', preventCheatingActions);
    window.removeEventListener('keydown', handleGlobalKeydown);
    window.removeEventListener('beforeunload', handleBeforeUnload);
    document.removeEventListener('fullscreenchange', handleFullscreenChange);
    document.removeEventListener(
        'webkitfullscreenchange',
        handleFullscreenChange,
    );
    document.removeEventListener('mozfullscreenchange', handleFullscreenChange);
    document.removeEventListener('MSFullscreenChange', handleFullscreenChange);

    if (monitorHeartbeatInterval.value) {
        clearInterval(monitorHeartbeatInterval.value);
        monitorHeartbeatInterval.value = null;
    }
    if (gradingPollTimer.value) {
        clearTimeout(gradingPollTimer.value);
        gradingPollTimer.value = null;
    }
    if (saveDraftTimeout) {
        clearTimeout(saveDraftTimeout);
        saveDraftTimeout = null;
    }
    if (answerSaveRetryTimeout) {
        clearTimeout(answerSaveRetryTimeout);
        answerSaveRetryTimeout = null;
    }

    // Kill any lingering submit button pulse animations
    document.querySelectorAll('.submit-celebration-btn').forEach((btn) => {
        gsap.killTweensOf(btn);
    });
});
const isExamInProgress = computed(
    () =>
        examStarted.value ||
        (submittedPartsCount.value > 0 && !allPartsSubmitted.value),
);

const hideSidebar = computed(
    () => isExamInProgress.value && !isAdminBypass.value,
);

const scorePercentage = computed(() => {
    if (totalPossiblePoints.value === 0) return 0;
    return (totalScore.value / totalPossiblePoints.value) * 100;
});

const feedbackContent = computed(() => {
    if (scorePercentage.value >= 75) {
        return {
            text: 'Excellence Achieved',
            icon: Trophy,
            color: 'text-primary',
            border: 'border-primary/50',
            bg: 'bg-primary/5',
        };
    }
    return {
        text: 'Keep Pushing Forward',
        icon: Zap,
        color: 'text-[#E0AF68]',
        border: 'border-[#E0AF68]/50',
        bg: 'bg-[#E0AF68]/5',
    };
});
</script>

<template>
    <Head :title="`${exam.title} — Exam`" />

    <AppLayout :breadcrumbs="breadcrumbs" :hide-sidebar="hideSidebar">
        <!-- Skeleton Loading State -->
        <template v-if="!isBooted">
            <div
                class="student-ui mobile-ui-page exam-theme-page exam-system-font relative flex min-h-full flex-col gap-0 overflow-hidden bg-background md:p-8"
            >
                <PageSkeleton
                    :hero="true"
                    :stats="5"
                    :count="0"
                    variant="minimal"
                    wrapperClass="mb-6"
                />
                <div class="mb-4 flex items-center justify-between">
                    <div
                        class="h-6 w-24 animate-pulse rounded bg-primary/10"
                    ></div>
                    <div
                        class="h-6 w-28 animate-pulse rounded bg-primary/10"
                    ></div>
                </div>
                <div class="grid grid-cols-1 gap-3">
                    <div
                        v-for="i in 3"
                        :key="i"
                        class="h-36 animate-pulse rounded-lg border border-border/10 bg-card/30"
                    ></div>
                </div>
            </div>
        </template>

        <!-- Real Content -->
        <template v-if="isBooted">
            <div
                ref="container"
                class="student-ui mobile-ui-page exam-theme-page exam-system-font relative flex min-h-full flex-col gap-0 overflow-x-clip bg-background"
            >
                <div
                    class="relative z-10 flex flex-1 flex-col gap-4 pb-24 md:gap-5 md:p-8"
                >
                    <!-- Integrity Alert Overlay -->
                    <transition name="modal-fade">
                        <div
                            v-if="showIntegrityAlert"
                            class="pointer-events-none fixed top-24 left-1/2 z-[100] w-full max-w-md -translate-x-1/2 px-4"
                        >
                            <div
                                class="flex animate-bounce items-center gap-4 rounded-2xl border border-white/20 bg-[#CB7676]/90 p-4 text-white shadow-2xl backdrop-blur-xl"
                            >
                                <div
                                    class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-white/20"
                                >
                                    <AlertCircle class="h-6 w-6" />
                                </div>
                                <div class="flex-1">
                                    <h4
                                        class="text-sm font-black tracking-widest uppercase"
                                    >
                                        Security Warning
                                    </h4>
                                    <p class="text-[10px] font-bold opacity-90">
                                        Potential integrity breach detected.
                                        Your session activity is being logged.
                                        Please return to full screen and do not
                                        leave the page.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </transition>

                    <!-- ─── BREADCRUMB NAV ─────────────────────────────────── -->
                    <Motion
                        :initial="{ opacity: 0, y: -10 }"
                        :animate="isBooted ? { opacity: 1, y: 0 } : {}"
                        :transition="{
                            duration: 0.8,
                            easing: [0.16, 1, 0.3, 1],
                        }"
                        class="flex items-center justify-between"
                    >
                        <div class="flex items-center gap-3">
                            <Link
                                v-if="!selectedPart"
                                href="/activities"
                                class="group inline-flex min-h-11 items-center gap-1 text-sm text-muted-foreground hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                <ChevronLeft
                                    class="h-3.5 w-3.5 transition-transform group-hover:-translate-x-1"
                                />
                                All activities
                            </Link>
                        </div>

                        <!-- Live Floating Timer & Smart Stats (Only in list view) -->
                        <div
                            v-if="examStarted && !selectedPart"
                            class="group/timer relative flex items-center gap-4 overflow-hidden rounded-2xl border border-white/10 bg-black/60 px-6 py-3 shadow-2xl backdrop-blur-2xl transition-all duration-500 hover:border-primary/40 md:gap-6"
                        >
                            <!-- Pulse decoration for timer -->
                            <div
                                class="absolute inset-0 bg-primary/5 opacity-0 transition-opacity group-hover/timer:opacity-100"
                            ></div>

                            <!-- Draft Status (Desktop Only) -->
                            <div
                                v-if="lastSavedAt"
                                class="hidden items-center gap-2 border-r border-white/10 pr-6 text-xs text-muted-foreground/60 lg:flex"
                            >
                                <div
                                    class="h-1.5 w-1.5 animate-pulse rounded-full bg-[#4D9375]"
                                ></div>
                                {{ lastSavedAt }}
                            </div>

                            <!-- Pace Indicator -->
                            <div
                                v-if="
                                    estimatedFinishMinutes !== null &&
                                    estimatedFinishMinutes > 0
                                "
                                class="hidden items-center gap-2 text-xs text-[#E0AF68] md:flex"
                            >
                                <Zap
                                    class="h-4 w-4 fill-[#E0AF68]/20 transition-transform group-hover/timer:scale-110"
                                />
                                <span class="hidden lg:inline"></span>
                                {{ estimatedFinishMinutes }}M
                            </div>

                            <div
                                class="relative z-10 flex items-center gap-3 rounded-xl border border-primary/20 bg-primary/10 px-3 py-1"
                                :class="
                                    timeLeftSeconds < 300
                                        ? 'animate-pulse border-[#CB7676]/50 bg-[#CB7676]/10 text-[#CB7676]'
                                        : 'text-primary'
                                "
                            >
                                <Clock
                                    class="h-4 w-4 transition-transform group-hover/timer:rotate-12"
                                />
                                <span
                                    class="font-mono text-lg font-semibold tracking-tight tabular-nums"
                                    >{{ formattedTime }}</span
                                >
                            </div>
                        </div>
                    </Motion>

                    <!-- ─── HERO BANNER ─────────────────────────────────────── -->
                    <section
                        v-if="!selectedPart"
                        aria-labelledby="exam-title"
                        class="exam-hero space-y-5 rounded-[24px] border border-border/80 bg-card p-4 md:space-y-6 md:p-6 dark:border-white/[0.08] dark:bg-[#111113]"
                    >
                        <div class="min-w-0 space-y-3">
                            <div
                                class="flex flex-wrap items-center gap-2 text-xs font-medium"
                            >
                                <span
                                    v-if="allPartsSubmitted"
                                    class="inline-flex items-center gap-1.5 font-semibold text-emerald-700 dark:text-emerald-400"
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                                    />
                                    Completed
                                </span>
                                <span
                                    v-else-if="examHasEnded"
                                    class="inline-flex items-center gap-1.5 font-semibold text-muted-foreground"
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full bg-muted-foreground/50"
                                    />
                                    Closed
                                </span>
                                <span
                                    v-else-if="examUpcoming"
                                    class="inline-flex items-center gap-1.5 font-semibold text-sky-700 dark:text-sky-400"
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full bg-sky-500"
                                    />
                                    Upcoming
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1.5 font-semibold text-emerald-700 dark:text-emerald-400"
                                >
                                    <span
                                        class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                                    />
                                    Open
                                </span>
                                <span
                                    aria-hidden="true"
                                    class="text-muted-foreground/40"
                                    >·</span
                                >
                                <span class="text-muted-foreground">Exam</span>
                                <template v-if="exam.term">
                                    <span
                                        aria-hidden="true"
                                        class="text-muted-foreground/40"
                                        >·</span
                                    >
                                    <span class="text-muted-foreground">{{
                                        exam.term
                                    }}</span>
                                </template>
                                <template v-if="exam.section_name">
                                    <span
                                        aria-hidden="true"
                                        class="text-muted-foreground/40"
                                        >·</span
                                    >
                                    <span class="text-muted-foreground">{{
                                        exam.section_name
                                    }}</span>
                                </template>
                                <template v-if="exam.set?.title">
                                    <span
                                        aria-hidden="true"
                                        class="text-muted-foreground/40"
                                        >·</span
                                    >
                                    <span class="font-semibold text-brand">{{
                                        exam.set.title
                                    }}</span>
                                </template>
                            </div>
                            <FoxCompanion
                                class="min-w-0"
                                mascot="activities"
                                :size="isMdUp ? 64 : 48"
                                message="Take it one part at a time — you’ve got this."
                                label="Show exam fox message"
                                compact
                                :initially-open="false"
                            >
                                <h1
                                    id="exam-title"
                                    class="text-2xl leading-tight font-semibold tracking-tight break-words text-foreground md:text-[32px]"
                                >
                                    {{ exam.title }}
                                </h1>
                            </FoxCompanion>
                            <p
                                v-if="exam.description"
                                class="max-w-3xl text-sm leading-snug text-muted-foreground"
                            >
                                {{ exam.description }}
                            </p>
                            <div
                                class="flex flex-col gap-x-5 gap-y-1 text-xs text-muted-foreground sm:flex-row sm:flex-wrap"
                            >
                                <span
                                    v-if="exam.starts_at_iso || exam.exam_date"
                                    class="flex items-center gap-2"
                                    ><Calendar class="h-4 w-4" />{{
                                        exam.starts_at_iso
                                            ? 'Starts ' +
                                              formatScheduleTime(
                                                  exam.starts_at_iso,
                                              )
                                            : formatDateTime(exam.exam_date)
                                    }}</span
                                >
                                <span
                                    v-if="exam.ends_at_iso"
                                    class="flex items-center gap-2"
                                    ><Clock class="h-4 w-4" />{{
                                        (examHasEnded ? 'Ended ' : 'Ends ') +
                                        formatScheduleTime(exam.ends_at_iso)
                                    }}</span
                                >
                            </div>
                            <p
                                v-if="examHasEnded"
                                class="inline-flex items-center gap-2 rounded-xl border border-rose-500/25 bg-rose-500/10 px-3.5 py-2 text-xs leading-snug font-medium text-rose-700 dark:border-rose-400/30 dark:bg-rose-500/15 dark:text-rose-200"
                            >
                                This exam has closed.<template
                                    v-if="exam.ends_at_iso"
                                >
                                    It ended on
                                    {{
                                        formatScheduleTime(exam.ends_at_iso)
                                    }}.</template
                                >
                            </p>
                            <p
                                v-else-if="examUpcoming"
                                class="inline-flex items-center gap-2 rounded-xl border border-amber-500/25 bg-amber-500/10 px-3.5 py-2 text-xs leading-snug font-medium text-amber-800 dark:border-amber-400/30 dark:bg-amber-500/15 dark:text-amber-200"
                            >
                                This exam has not started yet.<template
                                    v-if="exam.starts_at_iso"
                                >
                                    It will open on
                                    {{
                                        formatScheduleTime(exam.starts_at_iso)
                                    }}.</template
                                >
                            </p>
                        </div>
                        <dl
                            data-test="exam-overview-stats"
                            class="grid grid-cols-2 gap-x-4 gap-y-4 border-t border-border/60 pt-4 sm:grid-cols-4 sm:gap-0 sm:divide-x sm:divide-border/60"
                        >
                            <div class="min-w-0 sm:pr-3 md:pr-5">
                                <dt class="text-xs text-muted-foreground">
                                    Time Limit
                                </dt>
                                <dd
                                    class="mt-1 text-lg font-semibold text-foreground tabular-nums md:text-xl"
                                >
                                    {{ exam.duration_minutes }}
                                    <span
                                        class="text-xs font-normal text-muted-foreground"
                                        >min</span
                                    >
                                </dd>
                            </div>
                            <div class="min-w-0 sm:px-3 md:px-5">
                                <dt class="text-xs text-muted-foreground">
                                    Parts
                                </dt>
                                <dd
                                    class="mt-1 text-lg font-semibold text-foreground tabular-nums md:text-xl"
                                >
                                    {{ exam.parts.length }}
                                </dd>
                            </div>
                            <div class="min-w-0 sm:px-3 md:px-5">
                                <dt class="text-xs text-muted-foreground">
                                    Questions
                                </dt>
                                <dd
                                    class="mt-1 text-lg font-semibold text-foreground tabular-nums md:text-xl"
                                >
                                    {{ totalQuestions }}
                                </dd>
                            </div>
                            <div class="min-w-0 sm:pl-3 md:pl-5">
                                <dt class="text-xs text-muted-foreground">
                                    {{
                                        allPartsSubmitted
                                            ? 'Score'
                                            : 'Max Points'
                                    }}
                                </dt>
                                <dd
                                    class="mt-1 flex flex-wrap items-baseline gap-x-1 text-lg font-semibold break-words text-foreground tabular-nums md:text-xl"
                                >
                                    <template v-if="allPartsSubmitted"
                                        ><span>{{ totalScore }}</span
                                        ><span>/</span></template
                                    >
                                    <span>{{ totalPossiblePoints }}</span>
                                    <span
                                        class="text-xs font-normal text-muted-foreground"
                                        >pts</span
                                    >
                                </dd>
                            </div>
                        </dl>

                        <div
                            v-if="canTakeExam && nextPart && nextPartIndex >= 0"
                            class="flex flex-col gap-2 border-t border-border/60 pt-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4"
                        >
                            <button
                                type="button"
                                class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-brand px-4 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-brand/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:w-auto"
                                @click="selectPart(nextPart, nextPartIndex)"
                            >
                                <span class="max-w-[18rem] truncate"
                                    >{{
                                        submittedPartsCount > 0
                                            ? 'Continue'
                                            : 'Begin'
                                    }}
                                    {{
                                        partTitleDisplay(
                                            nextPart,
                                            nextPartIndex,
                                        )
                                    }}</span
                                >
                                <ArrowRight
                                    class="h-4 w-4 shrink-0"
                                    aria-hidden="true"
                                />
                            </button>
                            <p class="text-xs text-muted-foreground">
                                {{ remainingPartsCount }}
                                {{
                                    remainingPartsCount === 1 ? 'part' : 'parts'
                                }}
                                left · answers autosave as you go
                            </p>
                        </div>
                    </section>

                    <div
                        v-if="
                            !allPartsSubmitted && examStarted && !selectedPart
                        "
                        class="space-y-2"
                    >
                        <div
                            class="flex items-center justify-between gap-3 text-xs"
                        >
                            <span class="text-muted-foreground">Progress</span
                            ><span class="font-medium text-brand"
                                >{{ Math.round(overallProgress) }}%
                                complete</span
                            >
                        </div>
                        <div
                            role="progressbar"
                            aria-label="Exam progress"
                            :aria-valuenow="Math.round(overallProgress)"
                            :aria-valuemin="0"
                            :aria-valuemax="100"
                            class="h-2 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-brand"
                                :style="{ width: overallProgress + '%' }"
                            ></div>
                        </div>
                    </div>

                    <!-- PARTS LIST STATE -->
                    <template v-if="!selectedPart">
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <div class="flex flex-wrap items-center gap-3">
                                <h2
                                    class="text-lg font-semibold tracking-tight text-foreground"
                                >
                                    Exam Parts
                                </h2>
                                <span
                                    class="rounded-full border border-border/50 bg-muted/30 px-2.5 py-1 text-xs text-muted-foreground"
                                    >{{ exam.parts.length }}
                                    {{
                                        exam.parts.length === 1
                                            ? 'part'
                                            : 'parts'
                                    }}</span
                                >
                            </div>
                            <p
                                v-if="submittedPartsCount > 0"
                                class="rounded-full bg-[#4D9375]/10 px-3 py-1 text-xs font-medium text-[#4D9375]"
                            >
                                {{ submittedPartsCount }} of
                                {{ exam.parts.length }} completed
                            </p>
                        </div>
                        <div
                            data-test="exam-parts-list"
                            class="grid gap-2.5"
                            :class="partsGridClass"
                        >
                            <article
                                v-for="(part, index) in exam.parts"
                                :key="part.id"
                                @click="selectPart(part, index)"
                                class="exam-part-card group flex min-w-0 items-start gap-3 rounded-[24px] border bg-card p-3.5 transition-colors md:p-4 dark:bg-[#111113]"
                                :class="
                                    isPartSubmitted(part.id)
                                        ? 'border-emerald-500/30 dark:border-emerald-400/25'
                                        : isPartLocked(index)
                                          ? 'border-border/50 dark:border-white/[0.06]'
                                          : [
                                                'exam-part-card-available cursor-pointer',
                                                nextPartId === part.id
                                                    ? 'border-brand/45'
                                                    : 'border-border/80 dark:border-white/[0.08]',
                                            ]
                                "
                            >
                                <span
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-xs font-bold tabular-nums"
                                    :class="
                                        isPartSubmitted(part.id)
                                            ? 'bg-[#4D9375]/10 text-[#4D9375]'
                                            : isPartLocked(index)
                                              ? 'bg-muted text-muted-foreground'
                                              : nextPartId === part.id
                                                ? 'bg-brand text-white'
                                                : 'bg-muted/60 text-foreground'
                                    "
                                >
                                    <CheckCircle2
                                        v-if="isPartSubmitted(part.id)"
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                    <Lock
                                        v-else-if="isPartLocked(index)"
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                    <span v-else>{{
                                        String(index + 1).padStart(2, '0')
                                    }}</span>
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <p
                                            class="text-[11px] font-bold tracking-[0.12em] text-muted-foreground uppercase"
                                        >
                                            Part
                                            {{
                                                String(index + 1).padStart(
                                                    2,
                                                    '0',
                                                )
                                            }}
                                        </p>
                                        <span
                                            v-if="
                                                nextPartId === part.id &&
                                                !isPartSubmitted(part.id) &&
                                                !isPartLocked(index)
                                            "
                                            class="rounded-full bg-brand/10 px-2 py-0.5 text-[11px] font-semibold text-brand"
                                            >Next up</span
                                        >
                                    </div>
                                    <h3
                                        class="mt-0.5 line-clamp-2 text-[15px] leading-snug font-semibold tracking-tight break-words text-foreground"
                                    >
                                        {{ partTitleDisplay(part, index) }}
                                    </h3>
                                    <template
                                        v-if="getQuestionTypes(part).length"
                                    >
                                        <p
                                            v-if="partTypeSummary(part).length"
                                            class="mt-0.5 truncate text-[11px] text-muted-foreground"
                                        >
                                            {{
                                                partTypeSummary(part).join(
                                                    ' · ',
                                                )
                                            }}
                                        </p>
                                    </template>
                                    <div
                                        class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-muted-foreground"
                                    >
                                        <span
                                            >{{ part.questions?.length ?? 0 }}
                                            {{
                                                part.questions?.length === 1
                                                    ? 'question'
                                                    : 'questions'
                                            }}</span
                                        >
                                        <span aria-hidden="true">·</span>
                                        <span
                                            >{{ partMaxPoints(part) }}
                                            {{
                                                partMaxPoints(part) === 1
                                                    ? 'pt'
                                                    : 'pts'
                                            }}</span
                                        >
                                        <template
                                            v-if="
                                                isPartSubmitted(part.id) &&
                                                allPartsSubmitted
                                            "
                                        >
                                            <span aria-hidden="true">·</span>
                                            <span
                                                class="font-semibold text-[#4D9375]"
                                                >{{
                                                    localSubmissions[part.id]
                                                        ?.score ?? 0
                                                }}/{{
                                                    partMaxPoints(part)
                                                }}
                                                pts</span
                                            >
                                        </template>
                                    </div>
                                </div>

                                <div class="shrink-0 self-center">
                                    <button
                                        v-if="
                                            !isPartSubmitted(part.id) &&
                                            !isPartLocked(index)
                                        "
                                        type="button"
                                        @click.stop="selectPart(part, index)"
                                        :aria-label="
                                            'Start Part ' +
                                            (index + 1) +
                                            ': ' +
                                            partTitleDisplay(part, index)
                                        "
                                        class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-full bg-brand px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-brand/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    >
                                        Start Part
                                        <ArrowRight
                                            class="h-3.5 w-3.5"
                                            aria-hidden="true"
                                        />
                                    </button>
                                </div>
                            </article>
                        </div>
                        <div
                            v-if="!examHasEnded"
                            class="flex items-start gap-2.5 rounded-xl border border-border/30 bg-muted/10 px-4 py-3"
                        >
                            <ListChecks
                                class="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <p
                                class="text-xs leading-relaxed text-muted-foreground"
                            >
                                <template v-if="exam.parts.length > 1"
                                    >Parts unlock sequentially. </template
                                >Answers are auto-saved to the server, with a
                                local backup for outages.
                            </p>
                        </div>
                    </template>

                    <!-- ═══════════════════════════════════════════════════════ -->
                    <!--  QUESTIONS STATE (after start)                          -->
                    <!-- ═══════════════════════════════════════════════════════ -->
                    <template v-else>
                        <div
                            class="relative flex flex-col gap-6 pt-20 md:pt-0 lg:flex-row lg:items-start"
                        >
                            <!-- Main Question List -->
                            <!-- pb-8 on mobile gives room after the inline Submit
                                 button. md:pb-24 reserves space for the desktop
                                 sticky footer (timer / progress / save status). -->
                            <div
                                class="flex-1 space-y-6 pb-8 md:pb-24 lg:pr-[22rem]"
                            >
                                <!-- Part Instructions -->
                                <div
                                    v-if="selectedPart!.instructions"
                                    class="relative overflow-hidden rounded-[24px] border border-border/80 bg-card p-5 sm:p-6 dark:border-white/[0.08] dark:bg-[#111113]"
                                >
                                    <div
                                        class="relative flex items-start gap-4"
                                    >
                                        <div
                                            class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-brand/12 text-brand"
                                        >
                                            <FileText class="h-5 w-5" />
                                        </div>
                                        <div class="flex-1 space-y-2">
                                            <h4
                                                class="text-xs font-semibold tracking-wide text-foreground"
                                            >
                                                Instructions
                                            </h4>
                                            <p
                                                class="text-sm leading-relaxed whitespace-pre-wrap text-muted-foreground"
                                            >
                                                {{ selectedPart!.instructions }}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <!-- ═══ MOBILE: Single question carousel (swipeable) ═══
                                     Real v-if (not CSS hidden md:*) so the
                                     desktop full question grid below never
                                     mounts on phones: it used to be
                                     display:none only, meaning every
                                     question's inputs/textareas/selects were
                                     still created, bound into `answers`, and
                                     watched — and a "hidden" duplicate
                                     .question-card was once picked by the
                                     keyboard shortcuts below (see comments
                                     near handleGlobalKeydown), silently
                                     dropping an answer. -->
                                <div v-if="!isMdUp">
                                    <!-- Current question card -->
                                    <div
                                        v-if="
                                            selectedPart!.questions![
                                                mobileQuestionIndex
                                            ]
                                        "
                                        :id="`q-mobile-${mobileQuestionIndex}`"
                                        @touchstart="handleTouchStart"
                                        @touchend="handleTouchEnd"
                                        :class="[
                                            'question-card relative flex flex-col gap-4 rounded-[24px] border border-l-[3px] p-4 transition-all duration-300',
                                            getQuestionStatus(
                                                mobileQuestionIndex,
                                            ) === 'answered'
                                                ? 'border-emerald-500/35 border-l-emerald-500 bg-card dark:border-emerald-400/30 dark:bg-[#111113]'
                                                : 'border-border/80 border-l-muted bg-card dark:border-white/[0.08] dark:border-l-white/15 dark:bg-[#111113]',
                                        ]"
                                    >
                                        <!-- Question Content -->
                                        <div
                                            class="flex flex-col items-start gap-4"
                                        >
                                            <!-- ID & Flag row -->
                                            <div
                                                class="flex w-full items-center justify-between"
                                            >
                                                <div
                                                    class="flex items-center gap-3"
                                                >
                                                    <div
                                                        class="flex h-7 w-7 items-center justify-center rounded-full bg-primary/10 text-[10px] font-semibold text-primary"
                                                    >
                                                        {{
                                                            mobileQuestionIndex +
                                                            1
                                                        }}
                                                    </div>
                                                    <span
                                                        class="rounded-md bg-primary/10 px-2 py-0.5 text-[10px] font-medium text-primary"
                                                    >
                                                        {{
                                                            getQuestionTypeLabel(
                                                                selectedPart!
                                                                    .questions![
                                                                    mobileQuestionIndex
                                                                ],
                                                            )
                                                        }}
                                                    </span>
                                                    <span
                                                        class="text-[10px] text-muted-foreground"
                                                    >
                                                        {{
                                                            selectedPart!
                                                                .questions![
                                                                mobileQuestionIndex
                                                            ].points ??
                                                            selectedPart!
                                                                .points ??
                                                            1
                                                        }}
                                                        pt
                                                    </span>
                                                </div>
                                                <button
                                                    @click="
                                                        toggleFlag(
                                                            mobileQuestionIndex,
                                                        )
                                                    "
                                                    class="flex h-7 w-7 items-center justify-center rounded-lg border border-border/40 transition-all"
                                                    :class="
                                                        flaggedQuestions.has(
                                                            mobileQuestionIndex,
                                                        )
                                                            ? 'border-[#E0AF68]/60 bg-[#E0AF68]/20 text-[#E0AF68]'
                                                            : 'text-muted-foreground/30'
                                                    "
                                                >
                                                    <Flag
                                                        class="h-3.5 w-3.5"
                                                        :class="
                                                            flaggedQuestions.has(
                                                                mobileQuestionIndex,
                                                            )
                                                                ? 'fill-[#E0AF68]'
                                                                : ''
                                                        "
                                                    />
                                                </button>
                                            </div>

                                            <p
                                                class="text-sm leading-relaxed whitespace-pre-wrap text-foreground"
                                            >
                                                {{
                                                    formatQuestionText(
                                                        selectedPart!
                                                            .questions![
                                                            mobileQuestionIndex
                                                        ],
                                                    )
                                                }}
                                            </p>

                                            <img
                                                v-if="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].image_url
                                                "
                                                :src="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].image_url || ''
                                                "
                                                alt="Question illustration"
                                                class="mt-3 max-h-64 w-full rounded-lg border border-border/40 object-contain"
                                            />
                                        </div>

                                        <!-- Answer Area -->
                                        <div class="w-full">
                                            <!-- Multiple Choice / True-False -->
                                            <div
                                                v-if="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].type ===
                                                        'multiple_choice' ||
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].type === 'true_false'
                                                "
                                                class="flex flex-col gap-3"
                                            >
                                                <label
                                                    v-for="(
                                                        option, oIndex
                                                    ) in selectedPart!
                                                        .questions![
                                                        mobileQuestionIndex
                                                    ].options"
                                                    :key="option.text"
                                                    class="group/option relative flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl border border-border/75 bg-muted/20 px-3.5 py-3 transition-all hover:border-foreground/30 hover:bg-muted/45 has-[:checked]:border-emerald-500/60 has-[:checked]:bg-emerald-500/[0.08] dark:border-white/[0.08] dark:bg-white/[0.03] dark:hover:border-white/25 dark:has-[:checked]:border-emerald-400/70 dark:has-[:checked]:bg-emerald-500/12"
                                                >
                                                    <span
                                                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border text-[11px] font-bold transition-colors"
                                                        :class="
                                                            answers[
                                                                mobileQuestionIndex
                                                            ] === oIndex
                                                                ? 'border-emerald-500 bg-emerald-500 text-white'
                                                                : 'border-border/80 bg-background/70 text-muted-foreground dark:border-white/[0.12] dark:bg-white/[0.05]'
                                                        "
                                                    >
                                                        <Check
                                                            v-if="
                                                                answers[
                                                                    mobileQuestionIndex
                                                                ] === oIndex
                                                            "
                                                            class="h-3.5 w-3.5"
                                                        />
                                                        <template v-else>{{
                                                            optionLetter(oIndex)
                                                        }}</template>
                                                    </span>
                                                    <input
                                                        type="radio"
                                                        :name="`q-mobile-${mobileQuestionIndex}`"
                                                        :value="oIndex"
                                                        v-model.number="
                                                            answers[
                                                                mobileQuestionIndex
                                                            ]
                                                        "
                                                        class="sr-only"
                                                    />
                                                    <span
                                                        class="relative min-w-0 flex-1 text-sm leading-snug text-foreground/90 transition-colors"
                                                        >{{ option.text }}</span
                                                    >
                                                </label>
                                            </div>

                                            <!-- Identification -->
                                            <div
                                                v-else-if="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].type === 'identification'
                                                "
                                                class="max-w-full"
                                            >
                                                <input
                                                    v-model="
                                                        answers[
                                                            mobileQuestionIndex
                                                        ]
                                                    "
                                                    type="text"
                                                    placeholder="Type your answer here..."
                                                    class="w-full rounded-lg border border-border/60 bg-muted/20 px-4 py-3 text-sm transition-all outline-none placeholder:text-muted-foreground/30 focus:border-primary focus:ring-1 focus:ring-primary"
                                                />
                                            </div>

                                            <!-- Enumeration -->
                                            <div
                                                v-else-if="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].type === 'enumeration'
                                                "
                                                class="w-full space-y-3"
                                            >
                                                <div
                                                    v-for="(
                                                        item, itemIndex
                                                    ) in enumerationSlots(
                                                        selectedPart!
                                                            .questions![
                                                            mobileQuestionIndex
                                                        ],
                                                    )"
                                                    :key="itemIndex"
                                                    class="space-y-1"
                                                >
                                                    <label
                                                        class="flex items-center justify-between text-xs font-medium text-muted-foreground"
                                                    >
                                                        <span
                                                            >Answer
                                                            {{
                                                                itemIndex + 1
                                                            }}</span
                                                        >
                                                        <span
                                                            >{{
                                                                item.points
                                                            }}
                                                            pts</span
                                                        >
                                                    </label>
                                                    <input
                                                        :value="
                                                            getEnumerationAnswer(
                                                                mobileQuestionIndex,
                                                                itemIndex,
                                                            )
                                                        "
                                                        @input="
                                                            setEnumerationAnswer(
                                                                mobileQuestionIndex,
                                                                itemIndex,
                                                                $event,
                                                            )
                                                        "
                                                        type="text"
                                                        :placeholder="`List item ${itemIndex + 1}`"
                                                        class="min-h-11 w-full rounded-2xl border border-border/80 bg-background/70 px-4 py-3 text-sm transition-all outline-none placeholder:text-muted-foreground/50 focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-white/[0.04]"
                                                    />
                                                </div>
                                            </div>

                                            <!-- Matching Type -->
                                            <div
                                                v-else-if="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].type === 'matching'
                                                "
                                                class="w-full space-y-3"
                                            >
                                                <div
                                                    v-for="(
                                                        item, itemIndex
                                                    ) in selectedPart!
                                                        .questions![
                                                        mobileQuestionIndex
                                                    ].matching_items"
                                                    :key="item.index"
                                                    class="space-y-1.5"
                                                >
                                                    <label
                                                        :for="`matching-mobile-${mobileQuestionIndex}-${itemIndex}`"
                                                        class="flex items-start justify-between gap-3 text-xs font-medium text-muted-foreground"
                                                    >
                                                        <span
                                                            class="leading-relaxed text-foreground"
                                                        >
                                                            {{ itemIndex + 1 }}.
                                                            {{ item.prompt }}
                                                        </span>
                                                        <span class="shrink-0"
                                                            >{{
                                                                item.points
                                                            }}
                                                            pts</span
                                                        >
                                                    </label>
                                                    <select
                                                        :id="`matching-mobile-${mobileQuestionIndex}-${itemIndex}`"
                                                        :value="
                                                            getMatchingAnswer(
                                                                mobileQuestionIndex,
                                                                itemIndex,
                                                            )
                                                        "
                                                        @change="
                                                            setMatchingAnswer(
                                                                mobileQuestionIndex,
                                                                itemIndex,
                                                                $event,
                                                            )
                                                        "
                                                        class="min-h-11 w-full rounded-xl border border-border/80 bg-card px-3.5 py-2.5 text-sm transition-all outline-none focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-[#18181b]"
                                                    >
                                                        <option value="">
                                                            Select a match
                                                        </option>
                                                        <option
                                                            v-for="option in selectedPart!
                                                                .questions![
                                                                mobileQuestionIndex
                                                            ].matching_options"
                                                            :key="option.value"
                                                            :value="
                                                                option.value
                                                            "
                                                        >
                                                            {{ option.text }}
                                                        </option>
                                                    </select>
                                                </div>
                                            </div>

                                            <!-- Fill in the Blanks -->
                                            <div
                                                v-else-if="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].type === 'fill_in_blanks'
                                                "
                                                class="w-full space-y-3"
                                            >
                                                <div
                                                    v-for="(
                                                        blank, blankIndex
                                                    ) in selectedPart!
                                                        .questions![
                                                        mobileQuestionIndex
                                                    ].blanks"
                                                    :key="blankIndex"
                                                    class="space-y-1"
                                                >
                                                    <label
                                                        class="flex items-center justify-between text-xs font-medium text-muted-foreground"
                                                    >
                                                        <span
                                                            >Blank
                                                            {{
                                                                blankIndex + 1
                                                            }}</span
                                                        >
                                                        <span
                                                            >{{
                                                                blank.points
                                                            }}
                                                            pts</span
                                                        >
                                                    </label>
                                                    <input
                                                        :value="
                                                            getBlankAnswer(
                                                                mobileQuestionIndex,
                                                                blankIndex,
                                                            )
                                                        "
                                                        @input="
                                                            setBlankAnswer(
                                                                mobileQuestionIndex,
                                                                blankIndex,
                                                                $event,
                                                            )
                                                        "
                                                        type="text"
                                                        placeholder="Type the missing word..."
                                                        class="min-h-11 w-full rounded-2xl border border-border/80 bg-background/70 px-4 py-3 text-sm transition-all outline-none placeholder:text-muted-foreground/50 focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-white/[0.04]"
                                                    />
                                                </div>
                                            </div>

                                            <!-- Sequencing -->
                                            <div
                                                v-else-if="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].type === 'sequencing'
                                                "
                                                class="w-full space-y-2"
                                            >
                                                <p
                                                    class="text-[11px] text-muted-foreground"
                                                >
                                                    Arrange the steps from first
                                                    to last.
                                                </p>
                                                <div
                                                    v-for="(
                                                        stepIndex, position
                                                    ) in getSequenceAnswer(
                                                        mobileQuestionIndex,
                                                    )"
                                                    :key="`${stepIndex}-${position}`"
                                                    class="flex items-center gap-3 rounded-2xl border border-border/70 bg-muted/20 p-3 dark:border-white/[0.08] dark:bg-white/[0.03]"
                                                >
                                                    <span
                                                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand/12 text-xs font-bold text-brand tabular-nums"
                                                        >{{
                                                            position + 1
                                                        }}</span
                                                    >
                                                    <span
                                                        class="min-w-0 flex-1 text-sm leading-snug text-foreground"
                                                        >{{
                                                            sequenceItem(
                                                                selectedPart!
                                                                    .questions![
                                                                    mobileQuestionIndex
                                                                ],
                                                                stepIndex,
                                                            )?.text
                                                        }}</span
                                                    >
                                                    <button
                                                        type="button"
                                                        @click="
                                                            moveSequenceAnswer(
                                                                mobileQuestionIndex,
                                                                position,
                                                                -1,
                                                            )
                                                        "
                                                        :disabled="
                                                            position === 0
                                                        "
                                                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border/80 bg-card text-muted-foreground transition enabled:hover:border-foreground/30 enabled:hover:text-foreground disabled:opacity-25 dark:border-white/10 dark:bg-white/[0.04]"
                                                        aria-label="Move step up"
                                                    >
                                                        <ChevronUp
                                                            class="h-3.5 w-3.5"
                                                        />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="
                                                            moveSequenceAnswer(
                                                                mobileQuestionIndex,
                                                                position,
                                                                1,
                                                            )
                                                        "
                                                        :disabled="
                                                            position ===
                                                            getSequenceAnswer(
                                                                mobileQuestionIndex,
                                                            ).length -
                                                                1
                                                        "
                                                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border/80 bg-card text-muted-foreground transition enabled:hover:border-foreground/30 enabled:hover:text-foreground disabled:opacity-25 dark:border-white/10 dark:bg-white/[0.04]"
                                                        aria-label="Move step down"
                                                    >
                                                        <ChevronDown
                                                            class="h-3.5 w-3.5"
                                                        />
                                                    </button>
                                                </div>
                                            </div>

                                            <!-- Essay -->
                                            <div
                                                v-else-if="
                                                    selectedPart!.questions![
                                                        mobileQuestionIndex
                                                    ].type === 'essay'
                                                "
                                                class="w-full"
                                            >
                                                <textarea
                                                    :value="
                                                        textAnswer(
                                                            mobileQuestionIndex,
                                                        )
                                                    "
                                                    @input="
                                                        setTextAnswer(
                                                            mobileQuestionIndex,
                                                            $event,
                                                        )
                                                    "
                                                    rows="6"
                                                    placeholder="Write your answer here..."
                                                    class="min-h-[160px] w-full resize-y rounded-2xl border border-border/80 bg-background/70 px-4 py-3.5 text-sm leading-relaxed transition-all outline-none placeholder:text-muted-foreground/50 focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-white/[0.04]"
                                                ></textarea>
                                                <div
                                                    class="mt-2 flex items-center justify-end"
                                                >
                                                    <span
                                                        class="rounded-full border border-border/70 bg-muted/30 px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground tabular-nums dark:border-white/[0.08] dark:bg-white/[0.04]"
                                                    >
                                                        {{
                                                            essayWordCount(
                                                                mobileQuestionIndex,
                                                            )
                                                        }}
                                                        {{
                                                            essayWordCount(
                                                                mobileQuestionIndex,
                                                            ) === 1
                                                                ? 'word'
                                                                : 'words'
                                                        }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Mobile: Prev / Next Navigation -->
                                    <div
                                        class="mt-4 flex items-center justify-between gap-2"
                                    >
                                        <button
                                            type="button"
                                            @click="goToPrevQuestion"
                                            :disabled="
                                                mobileQuestionIndex === 0
                                            "
                                            class="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-border/80 bg-card px-4 text-xs font-semibold text-foreground transition-all enabled:hover:bg-muted disabled:opacity-35 dark:border-white/[0.1] dark:bg-[#111113] dark:enabled:hover:bg-white/[0.06]"
                                        >
                                            <ChevronLeft class="h-4 w-4" />
                                            Prev
                                        </button>

                                        <span
                                            class="text-xs font-semibold text-muted-foreground tabular-nums"
                                        >
                                            {{ mobileQuestionIndex + 1 }} of
                                            {{
                                                selectedPart!.questions!.length
                                            }}
                                        </span>

                                        <button
                                            type="button"
                                            @click="goToNextQuestion"
                                            :disabled="
                                                mobileQuestionIndex >=
                                                selectedPart!.questions!
                                                    .length -
                                                    1
                                            "
                                            class="inline-flex min-h-11 items-center gap-1.5 rounded-full border border-border/80 bg-card px-4 text-xs font-semibold text-foreground transition-all enabled:hover:bg-muted disabled:opacity-35 dark:border-white/[0.1] dark:bg-[#111113] dark:enabled:hover:bg-white/[0.06]"
                                        >
                                            Next
                                            <ChevronRight class="h-4 w-4" />
                                        </button>
                                    </div>

                                    <!-- Mobile: Gate Submit until every item is answered (just like Study mode). -->
                                    <button
                                        v-if="unansweredCount === 0"
                                        type="button"
                                        data-testid="exam-mobile-submit"
                                        @click="submitPart"
                                        :disabled="isSubmitting"
                                        class="submit-celebration-btn group relative mt-3 flex h-12 w-full items-center justify-center gap-2 overflow-hidden rounded-full bg-emerald-600 px-5 text-sm font-semibold text-white shadow-sm transition-all hover:bg-emerald-500 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <div
                                            class="absolute inset-0 w-1/3 -translate-x-full skew-x-[-12deg] bg-white/20 transition-transform duration-700 group-hover:translate-x-[400%]"
                                        ></div>
                                        {{
                                            isSubmitting
                                                ? currentPartHasEssay
                                                    ? 'Checking...'
                                                    : 'Submitting...'
                                                : 'Submit this part'
                                        }}
                                        <ArrowRight
                                            class="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                        />
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        data-testid="exam-mobile-unanswered-pill"
                                        @click="jumpToFirstUnanswered"
                                        class="mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-full border border-border/80 bg-card px-5 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground dark:border-white/[0.08] dark:bg-[#111113]"
                                    >
                                        <span>
                                            {{ unansweredCount }}
                                            {{
                                                unansweredCount === 1
                                                    ? 'item'
                                                    : 'items'
                                            }}
                                            left · Jump to next
                                        </span>
                                        <ArrowRight class="h-3.5 w-3.5" />
                                    </button>
                                </div>

                                <!-- ═══ DESKTOP: Full question grid ═══
                                     Real v-if (see the MOBILE block above for
                                     why this replaced `hidden md:grid`). -->
                                <div
                                    v-if="isMdUp"
                                    class="grid grid-cols-1 gap-5 xl:grid-cols-2"
                                >
                                    <div
                                        v-for="(
                                            question, qIndex
                                        ) in selectedPart!.questions"
                                        :key="qIndex"
                                        :id="`q-${qIndex}`"
                                        :class="[
                                            'question-card relative flex scroll-mt-24 flex-col gap-4 rounded-[24px] border border-l-[3px] p-5 transition-all duration-300 md:p-6',
                                            getQuestionStatus(qIndex) ===
                                            'answered'
                                                ? 'border-emerald-500/35 border-l-emerald-500 bg-card dark:border-emerald-400/30 dark:bg-[#111113]'
                                                : 'border-border/80 border-l-muted bg-card dark:border-white/[0.08] dark:border-l-white/15 dark:bg-[#111113]',
                                            question.type === 'essay' ||
                                            question.type === 'matching'
                                                ? 'xl:col-span-2'
                                                : '',
                                            selectedPart!.questions!.length ===
                                            1
                                                ? 'xl:col-span-2'
                                                : '',
                                        ]"
                                    >
                                        <!-- Question Content -->
                                        <div
                                            class="flex flex-col items-start gap-6 md:flex-row"
                                        >
                                            <!-- ID & Flag -->
                                            <div
                                                class="flex flex-shrink-0 items-center gap-4"
                                            >
                                                <div
                                                    class="flex h-8 w-8 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                                                >
                                                    {{ qIndex + 1 }}
                                                </div>
                                                <button
                                                    @click="toggleFlag(qIndex)"
                                                    class="flex h-8 w-8 items-center justify-center rounded-lg border border-border/40 transition-all hover:border-[#E0AF68]/50 hover:bg-[#E0AF68]/10"
                                                    :class="
                                                        flaggedQuestions.has(
                                                            qIndex,
                                                        )
                                                            ? 'border-[#E0AF68]/60 bg-[#E0AF68]/20 text-[#E0AF68]'
                                                            : 'text-muted-foreground/30'
                                                    "
                                                >
                                                    <Flag
                                                        class="h-4 w-4"
                                                        :class="
                                                            flaggedQuestions.has(
                                                                qIndex,
                                                            )
                                                                ? 'fill-[#E0AF68]'
                                                                : ''
                                                        "
                                                    />
                                                </button>
                                            </div>

                                            <!-- Text & Type -->
                                            <div class="flex-1 space-y-4">
                                                <div
                                                    class="flex items-center gap-3"
                                                >
                                                    <span
                                                        class="rounded-md bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary"
                                                    >
                                                        {{
                                                            getQuestionTypeLabel(
                                                                question,
                                                            )
                                                        }}
                                                    </span>
                                                    <span
                                                        class="text-xs text-muted-foreground"
                                                    >
                                                        {{
                                                            getQuestionMaxPoints(
                                                                question,
                                                                selectedPart!
                                                                    .points ??
                                                                    1,
                                                            )
                                                        }}
                                                        {{
                                                            getQuestionMaxPoints(
                                                                question,
                                                                selectedPart!
                                                                    .points ??
                                                                    1,
                                                            ) === 1
                                                                ? 'point'
                                                                : 'points'
                                                        }}
                                                    </span>
                                                </div>
                                                <p
                                                    class="text-base leading-relaxed whitespace-pre-wrap text-foreground"
                                                >
                                                    {{
                                                        formatQuestionText(
                                                            question,
                                                        )
                                                    }}
                                                </p>

                                                <img
                                                    v-if="question.image_url"
                                                    :src="question.image_url"
                                                    alt="Question illustration"
                                                    class="max-h-72 w-full rounded-lg border border-border/40 object-contain"
                                                />
                                            </div>
                                        </div>

                                        <!-- Answer Area -->
                                        <div class="w-full pl-0 md:pl-16">
                                            <!-- Multiple Choice / True-False -->
                                            <div
                                                v-if="
                                                    question.type ===
                                                        'multiple_choice' ||
                                                    question.type ===
                                                        'true_false'
                                                "
                                                class="grid grid-cols-1 gap-4 sm:grid-cols-2"
                                            >
                                                <label
                                                    v-for="(
                                                        option, oIndex
                                                    ) in question.options"
                                                    :key="option.text"
                                                    class="group/option relative flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl border border-border/75 bg-muted/20 px-3.5 py-3 transition-all hover:border-foreground/30 hover:bg-muted/45 has-[:checked]:border-emerald-500/60 has-[:checked]:bg-emerald-500/[0.08] dark:border-white/[0.08] dark:bg-white/[0.03] dark:hover:border-white/25 dark:has-[:checked]:border-emerald-400/70 dark:has-[:checked]:bg-emerald-500/12"
                                                >
                                                    <span
                                                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border text-[11px] font-bold transition-colors"
                                                        :class="
                                                            answers[qIndex] ===
                                                            oIndex
                                                                ? 'border-emerald-500 bg-emerald-500 text-white'
                                                                : 'border-border/80 bg-background/70 text-muted-foreground dark:border-white/[0.12] dark:bg-white/[0.05]'
                                                        "
                                                    >
                                                        <Check
                                                            v-if="
                                                                answers[
                                                                    qIndex
                                                                ] === oIndex
                                                            "
                                                            class="h-3.5 w-3.5"
                                                        />
                                                        <template v-else>{{
                                                            optionLetter(oIndex)
                                                        }}</template>
                                                    </span>
                                                    <input
                                                        type="radio"
                                                        :name="`q-${qIndex}`"
                                                        :value="oIndex"
                                                        v-model.number="
                                                            answers[qIndex]
                                                        "
                                                        class="sr-only"
                                                    />
                                                    <span
                                                        class="relative min-w-0 flex-1 text-sm leading-snug text-foreground/90 transition-colors"
                                                        >{{ option.text }}</span
                                                    >
                                                </label>
                                            </div>

                                            <!-- Identification -->
                                            <div
                                                v-else-if="
                                                    question.type ===
                                                    'identification'
                                                "
                                                class="max-w-xl"
                                            >
                                                <div
                                                    class="group/input relative"
                                                >
                                                    <input
                                                        v-model="
                                                            answers[qIndex]
                                                        "
                                                        type="text"
                                                        placeholder="Type your answer here..."
                                                        class="min-h-11 w-full rounded-2xl border border-border/80 bg-background/70 px-4 py-3 text-sm transition-all outline-none placeholder:text-muted-foreground/50 focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-white/[0.04]"
                                                    />
                                                </div>
                                            </div>

                                            <!-- Enumeration -->
                                            <div
                                                v-else-if="
                                                    question.type ===
                                                    'enumeration'
                                                "
                                                class="max-w-xl space-y-3"
                                            >
                                                <div
                                                    v-for="(
                                                        item, itemIndex
                                                    ) in enumerationSlots(
                                                        question,
                                                    )"
                                                    :key="itemIndex"
                                                    class="space-y-1"
                                                >
                                                    <label
                                                        class="flex items-center justify-between text-xs font-medium text-muted-foreground"
                                                    >
                                                        <span
                                                            >Answer
                                                            {{
                                                                itemIndex + 1
                                                            }}</span
                                                        >
                                                        <span
                                                            >{{
                                                                item.points
                                                            }}
                                                            pts</span
                                                        >
                                                    </label>
                                                    <input
                                                        :value="
                                                            getEnumerationAnswer(
                                                                qIndex,
                                                                itemIndex,
                                                            )
                                                        "
                                                        @input="
                                                            setEnumerationAnswer(
                                                                qIndex,
                                                                itemIndex,
                                                                $event,
                                                            )
                                                        "
                                                        type="text"
                                                        :placeholder="`List item ${itemIndex + 1}`"
                                                        class="min-h-11 w-full rounded-2xl border border-border/80 bg-background/70 px-4 py-3 text-sm transition-all outline-none placeholder:text-muted-foreground/50 focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-white/[0.04]"
                                                    />
                                                </div>
                                            </div>

                                            <!-- Matching Type -->
                                            <div
                                                v-else-if="
                                                    question.type === 'matching'
                                                "
                                                class="max-w-2xl space-y-3"
                                            >
                                                <div
                                                    v-for="(
                                                        item, itemIndex
                                                    ) in question.matching_items"
                                                    :key="item.index"
                                                    class="grid gap-2 rounded-2xl border border-border/70 bg-muted/20 p-3.5 sm:grid-cols-[minmax(0,1fr)_minmax(12rem,0.8fr)] sm:items-center dark:border-white/[0.08] dark:bg-white/[0.03]"
                                                >
                                                    <label
                                                        :for="`matching-desktop-${qIndex}-${itemIndex}`"
                                                        class="text-sm leading-relaxed text-foreground"
                                                    >
                                                        <span
                                                            class="mr-2 text-xs font-semibold text-muted-foreground"
                                                            >{{
                                                                itemIndex + 1
                                                            }}.</span
                                                        >
                                                        {{ item.prompt }}
                                                        <span
                                                            class="ml-2 text-[11px] text-muted-foreground"
                                                            >{{
                                                                item.points
                                                            }}
                                                            pts</span
                                                        >
                                                    </label>
                                                    <select
                                                        :id="`matching-desktop-${qIndex}-${itemIndex}`"
                                                        :value="
                                                            getMatchingAnswer(
                                                                qIndex,
                                                                itemIndex,
                                                            )
                                                        "
                                                        @change="
                                                            setMatchingAnswer(
                                                                qIndex,
                                                                itemIndex,
                                                                $event,
                                                            )
                                                        "
                                                        class="min-h-11 w-full rounded-xl border border-border/80 bg-card px-3.5 py-2.5 text-sm transition-all outline-none focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-[#18181b]"
                                                    >
                                                        <option value="">
                                                            Select a match
                                                        </option>
                                                        <option
                                                            v-for="option in question.matching_options"
                                                            :key="option.value"
                                                            :value="
                                                                option.value
                                                            "
                                                        >
                                                            {{ option.text }}
                                                        </option>
                                                    </select>
                                                </div>
                                            </div>

                                            <!-- Fill in the Blanks -->
                                            <div
                                                v-else-if="
                                                    question.type ===
                                                    'fill_in_blanks'
                                                "
                                                class="max-w-xl space-y-3"
                                            >
                                                <div
                                                    v-for="(
                                                        blank, blankIndex
                                                    ) in question.blanks"
                                                    :key="blankIndex"
                                                    class="space-y-1"
                                                >
                                                    <label
                                                        class="flex items-center justify-between text-xs font-medium text-muted-foreground"
                                                    >
                                                        <span
                                                            >Blank
                                                            {{
                                                                blankIndex + 1
                                                            }}</span
                                                        >
                                                        <span
                                                            >{{
                                                                blank.points
                                                            }}
                                                            pts</span
                                                        >
                                                    </label>
                                                    <input
                                                        :value="
                                                            getBlankAnswer(
                                                                qIndex,
                                                                blankIndex,
                                                            )
                                                        "
                                                        @input="
                                                            setBlankAnswer(
                                                                qIndex,
                                                                blankIndex,
                                                                $event,
                                                            )
                                                        "
                                                        type="text"
                                                        placeholder="Type the missing word..."
                                                        class="min-h-11 w-full rounded-2xl border border-border/80 bg-background/70 px-4 py-3 text-sm transition-all outline-none placeholder:text-muted-foreground/50 focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-white/[0.04]"
                                                    />
                                                </div>
                                            </div>

                                            <!-- Sequencing -->
                                            <div
                                                v-else-if="
                                                    question.type ===
                                                    'sequencing'
                                                "
                                                class="max-w-xl space-y-2"
                                            >
                                                <p
                                                    class="text-[11px] text-muted-foreground"
                                                >
                                                    Arrange the steps from first
                                                    to last.
                                                </p>
                                                <div
                                                    v-for="(
                                                        stepIndex, position
                                                    ) in getSequenceAnswer(
                                                        qIndex,
                                                    )"
                                                    :key="`${stepIndex}-${position}`"
                                                    class="flex items-center gap-3 rounded-2xl border border-border/70 bg-muted/20 p-3 dark:border-white/[0.08] dark:bg-white/[0.03]"
                                                >
                                                    <span
                                                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand/12 text-xs font-bold text-brand tabular-nums"
                                                        >{{
                                                            position + 1
                                                        }}</span
                                                    >
                                                    <span
                                                        class="min-w-0 flex-1 text-sm leading-snug text-foreground"
                                                        >{{
                                                            sequenceItem(
                                                                question,
                                                                stepIndex,
                                                            )?.text
                                                        }}</span
                                                    >
                                                    <button
                                                        type="button"
                                                        @click="
                                                            moveSequenceAnswer(
                                                                qIndex,
                                                                position,
                                                                -1,
                                                            )
                                                        "
                                                        :disabled="
                                                            position === 0
                                                        "
                                                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border/80 bg-card text-muted-foreground transition enabled:hover:border-foreground/30 enabled:hover:text-foreground disabled:opacity-25 dark:border-white/10 dark:bg-white/[0.04]"
                                                        aria-label="Move step up"
                                                    >
                                                        <ChevronUp
                                                            class="h-3.5 w-3.5"
                                                        />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click="
                                                            moveSequenceAnswer(
                                                                qIndex,
                                                                position,
                                                                1,
                                                            )
                                                        "
                                                        :disabled="
                                                            position ===
                                                            getSequenceAnswer(
                                                                qIndex,
                                                            ).length -
                                                                1
                                                        "
                                                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border/80 bg-card text-muted-foreground transition enabled:hover:border-foreground/30 enabled:hover:text-foreground disabled:opacity-25 dark:border-white/10 dark:bg-white/[0.04]"
                                                        aria-label="Move step down"
                                                    >
                                                        <ChevronDown
                                                            class="h-3.5 w-3.5"
                                                        />
                                                    </button>
                                                </div>
                                            </div>

                                            <!-- Essay -->
                                            <div
                                                v-else-if="
                                                    question.type === 'essay'
                                                "
                                                class="w-full"
                                            >
                                                <div
                                                    class="group/textarea relative"
                                                >
                                                    <textarea
                                                        :value="
                                                            textAnswer(qIndex)
                                                        "
                                                        @input="
                                                            setTextAnswer(
                                                                qIndex,
                                                                $event,
                                                            )
                                                        "
                                                        rows="10"
                                                        placeholder="Write your answer here..."
                                                        class="min-h-[220px] w-full resize-y rounded-2xl border border-border/80 bg-background/70 px-4 py-3.5 text-sm leading-relaxed transition-all outline-none placeholder:text-muted-foreground/50 focus:border-emerald-500/60 focus:ring-2 focus:ring-emerald-500/15 dark:border-white/[0.1] dark:bg-white/[0.04]"
                                                    ></textarea>
                                                    <div
                                                        class="mt-2 flex items-center justify-end"
                                                    >
                                                        <span
                                                            data-testid="exam-essay-word-count"
                                                            class="rounded-full border border-border/70 bg-muted/30 px-2.5 py-0.5 text-[11px] font-medium text-muted-foreground tabular-nums dark:border-white/[0.08] dark:bg-white/[0.04]"
                                                        >
                                                            {{
                                                                essayWordCount(
                                                                    qIndex,
                                                                )
                                                            }}
                                                            {{
                                                                essayWordCount(
                                                                    qIndex,
                                                                ) === 1
                                                                    ? 'word'
                                                                    : 'words'
                                                            }}
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Tablet (md–lg): no sidebar, so submit lives
                                     under the question grid. Desktop lg+ uses
                                     the sidebar Submit; mobile uses the inline
                                     button above. -->
                                <button
                                    @click="submitPart"
                                    :disabled="isSubmitting"
                                    data-testid="exam-tablet-submit"
                                    class="submit-celebration-btn group relative mt-2 hidden h-12 w-full items-center justify-center gap-2 overflow-hidden rounded-full bg-primary px-5 text-sm font-semibold text-primary-foreground shadow-sm transition-all hover:bg-primary/90 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-50 md:flex lg:hidden"
                                >
                                    <div
                                        class="absolute inset-0 w-1/3 -translate-x-full skew-x-[-12deg] bg-white/20 transition-transform duration-700 group-hover:translate-x-[400%]"
                                    ></div>
                                    {{
                                        isSubmitting
                                            ? currentPartHasEssay
                                                ? 'Checking...'
                                                : 'Submitting...'
                                            : 'Submit this part'
                                    }}
                                    <ArrowRight
                                        class="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                    />
                                </button>
                            </div>

                            <!-- Progress Navigator (Mini-Map) - Question status overview -->
                            <!-- bottom-24 leaves room for the desktop sticky
                                 footer so the sidebar Submit stays visible on
                                 short screens. data-lenis-prevent keeps wheel /
                                 trackpad scroll on this chart instead of the
                                 question list when there are many items. -->
                            <div
                                v-if="selectedPart && examStarted"
                                data-lenis-prevent
                                class="fixed top-24 right-8 bottom-24 z-50 hidden w-80 overflow-x-hidden lg:flex lg:flex-col lg:gap-4 lg:overflow-y-auto"
                            >
                                <div
                                    ref="progressBoxRef"
                                    data-lenis-prevent
                                    data-testid="exam-progress-chart"
                                    @wheel.stop
                                    class="group relative shrink-0 touch-pan-y overflow-x-hidden overflow-y-auto overscroll-contain rounded-[24px] border border-border/80 bg-card p-5 shadow-sm dark:border-white/[0.08] dark:bg-[#111113]"
                                >
                                    <!-- Background Glow -->
                                    <div
                                        class="absolute -top-20 -right-20 h-40 w-40 rounded-full bg-primary/5 blur-3xl transition-colors duration-700 group-hover:bg-primary/10"
                                    ></div>

                                    <div class="relative space-y-5">
                                        <div
                                            class="flex items-center justify-between"
                                        >
                                            <h3
                                                class="text-xs font-medium text-muted-foreground"
                                            >
                                                Progress
                                            </h3>
                                            <div
                                                class="rounded-md border border-primary/20 bg-primary/10 px-2 py-1 text-[10px] font-semibold text-primary tabular-nums"
                                            >
                                                {{ answeredCount }}/{{
                                                    selectedPart!.questions!
                                                        .length
                                                }}
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-5 gap-3">
                                            <button
                                                v-for="(
                                                    _, qIndex
                                                ) in selectedPart!.questions"
                                                :key="qIndex"
                                                @click.prevent="
                                                    scrollToQuestion(qIndex)
                                                "
                                                class="group/nav-item relative flex aspect-square cursor-pointer items-center justify-center rounded-lg border border-border/40 text-xs font-bold transition-all duration-300"
                                                :class="[
                                                    qIndex ===
                                                    visibleQuestionIndex
                                                        ? 'scale-110 border-primary bg-primary text-primary-foreground shadow-lg ring-2 shadow-primary/40 ring-primary/30'
                                                        : getQuestionStatus(
                                                                qIndex,
                                                            ) === 'answered'
                                                          ? 'scale-105 border-primary/70 bg-primary/10 text-primary shadow-lg shadow-primary/20'
                                                          : getQuestionStatus(
                                                                  qIndex,
                                                              ) === 'flagged'
                                                            ? 'border-[#E0AF68] bg-[#E0AF68]/20 text-[#E0AF68] shadow-sm'
                                                            : 'bg-muted/30 text-muted-foreground hover:border-primary/50 hover:bg-muted/50',
                                                ]"
                                            >
                                                {{ qIndex + 1 }}

                                                <!-- Flag indicator -->
                                                <div
                                                    v-if="
                                                        flaggedQuestions.has(
                                                            qIndex,
                                                        )
                                                    "
                                                    class="absolute -top-1 -right-1 h-2.5 w-2.5 border border-card bg-[#CB7676] shadow-sm"
                                                ></div>
                                            </button>
                                        </div>

                                        <div
                                            class="space-y-4 border-t border-border/20 pt-6"
                                        >
                                            <div
                                                class="flex items-center justify-between"
                                            >
                                                <div
                                                    class="flex flex-col gap-1"
                                                >
                                                    <span
                                                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                                        >Current Progress</span
                                                    >
                                                    <span
                                                        v-if="
                                                            unansweredCount ===
                                                            0
                                                        "
                                                        class="progress-pct mb-1 inline-flex items-center gap-1.5 text-[10px] font-black tracking-widest text-[#4D9375] uppercase"
                                                    >
                                                        <CheckCircle2
                                                            class="h-3 w-3"
                                                        />
                                                        All Answered
                                                    </span>
                                                    <span
                                                        class="text-xl font-bold text-foreground"
                                                        >{{
                                                            Math.round(
                                                                (answeredCount /
                                                                    selectedPart!
                                                                        .questions!
                                                                        .length) *
                                                                    100,
                                                            )
                                                        }}%</span
                                                    >
                                                </div>
                                                <Trophy
                                                    class="h-6 w-6 text-primary/20"
                                                />
                                            </div>
                                            <div
                                                class="h-2 w-full overflow-hidden rounded-full bg-muted/60 dark:bg-white/[0.08]"
                                            >
                                                <div
                                                    class="h-full rounded-full bg-emerald-500 transition-all duration-500 ease-out"
                                                    :style="{
                                                        width: `${(answeredCount / selectedPart!.questions!.length) * 100}%`,
                                                    }"
                                                ></div>
                                            </div>
                                        </div>

                                        <!-- Quick Stats -->
                                        <div
                                            class="grid grid-cols-2 gap-4 pt-2"
                                        >
                                            <div class="flex flex-col gap-1">
                                                <span
                                                    class="text-[11px] font-medium text-muted-foreground"
                                                    >Flagged</span
                                                >
                                                <span
                                                    class="flex items-center gap-1.5 text-xs font-semibold text-amber-600 tabular-nums dark:text-[#E0AF68]"
                                                >
                                                    <Flag
                                                        class="h-3.5 w-3.5 fill-amber-500/20"
                                                    />
                                                    {{ flaggedQuestions.size }}
                                                </span>
                                            </div>
                                            <div class="flex flex-col gap-1">
                                                <span
                                                    class="text-[11px] font-medium text-muted-foreground"
                                                    >Est. time</span
                                                >
                                                <span
                                                    class="flex items-center gap-1.5 text-xs font-semibold text-foreground tabular-nums"
                                                >
                                                    <Zap
                                                        class="h-3.5 w-3.5 text-brand"
                                                    />
                                                    {{
                                                        estimatedFinishMinutes ||
                                                        '--'
                                                    }}m
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Exam Summary card (pinned at bottom, never scrolls away) -->
                                <div
                                    class="flex-shrink-0 rounded-[24px] border border-border/80 bg-card p-5 shadow-sm dark:border-white/[0.08] dark:bg-[#111113]"
                                >
                                    <h4
                                        class="mb-3 text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        Question Status
                                    </h4>
                                    <div class="space-y-3">
                                        <!-- Answered count -->
                                        <div
                                            class="flex items-center justify-between border-b border-border/10 pb-2"
                                        >
                                            <span
                                                class="text-[9px] font-bold tracking-widest text-muted-foreground/70 uppercase"
                                                >Answered</span
                                            >
                                            <span
                                                class="font-mono text-xs font-black text-[#4D9375]"
                                                >{{ answeredCount }}
                                                /
                                                {{
                                                    selectedPart?.questions
                                                        ?.length ?? 0
                                                }}</span
                                            >
                                        </div>

                                        <!-- Unanswered count -->
                                        <div
                                            class="flex items-center justify-between border-b border-border/10 pb-2"
                                        >
                                            <span
                                                class="text-[9px] font-bold tracking-widest text-muted-foreground/70 uppercase"
                                                >Unanswered</span
                                            >
                                            <span
                                                class="font-mono text-xs font-black"
                                                :class="
                                                    unansweredCount > 0
                                                        ? 'text-[#CB7676]'
                                                        : 'text-[#4D9375]'
                                                "
                                                >{{
                                                    unansweredCount > 0
                                                        ? unansweredCount
                                                        : 'None'
                                                }}</span
                                            >
                                        </div>

                                        <!-- Flagged count -->
                                        <div
                                            class="flex items-center justify-between border-b border-border/10 pb-2"
                                        >
                                            <span
                                                class="text-[9px] font-bold tracking-widest text-muted-foreground/70 uppercase"
                                                >Flagged</span
                                            >
                                            <span
                                                class="font-mono text-xs font-black text-[#E0AF68]"
                                                >{{
                                                    flaggedQuestions.size > 0
                                                        ? flaggedQuestions.size
                                                        : 'None'
                                                }}</span
                                            >
                                        </div>

                                        <!-- Time remaining -->
                                        <div
                                            class="flex items-center justify-between pt-1"
                                        >
                                            <span
                                                class="text-[9px] font-bold tracking-widest text-muted-foreground/70 uppercase"
                                                >Time Left</span
                                            >
                                            <span
                                                class="font-mono text-xs font-black"
                                                :class="
                                                    timeLeftSeconds < 300
                                                        ? 'text-[#CB7676]'
                                                        : 'text-primary'
                                                "
                                                >{{ formattedTime }}</span
                                            >
                                        </div>
                                    </div>

                                    <!-- Action buttons -->
                                    <div class="mt-4 space-y-2">
                                        <button
                                            v-if="firstUnansweredIndex >= 0"
                                            @click.prevent="
                                                scrollToQuestion(
                                                    firstUnansweredIndex,
                                                )
                                            "
                                            class="flex w-full items-center justify-center gap-2 rounded-lg border border-[#CB7676]/30 bg-[#CB7676]/10 px-3 py-2 text-[11px] font-semibold text-[#CB7676] transition-colors hover:bg-[#CB7676]/20"
                                        >
                                            <ArrowRight class="h-3 w-3" />
                                            Jump to Unanswered
                                        </button>

                                        <!-- Submit part -->
                                        <button
                                            @click="submitPart"
                                            :disabled="isSubmitting"
                                            class="submit-celebration-btn group relative flex h-11 w-full items-center justify-center gap-2 overflow-hidden rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground shadow-sm transition-all hover:bg-primary/90 active:scale-[0.99] disabled:cursor-not-allowed disabled:opacity-50"
                                        >
                                            <!-- Shine effect on hover -->
                                            <div
                                                class="absolute inset-0 w-1/3 -translate-x-full skew-x-[-12deg] bg-white/20 transition-transform duration-700 group-hover:translate-x-[400%]"
                                            ></div>
                                            <ArrowRight
                                                class="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5"
                                            />
                                            {{
                                                isSubmitting
                                                    ? currentPartHasEssay
                                                        ? 'Checking your answers...'
                                                        : 'Submitting...'
                                                    : 'Submit this part'
                                            }}
                                        </button>

                                        <button
                                            v-if="firstFlaggedIndex >= 0"
                                            @click.prevent="jumpToNextFlagged"
                                            class="flex w-full items-center justify-center gap-2 rounded-lg border border-[#E0AF68]/30 bg-[#E0AF68]/10 px-3 py-2 text-[11px] font-semibold text-[#E0AF68] transition-colors hover:bg-[#E0AF68]/20"
                                        >
                                            <Flag
                                                class="h-3 w-3 fill-[#E0AF68]/20"
                                            />
                                            Jump to Next Flagged
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- ═══════════════════════════════════════════════════════ -->
                <!-- ═════════════════════════════════════════════════════════════════ -->

                <!-- ═══ MOBILE: Progress Right Drawer ═══ -->
                <div v-if="selectedPart && examStarted" class="md:hidden">
                    <!-- Overlay backdrop -->
                    <transition name="modal-fade">
                        <div
                            v-if="showMobileProgress"
                            class="fixed inset-0 z-[70] bg-black/40 backdrop-blur-sm"
                            @click="showMobileProgress = false"
                        />
                    </transition>

                    <!-- Right drawer -->
                    <transition name="slide-right">
                        <div
                            v-if="showMobileProgress"
                            data-lenis-prevent
                            @wheel.stop
                            class="fixed top-0 right-0 bottom-0 z-[80] w-[85vw] max-w-[320px] overflow-y-auto rounded-l-3xl border-l border-border/80 bg-card/95 p-5 shadow-2xl backdrop-blur-2xl dark:border-white/[0.08] dark:bg-[#111113]/95"
                            :style="{
                                paddingTop:
                                    'max(1.25rem, env(safe-area-inset-top, 0px))',
                                paddingBottom:
                                    'max(2rem, calc(env(safe-area-inset-bottom, 0px) + 0.5rem))',
                            }"
                        >
                            <!-- Drawer edge handle -->
                            <div
                                class="absolute top-1/2 left-2 h-10 w-1 -translate-y-1/2 rounded-full bg-muted-foreground/20"
                            />

                            <!-- Header -->
                            <div class="mb-5 flex items-center justify-between">
                                <div>
                                    <h3
                                        class="text-sm font-bold text-foreground"
                                    >
                                        Progress
                                    </h3>
                                    <p
                                        class="text-[10px] text-muted-foreground"
                                    >
                                        {{ answeredCount }} of
                                        {{ selectedPart!.questions!.length }}
                                        answered
                                    </p>
                                </div>
                                <button
                                    @click="showMobileProgress = false"
                                    class="rounded-lg border border-border/40 p-1.5 text-muted-foreground transition-all hover:bg-muted/30"
                                >
                                    <X class="h-4 w-4" />
                                </button>
                            </div>

                            <!-- Question grid -->
                            <!-- Question grid (compact, wrapping layout) -->
                            <div class="mb-5 flex flex-wrap gap-1.5">
                                <button
                                    v-for="(_, qIndex) in selectedPart!
                                        .questions"
                                    :key="qIndex"
                                    @click="
                                        mobileQuestionIndex = qIndex;
                                        visibleQuestionIndex = qIndex;
                                        showMobileProgress = false;
                                        scrollToQuestion(qIndex);
                                    "
                                    class="group/nav-item relative flex h-8 min-w-[2rem] items-center justify-center rounded-md border px-1.5 text-[11px] font-bold tabular-nums transition-all duration-200"
                                    :class="[
                                        qIndex === mobileQuestionIndex
                                            ? 'border-primary bg-primary text-primary-foreground shadow-sm ring-1 ring-primary/30'
                                            : getQuestionStatus(qIndex) ===
                                                'answered'
                                              ? 'border-primary/60 bg-primary/10 text-primary'
                                              : getQuestionStatus(qIndex) ===
                                                  'flagged'
                                                ? 'border-[#E0AF68] bg-[#E0AF68]/20 text-[#E0AF68]'
                                                : 'border-border/40 bg-muted/20 text-muted-foreground hover:border-primary/40 hover:bg-muted/40',
                                    ]"
                                >
                                    {{ qIndex + 1 }}
                                    <div
                                        v-if="flaggedQuestions.has(qIndex)"
                                        class="absolute -top-0.5 -right-0.5 h-1.5 w-1.5 rounded-full bg-[#E0AF68] shadow-sm"
                                    />
                                </button>
                            </div>

                            <!-- Quick stats -->
                            <div
                                class="mb-4 flex items-center justify-between rounded-lg border border-border/30 bg-muted/20 px-3.5 py-2.5"
                            >
                                <div
                                    class="flex items-center gap-2 text-[10px] text-muted-foreground"
                                >
                                    <Flag class="h-3 w-3 text-[#E0AF68]" />
                                    Flagged: {{ flaggedQuestions.size }}
                                </div>
                                <div
                                    class="flex items-center gap-2 text-[10px] text-muted-foreground"
                                >
                                    <Zap class="h-3 w-3 text-primary" />
                                    Est:
                                    {{ estimatedFinishMinutes || '--' }} min
                                </div>
                            </div>

                            <!-- Submit button (gated until all items are answered on mobile) -->
                            <button
                                v-if="unansweredCount === 0"
                                type="button"
                                @click="submitFromSheet"
                                :disabled="isSubmitting"
                                class="min-h-11 w-full rounded-full bg-emerald-600 py-3 text-xs font-semibold text-white shadow-sm transition-all hover:bg-emerald-500 active:scale-[0.98] disabled:opacity-50"
                            >
                                <template v-if="isSubmitting"
                                    >Submitting...</template
                                >
                                <template v-else>Submit Answers</template>
                            </button>
                            <button
                                v-else
                                type="button"
                                @click="jumpToFirstUnanswered"
                                class="min-h-11 w-full rounded-full border border-border/80 bg-muted/30 py-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground dark:border-white/[0.1] dark:bg-white/[0.04]"
                            >
                                Answer {{ unansweredCount }} remaining to submit
                            </button>
                        </div>
                    </transition>
                </div>

                <!--  UNANSWERED WARNING MODAL                                -->

                <!-- ═════════════════════════════════════════════════════════════════ -->

                <transition name="modal-fade">
                    <div
                        v-if="showUnansweredWarning"
                        class="fixed inset-0 z-[150] flex items-center justify-center bg-background/80 p-4 backdrop-blur-md"
                    >
                        <div
                            ref="unansweredWarningRef"
                            class="surface-card relative w-full max-w-md p-8 md:p-10"
                        >
                            <div
                                class="flex flex-col items-center gap-6 text-center"
                            >
                                <div
                                    class="flex h-14 w-14 items-center justify-center rounded-full bg-[#E0AF68]/10"
                                >
                                    <HelpCircle
                                        class="h-6 w-6 text-[#E0AF68]"
                                    />
                                </div>

                                <div class="space-y-2">
                                    <h3
                                        class="text-2xl font-semibold tracking-tight text-foreground"
                                    >
                                        {{
                                            isTimeoutSubmission
                                                ? "Time's Up!"
                                                : 'Almost There!'
                                        }}
                                    </h3>

                                    <p
                                        v-if="isTimeoutSubmission"
                                        class="mx-auto max-w-sm text-sm text-muted-foreground"
                                    >
                                        The time for this section has expired.
                                        Your progress will be saved
                                        automatically.
                                    </p>

                                    <p
                                        v-else
                                        class="mx-auto max-w-sm text-sm text-muted-foreground"
                                    >
                                        You have

                                        <span
                                            class="font-semibold text-[#E0AF68]"
                                            >{{ unansweredCount }}</span
                                        >

                                        unanswered question{{
                                            unansweredCount > 1 ? 's' : ''
                                        }}.
                                    </p>

                                    <p class="text-sm text-muted-foreground">
                                        {{
                                            isTimeoutSubmission
                                                ? 'Click below to proceed to the next section.'
                                                : 'You can go back to review them or submit as-is.'
                                        }}
                                    </p>
                                </div>

                                <div
                                    class="w-full rounded-xl border border-[#E0AF68]/20 bg-[#E0AF68]/[0.06] px-4 py-3"
                                >
                                    <FoxCompanion
                                        data-test="exam-submit-warning-fox"
                                        mascot="activities"
                                        :size="72"
                                        :show-message="false"
                                        label="Exam submit warning fox"
                                    >
                                        <p
                                            class="text-left text-sm leading-relaxed text-muted-foreground"
                                        >
                                            A quick review can help you catch
                                            anything before submitting.
                                        </p>
                                    </FoxCompanion>
                                </div>

                                <div class="flex w-full flex-col gap-3">
                                    <button
                                        @click="closeUnansweredWarning(true)"
                                        class="flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-6 py-3 text-sm font-medium text-primary-foreground shadow-sm transition-all hover:bg-primary/90 active:scale-[0.98]"
                                    >
                                        <span>{{
                                            isTimeoutSubmission
                                                ? 'Continue'
                                                : 'Submit Anyway'
                                        }}</span>

                                        <ArrowRight class="h-4 w-4" />
                                    </button>

                                    <button
                                        v-if="!isTimeoutSubmission"
                                        @click="closeUnansweredWarning(false)"
                                        class="w-full py-2 text-sm text-muted-foreground transition-colors hover:text-foreground"
                                    >
                                        Review Answers
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </transition>

                <!-- ═══════════════════════════════════════════════════════ -->
                <!-- ══════════════════════════════════════════════════════════════════════ -->

                <!--  START CONFIRMATION MODAL                               -->

                <!-- ══════════════════════════════════════════════════════════════════════ -->

                <transition name="modal-fade">
                    <div
                        v-if="showStartModal"
                        data-test="exam-start-modal"
                        role="dialog"
                        aria-modal="true"
                        class="fixed inset-0 z-[100] flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
                        @click.self="showStartModal = false"
                    >
                        <div
                            ref="startModalRef"
                            class="relative w-full max-w-[420px] rounded-3xl border border-border bg-card p-6 shadow-[0_24px_60px_-24px_rgb(0_0_0/0.35)] sm:p-7"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-3.5">
                                    <div
                                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand/10 text-brand"
                                        aria-hidden="true"
                                    >
                                        <Maximize class="h-5 w-5" />
                                    </div>
                                    <div class="min-w-0">
                                        <p
                                            class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                        >
                                            Before you begin
                                        </p>
                                        <h3
                                            class="mt-0.5 truncate text-lg leading-tight font-semibold tracking-tight text-foreground"
                                        >
                                            {{
                                                pendingPart
                                                    ? partTitleDisplay(
                                                          pendingPart,
                                                          pendingIndex || 0,
                                                      )
                                                    : `Part ${(pendingIndex || 0) + 1}`
                                            }}
                                        </h3>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    aria-label="Cancel"
                                    class="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                                    @click="showStartModal = false"
                                >
                                    <X class="h-4 w-4" />
                                </button>
                            </div>

                            <ul
                                class="mt-5 space-y-2.5 rounded-2xl border border-border/70 bg-muted/40 p-4 text-left text-sm leading-relaxed text-muted-foreground"
                            >
                                <li class="flex items-start gap-2.5">
                                    <Maximize
                                        class="mt-0.5 h-4 w-4 shrink-0 text-foreground/70"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        Full screen turns on for focus. Stay in
                                        this window until you finish.
                                    </span>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <CheckCircle2
                                        class="mt-0.5 h-4 w-4 shrink-0 text-foreground/70"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        You can review your answers before
                                        submitting.
                                    </span>
                                </li>
                            </ul>

                            <div class="mt-6 grid grid-cols-2 gap-2.5">
                                <button
                                    type="button"
                                    class="inline-flex h-11 cursor-pointer items-center justify-center rounded-xl border border-border bg-background px-4 text-sm font-medium text-foreground transition-colors hover:bg-muted"
                                    @click="showStartModal = false"
                                >
                                    Cancel
                                </button>
                                <button
                                    type="button"
                                    data-test="exam-confirm-start"
                                    class="inline-flex h-11 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-brand px-4 text-sm font-semibold text-white transition-[transform,opacity] duration-150 hover:opacity-95 active:scale-[0.98]"
                                    @click="confirmStart"
                                >
                                    Start Part
                                    <ArrowRight class="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    </div>
                </transition>

                <!-- ═════════════════════════════════════════════════════════════════ -->

                <!--  FULLSCREEN LOCKOUT MODAL                               -->

                <!-- ═════════════════════════════════════════════════════════════════ -->

                <transition name="modal-fade">
                    <div
                        v-if="showFullscreenLockout"
                        class="fixed inset-0 z-[200] flex items-center justify-center bg-background/80 p-4 backdrop-blur-md"
                    >
                        <div
                            ref="lockoutModalRef"
                            class="surface-card relative w-full max-w-md p-8 md:p-10"
                        >
                            <div
                                class="flex flex-col items-center gap-6 text-center"
                            >
                                <div
                                    class="flex h-14 w-14 items-center justify-center rounded-full bg-[#E0AF68]/10"
                                >
                                    <AlertCircle
                                        class="h-6 w-6 text-[#E0AF68]"
                                    />
                                </div>

                                <div class="space-y-2">
                                    <h3
                                        class="text-2xl font-semibold tracking-tight text-foreground"
                                    >
                                        Focus Mode Required
                                    </h3>

                                    <p
                                        class="mx-auto max-w-sm text-sm text-muted-foreground"
                                    >
                                        Please return to full screen to continue
                                        your exam. This helps maintain a fair
                                        testing environment.
                                    </p>
                                </div>

                                <div
                                    class="w-full rounded-xl border border-[#E0AF68]/20 bg-[#E0AF68]/[0.06] px-4 py-3"
                                >
                                    <FoxCompanion
                                        data-test="exam-focus-warning-fox"
                                        mascot="activities"
                                        :size="72"
                                        :show-message="false"
                                        label="Exam focus warning fox"
                                    >
                                        <p
                                            class="text-left text-sm leading-relaxed text-muted-foreground"
                                        >
                                            You’re close — return to focus mode
                                            when you’re ready.
                                        </p>
                                    </FoxCompanion>
                                </div>

                                <button
                                    @click="reEnterFullscreen"
                                    class="flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-6 py-3 text-sm font-medium text-primary-foreground shadow-sm transition-all hover:bg-primary/90 active:scale-[0.98]"
                                >
                                    <Maximize class="h-4 w-4" />

                                    Return to Full Screen
                                </button>
                            </div>
                        </div>
                    </div>
                </transition>

                <!-- ═════════════════════════════════════════════════════════════════ -->

                <!--  SUCCESS MODAL OVERLAY                                  -->

                <!-- ═════════════════════════════════════════════════════════════════ -->

                <transition name="modal-fade">
                    <div
                        v-if="showSuccessModal"
                        data-test="exam-result-modal"
                        role="dialog"
                        aria-modal="true"
                        class="fixed inset-0 z-[100] flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
                    >
                        <div
                            ref="successModalRef"
                            class="relative w-full max-w-[420px] rounded-[24px] border border-border/80 bg-card p-6 shadow-[0_24px_60px_-24px_rgb(0_0_0/0.6)] sm:p-7 dark:border-white/[0.1] dark:bg-[#111113]"
                        >
                            <div class="flex items-center gap-3.5">
                                <div
                                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-emerald-500/12 text-emerald-600 dark:text-emerald-400"
                                    aria-hidden="true"
                                >
                                    <CheckCircle2 class="h-5 w-5" />
                                </div>
                                <div class="min-w-0">
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        {{
                                            partsPendingCount > 0
                                                ? 'Part saved'
                                                : 'Exam complete'
                                        }}
                                    </p>
                                    <h3
                                        class="mt-0.5 text-lg leading-tight font-semibold tracking-tight text-foreground"
                                    >
                                        {{
                                            partsPendingCount > 0
                                                ? 'Part complete'
                                                : 'All parts submitted'
                                        }}
                                    </h3>
                                </div>
                            </div>

                            <p
                                class="mt-3 text-sm leading-relaxed text-muted-foreground"
                            >
                                {{
                                    partsPendingCount > 0
                                        ? `Your answers are saved. ${partsPendingCount} part${partsPendingCount === 1 ? '' : 's'} remaining in this exam.`
                                        : 'Your answers have been recorded.'
                                }}
                            </p>

                            <!-- Progress / Score Info -->
                            <div
                                v-if="partsPendingCount > 0"
                                class="mt-4 flex items-center justify-between rounded-2xl border border-border/70 bg-muted/35 px-4 py-3 text-sm"
                            >
                                <span class="text-muted-foreground">
                                    Remaining
                                </span>
                                <span
                                    class="font-semibold text-foreground tabular-nums"
                                >
                                    {{ partsPendingCount }} part{{
                                        partsPendingCount === 1 ? '' : 's'
                                    }}
                                </span>
                            </div>

                            <!-- Final Score Reveal -->
                            <div v-else class="mt-5">
                                <div
                                    v-if="isAwaitingTeacherReview"
                                    class="rounded-2xl border border-amber-500/25 bg-amber-500/8 p-4 text-left"
                                >
                                    <p
                                        class="text-sm font-semibold text-foreground"
                                    >
                                        Awaiting teacher review
                                    </p>
                                    <p
                                        class="mt-1 text-xs leading-relaxed text-muted-foreground"
                                    >
                                        Your essay is saved. Teacher-graded
                                        essays remain pending, while automatic
                                        AI scores are applied as soon as grading
                                        finishes.
                                    </p>
                                </div>

                                <div
                                    v-else-if="isCalculatingScore"
                                    class="flex items-center justify-center gap-3 rounded-2xl border border-border/70 bg-muted/35 py-6"
                                >
                                    <div
                                        class="h-5 w-5 animate-spin rounded-full border-2 border-brand border-t-transparent"
                                    ></div>
                                    <p class="text-sm text-muted-foreground">
                                        {{
                                            currentPartHasEssay
                                                ? 'Reviewing your essay…'
                                                : 'Calculating your score…'
                                        }}
                                    </p>
                                </div>

                                <div
                                    v-else
                                    class="rounded-2xl border border-border/70 bg-muted/35 p-5 text-center"
                                >
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        Final score
                                    </p>
                                    <div
                                        class="mt-1.5 flex items-baseline justify-center gap-1.5"
                                    >
                                        <span
                                            class="text-4xl font-bold tracking-tight text-foreground tabular-nums sm:text-5xl"
                                            >{{ displayedScore }}</span
                                        >
                                        <span
                                            class="text-lg font-medium text-muted-foreground/60 tabular-nums"
                                            >/ {{ totalPossiblePoints }}</span
                                        >
                                    </div>

                                    <div
                                        v-if="isExamPendingReview"
                                        class="mt-3 inline-flex items-center gap-1.5 text-xs font-medium text-amber-600 dark:text-amber-400"
                                    >
                                        <Clock class="h-3.5 w-3.5" />
                                        <span>Awaiting review</span>
                                    </div>

                                    <div
                                        v-else
                                        class="mt-3 inline-flex items-center gap-1.5 text-xs font-medium"
                                        :class="feedbackContent.color"
                                    >
                                        <component
                                            :is="feedbackContent.icon"
                                            class="h-3.5 w-3.5"
                                        />
                                        <span>{{ feedbackContent.text }}</span>
                                    </div>
                                </div>
                            </div>

                            <button
                                type="button"
                                data-test="exam-result-continue"
                                class="mt-6 inline-flex h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-brand px-5 text-sm font-semibold text-white transition-[transform,opacity] duration-150 hover:opacity-95 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50"
                                @click="continueFromSuccess"
                            >
                                <span>{{
                                    isCalculatingScore
                                        ? currentPartHasEssay
                                            ? 'Continue while reviewing'
                                            : 'Calculating…'
                                        : partsPendingCount > 0
                                          ? 'Continue to Next Part'
                                          : xpAward
                                            ? 'View XP Earned'
                                            : 'Back to Exams'
                                }}</span>

                                <ArrowRight
                                    v-if="!isCalculatingScore"
                                    class="h-4 w-4"
                                />

                                <div
                                    v-else
                                    class="h-4 w-4 animate-spin rounded-full border-2 border-white/25 border-t-white"
                                ></div>
                            </button>
                        </div>
                    </div>
                </transition>

                <!-- XP reward breakdown shown after the final score. Academic
                     points stay in the score modal; this modal only shows XP. -->
                <transition name="modal-fade">
                    <div
                        v-if="showXpModal && xpAward"
                        data-test="exam-xp-modal"
                        role="dialog"
                        aria-modal="true"
                        class="fixed inset-0 z-[100] flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm"
                    >
                        <div
                            class="w-full max-w-[420px] rounded-[24px] border border-border/80 bg-card p-6 shadow-[0_24px_60px_-24px_rgb(0_0_0/0.6)] sm:p-7 dark:border-white/[0.1] dark:bg-[#111113]"
                        >
                            <div class="flex items-center gap-3.5">
                                <div
                                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand/10 text-brand"
                                    aria-hidden="true"
                                >
                                    <Zap class="h-5 w-5" />
                                </div>
                                <div class="min-w-0">
                                    <p
                                        class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        Progress reward
                                    </p>
                                    <h3
                                        class="mt-0.5 text-lg leading-tight font-semibold tracking-tight text-foreground tabular-nums"
                                    >
                                        +{{ xpAward.total_xp }} XP earned
                                    </h3>
                                </div>
                            </div>

                            <p
                                class="mt-3 text-sm leading-relaxed text-muted-foreground"
                            >
                                Your exam score remains separate from these
                                level-up rewards.
                            </p>

                            <div
                                class="mt-5 divide-y divide-border/60 rounded-2xl border border-border/70 bg-muted/30 text-left"
                            >
                                <div
                                    class="flex items-center justify-between px-4 py-3"
                                >
                                    <span class="text-sm text-muted-foreground"
                                        >Completed all parts</span
                                    >
                                    <strong
                                        class="text-sm font-semibold text-foreground tabular-nums"
                                        >+{{ xpAward.completion_xp }} XP</strong
                                    >
                                </div>
                                <div
                                    class="flex items-center justify-between px-4 py-3"
                                >
                                    <span class="text-sm text-muted-foreground"
                                        >Submitted on time</span
                                    >
                                    <strong
                                        class="text-sm font-semibold tabular-nums"
                                        :class="
                                            xpAward.on_time_xp > 0
                                                ? 'text-foreground'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        +{{ xpAward.on_time_xp }} XP
                                    </strong>
                                </div>
                                <div
                                    class="flex items-center justify-between px-4 py-3"
                                >
                                    <span class="text-sm text-muted-foreground">
                                        Accuracy bonus
                                        <span
                                            v-if="
                                                xpAward.accuracy_percentage !==
                                                null
                                            "
                                            class="tabular-nums"
                                        >
                                            ({{ xpAward.accuracy_percentage }}%)
                                        </span>
                                    </span>
                                    <strong
                                        v-if="!xpAward.accuracy_pending"
                                        class="text-sm font-semibold tabular-nums"
                                        :class="
                                            xpAward.accuracy_xp > 0
                                                ? 'text-foreground'
                                                : 'text-muted-foreground'
                                        "
                                    >
                                        +{{ xpAward.accuracy_xp }} XP
                                    </strong>
                                    <span
                                        v-else
                                        class="text-xs font-medium text-amber-600 dark:text-amber-400"
                                        >Pending grading</span
                                    >
                                </div>
                            </div>

                            <button
                                type="button"
                                data-test="exam-xp-close"
                                class="mt-6 inline-flex h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-brand px-5 text-sm font-semibold text-white transition-[transform,opacity] duration-150 hover:opacity-95 active:scale-[0.98]"
                                @click="closeXpModal"
                            >
                                Back to Exams
                                <ArrowRight class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </transition>

                <!-- ─── STICKY EXAM HEADER/FOOTER (shows when a part is being taken) ─── -->
                <!-- On mobile: pinned to the top so the timer, title, and
                     progress trigger are always visible. The Submit button
                     lives inline below the Prev/Next controls instead of
                     floating over this bar.
                     On desktop: pinned to the bottom for timer / progress /
                     save status. Submit stays in the sidebar so it is not
                     duplicated here. -->
                <transition name="modal-fade">
                    <div
                        v-if="examStarted && selectedPart && !showSuccessModal"
                        class="exam-sticky-header fixed top-0 right-0 left-0 z-[90] border-b border-border/80 bg-card/95 shadow-[0_2px_12px_-4px_rgba(0,0,0,0.1)] backdrop-blur-xl md:top-auto md:bottom-0 md:border-t md:border-b-0 md:shadow-[0_-2px_12px_-4px_rgba(0,0,0,0.1)] dark:border-white/[0.08] dark:bg-[#111113]/95"
                        :style="{
                            paddingTop: 'env(safe-area-inset-top, 0px)',
                        }"
                    >
                        <!-- Submission failure banner: tells the student the
                             answers were NOT recorded so they can retry instead
                             of unknowingly re-answering everything. -->
                        <div
                            v-if="submitError"
                            class="flex items-center justify-center gap-2 border-b border-[#CB7676]/20 bg-[#CB7676]/10 px-4 py-1.5 text-[11px] font-semibold text-[#CB7676] dark:text-[#CB7676]"
                        >
                            <AlertCircle class="h-3.5 w-3.5 shrink-0" />
                            <span>{{ submitError }}</span>
                        </div>
                        <div
                            class="mx-auto flex max-w-screen-2xl items-center gap-3 px-3 py-2.5 md:gap-5 md:px-6"
                        >
                            <!-- Part title (left) -->
                            <div class="flex min-w-0 flex-1 items-center gap-2">
                                <div
                                    class="h-2 w-2 shrink-0 animate-pulse rounded-full bg-primary"
                                ></div>
                                <div class="flex min-w-0 flex-col">
                                    <span
                                        class="text-[9px] leading-none font-bold tracking-widest text-muted-foreground uppercase"
                                        >Part
                                        {{
                                            String(
                                                Math.max(selectedPartIndex, 0) +
                                                    1,
                                            ).padStart(2, '0')
                                        }}
                                        of
                                        {{
                                            String(exam.parts.length).padStart(
                                                2,
                                                '0',
                                            )
                                        }}</span
                                    >
                                    <span
                                        class="truncate text-sm leading-tight font-bold text-foreground"
                                        >{{
                                            partTitleDisplay(
                                                selectedPart,
                                                Math.max(selectedPartIndex, 0),
                                            )
                                        }}</span
                                    >
                                    <span
                                        v-if="exam.set?.title"
                                        class="mt-0.5 inline-flex items-center gap-1 text-[10px] leading-none font-bold text-brand"
                                    >
                                        <Layers class="h-3 w-3" />
                                        {{ exam.set.title }}
                                    </span>
                                </div>
                            </div>

                            <!-- Progress (center, hidden on small) -->
                            <div
                                class="hidden min-w-[200px] items-center gap-3 md:flex"
                            >
                                <span
                                    class="text-[10px] font-bold whitespace-nowrap text-muted-foreground"
                                >
                                    {{ answeredCount }} /
                                    {{ selectedPart.questions?.length ?? 0 }}
                                </span>
                                <div
                                    class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted/40"
                                >
                                    <div
                                        class="h-full rounded-full bg-primary transition-all duration-500 ease-out"
                                        :style="{ width: `${partProgress}%` }"
                                    ></div>
                                </div>
                                <span
                                    class="text-[10px] font-bold whitespace-nowrap text-primary tabular-nums"
                                    >{{ Math.round(partProgress) }}%</span
                                >
                            </div>

                            <!-- Durable answer sync status -->
                            <div
                                data-testid="exam-answer-save-status"
                                class="sync-heartbeat hidden shrink-0 items-center gap-1.5 text-[10px] font-semibold sm:flex"
                                :class="
                                    answerSaveState === 'error'
                                        ? 'text-[#E0AF68]'
                                        : 'text-[#4D9375]'
                                "
                            >
                                <AlertCircle
                                    v-if="answerSaveState === 'error'"
                                    class="h-3.5 w-3.5"
                                />
                                <CheckCircle2 v-else class="h-3.5 w-3.5" />
                                <span v-if="answerSaveState === 'saving'"
                                    >Saving answers...</span
                                >
                                <span v-else-if="answerSaveState === 'error'"
                                    >Local backup — reconnecting</span
                                >
                                <span v-else-if="lastSavedAt"
                                    >Server saved {{ lastSavedAt }}</span
                                >
                                <span v-else>Server autosave ready</span>
                            </div>

                            <!-- Timer (right) -->
                            <!-- Mobile progress trigger: tap to open the
                                 question-grid right drawer. Lives inside the
                                 sticky header so it's never hidden behind it
                                 (the old standalone floating button was
                                 obscured by this header's z-[90]). -->
                            <button
                                @click="
                                    showMobileProgress = !showMobileProgress
                                "
                                class="flex shrink-0 items-center gap-1.5 rounded-xl border border-primary/30 bg-primary/10 px-2.5 py-1.5 text-[11px] font-black text-primary tabular-nums transition-colors active:scale-95 md:hidden"
                            >
                                <Grid3x3 class="h-3.5 w-3.5" />
                                {{ answeredCount }}/{{
                                    selectedPart!.questions!.length
                                }}
                            </button>
                            <div
                                class="flex shrink-0 items-center gap-2 rounded-xl border px-3 py-1.5 transition-colors"
                                :class="
                                    timeLeftSeconds < 60
                                        ? 'animate-pulse border-[#CB7676]/40 bg-[#CB7676]/15 text-[#CB7676]'
                                        : timeLeftSeconds < 300
                                          ? 'border-[#E0AF68]/40 bg-[#E0AF68]/15 text-[#E0AF68] dark:text-[#E0AF68]'
                                          : 'border-primary/30 bg-primary/10 text-primary'
                                "
                            >
                                <Clock class="h-4 w-4" />
                                <span
                                    class="font-mono text-base font-bold tracking-tight tabular-nums"
                                    >{{ formattedTime }}</span
                                >
                            </div>
                        </div>

                        <!-- Thin mobile progress line: answers recorded in this part. -->
                        <div
                            class="h-0.5 w-full bg-muted/50 md:hidden"
                            role="progressbar"
                            aria-label="Part progress"
                            :aria-valuenow="Math.round(partProgress)"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        >
                            <div
                                class="h-full bg-brand transition-all duration-500 ease-out"
                                :style="{ width: `${partProgress}%` }"
                            ></div>
                        </div>
                    </div>
                </transition>
            </div>
        </template>
    </AppLayout>
</template>

<style scoped>
@reference "../../../css/app.css";

/* Keep saved global font preferences intact outside this page. */
.exam-system-font,
.exam-system-font :deep(*),
.student-ui.exam-theme-page.exam-system-font :deep(*) {
    font-family:
        system-ui,
        -apple-system,
        BlinkMacSystemFont,
        'Segoe UI',
        sans-serif !important;
}

.student-ui.exam-theme-page.exam-system-font .exam-hero {
    border-radius: 1rem;
    box-shadow: none;
    padding: 1rem;
}

.student-ui.exam-theme-page.exam-system-font .exam-part-card {
    min-height: 0;
}

@media (min-width: 768px) {
    .student-ui.exam-theme-page.exam-system-font .exam-hero {
        padding: 1.5rem;
    }
}

.pl-13 {
    padding-left: 3.25rem;
}

.animate-up {
    will-change: transform, opacity;
}

@media (prefers-reduced-motion: no-preference) and (hover: hover) and (pointer: fine) {
    .exam-part-card-available {
        transition: translate 150ms ease;
    }

    .exam-part-card-available:hover {
        translate: 0 -2px;
    }
}

@keyframes scan-horizontal {
    0% {
        transform: translateX(-100%);
    }
    100% {
        transform: translateX(1000%);
    }
}

.animate-scan-horizontal {
    animation: scan-horizontal 3s linear infinite;
}

.modal-fade-enter-active,
.modal-fade-leave-active {
    transition: opacity 0.3s ease;
}

.modal-fade-enter-from,
.modal-fade-leave-to {
    opacity: 0;
}

.modal-fade-enter-to,
.modal-fade-leave-from {
    opacity: 1;
}

.slide-right-enter-active,
.slide-right-leave-active {
    transition: transform 0.3s ease;
}

.slide-right-enter-from,
.slide-right-leave-to {
    transform: translateX(100%);
}

.slide-right-enter-to,
.slide-right-leave-from {
    transform: translateX(0);
}
</style>
