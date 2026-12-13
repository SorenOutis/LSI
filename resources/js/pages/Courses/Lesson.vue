<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    CheckCircle2,
    ChevronRight,
    ChevronLeft,
    CheckCheck,
    AlertCircle,
    RefreshCw,
    Sparkles,
    ArrowRight,
    Clock,
    FileText,
    BookOpen,
    LockKeyhole,
    ListTree,
    ArrowLeft,
} from 'lucide-vue-next';
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue';
import LessonCourseSidebar from '@/components/lesson/LessonCourseSidebar.vue';
import LessonIntroModal from '@/components/lesson/LessonIntroModal.vue';
import LessonOutline from '@/components/lesson/LessonOutline.vue';
import LessonProse from '@/components/lesson/LessonProse.vue';
import LessonReadingCompleteModal from '@/components/lesson/LessonReadingCompleteModal.vue';
import LessonReadingProgress from '@/components/lesson/LessonReadingProgress.vue';
import PathHero from '@/components/study/PathHero.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    lessonIntroFromHtml,
    removeIntroSentenceFromHtml,
} from '@/lib/lessonIntro';
import { extractLessonOutline } from '@/lib/lessonOutline';
import {
    revealAllTopics,
    groupContentIntoTopics,
    topicIdAtScroll,
} from '@/lib/lessonTopics';
import type { LessonTopic } from '@/lib/lessonTopics';
import { sanitizeRichHtml, stripRepeatedLessonTitle } from '@/lib/sanitizeHtml';
import { dashboard } from '@/routes';
import {
    complete as completeLessonRoute,
    explain as lessonExplainRoute,
    quiz as lessonQuizRoute,
} from '@/routes/courses/lesson';
import {
    complete as completeItemRoute,
    note as saveItemNoteRoute,
} from '@/routes/courses/lesson/items';
import { start as studyStart } from '@/routes/study';
import { start as studyLearnStart } from '@/routes/study/learn';
import { start as studyPracticeStart } from '@/routes/study/practice';
import type { BreadcrumbItem } from '@/types';

interface QuizResult {
    passed: boolean;
    score: number;
    passScore: number;
    totalQuestions: number;
    correctAnswers: number;
}

interface QuizQuestion {
    text?: string;
    question?: string;
    options: Array<{ text: string; is_correct?: boolean }>;
}

interface QuizData {
    id: number;
    questions: QuizQuestion[];
    passScore: number;
    allowedAttempts: number;
}

interface UserProgress {
    completed: boolean;
    quizScore: number | null;
    attempts: number;
    quizAnswers: Array<{
        questionIndex: number;
        selectedOptionIndex: number;
    }> | null;
    completedAt: string | null;
}

interface LessonItemData {
    id: number;
    type: string;
    type_label: string;
    title: string | null;
    estimated_minutes: number | null;
    is_required: boolean;
    completed: boolean;
    body: string | null;
    video_url: string | null;
    transcript: string | null;
    note: string | null;
    deck: {
        id: number;
        title: string;
        slug: string;
        unseen: number;
        learnable: boolean;
        reviewed: boolean;
        practice_count?: number;
        cards: Array<{
            id: number;
            front: string;
            back: string;
            options?: Array<{ label: string; text: string }> | null;
        }>;
    } | null;
    material_url: string | null;
}

interface LessonData {
    id: number;
    uuid?: string;
    title: string;
    content: string | null;
    videoUrl: string | null;
    mediaAttachments: any | null;
    objectives: string[];
    keyTakeaways: string[];
    estimatedMinutes: number | null;
}

interface CourseInfo {
    id: number;
    uuid?: string;
    name: string;
}

interface ModuleLesson {
    id: number;
    uuid?: string;
    title: string;
    sortOrder: number;
    completed: boolean;
    quizScore: number | null;
    hasQuiz: boolean;
    estimatedMinutes?: number | null;
}

interface ModuleData {
    id: number;
    title: string;
    description: string | null;
    sortOrder: number;
    lessons: ModuleLesson[];
}

const props = defineProps<{
    course: CourseInfo;
    lesson: LessonData;
    items: LessonItemData[];
    quiz: QuizData | null;
    userProgress: UserProgress;
    quizResult: QuizResult | null;
    lessonCompleted?: { newlyCompleted: boolean; xpAwarded: number } | null;
    itemCompleted?: { itemId: number; xpAwarded: number } | null;
    prevLessonId: number | null;
    nextLessonId: number | null;
    prevLessonUuid?: string | null;
    nextLessonUuid?: string | null;
    nextLessonLocked?: boolean;
    modules: ModuleData[];
    courseProgress: {
        totalLessons: number;
        completedLessons: number;
        progress: number;
    };
}>();

const courseRouteKey = computed(() =>
    String(props.course.uuid ?? props.course.id),
);
const lessonRouteKey = computed(() =>
    String(props.lesson.uuid ?? props.lesson.id),
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: '/study' },
    { title: props.course.name, href: `/courses/${courseRouteKey.value}` },
    {
        title: props.lesson.title,
        href: `/courses/${courseRouteKey.value}/lessons/${lessonRouteKey.value}`,
    },
];

const syllabusOpen = ref(false);
const reviewCompletedQuiz = ref(false);

const introStorageKey = computed(
    () => `lesson-intro-seen-${props.course.id}-${props.lesson.id}`,
);
const showLessonIntro = ref(false);

const dismissLessonIntro = (): void => {
    showLessonIntro.value = false;

    if (typeof window !== 'undefined') {
        try {
            window.sessionStorage.setItem(introStorageKey.value, '1');
        } catch {
            // Storage unavailable in private browsing.
        }
    }
};

const reopenLessonIntro = (): void => {
    if (props.lesson.objectives.length > 0) {
        showLessonIntro.value = true;
    }
};

const optionLetters = ['A', 'B', 'C', 'D', 'E', 'F'];

// ─── Position in course ───
const lessonNumber = computed(() => {
    let count = 0;
    for (const mod of props.modules) {
        for (const l of mod.lessons) {
            count++;
            if (l.id === props.lesson.id) return count;
        }
    }
    return 0;
});

const totalLessonsInCourse = computed(() =>
    props.modules.reduce((acc, m) => acc + m.lessons.length, 0),
);

// ─── Time estimate: teacher-provided minutes win over word-count heuristic ───
const timeEstimate = computed(() => {
    if (props.lesson.estimatedMinutes && props.lesson.estimatedMinutes > 0) {
        return `${props.lesson.estimatedMinutes} min`;
    }

    return readingTime.value;
});

// ─── Reading Time ───
const readingSource = computed(
    () =>
        props.items.find((item) => item.type === 'reading')?.body ??
        props.lesson.content ??
        '',
);

const readingTime = computed(() => {
    if (!readingSource.value) return '1 min read';
    const words = readingSource.value
        .replace(/<[^>]*>/g, ' ')
        .split(/\s+/)
        .filter(Boolean).length;
    const mins = Math.max(1, Math.ceil(words / 200));
    return `${mins} min read`;
});

// ─── Quiz state ───
const selectedAnswers = ref<Record<number, number>>({});
const isSubmitting = ref(false);
const showResult = ref(!!props.quizResult);

// ─── Mark-complete state (quiz-less lessons) ───
const isMarkingComplete = ref(false);
const showCompleted = ref(!!props.lessonCompleted?.newlyCompleted);

// ─── Item completion toast ───
const showItemToast = ref(false);
onMounted(() => {
    if (props.itemCompleted) {
        showItemToast.value = true;
        window.setTimeout(() => {
            showItemToast.value = false;
        }, 2600);
    }

    if (props.lesson.objectives.length > 0 && typeof window !== 'undefined') {
        try {
            if (window.sessionStorage.getItem(introStorageKey.value) !== '1') {
                showLessonIntro.value = true;
            }
        } catch {
            showLessonIntro.value = true;
        }
    }
});

// ─── Study tools: notes / transcript / Ask Echo ───
type ToolTab = 'notes' | 'transcript' | 'echo';

const page = usePage();
const toolTab = ref<ToolTab>('notes');

const notesDraft = ref<Record<number, string>>({});
const noteState = ref<Record<number, 'idle' | 'saving' | 'saved'>>({});

const noteDraftFor = (item: LessonItemData): string => {
    if (!(item.id in notesDraft.value)) {
        notesDraft.value[item.id] = item.note ?? '';
    }

    return notesDraft.value[item.id];
};

const setNoteDraft = (item: LessonItemData, value: string): void => {
    notesDraft.value[item.id] = value;
    noteState.value[item.id] = 'idle';
};

const saveNote = (item: LessonItemData): void => {
    if (noteState.value[item.id] === 'saving') return;
    noteState.value[item.id] = 'saving';
    router.patch(
        saveItemNoteRoute({
            course: courseRouteKey.value,
            lesson: lessonRouteKey.value,
            item: item.id,
        }).url,
        { body: notesDraft.value[item.id] ?? '' },
        {
            preserveScroll: true,
            onFinish: () => {
                noteState.value[item.id] = 'saved';
                window.setTimeout(() => {
                    if (noteState.value[item.id] === 'saved') {
                        noteState.value[item.id] = 'idle';
                    }
                }, 2000);
            },
        },
    );
};

const echoEnabled = computed(
    () =>
        (
            page.props.studentPageControls as
                | { pages?: { chats?: { mode?: string } } }
                | undefined
        )?.pages?.chats?.mode !== 'disabled',
);

const echoState = ref<
    Record<
        number,
        {
            status: 'idle' | 'loading' | 'done' | 'error';
            text: string;
            error: string;
        }
    >
>({});

const echoFor = (itemId: number) =>
    echoState.value[itemId] ?? { status: 'idle', text: '', error: '' };

const echoInFlight = ref<Record<number, Promise<void>>>({});

