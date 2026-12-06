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
    Trophy,
    Layers,
    GraduationCap,
    FileText,
    Play,
    BookOpen,
} from 'lucide-vue-next';
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import LessonOutline from '@/components/lesson/LessonOutline.vue';
import LessonProse from '@/components/lesson/LessonProse.vue';
import LessonReadingProgress from '@/components/lesson/LessonReadingProgress.vue';
import LessonTopicStepper from '@/components/lesson/LessonTopicStepper.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { extractLessonOutline } from '@/lib/lessonOutline';
import { applyActiveTopic, groupContentIntoTopics } from '@/lib/lessonTopics';
import type { LessonTopic } from '@/lib/lessonTopics';
import { sanitizeRichHtml } from '@/lib/sanitizeHtml';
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
import type { BreadcrumbItem } from '@/types';

interface QuizResult {
    passed: boolean;
    score: number;
    passScore: number;
    totalQuestions: number;
    correctAnswers: number;
}

interface QuizQuestion {
    question: string;
    options: Array<{ text: string; is_correct: boolean }>;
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
        url: string;
        unseen: number;
        learnable: boolean;
    } | null;
    material_url: string | null;
}

interface LessonData {
    id: number;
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
    name: string;
}

interface ModuleLesson {
    id: number;
    title: string;
    sortOrder: number;
    completed: boolean;
    quizScore: number | null;
    hasQuiz: boolean;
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
    modules: ModuleData[];
    courseProgress: {
        totalLessons: number;
        completedLessons: number;
        progress: number;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Courses', href: '/courses' },
    { title: props.course.name, href: `/courses/${props.course.id}` },
    {
        title: props.lesson.title,
        href: `/courses/${props.course.id}/lessons/${props.lesson.id}`,
    },
];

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
const readingTime = computed(() => {
    if (!props.lesson.content) return '1 min';
    const words = props.lesson.content
        .replace(/<[^>]*>/g, '')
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
            course: props.course.id,
            lesson: props.lesson.id,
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

const askEcho = (item: LessonItemData): void => {
    const state = echoFor(item.id);

    if (state.status === 'loading') return;

    echoState.value[item.id] = { ...state, status: 'loading', error: '' };

    axios
        .post<{ explanation: string }>(
            lessonExplainRoute({
                course: props.course.id,
                lesson: props.lesson.id,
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
};

const activeTranscript = computed(() =>
    activeItem.value?.type === 'video' ? activeItem.value.transcript : null,
);

interface ToolTabOption {
    key: ToolTab;
    label: string;
    show: boolean;
}

const toolTabs = computed<ToolTabOption[]>(() => [
    { key: 'notes', label: 'Notes', show: true },
    {
        key: 'transcript',
        label: 'Transcript',
        show: activeTranscript.value !== null,
    },
    { key: 'echo', label: 'Ask Echo', show: echoEnabled.value },
]);

const showStudyTools = computed(
    () =>
        props.items.length > 0 &&
        (echoEnabled.value || activeItem.value !== null),
);

// ─── Lesson items (Coursera-style sequence) ───
const activeItemId = ref<number | null>(
    props.items.find((item) => item.is_required && !item.completed)?.id ??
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

const itemIcons: Record<string, any> = {
    video: Play,
    reading: BookOpen,
    study_deck: Layers,
    practice: GraduationCap,
    quiz: Sparkles,
    assignment: FileText,
    exam: FileText,
    resource: FileText,
};

const itemIcon = (type: string) => itemIcons[type] ?? FileText;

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
            course: props.course.id,
            lesson: props.lesson.id,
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
            course: props.course.id,
            lesson: props.lesson.id,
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
        lessonQuizRoute({ course: props.course.id, lesson: props.lesson.id })
            .url,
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
    sanitizeRichHtml(
        props.lesson.content ||
            '<p class="text-muted-foreground">No content available for this lesson yet.</p>',
    ),
);

// Outline for the "In this lesson" rail, built from the content headings.
const displayedContentHtml = computed(() =>
    props.items.length ? activeItemBody.value : sanitizedContent.value,
);

const outline = computed(() =>
    extractLessonOutline(displayedContentHtml.value),
);

// ─── Topic stepping: one content section at a time ───
const lessonContentEl = ref<HTMLElement | null>(null);
const topics = ref<LessonTopic[]>([]);
const activeTopicId = ref<string | null>(null);
const viewedTopicIds = ref<string[]>([]);

const activeTopicIndex = computed(() => {
    const index = topics.value.findIndex(
        (topic) => topic.id === activeTopicId.value,
    );

    return index >= 0 ? index : 0;
});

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

const applyTopicsVisibility = (animate: boolean): void => {
    const el = lessonContentEl.value;

    if (!el || activeTopicId.value === null) return;

    applyActiveTopic(el, activeTopicId.value, { animate });
};

const markTopicViewed = (index: number): void => {
    const topic = topics.value[index];

    if (topic && !viewedTopicIds.value.includes(topic.id)) {
        viewedTopicIds.value = [...viewedTopicIds.value, topic.id];
    }
};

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

    const hashId = decodeURIComponent(window.location.hash.replace(/^#/, ''));
    const hashIndex = grouped.findIndex(
        (topic) => topic.id === hashId || topic.headingIds.includes(hashId),
    );
    const storedId = readStoredTopicId();
    const storedIndex = grouped.findIndex((topic) => topic.id === storedId);
    const start =
        hashIndex >= 0 ? hashIndex : storedIndex >= 0 ? storedIndex : 0;

    activeTopicId.value = grouped[start].id;
    viewedTopicIds.value = grouped.slice(0, start + 1).map((topic) => topic.id);
    applyTopicsVisibility(false);

    if (hashId !== '' && hashIndex >= 0) {
        // Deep link: jump to the anchor now that its topic is visible.
        window.requestAnimationFrame(() => {
            document.getElementById(hashId)?.scrollIntoView({ block: 'start' });
        });
    }
};

const goToTopic = (index: number, options: { scroll?: boolean } = {}): void => {
    const topic = topics.value[index];
    const el = lessonContentEl.value;

    if (!topic || !el) return;

    activeTopicId.value = topic.id;
    applyTopicsVisibility(true);
    markTopicViewed(index);
    persistTopic(topic.id);
    window.history.replaceState(null, '', `#${topic.id}`);

    if (options.scroll !== false) {
        el.querySelector(`[data-topic-id="${topic.id}"]`)?.scrollIntoView({
            block: 'start',
        });
    }
};

const scrollToContinuation = (): void => {
    const targetId = props.quiz
        ? 'lesson-quiz'
        : props.items.length
          ? 'lesson-activity'
          : 'lesson-complete';

    document
        .getElementById(targetId)
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const nextTopic = (): void => {
    if (activeTopicIndex.value < topics.value.length - 1) {
        goToTopic(activeTopicIndex.value + 1);
    } else {
        scrollToContinuation();
    }
};

const prevTopic = (): void => {
    if (activeTopicIndex.value > 0) {
        goToTopic(activeTopicIndex.value - 1);
    }
};

const nextTopicLabel = computed(() => {
    if (activeTopicIndex.value < topics.value.length - 1) {
        return `Next: ${topics.value[activeTopicIndex.value + 1].title}`;
    }

    if (props.quiz) return 'Continue to the quiz';
    if (props.items.length) return 'Continue to the steps';

    return 'Finish the lesson';
});

const onOutlineSelect = (headingId: string): void => {
    const index = topics.value.findIndex(
        (topic) =>
            topic.id === headingId || topic.headingIds.includes(headingId),
    );

    if (index >= 0 && topics.value[index].id !== activeTopicId.value) {
        goToTopic(index, { scroll: false });
    }

    const reduced = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;

    document.getElementById(headingId)?.scrollIntoView({
        behavior: reduced ? 'auto' : 'smooth',
        block: 'start',
    });
    window.history.replaceState(null, '', `#${headingId}`);
};

// Regroup whenever the rendered content (or its container) changes.
watch([displayedContentHtml, lessonContentEl], () => regroupTopics(), {
    flush: 'post',
});

const navigateToLesson = (lessonId: number): void => {
    router.get(`/courses/${props.course.id}/lessons/${lessonId}`);
};

// ─── Keyboard Shortcuts ───
const handleKeydown = (e: KeyboardEvent) => {
    // Don't trigger if user is typing in an input
    if (
        (e.target as HTMLElement)?.tagName === 'INPUT' ||
        (e.target as HTMLElement)?.tagName === 'TEXTAREA'
    )
        return;

    if (
        e.key === 'ArrowRight' &&
        topics.value.length > 1 &&
        activeTopicIndex.value < topics.value.length - 1
    ) {
        e.preventDefault();
        goToTopic(activeTopicIndex.value + 1);
        return;
    }

    if (
        e.key === 'ArrowLeft' &&
        topics.value.length > 1 &&
        activeTopicIndex.value > 0
    ) {
        e.preventDefault();
        goToTopic(activeTopicIndex.value - 1);
        return;
    }

    if (e.key === 'ArrowLeft' && props.prevLessonId) {
        e.preventDefault();
        navigateToLesson(props.prevLessonId);
    } else if (e.key === 'ArrowRight' && props.nextLessonId) {
        e.preventDefault();
        navigateToLesson(props.nextLessonId);
    }
};

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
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
        <div
            class="student-ui mobile-ui-page w-full bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="mx-auto w-full max-w-5xl">
                <div
                    class="xl:grid xl:grid-cols-[minmax(0,1fr)_15rem] xl:items-start xl:gap-10"
                >
                    <div class="min-w-0" data-lesson-article>
                        <LessonReadingProgress />

                        <!-- ─── Lesson Content ─── -->
                        <!-- Video Embed (legacy lessons without items) -->
                        <div
                            v-if="!items.length && itemEmbedUrl"
                            class="mb-8 overflow-hidden rounded-2xl border border-border/10 shadow-lg"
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

                        <!-- Lesson Header -->
                        <div>
                            <div
                                class="flex flex-wrap items-start justify-between gap-4"
                            >
                                <div class="flex-1">
                                    <h1
                                        class="text-3xl font-black tracking-tight"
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
                                            Lesson {{ lessonNumber }} of
                                            {{ totalLessonsInCourse }}
                                        </span>
                                        <template v-if="lessonNumber > 0">
                                            <span
                                                class="text-muted-foreground/40"
                                                aria-hidden="true"
                                                >·</span
                                            >
                                        </template>
                                        <span
                                            class="inline-flex items-center gap-1.5"
                                        >
                                            <Clock class="h-3.5 w-3.5" />
                                            {{ timeEstimate }}
                                        </span>
                                        <span
                                            class="text-muted-foreground/40"
                                            aria-hidden="true"
                                            >·</span
                                        >
                                        <span>{{
                                            userProgress.completed
                                                ? 'Completed'
                                                : 'Not yet completed'
                                        }}</span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- What you'll learn -->
                        <div
                            v-if="lesson.objectives.length"
                            data-testid="lesson-objectives"
                            class="mt-6 rounded-2xl border border-primary/15 bg-primary/[0.03] p-5"
                        >
                            <h2
                                class="text-sm font-black tracking-wide text-primary uppercase"
                            >
                                What you'll learn
                            </h2>
                            <ul class="mt-3 space-y-2">
                                <li
                                    v-for="(
                                        objective, oIdx
                                    ) in lesson.objectives"
                                    :key="oIdx"
                                    class="flex items-start gap-2.5 text-sm leading-6"
                                >
                                    <CheckCircle2
                                        class="mt-0.5 h-4 w-4 shrink-0 text-primary/70"
                                        aria-hidden="true"
                                    />
                                    <span>{{ objective }}</span>
                                </li>
                            </ul>
                        </div>

                        <!-- In this lesson (narrow screens) -->
                        <LessonOutline
                            v-if="outline.length"
                            :headings="outline"
                            :viewed-ids="viewedTopicIds"
                            :active-topic-id="activeTopicId"
                            variant="mobile"
                            class="mt-6 xl:hidden"
                            @select="onOutlineSelect"
                        />

                        <!-- Lesson items: the active step, then the checklist -->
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
                                        activeItem.type === 'reading'
                                    "
                                    :content-key="activeItemId"
                                >
                                    <div
                                        ref="lessonContentEl"
                                        v-html="activeItemBody"
                                    ></div>
                                </LessonProse>

                                <!-- Video -->
                                <div
                                    v-else-if="
                                        activeItem &&
                                        activeItem.type === 'video' &&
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
                                        (activeItem.type === 'study_deck' ||
                                            activeItem.type === 'practice') &&
                                        activeItem.deck
                                    "
                                    class="rounded-2xl border-2 border-primary/15 bg-primary/[0.03] p-6"
                                >
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                                        >
                                            <Layers class="h-5 w-5" />
                                        </span>
                                        <div>
                                            <p class="font-bold">
                                                {{ activeItem.deck.title }}
                                            </p>
                                            <p
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{
                                                    activeItem.type ===
                                                    'practice'
                                                        ? 'Practice drill'
                                                        : 'Flashcard deck'
                                                }}
                                                — study it, then mark this step
                                                done.
                                            </p>
                                        </div>
                                    </div>
                                    <Link
                                        :href="activeItem.deck.url"
                                        class="mt-4 inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                    >
                                        Open in Study
                                        <ArrowRight class="h-4 w-4" />
                                    </Link>
                                </div>

                                <!-- Quiz -->
                                <div
                                    v-else-if="
                                        activeItem && activeItem.type === 'quiz'
                                    "
                                    class="rounded-2xl border border-border/40 bg-muted/20 p-6 text-center"
                                >
                                    <p class="text-sm font-bold">
                                        Knowledge check
                                    </p>
                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        Pass the quiz below to finish this step.
                                    </p>
                                    <button
                                        type="button"
                                        class="mt-4 inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                                        @click="scrollToQuiz"
                                    >
                                        Take the quiz
                                        <ChevronRight class="h-4 w-4" />
                                    </button>
                                </div>

                                <!-- Resource / assignment / exam links -->
                                <div
                                    v-else-if="
                                        activeItem && activeItem.material_url
                                    "
                                >
                                    <a
                                        :href="activeItem.material_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1.5 text-sm font-bold text-primary hover:underline"
                                    >
                                        <FileText class="h-4 w-4" />
                                        Open resource
                                    </a>
                                </div>

                                <!-- Topic stepping (reading content only) -->
                                <LessonTopicStepper
                                    v-if="topics.length > 1"
                                    :current="activeTopicIndex + 1"
                                    :total="topics.length"
                                    :next-label="nextTopicLabel"
                                    :prev-disabled="activeTopicIndex === 0"
                                    @prev="prevTopic"
                                    @next="nextTopic"
                                />
                            </div>

                            <!-- Study tools: notes / transcript / Ask Echo -->
                            <div
                                v-if="showStudyTools"
                                data-testid="lesson-study-tools"
                                class="mt-6 rounded-2xl border border-border/40 bg-muted/20 p-5"
                            >
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        v-for="tab in toolTabs"
                                        v-show="tab.show"
                                        :key="tab.key"
                                        type="button"
                                        class="rounded-lg px-3 py-1.5 text-xs font-bold transition"
                                        :class="
                                            toolTab === tab.key
                                                ? 'bg-primary text-primary-foreground'
                                                : 'bg-muted text-muted-foreground hover:text-foreground'
                                        "
                                        @click="toolTab = tab.key"
                                    >
                                        {{ tab.label }}
                                    </button>
                                </div>

                                <!-- Notes notepad -->
                                <div
                                    v-if="toolTab === 'notes' && activeItem"
                                    class="mt-4"
                                >
                                    <textarea
                                        :value="noteDraftFor(activeItem)"
                                        data-testid="lesson-item-note"
                                        rows="5"
                                        placeholder="Write your own notes for this part…"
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
                                    <div class="mt-2 flex items-center gap-3">
                                        <button
                                            type="button"
                                            data-testid="lesson-note-save"
                                            :disabled="
                                                noteState[activeItem.id] ===
                                                'saving'
                                            "
                                            class="rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                                            @click="saveNote(activeItem)"
                                        >
                                            {{
                                                noteState[activeItem.id] ===
                                                'saving'
                                                    ? 'Saving…'
                                                    : 'Save notes'
                                            }}
                                        </button>
                                        <span
                                            v-if="
                                                noteState[activeItem.id] ===
                                                'saved'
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
                                    v-else-if="toolTab === 'echo' && activeItem"
                                    class="mt-4"
                                >
                                    <button
                                        type="button"
                                        data-testid="lesson-ask-echo"
                                        :disabled="
                                            echoFor(activeItem.id).status ===
                                            'loading'
                                        "
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                                        @click="askEcho(activeItem)"
                                    >
                                        <Sparkles class="h-4 w-4" />
                                        {{
                                            echoFor(activeItem.id).status ===
                                            'loading'
                                                ? 'Thinking…'
                                                : 'Ask Echo about this lesson'
                                        }}
                                    </button>
                                    <p
                                        v-if="
                                            echoFor(activeItem.id).status ===
                                            'error'
                                        "
                                        class="mt-3 text-xs font-semibold text-rose-600 dark:text-rose-400"
                                    >
                                        {{ echoFor(activeItem.id).error }}
                                    </p>
                                    <p
                                        v-else-if="
                                            echoFor(activeItem.id).status ===
                                            'done'
                                        "
                                        data-testid="lesson-echo-answer"
                                        class="mt-3 text-sm leading-relaxed whitespace-pre-line text-foreground"
                                    >
                                        {{ echoFor(activeItem.id).text }}
                                    </p>
                                </div>
                            </div>

                            <!-- Item checklist -->
                            <div
                                id="lesson-activity"
                                data-testid="lesson-items"
                                class="mt-10 scroll-mt-24 rounded-2xl border border-border/40 bg-muted/20 p-5"
                            >
                                <div class="flex items-center justify-between">
                                    <h2
                                        class="text-sm font-black tracking-wide uppercase"
                                    >
                                        This lesson
                                    </h2>
                                    <span
                                        class="text-xs font-semibold text-muted-foreground"
                                    >
                                        {{
                                            items.filter(
                                                (item) => item.completed,
                                            ).length
                                        }}
                                        /
                                        {{ items.length }} done
                                    </span>
                                </div>
                                <ol class="mt-3 space-y-1">
                                    <li
                                        v-for="item in items"
                                        :key="item.id"
                                        class="flex flex-wrap items-center gap-2 rounded-xl px-2 py-2"
                                        :class="
                                            item.id === activeItemId
                                                ? 'bg-primary/[0.06]'
                                                : ''
                                        "
                                    >
                                        <button
                                            type="button"
                                            class="flex min-w-0 flex-1 items-center gap-2.5 text-left"
                                            @click="selectItem(item.id)"
                                        >
                                            <span
                                                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg"
                                                :class="
                                                    item.completed
                                                        ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                                        : 'bg-muted text-muted-foreground'
                                                "
                                            >
                                                <CheckCircle2
                                                    v-if="item.completed"
                                                    class="h-4 w-4"
                                                />
                                                <component
                                                    :is="itemIcon(item.type)"
                                                    v-else
                                                    class="h-4 w-4"
                                                />
                                            </span>
                                            <span
                                                class="min-w-0 text-sm font-semibold"
                                                :class="
                                                    item.completed
                                                        ? 'text-muted-foreground line-through'
                                                        : ''
                                                "
                                            >
                                                {{
                                                    item.title ??
                                                    item.type_label
                                                }}
                                            </span>
                                            <span
                                                v-if="item.estimated_minutes"
                                                class="shrink-0 text-[11px] font-semibold text-muted-foreground/70"
                                            >
                                                {{ item.estimated_minutes }}
                                                min
                                            </span>
                                            <span
                                                v-if="!item.is_required"
                                                class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground"
                                            >
                                                Optional
                                            </span>
                                        </button>
                                        <Link
                                            v-if="item.deck"
                                            :href="item.deck.url"
                                            class="shrink-0 rounded-lg px-2 py-1 text-xs font-bold text-primary hover:bg-primary/10"
                                        >
                                            {{
                                                item.deck.learnable
                                                    ? 'Learn'
                                                    : 'Open'
                                            }}
                                        </Link>
                                        <button
                                            v-if="
                                                item.deck &&
                                                !item.deck.learnable &&
                                                !item.completed
                                            "
                                            type="button"
                                            :disabled="
                                                completingItemId !== null
                                            "
                                            data-testid="lesson-item-complete"
                                            class="shrink-0 rounded-lg bg-primary/10 px-2.5 py-1 text-xs font-bold text-primary hover:bg-primary/20 disabled:opacity-50"
                                            @click="completeItem(item)"
                                        >
                                            Mark done
                                        </button>
                                        <button
                                            v-else-if="
                                                item.type === 'quiz' &&
                                                !item.completed
                                            "
                                            type="button"
                                            class="shrink-0 rounded-lg px-2 py-1 text-xs font-bold text-primary hover:bg-primary/10"
                                            @click="scrollToQuiz"
                                        >
                                            Take quiz
                                        </button>
                                        <button
                                            v-else-if="
                                                !item.completed &&
                                                item.deck?.learnable !== true
                                            "
                                            type="button"
                                            :disabled="
                                                completingItemId !== null
                                            "
                                            data-testid="lesson-item-complete"
                                            class="shrink-0 rounded-lg bg-primary/10 px-2.5 py-1 text-xs font-bold text-primary hover:bg-primary/20 disabled:opacity-50"
                                            @click="completeItem(item)"
                                        >
                                            {{
                                                completingItemId === item.id
                                                    ? 'Saving…'
                                                    : 'Mark done'
                                            }}
                                        </button>
                                        <span
                                            v-else-if="item.completed"
                                            class="shrink-0 text-xs font-bold text-emerald-600 dark:text-emerald-400"
                                        >
                                            Done
                                        </span>
                                        <span
                                            v-else
                                            class="shrink-0 text-xs font-semibold text-muted-foreground"
                                        >
                                            Learn to complete
                                        </span>
                                    </li>
                                </ol>
                            </div>

                            <!-- Lesson completed celebration (item-based lessons) -->
                            <div
                                v-if="userProgress.completed && !quiz"
                                data-testid="lesson-items-complete"
                                class="mt-6 flex flex-col items-center justify-center rounded-2xl border-2 border-emerald-500/20 bg-emerald-500/[0.02] p-8 text-center"
                            >
                                <div
                                    class="mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-emerald-500/10"
                                >
                                    <CheckCircle2
                                        class="h-8 w-8 text-emerald-500"
                                    />
                                </div>
                                <p class="text-lg font-bold">
                                    You've completed this lesson!
                                </p>
                            </div>
                        </template>

                        <!-- Lesson Content (legacy lessons without items) -->
                        <LessonProse
                            v-if="!items.length"
                            class="mt-8"
                            content-key="legacy"
                        >
                            <div
                                ref="lessonContentEl"
                                v-html="sanitizedContent"
                            ></div>
                        </LessonProse>

                        <!-- Topic stepping (legacy content) -->
                        <LessonTopicStepper
                            v-if="!items.length && topics.length > 1"
                            :current="activeTopicIndex + 1"
                            :total="topics.length"
                            :next-label="nextTopicLabel"
                            :prev-disabled="activeTopicIndex === 0"
                            @prev="prevTopic"
                            @next="nextTopic"
                        />

                        <!-- Key takeaways recap -->
                        <div
                            v-if="lesson.keyTakeaways.length"
                            data-testid="lesson-takeaways"
                            class="mt-10 rounded-2xl border border-border/40 bg-muted/20 p-5"
                        >
                            <h2
                                class="text-sm font-black tracking-wide uppercase"
                            >
                                Key takeaways
                            </h2>
                            <ul class="mt-3 space-y-2">
                                <li
                                    v-for="(
                                        takeaway, tIdx
                                    ) in lesson.keyTakeaways"
                                    :key="tIdx"
                                    class="flex items-start gap-2.5 text-sm leading-6"
                                >
                                    <Sparkles
                                        class="mt-0.5 h-4 w-4 shrink-0 text-amber-500"
                                        aria-hidden="true"
                                    />
                                    <span>{{ takeaway }}</span>
                                </li>
                            </ul>
                        </div>

                        <!-- Mark-complete (lessons without items or a quiz) -->
                        <div
                            v-if="!quiz && !items.length"
                            id="lesson-complete"
                            class="mt-16 scroll-mt-24"
                        >
                            <div
                                class="rounded-2xl border-2 p-8"
                                :class="
                                    userProgress.completed
                                        ? 'border-emerald-500/20 bg-emerald-500/[0.02]'
                                        : 'border-primary/10 bg-primary/[0.02]'
                                "
                            >
                                <div
                                    v-if="!userProgress.completed"
                                    class="flex flex-col items-center justify-center py-4 text-center"
                                >
                                    <div
                                        class="mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-primary/10"
                                    >
                                        <CheckCircle2
                                            class="h-8 w-8 text-primary"
                                        />
                                    </div>
                                    <p class="text-lg font-bold">
                                        Finished this lesson?
                                    </p>
                                    <p
                                        class="mt-1 max-w-md text-sm text-muted-foreground"
                                    >
                                        This lesson has no quiz. Mark it
                                        complete when you've finished reading or
                                        watching.
                                    </p>
                                    <button
                                        type="button"
                                        :disabled="isMarkingComplete"
                                        class="mt-5 rounded-xl bg-primary px-8 py-3 text-sm font-bold text-primary-foreground shadow-lg shadow-primary/20 transition-all hover:bg-primary/90 active:scale-[0.98] disabled:cursor-wait disabled:opacity-60"
                                        @click="markComplete"
                                    >
                                        {{
                                            isMarkingComplete
                                                ? 'Marking…'
                                                : 'Mark complete'
                                        }}
                                    </button>
                                </div>
                                <div
                                    v-else
                                    class="flex flex-col items-center justify-center py-8"
                                >
                                    <div
                                        class="mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-emerald-500/10"
                                    >
                                        <CheckCircle2
                                            class="h-8 w-8 text-emerald-500"
                                        />
                                    </div>
                                    <p class="text-lg font-bold">
                                        You've completed this lesson!
                                    </p>
                                    <p
                                        class="mt-1 text-sm text-muted-foreground"
                                    >
                                        <span v-if="lessonCompleted?.xpAwarded">
                                            +{{ lessonCompleted.xpAwarded }}
                                            XP
                                        </span>
                                        <span v-if="userProgress.completedAt">
                                            ·
                                            {{
                                                new Date(
                                                    userProgress.completedAt,
                                                ).toLocaleDateString()
                                            }}
                                        </span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Completion Quiz Section -->
                        <div v-if="quiz" id="lesson-quiz" class="mt-16">
                            <div
                                class="rounded-2xl border-2 p-8"
                                :class="
                                    userProgress.completed
                                        ? 'border-emerald-500/20 bg-emerald-500/[0.02]'
                                        : quizResult
                                          ? quizResult.passed
                                              ? 'border-emerald-500/20 bg-emerald-500/[0.02]'
                                              : 'border-red-500/20 bg-red-500/[0.02]'
                                          : 'border-primary/10 bg-primary/[0.02]'
                                "
                            >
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
                                                    : 'bg-primary/10 text-primary'
                                            "
                                        >
                                            <Sparkles class="h-6 w-6" />
                                        </div>
                                        <div>
                                            <h2 class="text-lg font-bold">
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
                                    v-if="canAttemptQuiz && totalQuestions > 0"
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
                                                selectedAnswers[qIdx - 1] !==
                                                undefined
                                                    ? 'bg-primary'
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
                                <div v-if="canAttemptQuiz" class="space-y-8">
                                    <div
                                        v-for="(
                                            question, qIdx
                                        ) in quiz.questions"
                                        :key="qIdx"
                                        class="space-y-3"
                                    >
                                        <p class="text-sm font-semibold">
                                            <span
                                                class="text-muted-foreground/50"
                                                >{{ qIdx + 1 }}.</span
                                            >
                                            {{ question.question }}
                                        </p>
                                        <div
                                            class="grid grid-cols-1 gap-2 md:grid-cols-2"
                                        >
                                            <button
                                                v-for="(
                                                    option, oIdx
                                                ) in question.options"
                                                :key="oIdx"
                                                @click="
                                                    selectedAnswers[qIdx] = oIdx
                                                "
                                                class="group flex items-center gap-3 rounded-xl border p-3.5 text-left text-sm transition-all"
                                                :class="
                                                    selectedAnswers[qIdx] ===
                                                    oIdx
                                                        ? 'border-primary/40 bg-primary/5 ring-1 ring-primary/20'
                                                        : 'border-border/40 hover:border-primary/20 hover:bg-muted/20'
                                                "
                                            >
                                                <div
                                                    class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 transition-all"
                                                    :class="
                                                        selectedAnswers[
                                                            qIdx
                                                        ] === oIdx
                                                            ? 'border-primary bg-primary text-primary-foreground'
                                                            : 'border-muted-foreground/30'
                                                    "
                                                >
                                                    <div
                                                        v-if="
                                                            selectedAnswers[
                                                                qIdx
                                                            ] === oIdx
                                                        "
                                                        class="h-2 w-2 rounded-full bg-current"
                                                    ></div>
                                                </div>
                                                <span>{{ option.text }}</span>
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
                                            class="rounded-xl px-8 py-3 text-sm font-bold transition-all"
                                            :class="
                                                allQuestionsAnswered &&
                                                !isSubmitting
                                                    ? 'bg-primary text-primary-foreground shadow-lg shadow-primary/20 hover:bg-primary/90 active:scale-[0.98]'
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
                            </div>
                        </div>

                        <!-- Bottom Navigation (for keyboard / mobile) -->
                        <div
                            class="mt-12 flex items-center justify-between border-t border-border/10 pt-6"
                        >
                            <button
                                v-if="prevLessonId"
                                @click="navigateToLesson(prevLessonId)"
                                class="flex items-center gap-2 rounded-xl border border-border/40 px-5 py-3 text-sm font-medium transition-colors hover:border-primary/30 hover:text-primary"
                                type="button"
                            >
                                <ChevronLeft class="h-4 w-4" />
                                Previous
                            </button>
                            <div v-else></div>

                            <button
                                v-if="nextLessonId"
                                @click="navigateToLesson(nextLessonId)"
                                class="flex items-center gap-2 rounded-xl bg-primary px-5 py-3 text-sm font-bold text-primary-foreground shadow-lg shadow-primary/20 transition-all hover:bg-primary/90 active:scale-[0.98]"
                                type="button"
                            >
                                Next
                                <ChevronRight class="h-4 w-4" />
                            </button>
                            <Link
                                v-else
                                :href="`/courses/${course.id}`"
                                class="flex items-center gap-2 rounded-xl bg-primary/10 px-5 py-3 text-sm font-bold text-primary transition-all hover:bg-primary/20"
                            >
                                Finish Course
                                <CheckCircle2 class="h-4 w-4" />
                            </Link>
                        </div>

                        <!-- Desktop: subtle finish button at bottom -->
                        <div
                            v-if="!nextLessonId"
                            class="mt-8 flex justify-center"
                        >
                            <Link
                                :href="`/courses/${course.id}`"
                                class="group flex items-center gap-2 rounded-2xl border-2 border-emerald-500/20 bg-emerald-500/[0.03] px-8 py-4 text-sm font-bold text-emerald-600 transition-all hover:border-emerald-500/40 hover:bg-emerald-500/[0.06] hover:shadow-lg active:scale-[0.98]"
                            >
                                <Trophy class="h-5 w-5" />
                                Course Complete — Back to Overview
                                <ChevronRight
                                    class="h-4 w-4 transition-transform group-hover:translate-x-0.5"
                                />
                            </Link>
                        </div>
                    </div>

                    <!-- In this lesson (wide screens) -->
                    <LessonOutline
                        v-if="outline.length"
                        :headings="outline"
                        :viewed-ids="viewedTopicIds"
                        :active-topic-id="activeTopicId"
                        variant="rail"
                        @select="onOutlineSelect"
                    />
                </div>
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
        </div>
    </AppLayout>
</template>