const askEcho = (item: LessonItemData): Promise<void> => {
    const state = echoFor(item.id);

    if (state.status === 'loading') {
        return echoInFlight.value[item.id] ?? Promise.resolve();
    }

    echoState.value[item.id] = { ...state, status: 'loading', error: '' };

    const request = axios
        .post<{ explanation: string }>(
            lessonExplainRoute({
                course: courseRouteKey.value,
                lesson: lessonRouteKey.value,
            }).url,
            { item_id: item.id },
        )
        .then(({ data }) => {
            echoState.value[item.id] = {
                status: 'done',
                text: data.explanation,
                error: '',
            };
        })
        .catch((error: unknown) => {
            const message =
                axios.isAxiosError(error) &&
                typeof (
                    error.response?.data as { message?: string } | undefined
                )?.message === 'string'
                    ? (error.response?.data as { message: string }).message
                    : 'Echo could not explain this lesson right now. Please try again.';

            echoState.value[item.id] = {
                status: 'error',
                text: '',
                error: message,
            };
        });

    echoInFlight.value[item.id] = request;

    return request;
};

const inlineNotesEl = ref<HTMLElement | null>(null);

const focusInlineNotes = (): void => {
    inlineNotesEl.value?.scrollIntoView({
        behavior: 'auto',
        block: 'center',
    });
    window.setTimeout(
        () =>
            document
                .querySelector<HTMLTextAreaElement>(
                    '[data-testid="lesson-inline-note"]',
                )
                ?.focus({ preventScroll: true }),
        350,
    );
};

// Small "Ask Echo" button at each topic heading in the reading scroll.
// It asks about the whole reading step, then shows the answer in the
// study tools at the end of the lesson.
const enhanceHeadingEchoButtons = (): void => {
    if (!echoEnabled.value || !activeItem.value) return;

    const container = lessonContentEl.value;

    if (!container) return;

    container.querySelectorAll('section.lesson-topic').forEach((section) => {
        const head = section.querySelector('h2');
        if (!head) return;
        if (head.querySelector('.lesson-ask-echo-h')) return;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'lesson-ask-echo-h';
        button.textContent = 'Ask Echo';
        button.setAttribute('data-testid', 'lesson-ask-echo-heading');
        button.addEventListener('click', () => {
            if (!activeItem.value) return;

            toolTab.value = 'echo';

            // Scroll to the answer only after Echo finishes, never on a timer.
            void askEcho(activeItem.value).then(async () => {
                await nextTick();
                showStudyToolsRef.value?.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center',
                });
            });
        });
        head.appendChild(button);
    });
};

const showStudyToolsRef = ref<HTMLElement | null>(null);

const activeTranscript = computed(() =>
    activeItem.value?.type === 'video' ? activeItem.value.transcript : null,
);

interface ToolTabOption {
    key: ToolTab;
    label: string;
    show: boolean;
}

// In continuous reading the notes box sits inline at the end of the scroll.
// The footer study tools must not show a second notes box for the same step.
const showInlineNotes = computed(
    () => activeItem.value?.type === 'reading' && topics.value.length > 1,
);

const toolTabs = computed<ToolTabOption[]>(() => [
    { key: 'notes', label: 'Notes', show: !showInlineNotes.value },
    {
        key: 'transcript',
        label: 'Transcript',
        show: activeTranscript.value !== null,
    },
    { key: 'echo', label: 'Ask Echo', show: echoEnabled.value },
]);

const showStudyTools = computed(
    () => props.items.length > 0 && toolTabs.value.some((tab) => tab.show),
);

// ─── Lesson items (Coursera-style sequence) ───
// Always open a lesson on its reading step. Remaining work (flashcards,
// practice, quizzes) lives behind the step chips and the reading CTA, so the
// student starts with the material rather than landing mid-assessment.
const activeItemId = ref<number | null>(
    props.items.find((item) => item.type === 'reading')?.id ??
        props.items[0]?.id ??
        null,
);
const completingItemId = ref<number | null>(null);

const activeItem = computed(
    () => props.items.find((item) => item.id === activeItemId.value) ?? null,
);

const activeItemBody = computed(() =>
    activeItem.value?.body
        ? sanitizeRichHtml(activeItem.value.body)
        : sanitizeRichHtml(
              props.lesson.content ||
                  '<p class="text-muted-foreground">No content available for this lesson yet.</p>',
          ),
);

const lessonIntro = computed(() => lessonIntroFromHtml(activeItemBody.value));

const sectionCount = computed(
    () => (readingSource.value.match(/<h2[\s>]/gi) ?? []).length,
);

interface LessonStep {
    id: number;
    type: string;
    title: string;
    completed: boolean;
}

// Every lesson reads as a sequence of steps. Lessons authored before lesson
// items existed get a single reading step (plus a quiz step when they have a
// quiz) so the layout stays identical across the whole catalog.
const displaySteps = computed<LessonStep[]>(() => {
    if (props.items.length > 0) {
        return props.items.map((item) => ({
            id: item.id,
            type: item.type,
            title: item.title ?? item.type_label,
            completed: item.completed,
        }));
    }

    const steps: LessonStep[] = [
        {
            id: -1,
            type: 'reading',
            title: 'Read the lesson',
            completed: props.userProgress.completed,
        },
    ];

    if (props.quiz) {
        steps.push({
            id: -2,
            type: 'quiz',
            title: 'Knowledge check',
            completed: props.userProgress.completed,
        });
    }

    return steps;
});

// Legacy lessons have no items, so their reading/quiz chips track locally.
const focusedStepId = ref(-1);

const activeStepId = computed<number | null>(() => {
    if (props.items.length === 0) {
        return focusedStepId.value;
    }

    return focusedStepId.value === -2 ? -2 : activeItemId.value;
});

const lessonDeckItem = computed<LessonItemData | null>(
    () =>
        props.items.find(
            (item) =>
                (item.type === 'study_deck' || item.type === 'practice') &&
                item.deck !== null,
        ) ?? null,
);

const selectStep = (step: LessonStep): void => {
    focusedStepId.value = step.id;

    if (step.id >= 0) {
        selectItem(step.id);
        return;
    }

    if (step.id === -2) {
        scrollToQuiz();
        return;
    }

    document
        .querySelector('[data-lesson-article]')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const itemEmbedUrl = computed(() => {
    const url = activeItem.value?.video_url ?? props.lesson.videoUrl;

    if (!url) return null;

    // YouTube
    const ytMatch = url.match(
        /(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]+)/,
    );
    if (ytMatch) return `https://www.youtube.com/embed/${ytMatch[1]}`;

    // Vimeo
    const vimeoMatch = url.match(/vimeo\.com\/(\d+)/);
    if (vimeoMatch) return `https://player.vimeo.com/video/${vimeoMatch[1]}`;

    return url;
});

const selectItem = (itemId: number): void => {
    activeItemId.value = itemId;
};

const scrollToQuiz = (): void => {
    if (typeof document === 'undefined') return;
    document
        .getElementById('lesson-quiz')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const completeItem = (item: LessonItemData): void => {
    if (completingItemId.value !== null) return;
    completingItemId.value = item.id;
    router.post(
        completeItemRoute({
            course: courseRouteKey.value,
            lesson: lessonRouteKey.value,
            item: item.id,
        }).url,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                completingItemId.value = null;
            },
        },
    );
};

const nextIncompleteItem = computed(
    () =>
        props.items.find((item) => item.is_required && !item.completed) ??
        props.items.find((item) => !item.completed) ??
        null,
);

const canManuallyComplete = (item: LessonItemData): boolean =>
    !item.completed &&
    item.type !== 'practice' &&
    item.type !== 'quiz' &&
    (!item.deck || !item.deck.learnable);

const startActivePractice = (item: LessonItemData): void => {
    if (!item.deck) return;

    router.post(studyPracticeStart(item.deck.id).url);
};

const isDeckReviewed = (item: LessonItemData): boolean =>
    Boolean(item.deck?.reviewed);

const isDeckAnswerLocked = (item: LessonItemData): boolean =>
    Boolean(item.deck?.learnable) && !isDeckReviewed(item);

const openDeckReview = (item: LessonItemData): void => {
    if (!item.deck) return;

    router.post(studyLearnStart(item.deck.id, { query: { review: 1 } }).url);
};

// Deck steps open their session directly: Review cards launches the full
// flashcard review session (Study/Session), and once reviewed, Start to answer
// launches the auto-graded Practice drill (Study/Practice).
const startActiveDeck = (item: LessonItemData): void => {
    if (!item.deck) return;

    if (isDeckAnswerLocked(item)) {
        openDeckReview(item);

        return;
    }

    if ((item.deck.practice_count ?? 0) > 0) {
        router.post(studyPracticeStart(item.deck.id).url);

        return;
    }

    router.post(
        item.deck.learnable
            ? studyLearnStart(item.deck.id).url
            : studyStart(item.deck.id).url,
    );
};

// Advance to the next incomplete item as soon as the active one completes.
watch(
    () => props.items.map((item) => `${item.id}:${item.completed}`).join('|'),
    () => {
        const current = props.items.find(
            (item) => item.id === activeItemId.value,
        );

        if (current?.completed) {
            const next =
                props.items.find(
                    (item) => item.is_required && !item.completed,
                ) ?? props.items.find((item) => !item.completed);

            if (next) {
                activeItemId.value = next.id;
            }
        }
    },
);

watch(showCompleted, (val) => {
    if (val) {
        setTimeout(() => {
            showCompleted.value = false;
        }, 8000);
    }
});

const markComplete = () => {
    if (isMarkingComplete.value) return;
    isMarkingComplete.value = true;
    router.post(
        completeLessonRoute({
            course: courseRouteKey.value,
            lesson: lessonRouteKey.value,
        }).url,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isMarkingComplete.value = false;
            },
        },
    );
};

// Initialize selected answers from previous attempt
if (props.userProgress.quizAnswers && !props.userProgress.completed) {
    for (const ans of props.userProgress.quizAnswers) {
        selectedAnswers.value[ans.questionIndex] = ans.selectedOptionIndex;
    }
}

const canAttemptQuiz = computed(() => {
    if (props.userProgress.completed) return false;
    if (!props.quiz) return false;
    if (props.quiz.allowedAttempts === 0) return true;
    return props.userProgress.attempts < props.quiz.allowedAttempts;
});

const allQuestionsAnswered = computed(() => {
    if (!props.quiz) return false;
    return props.quiz.questions.every(
        (_, i) => selectedAnswers.value[i] !== undefined,
    );
});

const answeredCount = computed(() => {
    if (!props.quiz) return 0;
    return Object.keys(selectedAnswers.value).length;
});

const totalQuestions = computed(() => props.quiz?.questions.length ?? 0);

const submitQuiz = () => {
    if (!allQuestionsAnswered.value || isSubmitting.value) return;

    isSubmitting.value = true;

    const answers = Object.entries(selectedAnswers.value).map(
        ([questionIndex, selectedOptionIndex]) => ({
            questionIndex: parseInt(questionIndex),
            selectedOptionIndex,
        }),
    );

    router.post(
        lessonQuizRoute({
            course: courseRouteKey.value,
            lesson: lessonRouteKey.value,
        }).url,
        { answers },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                isSubmitting.value = false;
                showResult.value = true;
            },
        },
    );
};

// Video embed URL parsing
// Computed property for lesson content with fallback
const sanitizedContent = computed(() =>
    stripRepeatedLessonTitle(
        sanitizeRichHtml(
            props.lesson.content ||
                '<p class="text-muted-foreground">No content available for this lesson yet.</p>',
        ),
        props.lesson.title,
    ),
);

// Outline for the "In this lesson" rail, built from the content headings.
const displayedContentHtml = computed(() => {
    const html = props.items.length
        ? activeItemBody.value
        : sanitizedContent.value;

    return lessonIntro.value
        ? removeIntroSentenceFromHtml(html, lessonIntro.value)
        : html;
});

// ─── Continuous reading: all topics on one page (Phase 1) ───
const lessonContentEl = ref<HTMLElement | null>(null);
const topics = ref<LessonTopic[]>([]);
// Scroll-spy id for the sticky rail (continuous reading, Phase 1).
const activeTopicId = ref<string | null>(null);
const viewedTopicIds = ref<string[]>([]);

const readPercent = computed(() => {
    if (topics.value.length === 0) {
        return 0;
    }

    const viewed = topics.value.filter((topic) =>
        viewedTopicIds.value.includes(topic.id),
    ).length;

    return Math.round((viewed / topics.value.length) * 100);
});

// Topic ids get their anchors when the reading is grouped, so the rail reads
// from the grouped topics first and falls back to the raw headings.
const outline = computed(() =>
    topics.value.length
        ? topics.value.map((topic) => ({
              id: topic.id,
              text: topic.title,
              level: 2,
          }))
        : extractLessonOutline(displayedContentHtml.value),
);

const updateTopicPosition = (): void => {
    const el = lessonContentEl.value;

    if (!el || topics.value.length === 0) return;

    const sections = revealAllTopics(el);
    const byId = new Map<string, HTMLElement>();

    sections.forEach((section) => {
        if (section.dataset.topicId) byId.set(section.dataset.topicId, section);
    });

    const current = topicIdAtScroll(topics.value, byId);

    if (current && current !== activeTopicId.value) {
        activeTopicId.value = current;
        persistTopic(current);
    }

    const currentIndex = current
        ? topics.value.findIndex((topic) => topic.id === current)
        : -1;
    let changed = false;

    topics.value.forEach((topic, index) => {
        // A topic counts as read once its heading reaches the reading line.
        const sectionTop = byId.get(topic.id)?.getBoundingClientRect().top;

        if (
            (sectionTop !== undefined && sectionTop <= 140) ||
            index <= currentIndex
        ) {
            if (!viewedTopicIds.value.includes(topic.id)) changed = true;
        }
    });

    if (changed) {
        const next = new Set(viewedTopicIds.value);

        topics.value.forEach((topic, index) => {
            const sectionTop = byId.get(topic.id)?.getBoundingClientRect().top;

            if (
                (sectionTop !== undefined && sectionTop <= 140) ||
                index <= currentIndex
            ) {
                next.add(topic.id);
            }
        });
        viewedTopicIds.value = Array.from(next);
    }
};

const topicStorageKey = (): string =>
    `lesson-topic-position:${props.course.id}:${props.lesson.id}:${
        props.items.length ? `item:${activeItemId.value}` : 'lesson'
    }`;

const readStoredTopicId = (): string | null => {
    try {
        const raw = window.localStorage.getItem(topicStorageKey());
        const parsed = raw ? (JSON.parse(raw) as { topicId?: string }) : null;

        return parsed?.topicId ?? null;
    } catch {
        return null;
    }
};

const persistTopic = (topicId: string): void => {
    try {
        window.localStorage.setItem(
            topicStorageKey(),
            JSON.stringify({ topicId }),
        );
    } catch {
        // Storage unavailable (private mode) — resume simply won't persist.
    }
};

// Set when the student advances to another lesson from this page, so the
// next lesson starts on its first topic instead of inheriting this
// lesson's URL hash or saved topic position.
let pendingFreshStart = false;

const regroupTopics = (): void => {
    const el = lessonContentEl.value;

    if (!el) {
        topics.value = [];
        activeTopicId.value = null;
        viewedTopicIds.value = [];
        return;
    }

    const grouped = groupContentIntoTopics(el);
    topics.value = grouped;

    if (grouped.length === 0) {
        activeTopicId.value = null;
        viewedTopicIds.value = [];
        return;
    }

    const freshStart = pendingFreshStart;
    pendingFreshStart = false;
    const hashId = freshStart
        ? ''
        : decodeURIComponent(window.location.hash.replace(/^#/, ''));
    const hashIndex = grouped.findIndex(
        (topic) => topic.id === hashId || topic.headingIds.includes(hashId),
    );
    const storedId = freshStart ? null : readStoredTopicId();
    const storedIndex = grouped.findIndex((topic) => topic.id === storedId);
    const start =
        hashIndex >= 0 ? hashIndex : storedIndex >= 0 ? storedIndex : 0;

    activeTopicId.value = grouped[start].id;
    viewedTopicIds.value = grouped.slice(0, start + 1).map((topic) => topic.id);
    revealAllTopics(el);
    enhanceHeadingEchoButtons();

    // Resume position: scroll to the saved or linked section once all topics are visible.
    if (start > 0) {
        document
            .getElementById(grouped[start].id)
            ?.scrollIntoView({ block: 'start' });
    }

    if (hashId !== '' && hashIndex >= 0) {
        // Deep link: jump to the anchor now that its topic is visible.
        window.requestAnimationFrame(() => {
            document.getElementById(hashId)?.scrollIntoView({ block: 'start' });
        });
    }
};

const scrollToContinuation = (): void => {
    const targetId = props.quiz ? 'lesson-quiz' : 'lesson-nav';

    document
        .getElementById(targetId)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const pendingDeckStep = ref<LessonStep | null>(null);
const showReadingComplete = ref(false);

const pendingDeck = computed(() => {
    const step = pendingDeckStep.value;

    if (!step || step.id < 0) return null;

    return props.items.find((item) => item.id === step.id)?.deck ?? null;
});

const advanceToStep = (nextStep: LessonStep): void => {
    selectStep(nextStep);

    if (nextStep.id < 0) return;

    nextTick(() => {
        const panel = document.querySelector(
            '[data-testid="lesson-item-panel"]',
        );

        if (panel) {
            window.scrollTo({
                top: panel.getBoundingClientRect().top + window.scrollY - 84,
                behavior: 'smooth',
            });
        }
    });
};

const hasInlineTakeawaysTopic = computed(() =>
    topics.value.some((topic) => /^key\s+takeaways$/i.test(topic.title.trim())),
);

const showKeyTakeaways = computed(() => {
    if (!props.lesson.keyTakeaways.length || hasInlineTakeawaysTopic.value) {
        return false;
    }

    return true;
});

const completeReadingStepIfNeeded = (afterComplete?: () => void): void => {
    const current = activeItem.value;

    if (
        current &&
        current.type === 'reading' &&
        !current.completed &&
        completingItemId.value === null
    ) {
        completingItemId.value = current.id;
        router.post(
            completeItemRoute({
                course: courseRouteKey.value,
                lesson: lessonRouteKey.value,
                item: current.id,
            }).url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    completingItemId.value = null;
                    afterComplete?.();
                },
            },
        );

        return;
    }

    afterComplete?.();
};

const goToNextStep = (): boolean => {
    const currentIndex = displaySteps.value.findIndex(
        (step) => step.id === activeStepId.value,
    );
    const nextStep =
        currentIndex >= 0
            ? (displaySteps.value[currentIndex + 1] ?? null)
            : null;

    if (!nextStep) return false;

    const deck =
        nextStep.id >= 0
            ? (props.items.find((item) => item.id === nextStep.id)?.deck ??
              null)
            : null;

    if (deck) {
        pendingDeckStep.value = nextStep;
        showReadingComplete.value = true;
        return true;
    }

    completeReadingStepIfNeeded(() => advanceToStep(nextStep));

    return true;
};

const dismissReadingComplete = (): void => {
    showReadingComplete.value = false;
    pendingDeckStep.value = null;
};

const launchLessonStep = (step: LessonStep): void => {
    const item =
        step.id >= 0
            ? (props.items.find((entry) => entry.id === step.id) ?? null)
            : null;

    if (item?.type === 'practice' && item.deck) {
        startActivePractice(item);

        return;
    }

    if (item?.type === 'study_deck' && item.deck) {
        openDeckReview(item);

        return;
    }

    advanceToStep(step);
};

const startPendingDeck = (): void => {
    const step = pendingDeckStep.value;

    if (!step) return;

    dismissReadingComplete();
    completeReadingStepIfNeeded(() => launchLessonStep(step));
};

/** Practice/test entry point after the full reading scroll. */
const openReadingContinuation = (): void => {
    if (!goToNextStep()) {
        scrollToContinuation();
    }
};

const onOutlineSelect = (headingId: string): void => {
    const reduced = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    document.getElementById(headingId)?.scrollIntoView({
        behavior: reduced ? 'auto' : 'smooth',
        block: 'start',
    });
};

// Regroup whenever the rendered content (or its container) changes.
watch([displayedContentHtml, lessonContentEl], () => regroupTopics(), {
    flush: 'post',
});

const navigateToLesson = (
    lessonId: number,
    lessonUuid?: string | null,
): void => {
    const match = props.modules
        .flatMap((mod) => mod.lessons)
        .find((l) => l.id === lessonId);
    const key = lessonUuid ?? match?.uuid ?? lessonId;
    const url = `/courses/${courseRouteKey.value}/lessons/${key}`;
    pendingFreshStart = true;
    window.history.replaceState(null, '', url);
    router.get(url);
};

// ─── Keyboard Shortcuts ───
const handleKeydown = (e: KeyboardEvent) => {
    // Don't trigger if user is typing in an input
    if (
        (e.target as HTMLElement)?.tagName === 'INPUT' ||
        (e.target as HTMLElement)?.tagName === 'TEXTAREA'
    )
        return;

    if (e.key === 'ArrowLeft' && props.prevLessonId) {
        e.preventDefault();
        navigateToLesson(props.prevLessonId, props.prevLessonUuid);
    } else if (
        e.key === 'ArrowRight' &&
        props.nextLessonId &&
        !props.nextLessonLocked
    ) {
        e.preventDefault();
        navigateToLesson(props.nextLessonId, props.nextLessonUuid);
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
    window.addEventListener('scroll', updateTopicPosition, { passive: true });
    updateTopicPosition();
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('scroll', updateTopicPosition);
});

// Watch for quiz result flash notification
watch(showResult, (val) => {
    if (val) {
        setTimeout(() => {
            showResult.value = false;
        }, 8000);
    }
});
</script>

<template>
    <Head :title="`${lesson.title} — ${course.name}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <button
            v-if="activeItem?.type === 'reading' && topics.length > 1"
            type="button"
            data-testid="lesson-notes-pill"
            class="fixed right-4 bottom-4 z-40 inline-flex min-h-11 items-center gap-1.5 rounded-full bg-foreground px-4 text-sm font-semibold text-background shadow-lg hover:bg-foreground/90"
            @click="focusInlineNotes"
        >
            <FileText class="h-4 w-4" />
            Notes
        </button>
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div
                class="w-full lg:grid lg:grid-cols-[minmax(0,1fr)_16rem] lg:items-start lg:gap-6"
            >
                <div class="w-full min-w-0">
                    <div>
                        <div class="min-w-0" data-lesson-article>
                            <LessonReadingProgress />

                            <!-- Codelab Top Context Bar -->
                            <div
                                class="mt-3 mb-4 flex flex-wrap items-center justify-between gap-2"
                            >
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-xl border border-border/70 bg-card px-3.5 text-xs font-semibold text-foreground transition-colors hover:bg-muted sm:min-h-10 lg:hidden"
                                        @click="syllabusOpen = true"
                                    >
                                        <ListTree
                                            class="h-3.5 w-3.5 text-brand"
                                        />
                                        Syllabus
                                        <span
                                            class="text-muted-foreground tabular-nums"
                                        >
                                            ({{
                                                courseProgress.completedLessons
                                            }}/{{
                                                courseProgress.totalLessons
                                            }})
                                        </span>
                                    </button>
                                    <Link
                                        :href="`/courses/${courseRouteKey}`"
                                        class="hidden items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground lg:inline-flex"
                                    >
                                        <ArrowLeft class="h-3.5 w-3.5" />
                                        {{ course.name }}
                                    </Link>
                                </div>
                                <span
                                    class="hidden items-center gap-1.5 text-[11px] font-medium text-muted-foreground sm:inline-flex"
                                >
                                    <kbd
                                        class="rounded border border-border bg-muted/60 px-1.5 py-0.5 font-mono text-[10px]"
                                        >←</kbd
                                    >
                                    <kbd
                                        class="rounded border border-border bg-muted/60 px-1.5 py-0.5 font-mono text-[10px]"
                                        >→</kbd
                                    >
                                    navigate
                                </span>
                            </div>

                            <div
                                class="xl:grid xl:grid-cols-[minmax(0,1fr)_13rem] xl:items-start xl:gap-8"
                                data-testid="lesson-continuous-grid"
                            >
                                <div class="min-w-0">
                                    <!-- ─── Lesson Header ─── -->
                                    <PathHero>
                                        <template #left>
                                            <div class="space-y-2">
                                                <h1
                                                    class="text-3xl font-extrabold tracking-tight sm:text-4xl"
                                                >
                                                    {{ lesson.title }}
                                                </h1>
                                                <p
                                                    class="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                                                >
                                                    <span
                                                        v-if="lessonNumber > 0"
                                                        class="font-semibold"
                                                    >
                                                        Lesson
                                                        {{ lessonNumber }} of
                                                        {{
                                                            totalLessonsInCourse
                                                        }}
                                                    </span>
                                                    <template
                                                        v-if="
                                                            userProgress.completed
                                                        "
                                                    >
                                                        <span
                                                            class="text-muted-foreground/40"
                                                            aria-hidden="true"
                                                            >·</span
                                                        >
                                                        <span
                                                            class="inline-flex items-center gap-1 font-medium text-emerald-600 dark:text-emerald-400"
                                                        >
                                                            <CheckCircle2
                                                                class="h-3.5 w-3.5"
                                                            />
                                                            Completed
                                                        </span>
                                                    </template>
                                                    <template
                                                        v-if="
                                                            lesson.objectives
                                                                .length
                                                        "
                                                    >
                                                        <span
                                                            class="text-muted-foreground/40"
                                                            aria-hidden="true"
                                                            >·</span
                                                        >
                                                        <button
                                                            type="button"
                                                            data-testid="lesson-reopen-objectives"
                                                            class="inline-flex cursor-pointer items-center gap-1 font-semibold text-foreground/80 underline-offset-2 hover:text-brand hover:underline"
                                                            @click="
                                                                reopenLessonIntro
                                                            "
                                                        >
                                                            What you'll learn
                                                        </button>
                                                    </template>
                                                </p>
                                            </div>
                                        </template>
                                        <template #right>
                                            <div
                                                class="flex h-full min-h-[8rem] items-center justify-center"
                                            >
                                                <BookOpen
                                                    class="h-16 w-16 text-primary/40"
                                                />
                                            </div>
                                        </template>
                                    </PathHero>

                                    <!-- Lesson lead: one-sentence intro and quick facts -->
                                    <div
                                        v-if="
                                            readingSource ||
                                            sectionCount > 0 ||
                                            totalQuestions > 0
                                        "
                                        class="mt-6 max-w-3xl"
                                        data-testid="lesson-meta"
                                    >
                                        <p
                                            v-if="lessonIntro"
                                            data-testid="lesson-lead"
                                            class="lesson-lead-in text-base leading-relaxed text-foreground/80 sm:text-lg"
                                        >
                                            {{ lessonIntro }}
                                        </p>
                                        <div
                                            class="mt-4 flex flex-wrap items-center gap-2"
                                            data-testid="lesson-meta-chips"
                                        >
                                            <span
                                                v-if="readingSource"
                                                class="lesson-chip-in inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground"
                                            >
                                                <Clock class="h-3.5 w-3.5" />
                                                {{ readingTime }}
                                            </span>
                                            <span
                                                v-if="sectionCount > 0"
                                                class="lesson-chip-in inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground"
                                            >
                                                <FileText class="h-3.5 w-3.5" />
                                                {{ sectionCount }}
                                                {{
                                                    sectionCount === 1
                                                        ? 'section'
                                                        : 'sections'
                                                }}
                                            </span>
                                            <span
                                                v-if="totalQuestions > 0"
                                                class="lesson-chip-in inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-card px-3 py-1.5 text-xs font-medium text-muted-foreground"
                                            >
                                                <Sparkles class="h-3.5 w-3.5" />
                                                {{ totalQuestions }}
                                                {{
                                                    totalQuestions === 1
                                                        ? 'question'
                                                        : 'questions'
                                                }}
                                                at the end
                                            </span>
                                        </div>
                                    </div>

                                    <!-- In this lesson (narrow screens) -->
                                    <LessonOutline
                                        v-if="outline.length && !items.length"
                                        :headings="outline"
                                        :viewed-ids="viewedTopicIds"
                                        :active-topic-id="activeTopicId"
                                        :read-percent="readPercent"
                                        variant="mobile"
                                        class="mt-6 xl:hidden"
                                        @select="onOutlineSelect"
                                    />
                                    <!-- Lesson items: the active step -->
                                    <template v-if="items.length">
                                        <!-- Active item panel -->
                                        <div
                                            :key="activeItemId ?? 'none'"
                                            data-testid="lesson-item-panel"
                                            class="mt-8"
                                        >
                                            <!-- Reading -->
                                            <LessonProse
                                                v-if="
                                                    activeItem &&
                                                    activeItem.type ===
                                                        'reading'
                                                "
                                                :content-key="activeItemId"
                                            >
                                                <div
                                                    ref="lessonContentEl"
                                                    v-html="
                                                        displayedContentHtml
                                                    "
                                                ></div>
                                            </LessonProse>

                                            <!-- Video -->
                                            <div
                                                v-else-if="
                                                    activeItem &&
                                                    activeItem.type ===
                                                        'video' &&
                                                    itemEmbedUrl
                                                "
                                                class="overflow-hidden rounded-2xl border border-border/10 shadow-lg"
                                            >
                                                <div class="aspect-video">
                                                    <iframe
                                                        :src="itemEmbedUrl"
                                                        class="h-full w-full"
                                                        allowfullscreen
                                                        allow="
                                                            accelerometer;
                                                            autoplay;
                                                            clipboard-write;
                                                            encrypted-media;
                                                            gyroscope;
                                                            picture-in-picture;
                                                        "
                                                    ></iframe>
                                                </div>
                                            </div>

                                            <!-- Flashcards / practice -->
                                            <div
                                                v-else-if="
                                                    activeItem &&
                                                    (activeItem.type ===
                                                        'study_deck' ||
                                                        activeItem.type ===
                                                            'practice') &&
                                                    activeItem.deck
                                                "
                                                class="mt-8 flex flex-col gap-4 border-t border-border/50 pt-6 sm:flex-row sm:items-center sm:justify-between"
                                            >
                                                <div class="min-w-0">
                                                    <p
                                                        class="text-xs font-medium text-muted-foreground"
                                                    >
                                                        {{
                                                            activeItem.type ===
                                                            'practice'
                                                                ? 'Practice'
                                                                : 'Flashcards'
                                                        }}
                                                    </p>
                                                    <p
                                                        class="mt-1.5 text-sm text-muted-foreground"
                                                    >
                                                        <template
                                                            v-if="
                                                                activeItem.type ===
                                                                'practice'
                                                            "
                                                        >
                                                            Answer the questions
                                                            to finish this step.
                                                        </template>
                                                        <template
                                                            v-else-if="
                                                                activeItem.deck
                                                                    .learnable
                                                            "
                                                        >
                                                            <template
                                                                v-if="
                                                                    activeItem
                                                                        .deck
                                                                        .unseen >
                                                                    0
                                                                "
                                                            >
                                                                {{
                                                                    activeItem
                                                                        .deck
                                                                        .unseen
                                                                }}
                                                                new cards to
                                                                finish this
                                                                step.
                                                            </template>
                                                            <template v-else>
                                                                Learn the cards
                                                                to finish this
                                                                step.
                                                            </template>
                                                        </template>
                                                        <template v-else>
                                                            Review the cards to
                                                            finish this step.
                                                        </template>
                                                    </p>
                                                    <p
                                                        v-if="
                                                            activeItem.type ===
                                                                'study_deck' &&
                                                            isDeckAnswerLocked(
                                                                activeItem,
                                                            )
                                                        "
                                                        :id="`deck-answer-lock-${activeItem.id}`"
                                                        class="mt-1.5 inline-flex items-center gap-1 text-xs font-medium text-muted-foreground"
                                                    >
                                                        <LockKeyhole
                                                            class="size-3"
                                                        />
                                                        Review all
                                                        {{
                                                            activeItem.deck
                                                                .cards.length
                                                        }}
                                                        cards to unlock
                                                        answering.
                                                    </p>
                                                </div>
                                                <div
                                                    class="flex w-full shrink-0 flex-col gap-2 sm:w-auto sm:flex-row"
                                                >
                                                    <button
                                                        v-if="
                                                            activeItem.type ===
                                                            'practice'
                                                        "
                                                        type="button"
                                                        :disabled="
                                                            completingItemId !==
                                                            null
                                                        "
                                                        class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background hover:bg-foreground/90 disabled:opacity-60 sm:w-auto"
                                                        @click="
                                                            startActivePractice(
                                                                activeItem,
                                                            )
                                                        "
                                                    >
                                                        Start practice
                                                        <ArrowRight
                                                            class="h-4 w-4"
                                                        />
                                                    </button>
                                                    <template v-else>
                                                        <button
                                                            type="button"
                                                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-5 text-sm font-semibold text-foreground hover:bg-muted sm:w-auto"
                                                            data-testid="deck-review"
                                                            @click="
                                                                openDeckReview(
                                                                    activeItem,
                                                                )
                                                            "
                                                        >
                                                            <BookOpen
                                                                class="h-4 w-4"
                                                            />
                                                            Review cards
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background hover:bg-foreground/90 disabled:cursor-not-allowed disabled:opacity-45 sm:w-auto"
                                                            data-testid="deck-answer"
                                                            :disabled="
                                                                isDeckAnswerLocked(
                                                                    activeItem,
                                                                ) ||
                                                                completingItemId !==
                                                                    null
                                                            "
                                                            :aria-describedby="
                                                                isDeckAnswerLocked(
                                                                    activeItem,
                                                                )
                                                                    ? `deck-answer-lock-${activeItem.id}`
                                                                    : undefined
                                                            "
                                                            @click="
                                                                startActiveDeck(
                                                                    activeItem,
                                                                )
                                                            "
                                                        >
                                                            Take Test
                                                            <ArrowRight
                                                                class="h-4 w-4"
                                                            />
                                                        </button>
                                                    </template>
                                                </div>
                                            </div>

                                            <!-- Quiz -->
                                            <div
                                                v-else-if="
                                                    activeItem &&
                                                    activeItem.type === 'quiz'
                                                "
                                                class="mt-8 flex flex-col gap-4 border-t border-border/50 pt-6 sm:flex-row sm:items-center sm:justify-between"
                                            >
                                                <div>
                                                    <p
                                                        class="text-xs font-medium text-muted-foreground"
                                                    >
                                                        Quiz
                                                    </p>
                                                    <p
                                                        class="mt-1.5 text-sm text-muted-foreground"
                                                    >
                                                        Pass the quiz to finish
                                                        this step.
                                                    </p>
                                                </div>
                                                <button
                                                    type="button"
                                                    class="inline-flex min-h-11 w-full shrink-0 items-center justify-center gap-1.5 rounded-xl bg-foreground px-5 text-sm font-semibold text-background hover:bg-foreground/90 sm:w-auto"
                                                    @click="scrollToQuiz"
                                                >
                                                    Take the quiz
                                                    <ChevronRight
                                                        class="h-4 w-4"
                                                    />
                                                </button>
                                            </div>

                                            <!-- Resource / assignment / exam links -->
                                            <div
                                                v-else-if="
                                                    activeItem &&
                                                    activeItem.material_url
                                                "
                                            >
                                                <a
                                                    :href="
                                                        activeItem.material_url
                                                    "
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-center gap-1.5 text-sm font-bold text-primary hover:underline"
                                                >
                                                    <FileText class="h-4 w-4" />
                                                    Open resource
                                                </a>
                                            </div>

                                            <!-- Reading continuation: flashcards/test after the full scroll -->
                                            <div
                                                v-if="
                                                    topics.length > 1 &&
                                                    activeItem?.type ===
                                                        'reading' &&
                                                    !(
                                                        activeItem.completed &&
                                                        lessonDeckItem?.deck
                                                    )
                                                "
                                                class="mt-8 flex justify-end"
                                                data-testid="lesson-reading-continuation"
                                            >
                                                <button
                                                    type="button"
                                                    :disabled="
                                                        completingItemId !==
                                                        null
                                                    "
                                                    class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground shadow-md shadow-primary/15 transition-colors hover:bg-primary/90 disabled:opacity-45"
                                                    @click="
                                                        openReadingContinuation
                                                    "
                                                >
                                                    <template
                                                        v-if="
                                                            lessonDeckItem?.deck &&
                                                            lessonDeckItem.type ===
                                                                'practice'
                                                        "
                                                        >Take Test</template
                                                    >
                                                    <template
                                                        v-else-if="
                                                            lessonDeckItem?.deck
                                                        "
                                                        >Review</template
                                                    >
                                                    <template v-else-if="quiz"
                                                        >Take the quiz</template
                                                    >
                                                    <template
                                                        v-else-if="items.length"
                                                        >Next step</template
                                                    >
                                                    <template v-else
                                                        >Finish the
                                                        lesson</template
                                                    >
                                                    <ChevronRight
                                                        class="h-4 w-4 shrink-0"
                                                    />
                                                </button>
                                            </div>

                                            <!-- Quick Review / Answer bar once reading is completed -->
                                            <div
                                                v-if="
                                                    activeItem?.type ===
                                                        'reading' &&
                                                    activeItem.completed &&
                                                    lessonDeckItem?.deck
                                                "
                                                data-testid="lesson-deck-quick-actions"
                                                class="mt-6 flex flex-col gap-3 rounded-2xl border border-border/60 bg-muted/35 p-4 sm:flex-row sm:items-center sm:justify-between"
                                            >
                                                <div class="min-w-0">
                                                    <p
                                                        class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                                    >
                                                        Next up · Flashcards
                                                        &amp; Practice
                                                    </p>
                                                    <p
                                                        class="mt-0.5 text-sm text-muted-foreground"
                                                    >
                                                        <template
                                                            v-if="
                                                                lessonDeckItem.type ===
                                                                'practice'
                                                            "
                                                        >
                                                            Jump straight into
                                                            practice questions.
                                                        </template>
                                                        <template
                                                            v-else-if="
                                                                isDeckAnswerLocked(
                                                                    lessonDeckItem,
                                                                )
                                                            "
                                                        >
                                                            Review the cards
                                                            first to unlock
                                                            answering.
                                                        </template>
                                                        <template v-else>
                                                            Review cards again
                                                            or jump straight
                                                            into answering.
                                                        </template>
                                                    </p>
                                                </div>
                                                <div
                                                    class="flex w-full shrink-0 flex-col gap-2 sm:w-auto sm:flex-row"
                                                >
                                                    <button
                                                        v-if="
                                                            lessonDeckItem.type ===
                                                            'practice'
                                                        "
                                                        type="button"
                                                        class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-4 text-sm font-semibold text-background hover:bg-foreground/90 sm:w-auto"
                                                        @click="
                                                            startActivePractice(
                                                                lessonDeckItem,
                                                            )
                                                        "
                                                    >
                                                        Start practice
                                                        <ArrowRight
                                                            class="h-4 w-4"
                                                        />
                                                    </button>
                                                    <template v-else>
                                                        <button
                                                            type="button"
                                                            class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-4 text-sm font-semibold text-foreground hover:bg-muted sm:w-auto"
                                                            @click="
                                                                openDeckReview(
                                                                    lessonDeckItem,
                                                                )
                                                            "
                                                        >
                                                            <BookOpen
                                                                class="h-4 w-4"
                                                            />
                                                            Review cards
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-4 text-sm font-semibold text-background hover:bg-foreground/90 disabled:cursor-not-allowed disabled:opacity-45 sm:w-auto"
                                                            :disabled="
                                                                isDeckAnswerLocked(
                                                                    lessonDeckItem,
                                                                )
                                                            "
                                                            @click="
                                                                startActiveDeck(
                                                                    lessonDeckItem,
                                                                )
                                                            "
                                                        >
                                                            Take Test
                                                            <ArrowRight
                                                                class="h-4 w-4"
                                                            />
                                                        </button>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Your notes: inline notes at the end of the reading scroll -->
                                        <div
                                            v-if="
                                                activeItem?.type ===
                                                    'reading' &&
                                                topics.length > 1
                                            "
                                            ref="inlineNotesEl"
                                            data-testid="lesson-inline-notes"
                                            class="mt-10 scroll-mt-24 border-t border-border/40 pt-6"
                                        >
                                            <h2
                                                class="text-xl font-bold tracking-tight text-foreground"
                                            >
                                                Your notes
                                            </h2>
                                            <p
                                                class="mt-1 text-sm text-muted-foreground"
                                            >
                                                Write what you want to remember
                                                from this lesson.
                                            </p>
                                            <textarea
                                                :value="
                                                    noteDraftFor(activeItem)
                                                "
                                                data-testid="lesson-inline-note"
                                                rows="4"
                                                placeholder="Write a note about this lesson…"
                                                class="mt-4 w-full rounded-xl border border-border bg-background p-3 text-sm text-foreground outline-none focus:border-primary/60"
                                                @input="
                                                    setNoteDraft(
                                                        activeItem,
                                                        (
                                                            $event.target as HTMLTextAreaElement
                                                        ).value,
                                                    )
                                                "
                                            ></textarea>
                                            <div
                                                class="mt-2 flex items-center gap-3"
                                            >
                                                <button
                                                    type="button"
                                                    data-testid="lesson-inline-note-save"
                                                    :disabled="
                                                        noteState[
                                                            activeItem.id
                                                        ] === 'saving'
                                                    "
                                                    class="inline-flex min-h-11 items-center rounded-lg border border-border px-4 text-sm font-semibold text-foreground hover:bg-muted disabled:opacity-50"
                                                    @click="
                                                        saveNote(activeItem)
                                                    "
                                                >
                                                    {{
                                                        noteState[
                                                            activeItem.id
                                                        ] === 'saving'
                                                            ? 'Saving…'
                                                            : 'Save notes'
                                                    }}
                                                </button>
                                                <span
                                                    v-if="
                                                        noteState[
                                                            activeItem.id
                                                        ] === 'saved'
                                                    "
                                                    class="text-xs font-semibold text-emerald-600 dark:text-emerald-400"
                                                >
                                                    Saved
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Study tools: notes / transcript / Ask Echo -->
                                        <div
                                            v-if="showStudyTools"
                                            ref="showStudyToolsRef"
                                            data-testid="lesson-study-tools"
                                            class="mt-8 border-t border-border/40 pt-4"
                                        >
                                            <div
                                                class="flex gap-5 border-b border-border/50"
                                            >
                                                <button
                                                    v-for="tab in toolTabs"
                                                    v-show="tab.show"
                                                    :key="tab.key"
                                                    type="button"
                                                    class="-mb-px inline-flex min-h-11 items-center border-b-2 px-0.5 text-sm font-medium transition-colors"
                                                    :class="
                                                        toolTab === tab.key
                                                            ? 'border-foreground text-foreground'
                                                            : 'border-transparent text-muted-foreground hover:text-foreground'
                                                    "
                                                    @click="toolTab = tab.key"
                                                >
                                                    {{ tab.label }}
                                                </button>
                                            </div>

                                            <!-- Notes notepad -->
                                            <div
                                                v-if="
                                                    toolTab === 'notes' &&
                                                    activeItem &&
                                                    !showInlineNotes
                                                "
                                                class="mt-4"
                                            >
                                                <textarea
                                                    :value="
                                                        noteDraftFor(activeItem)
                                                    "
                                                    data-testid="lesson-item-note"
                                                    rows="3"
                                                    placeholder="Add a note for this step…"
                                                    class="w-full rounded-xl border border-border bg-background p-3 text-sm text-foreground outline-none focus:border-primary/60"
                                                    @input="
                                                        setNoteDraft(
                                                            activeItem,
                                                            (
                                                                $event.target as HTMLTextAreaElement
                                                            ).value,
                                                        )
                                                    "
                                                ></textarea>
                                                <div
                                                    class="mt-2 flex items-center gap-3"
                                                >
                                                    <button
                                                        type="button"
                                                        data-testid="lesson-note-save"
                                                        :disabled="
                                                            noteState[
                                                                activeItem.id
                                                            ] === 'saving'
                                                        "
                                                        class="inline-flex min-h-11 items-center rounded-lg border border-border px-4 text-sm font-semibold text-foreground hover:bg-muted disabled:opacity-50"
                                                        @click="
                                                            saveNote(activeItem)
                                                        "
                                                    >
                                                        {{
                                                            noteState[
                                                                activeItem.id
                                                            ] === 'saving'
                                                                ? 'Saving…'
                                                                : 'Save notes'
                                                        }}
                                                    </button>
                                                    <span
                                                        v-if="
                                                            noteState[
                                                                activeItem.id
                                                            ] === 'saved'
                                                        "
                                                        class="text-xs font-semibold text-emerald-600 dark:text-emerald-400"
                                                    >
                                                        Saved
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- Transcript -->
                                            <div
                                                v-else-if="
                                                    toolTab === 'transcript' &&
                                                    activeTranscript
                                                "
                                                data-testid="lesson-item-transcript"
                                                class="mt-4 max-h-80 overflow-y-auto text-sm leading-relaxed whitespace-pre-line text-muted-foreground"
                                            >
                                                {{ activeTranscript }}
                                            </div>

                                            <!-- Ask Echo -->
                                            <div
                                                v-else-if="
                                                    toolTab === 'echo' &&
                                                    activeItem
                                                "
                                                class="mt-4"
                                            >
                                                <button
                                                    type="button"
                                                    data-testid="lesson-ask-echo"
                                                    :disabled="
                                                        echoFor(activeItem.id)
                                                            .status ===
                                                        'loading'
                                                    "
                                                    class="inline-flex items-center gap-1.5 rounded-lg bg-foreground px-4 py-2 text-xs font-semibold text-background hover:bg-foreground/90 disabled:opacity-50"
                                                    @click="askEcho(activeItem)"
                                                >
                                                    <Sparkles class="h-4 w-4" />
                                                    {{
                                                        echoFor(activeItem.id)
                                                            .status ===
                                                        'loading'
                                                            ? 'Thinking…'
                                                            : 'Ask Echo about this lesson'
                                                    }}
                                                </button>
                                                <p
                                                    v-if="
                                                        echoFor(activeItem.id)
                                                            .status === 'error'
                                                    "
                                                    class="mt-3 text-xs font-semibold text-rose-600 dark:text-rose-400"
                                                >
                                                    {{
                                                        echoFor(activeItem.id)
                                                            .error
                                                    }}
                                                </p>
                                                <p
                                                    v-else-if="
                                                        echoFor(activeItem.id)
                                                            .status === 'done'
                                                    "
                                                    data-testid="lesson-echo-answer"
                                                    class="mt-3 text-sm leading-relaxed whitespace-pre-line text-foreground"
                                                >
                                                    {{
                                                        echoFor(activeItem.id)
                                                            .text
                                                    }}
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Lesson completed (item-based lessons) -->
                                        <div
                                            v-if="
                                                userProgress.completed && !quiz
                                            "
                                            data-testid="lesson-items-complete"
                                            class="mt-10 flex items-center gap-2.5 border-t border-border/40 pt-5 text-sm"
                                        >
                                            <CheckCircle2
                                                class="h-4 w-4 text-emerald-500"
                                            />
                                            <span class="font-medium">
                                                Lesson complete
                                            </span>
                                            <span
                                                v-if="
                                                    lessonCompleted?.xpAwarded
                                                "
                                                class="text-muted-foreground"
                                            >
                                                +{{ lessonCompleted.xpAwarded }}
                                                XP
                                            </span>
                                        </div>
                                    </template>

                                    <!-- Lesson content: legacy lessons without steps -->
                                    <div
                                        v-if="!items.length"
                                        data-testid="lesson-item-panel"
                                        class="mt-8"
                                    >
                                        <div
                                            v-if="itemEmbedUrl"
                                            class="mb-8 overflow-hidden rounded-2xl bg-muted"
                                        >
                                            <div class="aspect-video">
                                                <iframe
                                                    :src="itemEmbedUrl"
                                                    class="h-full w-full"
                                                    allowfullscreen
                                                    allow="
                                                        accelerometer;
                                                        autoplay;
                                                        clipboard-write;
                                                        encrypted-media;
                                                        gyroscope;
                                                        picture-in-picture;
                                                    "
                                                ></iframe>
                                            </div>
                                        </div>

                                        <LessonProse content-key="legacy">
                                            <div
                                                ref="lessonContentEl"
                                                v-html="displayedContentHtml"
                                            ></div>
                                        </LessonProse>

                                        <!-- Reading continuation: quiz/finish after the full scroll -->
                                        <div
                                            v-if="topics.length > 1"
                                            class="mt-8 flex justify-end"
                                            data-testid="lesson-reading-continuation"
                                        >
                                            <button
                                                type="button"
                                                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground shadow-md shadow-primary/15 transition-colors hover:bg-primary/90"
                                                @click="openReadingContinuation"
                                            >
                                                <template v-if="quiz"
                                                    >Take the quiz</template
                                                >
                                                <template v-else
                                                    >Finish the lesson</template
                                                >
                                                <ChevronRight
                                                    class="h-4 w-4 shrink-0"
                                                />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div
                                    class="hidden xl:block xl:self-stretch"
                                    data-testid="lesson-outline-rail"
                                >
                                    <LessonOutline
                                        v-if="
                                            outline.length && topics.length > 1
                                        "
                                        :headings="outline"
                                        :viewed-ids="viewedTopicIds"
                                        :active-topic-id="activeTopicId"
                                        :current-id="activeTopicId"
                                        :read-percent="readPercent"
                                        variant="rail"
                                        @select="onOutlineSelect"
                                    />
                                </div>
                            </div>

                            <!-- Key takeaways -->
                            <div
                                v-if="showKeyTakeaways"
                                data-testid="lesson-takeaways"
                                class="mt-10 border-t border-border/40 pt-6"
                            >
                                <h2
                                    class="text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                >
                                    Key takeaways
                                </h2>
                                <ul class="mt-3 space-y-1.5">
                                    <li
                                        v-for="(
                                            takeaway, tIdx
                                        ) in lesson.keyTakeaways"
                                        :key="tIdx"
                                        class="flex items-start gap-2.5 text-sm leading-6"
                                    >
                                        <span
                                            class="mt-2.5 h-1 w-1 shrink-0 rounded-full bg-muted-foreground/60"
                                            aria-hidden="true"
                                        />
                                        <span>{{ takeaway }}</span>
                                    </li>
                                </ul>
                            </div>

                            <!-- Completed (lessons without steps or a quiz) -->
                            <div
                                v-if="
                                    !quiz &&
                                    !items.length &&
                                    userProgress.completed
                                "
                                id="lesson-complete"
                                class="mt-10 flex items-center gap-2.5 border-t border-border/40 pt-5 text-sm"
                            >
                                <CheckCircle2
                                    class="h-4 w-4 text-emerald-500"
                                />
                                <span class="font-medium">Lesson complete</span>
                                <span class="text-muted-foreground">
                                    <span v-if="lessonCompleted?.xpAwarded">
                                        +{{ lessonCompleted.xpAwarded }} XP
                                    </span>
                                    <span v-if="userProgress.completedAt">
                                        ·
                                        {{
                                            new Date(
                                                userProgress.completedAt,
                                            ).toLocaleDateString()
                                        }}
                                    </span>
                                </span>
                            </div>

                            <!-- Completion Quiz Section -->
                            <div v-if="quiz" id="lesson-quiz" class="mt-16">
                                <div class="rounded-2xl bg-muted/30 p-5 sm:p-6">
                                    <!-- Quiz Header -->
                                    <div
                                        class="mb-6 flex items-center justify-between"
                                    >
                                        <div class="flex items-center gap-3">
                                            <div
                                                class="flex h-12 w-12 items-center justify-center rounded-xl"
                                                :class="
                                                    userProgress.completed
                                                        ? 'bg-emerald-500/10 text-emerald-500'
                                                        : 'bg-background text-foreground'
                                                "
                                            >
                                                <Sparkles class="h-6 w-6" />
                                            </div>
                                            <div>
                                                <h2
                                                    class="text-lg font-semibold"
                                                >
                                                    {{
                                                        userProgress.completed
                                                            ? 'Lesson Complete!'
                                                            : 'Check Your Understanding'
                                                    }}
                                                </h2>
                                                <p
                                                    class="text-xs text-muted-foreground"
                                                >
                                                    {{
                                                        userProgress.completed
                                                            ? `You scored ${userProgress.quizScore}% — Great job!`
                                                            : `Pass the quiz (${quiz.passScore}%+) to complete this lesson`
                                                    }}
                                                </p>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span
                                                v-if="userProgress.completed"
                                                class="rounded-full bg-emerald-500/10 px-3 py-1 text-xs font-bold text-emerald-500"
                                            >
                                                <CheckCheck
                                                    class="mr-1 inline h-3.5 w-3.5"
                                                />
                                                Completed
                                            </span>
                                            <span
                                                v-else-if="
                                                    userProgress.attempts > 0
                                                "
                                                class="rounded-full bg-muted px-3 py-1 text-xs font-medium text-muted-foreground"
                                            >
                                                Attempt
                                                {{ userProgress.attempts
                                                }}{{
                                                    quiz.allowedAttempts > 0
                                                        ? `/${quiz.allowedAttempts}`
                                                        : ''
                                                }}
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Question Progress Indicator (when quiz is active) -->
                                    <div
                                        v-if="
                                            canAttemptQuiz && totalQuestions > 0
                                        "
                                        class="mb-6"
                                    >
                                        <div
                                            class="flex items-center justify-between text-xs"
                                        >
                                            <span
                                                class="font-medium text-muted-foreground/60"
                                            >
                                                {{ answeredCount }} of
                                                {{ totalQuestions }} answered
                                            </span>
                                            <span
                                                class="font-bold"
                                                :class="
                                                    allQuestionsAnswered
                                                        ? 'text-emerald-500'
                                                        : 'text-muted-foreground/50'
                                                "
                                            >
                                                {{
                                                    allQuestionsAnswered
                                                        ? '✓ Ready'
                                                        : `${totalQuestions - answeredCount} remaining`
                                                }}
                                            </span>
                                        </div>
                                        <div class="mt-2 flex gap-1.5">
                                            <div
                                                v-for="qIdx in totalQuestions"
                                                :key="qIdx"
                                                class="h-1.5 flex-1 rounded-full transition-all duration-300"
                                                :class="
                                                    selectedAnswers[
                                                        qIdx - 1
                                                    ] !== undefined
                                                        ? 'bg-foreground'
                                                        : 'bg-muted'
                                                "
                                            ></div>
                                        </div>
                                    </div>

                                    <!-- Quiz Result Banner -->
                                    <div
                                        v-if="
                                            quizResult &&
                                            showResult &&
                                            !userProgress.completed
                                        "
                                        class="mb-6 rounded-xl p-4"
                                        :class="
                                            quizResult.passed
                                                ? 'border border-emerald-500/30 bg-emerald-500/10'
                                                : 'border border-red-500/30 bg-red-500/10'
                                        "
                                    >
                                        <div class="flex items-start gap-3">
                                            <CheckCircle2
                                                v-if="quizResult.passed"
                                                class="mt-0.5 h-5 w-5 shrink-0 text-emerald-500"
                                            />
                                            <AlertCircle
                                                v-else
                                                class="mt-0.5 h-5 w-5 shrink-0 text-red-500"
                                            />
                                            <div>
                                                <p
                                                    class="text-sm font-bold"
                                                    :class="
                                                        quizResult.passed
                                                            ? 'text-emerald-600'
                                                            : 'text-red-600'
                                                    "
                                                >
                                                    {{
                                                        quizResult.passed
                                                            ? 'Congratulations! You passed!'
                                                            : 'Not quite — keep studying and try again.'
                                                    }}
                                                </p>
                                                <p
                                                    class="mt-1 text-xs text-muted-foreground"
                                                >
                                                    Score:
                                                    {{
                                                        quizResult.correctAnswers
                                                    }}/{{
                                                        quizResult.totalQuestions
                                                    }}
                                                    ({{ quizResult.score }}%)
                                                    &mdash; Required:
                                                    {{ quizResult.passScore }}%
                                                </p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Quiz Questions -->
                                    <div
                                        v-if="canAttemptQuiz"
                                        class="space-y-8"
                                    >
                                        <div
                                            v-for="(
                                                question, qIdx
                                            ) in quiz.questions"
                                            :key="qIdx"
                                            class="space-y-3"
                                        >
                                            <p class="text-sm font-semibold">
                                                <span
                                                    class="mr-1 text-muted-foreground/60 tabular-nums"
                                                    >{{ qIdx + 1 }}.</span
                                                >
                                                {{
                                                    question.text ||
                                                    question.question
                                                }}
                                            </p>
                                            <div
                                                class="grid grid-cols-1 gap-2 md:grid-cols-2"
                                            >
                                                <button
                                                    v-for="(
                                                        option, oIdx
                                                    ) in question.options"
                                                    :key="oIdx"
                                                    type="button"
                                                    @click="
                                                        selectedAnswers[qIdx] =
                                                            oIdx
                                                    "
                                                    class="group flex cursor-pointer items-center gap-3 rounded-xl border p-3.5 text-left text-sm transition-[transform,border-color,background-color] duration-150 active:scale-[0.99]"
                                                    :class="
                                                        selectedAnswers[
                                                            qIdx
                                                        ] === oIdx
                                                            ? 'border-foreground bg-muted/70'
                                                            : 'border-border/50 bg-card hover:border-foreground/25 hover:bg-muted/30'
                                                    "
                                                >
                                                    <div
                                                        class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-xs font-bold transition-colors"
                                                        :class="
                                                            selectedAnswers[
                                                                qIdx
                                                            ] === oIdx
                                                                ? 'bg-foreground text-background'
                                                                : 'bg-muted text-muted-foreground'
                                                        "
                                                    >
                                                        {{
                                                            optionLetters[
                                                                oIdx
                                                            ] ?? oIdx + 1
                                                        }}
                                                    </div>
                                                    <span>{{
                                                        option.text
                                                    }}</span>
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Submit Button -->
                                        <div
                                            class="flex items-center justify-between pt-4"
                                        >
                                            <p
                                                v-if="!allQuestionsAnswered"
                                                class="text-xs text-muted-foreground/60"
                                            >
                                                Answer all questions to submit
                                            </p>
                                            <button
                                                @click="submitQuiz"
                                                :disabled="
                                                    !allQuestionsAnswered ||
                                                    isSubmitting
                                                "
                                                class="rounded-xl px-8 py-3 text-sm font-semibold transition-all"
                                                :class="
                                                    allQuestionsAnswered &&
                                                    !isSubmitting
                                                        ? 'bg-foreground text-background hover:bg-foreground/90 active:scale-[0.98]'
                                                        : 'cursor-not-allowed bg-muted text-muted-foreground/40'
                                                "
                                            >
                                                <span
                                                    class="flex items-center gap-2"
                                                >
                                                    <RefreshCw
                                                        v-if="isSubmitting"
                                                        class="h-4 w-4 animate-spin"
                                                    />
                                                    <CheckCheck
                                                        v-else
                                                        class="h-4 w-4"
                                                    />
                                                    {{
                                                        isSubmitting
                                                            ? 'Submitting...'
                                                            : 'Submit & Complete'
                                                    }}
                                                </span>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Completed Quiz Review Disclosure -->
                                    <div
                                        v-else-if="
                                            userProgress.completed &&
                                            quiz.questions.length
                                        "
                                        class="border-t border-border/50 pt-4"
                                    >
                                        <button
                                            type="button"
                                            class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                                            :aria-expanded="reviewCompletedQuiz"
                                            @click="
                                                reviewCompletedQuiz =
                                                    !reviewCompletedQuiz
                                            "
                                        >
                                            {{
                                                reviewCompletedQuiz
                                                    ? 'Hide quiz answers'
                                                    : 'Review quiz answers'
                                            }}
                                            <ChevronRight
                                                class="h-3.5 w-3.5 transition-transform"
                                                :class="
                                                    reviewCompletedQuiz
                                                        ? 'rotate-90'
                                                        : ''
                                                "
                                            />
                                        </button>
                                        <div
                                            v-if="reviewCompletedQuiz"
                                            class="mt-4 space-y-5"
                                        >
                                            <div
                                                v-for="(
                                                    question, qIdx
                                                ) in quiz.questions"
                                                :key="qIdx"
                                                class="space-y-2"
                                            >
                                                <p
                                                    class="text-sm font-semibold"
                                                >
                                                    <span
                                                        class="mr-1 text-muted-foreground/60 tabular-nums"
                                                        >{{ qIdx + 1 }}.</span
                                                    >
                                                    {{
                                                        question.text ||
                                                        question.question
                                                    }}
                                                </p>
                                                <ul class="space-y-1.5">
                                                    <li
                                                        v-for="(
                                                            option, oIdx
                                                        ) in question.options"
                                                        :key="oIdx"
                                                        class="flex items-center gap-2 rounded-xl border px-3 py-2 text-xs"
                                                        :class="
                                                            option.is_correct
                                                                ? 'border-emerald-500/35 bg-emerald-500/10 font-semibold text-emerald-700 dark:text-emerald-300'
                                                                : 'border-border/50 text-muted-foreground'
                                                        "
                                                    >
                                                        <CheckCircle2
                                                            v-if="
                                                                option.is_correct
                                                            "
                                                            class="h-3.5 w-3.5 shrink-0"
                                                        />
                                                        <span>{{
                                                            option.text
                                                        }}</span>
                                                    </li>
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Lesson navigation -->
                            <div
                                id="lesson-nav"
                                class="mt-12 flex flex-wrap items-center justify-between gap-3 border-t border-border/10 pt-6"
                            >
                                <button
                                    v-if="prevLessonId"
                                    type="button"
                                    class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                                    @click="
                                        navigateToLesson(
                                            prevLessonId,
                                            prevLessonUuid,
                                        )
                                    "
                                >
                                    <ChevronLeft class="h-4 w-4" />
                                    Previous
                                </button>
                                <div v-else></div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        v-if="
                                            !items.length &&
                                            !quiz &&
                                            !userProgress.completed
                                        "
                                        type="button"
                                        data-testid="lesson-complete-action"
                                        :disabled="isMarkingComplete"
                                        class="inline-flex items-center gap-2 rounded-xl bg-foreground px-5 py-3 text-sm font-semibold text-background transition-all hover:bg-foreground/90 active:scale-[0.98] disabled:cursor-wait disabled:opacity-60"
                                        @click="markComplete"
                                    >
                                        {{
                                            isMarkingComplete
                                                ? 'Saving…'
                                                : 'Mark lesson complete'
                                        }}
                                    </button>
                                    <button
                                        v-if="
                                            activeItem &&
                                            canManuallyComplete(activeItem)
                                        "
                                        type="button"
                                        data-testid="lesson-item-complete"
                                        :disabled="completingItemId !== null"
                                        class="inline-flex items-center gap-2 rounded-xl bg-foreground px-5 py-3 text-sm font-semibold text-background transition-all hover:bg-foreground/90 active:scale-[0.98] disabled:opacity-60"
                                        @click="completeItem(activeItem)"
                                    >
                                        {{
                                            completingItemId === activeItem.id
                                                ? 'Saving…'
                                                : 'Mark step done'
                                        }}
                                    </button>
                                    <button
                                        v-if="
                                            nextIncompleteItem &&
                                            nextIncompleteItem.id !==
                                                activeItemId
                                        "
                                        type="button"
                                        class="flex items-center gap-1.5 rounded-xl px-4 py-3 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted/60 hover:text-foreground"
                                        @click="
                                            nextIncompleteItem &&
                                            selectItem(nextIncompleteItem.id)
                                        "
                                    >
                                        Next step
                                        <ChevronRight class="h-4 w-4" />
                                    </button>
                                    <button
                                        v-if="nextLessonId"
                                        type="button"
                                        :disabled="nextLessonLocked"
                                        :title="
                                            nextLessonLocked
                                                ? 'Complete this lesson to unlock the next topic'
                                                : undefined
                                        "
                                        class="flex items-center gap-2 rounded-xl px-5 py-3 text-sm font-semibold transition-all active:scale-[0.98]"
                                        :class="
                                            nextLessonLocked
                                                ? 'cursor-not-allowed text-muted-foreground/50'
                                                : nextIncompleteItem
                                                  ? 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                                                  : 'bg-foreground text-background hover:bg-foreground/90'
                                        "
                                        @click="
                                            !nextLessonLocked &&
                                            navigateToLesson(
                                                nextLessonId,
                                                nextLessonUuid,
                                            )
                                        "
                                    >
                                        Next lesson
                                        <LockKeyhole
                                            v-if="nextLessonLocked"
                                            class="h-3.5 w-3.5"
                                        />
                                        <ChevronRight v-else class="h-4 w-4" />
                                    </button>
                                    <Link
                                        v-else
                                        :href="`/courses/${courseRouteKey}`"
                                        class="flex items-center gap-2 rounded-xl px-5 py-3 text-sm font-semibold transition-all"
                                        :class="
                                            nextIncompleteItem
                                                ? 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                                                : 'text-foreground hover:bg-muted/60'
                                        "
                                    >
                                        Back to course
                                        <CheckCircle2 class="h-4 w-4" />
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <LessonCourseSidebar
                    :course="course"
                    :modules="modules"
                    :active-lesson-id="lesson.id"
                    :course-progress="courseProgress"
                    :mobile-open="syllabusOpen"
                    @close="syllabusOpen = false"
                />
            </div>

            <!-- Item completion toast -->
            <Transition
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="translate-y-4 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition duration-200 ease-in"
                leave-to-class="translate-y-4 opacity-0"
            >
                <div
                    v-if="showItemToast"
                    data-testid="item-complete-toast"
                    class="fixed bottom-6 left-1/2 z-50 flex -translate-x-1/2 items-center gap-2.5 rounded-2xl border border-emerald-500/20 bg-emerald-500/10 px-5 py-3 text-sm font-bold text-emerald-600 shadow-lg backdrop-blur dark:text-emerald-400"
                >
                    <CheckCircle2 class="h-5 w-5" />
                    <span v-if="itemCompleted?.xpAwarded">
                        Step done — +{{ itemCompleted.xpAwarded }} XP
                    </span>
                    <span v-else>Step done!</span>
                </div>
            </Transition>

            <LessonIntroModal
                v-if="lesson.objectives.length > 0"
                :open="showLessonIntro"
                :lesson-title="lesson.title"
                :lesson-number="lessonNumber"
                :total-lessons="totalLessonsInCourse"
                :time-estimate="timeEstimate"
                :objectives="lesson.objectives"
                :has-deck="Boolean(lessonDeckItem?.deck)"
                :completed="userProgress.completed"
                @continue="dismissLessonIntro"
            />

            <LessonReadingCompleteModal
                :open="showReadingComplete"
                :topics="topics.length"
                :deck="pendingDeck"
                @close="dismissReadingComplete"
                @start="startPendingDeck"
            />
        </div>
    </AppLayout>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .lesson-lead-in {
        animation: lesson-lead-in 320ms cubic-bezier(0.23, 1, 0.32, 1) both;
    }

    .lesson-chip-in {
        animation: lesson-chip-in 320ms cubic-bezier(0.23, 1, 0.32, 1) both;
    }

    .lesson-chip-in:nth-child(2) {
        animation-delay: 60ms;
    }

    .lesson-chip-in:nth-child(3) {
        animation-delay: 120ms;
    }
}

@keyframes lesson-lead-in {
    from {
        opacity: 0;
        transform: translateY(6px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes lesson-chip-in {
    from {
        opacity: 0;
        transform: translateY(4px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>
