<script setup lang="ts">
import {
    Award,
    BookOpen,
    CalendarDays,
    CheckCircle2,
    Clock,
    Download,
    FileText,
    GraduationCap,
    Layers,
    LayoutGrid,
    Library,
    MessageSquareText,
    Play,
    Printer,
    Sparkles,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

export type TourStepId =
    | 'dashboard'
    | 'study'
    | 'activities'
    | 'calendar'
    | 'library'
    | 'grades';

const props = withDefaults(
    defineProps<{
        activeStep: TourStepId;
        selfStudyOnly?: boolean;
        userName?: string;
        sectionName?: string | null;
        dailyMinutes?: number | null;
        selectedSubjects?: string[];
    }>(),
    {
        selfStudyOnly: false,
        userName: '',
        sectionName: null,
        dailyMinutes: 10,
        selectedSubjects: () => [],
    },
);

const chosenSubjectsLabel = computed(() => {
    const list = (props.selectedSubjects ?? [])
        .map((s) => s.trim())
        .filter(Boolean);

    if (list.length === 0) {
        return '';
    }

    if (list.length <= 2) {
        return list.join(' · ');
    }

    return `${list.slice(0, 2).join(' · ')} +${list.length - 2}`;
});

const firstName = computed(() => {
    const raw = props.userName?.trim() ?? '';

    if (!raw || raw.toLowerCase() === 'user') {
        return '';
    }

    const token = raw.split(/\s+/)[0] ?? '';

    return token ? token.charAt(0).toUpperCase() + token.slice(1) : '';
});

const primarySectionName = computed(() => {
    const raw = props.sectionName?.trim() ?? '';

    if (!raw) {
        return '';
    }

    return raw.split(',')[0]?.trim() ?? '';
});

const dailyGoalMinutes = computed(() => props.dailyMinutes ?? 10);

interface StepMeta {
    url: string;
    pathHint: string;
    sidebarId: string;
    zoomOrigin: string;
    zoomScale: number;
    zoomX: number;
    zoomY: number;
}

const STEP_META: Record<TourStepId, StepMeta> = {
    dashboard: {
        url: 'luav6.test/dashboard',
        pathHint: 'Sidebar · Dashboard',
        sidebarId: 'dashboard',
        zoomOrigin: '56% 24%',
        zoomScale: 1.08,
        zoomX: -10,
        zoomY: 4,
    },
    study: {
        url: 'luav6.test/study',
        pathHint: 'Sidebar · Study',
        sidebarId: 'study',
        zoomOrigin: '56% 24%',
        zoomScale: 1.08,
        zoomX: -10,
        zoomY: 4,
    },
    activities: {
        url: 'luav6.test/activities',
        pathHint: 'Sidebar · Activity Hub',
        sidebarId: 'activities',
        zoomOrigin: '56% 24%',
        zoomScale: 1.08,
        zoomX: -10,
        zoomY: 4,
    },
    calendar: {
        url: 'luav6.test/calendar',
        pathHint: 'Sidebar · Calendar',
        sidebarId: 'calendar',
        zoomOrigin: '60% 24%',
        zoomScale: 1.08,
        zoomX: -12,
        zoomY: 4,
    },
    library: {
        url: 'luav6.test/library',
        pathHint: 'Sidebar · Library Hub',
        sidebarId: 'library',
        zoomOrigin: '56% 24%',
        zoomScale: 1.08,
        zoomX: -10,
        zoomY: 4,
    },
    grades: {
        url: 'luav6.test/grades',
        pathHint: 'Sidebar · Grades',
        sidebarId: 'grades',
        zoomOrigin: '56% 24%',
        zoomScale: 1.08,
        zoomX: -10,
        zoomY: 4,
    },
};

const ALL_SIDEBAR_ITEMS = [
    { id: 'dashboard', label: 'Dashboard', icon: LayoutGrid },
    { id: 'activities', label: 'Activity Hub', icon: GraduationCap },
    { id: 'calendar', label: 'Calendar', icon: CalendarDays },
    { id: 'library', label: 'Library Hub', icon: Library },
    { id: 'study', label: 'Study', icon: Layers },
    { id: 'grades', label: 'Grades', icon: Award },
    { id: 'chats', label: 'Chats', icon: MessageSquareText },
] as const;

const visibleSidebarItems = computed(() =>
    props.selfStudyOnly
        ? ALL_SIDEBAR_ITEMS.filter(
              (item) => item.id === 'dashboard' || item.id === 'study',
          )
        : ALL_SIDEBAR_ITEMS,
);

const meta = computed(() => STEP_META[props.activeStep]);

const pointerTop = computed(() => {
    const idx = visibleSidebarItems.value.findIndex(
        (item) => item.id === meta.value.sidebarId,
    );
    const safeIdx = idx >= 0 ? idx : 0;

    return 44 + safeIdx * 34;
});

// Two-beat choreography per step:
// Beat 1: wide view, cursor glides to sidebar icon and pulses click ring.
// Beat 2: camera smoothly zooms into the active feature card.
const isZoomed = ref(false);
const isPointerClicking = ref(false);
let clickTimer: number | null = null;
let zoomTimer: number | null = null;

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const clearAnimationTimers = (): void => {
    if (clickTimer !== null) {
        window.clearTimeout(clickTimer);
        clickTimer = null;
    }

    if (zoomTimer !== null) {
        window.clearTimeout(zoomTimer);
        zoomTimer = null;
    }
};

watch(
    () => props.activeStep,
    () => {
        clearAnimationTimers();
        isZoomed.value = false;
        isPointerClicking.value = false;

        if (prefersReducedMotion()) {
            return;
        }

        clickTimer = window.setTimeout(() => {
            isPointerClicking.value = true;
        }, 420);

        zoomTimer = window.setTimeout(() => {
            isPointerClicking.value = false;
            isZoomed.value = true;
        }, 900);
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    clearAnimationTimers();
});

const cameraStyle = computed(() => {
    if (!isZoomed.value) {
        return {
            transformOrigin: meta.value.zoomOrigin,
            transform: 'translate3d(0px, 0px, 0px) scale(1)',
        };
    }

    return {
        transformOrigin: meta.value.zoomOrigin,
        transform: `translate3d(${meta.value.zoomX}px, ${meta.value.zoomY}px, 0px) scale(${meta.value.zoomScale})`,
    };
});

const isSidebarActive = (id: string): boolean => id === meta.value.sidebarId;
</script>

<template>
    <div
        data-testid="creator-tour-preview"
        class="relative w-full overflow-hidden rounded-[22px] border border-black/[0.08] bg-[#FAF9F6] shadow-[0_24px_60px_-24px_rgba(0,0,0,0.22),0_1px_3px_rgba(0,0,0,0.05)] dark:border-white/[0.09] dark:bg-zinc-950 dark:shadow-[0_24px_64px_-24px_rgba(0,0,0,0.75)]"
    >
        <!-- Minimalist browser window bar -->
        <div
            class="flex items-center justify-between border-b border-black/[0.06] bg-white/80 px-3.5 py-2.5 backdrop-blur-sm dark:border-white/[0.07] dark:bg-zinc-900/90"
        >
            <div class="flex items-center gap-1.5">
                <span
                    class="h-2.5 w-2.5 rounded-full bg-zinc-300/90 dark:bg-zinc-700"
                />
                <span
                    class="h-2.5 w-2.5 rounded-full bg-zinc-300/90 dark:bg-zinc-700"
                />
                <span
                    class="h-2.5 w-2.5 rounded-full bg-zinc-300/90 dark:bg-zinc-700"
                />
            </div>

            <div
                class="flex items-center gap-1.5 rounded-full bg-zinc-100/90 px-3 py-0.5 text-[11px] font-medium tracking-[-0.01em] text-zinc-500 dark:bg-zinc-800/90 dark:text-zinc-400"
            >
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                {{ meta.url }}
            </div>

            <span
                class="hidden text-[11px] font-medium text-zinc-400 sm:inline dark:text-zinc-500"
            >
                {{ meta.pathHint }}
            </span>
        </div>

        <!-- Animated camera viewport -->
        <div
            class="relative h-[280px] overflow-hidden bg-[#F7F6F3] sm:h-[340px] lg:h-[390px] dark:bg-[#111113]"
        >
            <div
                class="preview-camera flex h-full w-full will-change-transform"
                :style="cameraStyle"
            >
                <!-- Authentic mini LSIv2 icon sidebar -->
                <aside
                    class="relative flex w-12 shrink-0 flex-col items-center gap-1.5 border-r border-black/[0.06] bg-white/85 py-3 dark:border-white/[0.07] dark:bg-zinc-900/80"
                    aria-hidden="true"
                >
                    <div
                        class="mb-2 flex h-6 w-6 items-center justify-center rounded-lg bg-zinc-900 text-[10px] font-bold text-white dark:bg-zinc-100 dark:text-zinc-950"
                    >
                        L
                    </div>

                    <div
                        v-for="item in visibleSidebarItems"
                        :key="item.id"
                        class="relative flex h-7 w-7 items-center justify-center rounded-lg transition-all duration-300"
                        :class="
                            isSidebarActive(item.id)
                                ? 'bg-zinc-900 text-white shadow-sm dark:bg-zinc-100 dark:text-zinc-950'
                                : 'text-zinc-400 dark:text-zinc-500'
                        "
                    >
                        <component :is="item.icon" class="h-3.5 w-3.5" />
                        <span
                            v-if="isSidebarActive(item.id) && isPointerClicking"
                            class="pointer-ring absolute inset-0 rounded-lg ring-2 ring-[#d97757]"
                        />
                    </div>

                    <!-- Animated pointer gliding to active sidebar icon -->
                    <div
                        class="pointer-dot pointer-events-none absolute left-6 z-20 transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:hidden"
                        :style="{
                            top: `${pointerTop}px`,
                            opacity: isZoomed ? 0 : 1,
                            transform: isPointerClicking
                                ? 'scale(0.86)'
                                : 'scale(1)',
                        }"
                    >
                        <svg
                            width="18"
                            height="18"
                            viewBox="0 0 20 20"
                            fill="none"
                            class="drop-shadow-[0_2px_4px_rgba(0,0,0,0.28)]"
                        >
                            <path
                                d="M4.5 2.5L15.5 10.2L10.3 11.4L8.1 16.5L4.5 2.5Z"
                                fill="#18181b"
                                stroke="#ffffff"
                                stroke-width="1.5"
                                stroke-linejoin="round"
                            />
                        </svg>
                    </div>
                </aside>

                <!-- Dynamic page preview body -->
                <div class="relative flex-1 overflow-hidden p-4 sm:p-5">
                    <Transition
                        mode="out-in"
                        enter-active-class="transition-[opacity,transform] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none"
                        enter-from-class="translate-y-2 opacity-0"
                        enter-to-class="translate-y-0 opacity-100"
                        leave-active-class="transition-opacity duration-150 ease-out motion-reduce:transition-none"
                        leave-from-class="opacity-100"
                        leave-to-class="opacity-0"
                    >
                        <!-- 0. DASHBOARD PREVIEW (Self-study home) -->
                        <div
                            v-if="activeStep === 'dashboard'"
                            key="dashboard"
                            class="flex h-full flex-col gap-3"
                        >
                            <div class="flex items-center justify-between">
                                <div>
                                    <p
                                        class="text-[10px] font-semibold tracking-[0.08em] text-zinc-400 uppercase dark:text-zinc-500"
                                    >
                                        Dashboard
                                    </p>
                                    <h3
                                        class="text-[15px] font-semibold tracking-tight text-zinc-900 dark:text-zinc-100"
                                    >
                                        {{
                                            firstName
                                                ? `Good to see you, ${firstName}`
                                                : 'Your daily home'
                                        }}
                                    </h3>
                                </div>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border border-black/[0.08] bg-white px-2.5 py-0.5 text-[10.5px] font-medium text-zinc-600 dark:border-white/[0.1] dark:bg-zinc-900 dark:text-zinc-300"
                                >
                                    Join section anytime
                                </span>
                            </div>

                            <!-- Resume Learning Card -->
                            <div
                                class="rounded-2xl border bg-white p-4 shadow-sm transition-all duration-500 dark:bg-zinc-900/90"
                                :class="
                                    isZoomed
                                        ? 'border-[#d97757]/55 ring-2 ring-[#d97757]/20'
                                        : 'border-black/[0.06] dark:border-white/[0.08]'
                                "
                            >
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div>
                                        <span
                                            class="inline-flex items-center gap-1 text-[10.5px] font-semibold text-[#d97757]"
                                        >
                                            <Sparkles class="h-3 w-3" />
                                            Daily rhythm
                                        </span>
                                        <p
                                            class="mt-1 text-[14px] font-semibold text-zinc-900 dark:text-zinc-100"
                                        >
                                            Continue where you left off
                                        </p>
                                        <p
                                            class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400"
                                        >
                                            Track your streak, XP, and daily
                                            {{ dailyGoalMinutes }}-min study
                                            goal
                                        </p>
                                    </div>
                                    <span
                                        class="rounded-full bg-zinc-900 px-3 py-1 text-[11px] font-medium text-white dark:bg-zinc-100 dark:text-zinc-950"
                                    >
                                        Resume
                                    </span>
                                </div>
                            </div>

                            <!-- Quick Stats Strip -->
                            <div class="grid grid-cols-2 gap-2.5">
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white/90 p-3 dark:border-white/[0.07] dark:bg-zinc-900/75"
                                >
                                    <p
                                        class="text-[10.5px] text-zinc-500 dark:text-zinc-400"
                                    >
                                        Daily streak
                                    </p>
                                    <p
                                        class="mt-1 text-[13px] font-semibold text-zinc-900 dark:text-zinc-100"
                                    >
                                        Day 1 · Fresh start
                                    </p>
                                </div>
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white/90 p-3 dark:border-white/[0.07] dark:bg-zinc-900/75"
                                >
                                    <p
                                        class="text-[10.5px] text-zinc-500 dark:text-zinc-400"
                                    >
                                        Class access
                                    </p>
                                    <p
                                        class="mt-1 text-[13px] font-semibold text-zinc-900 dark:text-zinc-100"
                                    >
                                        Add code later
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- 1. STUDY PREVIEW -->
                        <div
                            v-else-if="activeStep === 'study'"
                            key="study"
                            class="flex h-full flex-col gap-3"
                        >
                            <div class="flex items-center justify-between">
                                <div>
                                    <p
                                        class="text-[10px] font-semibold tracking-[0.08em] text-zinc-400 uppercase dark:text-zinc-500"
                                    >
                                        Study Hub
                                    </p>
                                    <h3
                                        class="text-[15px] font-semibold tracking-tight text-zinc-900 dark:text-zinc-100"
                                    >
                                        {{
                                            firstName
                                                ? `${firstName}’s learning path`
                                                : 'Your learning path'
                                        }}
                                    </h3>
                                </div>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[10.5px] font-medium text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300"
                                >
                                    <Award class="h-3 w-3" />
                                    Certificate track
                                </span>
                            </div>

                            <!-- Featured Course Card -->
                            <div
                                class="rounded-2xl border bg-white p-4 shadow-sm transition-all duration-500 dark:bg-zinc-900/90"
                                :class="
                                    isZoomed
                                        ? 'border-[#d97757]/55 ring-2 ring-[#d97757]/20'
                                        : 'border-black/[0.06] dark:border-white/[0.08]'
                                "
                            >
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="space-y-1">
                                        <span
                                            class="inline-flex items-center gap-1 rounded-md bg-amber-500/12 px-2 py-0.5 text-[10px] font-medium text-amber-800 dark:bg-amber-400/15 dark:text-amber-300"
                                        >
                                            <BookOpen class="h-2.5 w-2.5" />
                                            12 lessons
                                        </span>
                                        <p
                                            class="text-[14px] font-semibold text-zinc-900 dark:text-zinc-100"
                                        >
                                            Web Development Foundations
                                        </p>
                                        <p
                                            class="text-[11.5px] text-zinc-500 dark:text-zinc-400"
                                        >
                                            {{
                                                chosenSubjectsLabel
                                                    ? `Focus: ${chosenSubjectsLabel}`
                                                    : 'Next: Semantic HTML & Accessible Forms'
                                            }}
                                        </p>
                                    </div>
                                    <span
                                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-zinc-900 px-3 py-1 text-[11px] font-medium text-white dark:bg-zinc-100 dark:text-zinc-950"
                                    >
                                        <Play
                                            class="h-2.5 w-2.5 fill-current"
                                        />
                                        Continue
                                    </span>
                                </div>

                                <div class="mt-3.5 space-y-1.5">
                                    <div
                                        class="flex items-center justify-between text-[11px] text-zinc-500 dark:text-zinc-400"
                                    >
                                        <span>3 of 12 lessons completed</span>
                                        <span
                                            class="font-semibold text-zinc-900 dark:text-zinc-100"
                                            >25%</span
                                        >
                                    </div>
                                    <div
                                        class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800"
                                    >
                                        <div
                                            class="h-full rounded-full bg-[#d97757] transition-all duration-700 ease-out"
                                            :style="{
                                                width: isZoomed ? '38%' : '25%',
                                            }"
                                        />
                                    </div>
                                </div>
                            </div>

                            <!-- Active recall strip -->
                            <div class="grid grid-cols-2 gap-2.5">
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white/90 p-3 dark:border-white/[0.07] dark:bg-zinc-900/75"
                                >
                                    <div
                                        class="flex items-center gap-1.5 text-[11px] font-medium text-violet-700 dark:text-violet-300"
                                    >
                                        <Sparkles class="h-3 w-3" />
                                        Active recall
                                    </div>
                                    <p
                                        class="mt-1 text-[12px] font-semibold text-zinc-900 dark:text-zinc-100"
                                    >
                                        8 cards due today
                                    </p>
                                </div>
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white/90 p-3 dark:border-white/[0.07] dark:bg-zinc-900/75"
                                >
                                    <div
                                        class="flex items-center gap-1.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-300"
                                    >
                                        <CheckCircle2 class="h-3 w-3" />
                                        Daily pace
                                    </div>
                                    <p
                                        class="mt-1 text-[12px] font-semibold text-zinc-900 dark:text-zinc-100"
                                    >
                                        Quick {{ dailyGoalMinutes }}m loop
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- 2. ACTIVITY HUB PREVIEW (EXAMS & ASSIGNMENTS) -->
                        <div
                            v-else-if="activeStep === 'activities'"
                            key="activities"
                            class="flex h-full flex-col gap-3"
                        >
                            <div class="flex items-center justify-between">
                                <div>
                                    <p
                                        class="text-[10px] font-semibold tracking-[0.08em] text-zinc-400 uppercase dark:text-zinc-500"
                                    >
                                        {{
                                            primarySectionName
                                                ? `Activity Hub · ${primarySectionName}`
                                                : 'Activity Hub'
                                        }}
                                    </p>
                                    <h3
                                        class="text-[15px] font-semibold tracking-tight text-zinc-900 dark:text-zinc-100"
                                    >
                                        Exams & Assignments
                                    </h3>
                                </div>
                                <div
                                    class="flex items-center gap-1 rounded-full bg-zinc-200/70 p-0.5 text-[10.5px] font-medium dark:bg-zinc-800"
                                >
                                    <span
                                        class="rounded-full bg-white px-2.5 py-0.5 text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-zinc-100"
                                    >
                                        Exams
                                    </span>
                                    <span
                                        class="px-2 py-0.5 text-zinc-500 dark:text-zinc-400"
                                    >
                                        Assignments
                                    </span>
                                </div>
                            </div>

                            <!-- Open Exam Card -->
                            <div
                                class="rounded-2xl border bg-white p-4 shadow-sm transition-all duration-500 dark:bg-zinc-900/90"
                                :class="
                                    isZoomed
                                        ? 'border-[#d97757]/55 ring-2 ring-[#d97757]/20'
                                        : 'border-black/[0.06] dark:border-white/[0.08]'
                                "
                            >
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div>
                                        <span
                                            class="inline-flex items-center gap-1.5 text-[10.5px] font-semibold text-emerald-700 dark:text-emerald-400"
                                        >
                                            <span
                                                class="h-1.5 w-1.5 rounded-full bg-emerald-500"
                                            />
                                            Open now
                                        </span>
                                        <p
                                            class="mt-1 text-[14px] font-semibold text-zinc-900 dark:text-zinc-100"
                                        >
                                            Midterm Systems Assessment
                                        </p>
                                        <p
                                            class="mt-0.5 flex items-center gap-2 text-[11px] text-zinc-500 dark:text-zinc-400"
                                        >
                                            <span>3 parts</span>
                                            <span>·</span>
                                            <span
                                                class="inline-flex items-center gap-1"
                                            >
                                                <Clock class="h-3 w-3" />
                                                45 mins
                                            </span>
                                        </p>
                                    </div>
                                    <span
                                        class="rounded-full bg-zinc-900 px-3 py-1 text-[11px] font-medium text-white dark:bg-zinc-100 dark:text-zinc-950"
                                    >
                                        Start
                                    </span>
                                </div>
                            </div>

                            <!-- Assignment Row -->
                            <div
                                class="flex items-center justify-between rounded-xl border border-black/[0.06] bg-white/90 px-3.5 py-3 dark:border-white/[0.07] dark:bg-zinc-900/75"
                            >
                                <div class="flex items-center gap-2.5">
                                    <div
                                        class="flex h-8 w-8 items-center justify-center rounded-lg bg-sky-500/12 text-sky-700 dark:bg-sky-400/15 dark:text-sky-300"
                                    >
                                        <FileText class="h-4 w-4" />
                                    </div>
                                    <div>
                                        <p
                                            class="text-[12.5px] font-semibold text-zinc-900 dark:text-zinc-100"
                                        >
                                            Lab 04 · Database Normalization
                                        </p>
                                        <p
                                            class="text-[11px] text-zinc-500 dark:text-zinc-400"
                                        >
                                            Assignment · Due Thursday 11:59 PM
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="rounded-full bg-amber-500/12 px-2 py-0.5 text-[10px] font-medium text-amber-800 dark:bg-amber-400/15 dark:text-amber-300"
                                >
                                    Pending
                                </span>
                            </div>
                        </div>

                        <!-- 3. CALENDAR PREVIEW -->
                        <div
                            v-else-if="activeStep === 'calendar'"
                            key="calendar"
                            class="flex h-full flex-col gap-3"
                        >
                            <div class="flex items-center justify-between">
                                <div>
                                    <p
                                        class="text-[10px] font-semibold tracking-[0.08em] text-zinc-400 uppercase dark:text-zinc-500"
                                    >
                                        Calendar
                                    </p>
                                    <h3
                                        class="text-[15px] font-semibold tracking-tight text-zinc-900 dark:text-zinc-100"
                                    >
                                        December 2026
                                    </h3>
                                </div>
                                <span
                                    class="rounded-full bg-zinc-200/70 px-2.5 py-0.5 text-[10.5px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                >
                                    2 upcoming
                                </span>
                            </div>

                            <div class="grid flex-1 grid-cols-12 gap-3">
                                <!-- Mini month grid -->
                                <div
                                    class="col-span-7 rounded-2xl border border-black/[0.06] bg-white p-3 dark:border-white/[0.08] dark:bg-zinc-900/90"
                                >
                                    <div
                                        class="mb-2 grid grid-cols-7 text-center text-[9.5px] font-semibold text-zinc-400"
                                    >
                                        <span>S</span><span>M</span
                                        ><span>T</span><span>W</span
                                        ><span>T</span><span>F</span
                                        ><span>S</span>
                                    </div>
                                    <div
                                        class="grid grid-cols-7 gap-y-1.5 text-center text-[11px]"
                                    >
                                        <span
                                            v-for="day in 21"
                                            :key="day"
                                            class="relative mx-auto flex h-6 w-6 items-center justify-center rounded-full font-medium"
                                            :class="
                                                day === 17
                                                    ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-950'
                                                    : day === 18
                                                      ? 'bg-[#d97757]/15 text-[#d97757] ring-1 ring-[#d97757]/40'
                                                      : 'text-zinc-600 dark:text-zinc-400'
                                            "
                                        >
                                            {{ day }}
                                            <span
                                                v-if="day === 12 || day === 18"
                                                class="absolute -bottom-0.5 h-1 w-1 rounded-full bg-[#d97757]"
                                            />
                                        </span>
                                    </div>
                                </div>

                                <!-- Focused Day Agenda -->
                                <div
                                    class="col-span-5 flex flex-col justify-between rounded-2xl border bg-white p-3 transition-all duration-500 dark:bg-zinc-900/90"
                                    :class="
                                        isZoomed
                                            ? 'border-[#d97757]/55 ring-2 ring-[#d97757]/20'
                                            : 'border-black/[0.06] dark:border-white/[0.08]'
                                    "
                                >
                                    <div>
                                        <p
                                            class="text-[10px] font-semibold text-[#d97757]"
                                        >
                                            THU, DEC 18
                                        </p>
                                        <div class="mt-2.5 space-y-2">
                                            <div
                                                class="rounded-lg bg-zinc-50 p-2 dark:bg-zinc-800/80"
                                            >
                                                <p
                                                    class="text-[11px] font-semibold text-zinc-900 dark:text-zinc-100"
                                                >
                                                    Midterm Exam
                                                </p>
                                                <p
                                                    class="text-[10px] text-zinc-500 dark:text-zinc-400"
                                                >
                                                    10:00 AM · 45m
                                                </p>
                                            </div>
                                            <div
                                                class="rounded-lg bg-zinc-50 p-2 dark:bg-zinc-800/80"
                                            >
                                                <p
                                                    class="text-[11px] font-semibold text-zinc-900 dark:text-zinc-100"
                                                >
                                                    Lab 04 Due
                                                </p>
                                                <p
                                                    class="text-[10px] text-zinc-500 dark:text-zinc-400"
                                                >
                                                    11:59 PM
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 4. LIBRARY HUB PREVIEW -->
                        <div
                            v-else-if="activeStep === 'library'"
                            key="library"
                            class="flex h-full flex-col gap-3"
                        >
                            <div class="flex items-center justify-between">
                                <div>
                                    <p
                                        class="text-[10px] font-semibold tracking-[0.08em] text-zinc-400 uppercase dark:text-zinc-500"
                                    >
                                        Library Hub
                                    </p>
                                    <h3
                                        class="text-[15px] font-semibold tracking-tight text-zinc-900 dark:text-zinc-100"
                                    >
                                        Learning materials
                                    </h3>
                                </div>
                                <div
                                    class="flex items-center gap-1 rounded-full bg-zinc-200/70 p-0.5 text-[10px] font-medium dark:bg-zinc-800"
                                >
                                    <span
                                        class="rounded-full bg-white px-2.5 py-0.5 text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-zinc-100"
                                    >
                                        All
                                    </span>
                                    <span
                                        class="px-2 py-0.5 text-zinc-500 dark:text-zinc-400"
                                    >
                                        Modules
                                    </span>
                                    <span
                                        class="px-2 py-0.5 text-zinc-500 dark:text-zinc-400"
                                    >
                                        Handouts
                                    </span>
                                </div>
                            </div>

                            <!-- Featured PDF Material Card -->
                            <div
                                class="rounded-2xl border bg-white p-4 shadow-sm transition-all duration-500 dark:bg-zinc-900/90"
                                :class="
                                    isZoomed
                                        ? 'border-[#d97757]/55 ring-2 ring-[#d97757]/20'
                                        : 'border-black/[0.06] dark:border-white/[0.08]'
                                "
                            >
                                <div
                                    class="flex items-start justify-between gap-3"
                                >
                                    <div class="flex items-start gap-2.5">
                                        <div
                                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-rose-500/12 text-rose-700 dark:bg-rose-400/15 dark:text-rose-300"
                                        >
                                            <FileText class="h-4 w-4" />
                                        </div>
                                        <div>
                                            <span
                                                class="inline-block rounded-md bg-zinc-100 px-1.5 py-0.5 text-[9.5px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                            >
                                                Module · PDF
                                            </span>
                                            <p
                                                class="mt-1 text-[13.5px] font-semibold text-zinc-900 dark:text-zinc-100"
                                            >
                                                Week 4 · Database Design Guide
                                            </p>
                                            <p
                                                class="text-[11px] text-zinc-500 dark:text-zinc-400"
                                            >
                                                2.4 MB · Shared with
                                                {{
                                                    primarySectionName ||
                                                    'your section'
                                                }}
                                            </p>
                                        </div>
                                    </div>
                                    <span
                                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-zinc-900 px-2.5 py-1 text-[10.5px] font-medium text-white dark:bg-zinc-100 dark:text-zinc-950"
                                    >
                                        <Download class="h-3 w-3" />
                                        Open PDF
                                    </span>
                                </div>
                            </div>

                            <!-- Secondary Material Rows -->
                            <div class="grid grid-cols-2 gap-2.5">
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white/90 p-3 dark:border-white/[0.07] dark:bg-zinc-900/75"
                                >
                                    <p
                                        class="truncate text-[12px] font-semibold text-zinc-900 dark:text-zinc-100"
                                    >
                                        SQL Queries Cheat Sheet
                                    </p>
                                    <p
                                        class="mt-0.5 text-[10.5px] text-zinc-500 dark:text-zinc-400"
                                    >
                                        Handout · 840 KB
                                    </p>
                                </div>
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white/90 p-3 dark:border-white/[0.07] dark:bg-zinc-900/75"
                                >
                                    <p
                                        class="truncate text-[12px] font-semibold text-zinc-900 dark:text-zinc-100"
                                    >
                                        Midterm Reviewer Deck
                                    </p>
                                    <p
                                        class="mt-0.5 text-[10.5px] text-zinc-500 dark:text-zinc-400"
                                    >
                                        Study Guide · 1.6 MB
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- 5. GRADES PREVIEW -->
                        <div
                            v-else
                            key="grades"
                            class="flex h-full flex-col gap-3"
                        >
                            <div class="flex items-center justify-between">
                                <div>
                                    <p
                                        class="text-[10px] font-semibold tracking-[0.08em] text-zinc-400 uppercase dark:text-zinc-500"
                                    >
                                        {{
                                            primarySectionName
                                                ? `Grades · ${primarySectionName}`
                                                : 'Grades'
                                        }}
                                    </p>
                                    <h3
                                        class="text-[15px] font-semibold tracking-tight text-zinc-900 dark:text-zinc-100"
                                    >
                                        Academic standing
                                    </h3>
                                </div>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border border-black/[0.08] bg-white px-2.5 py-1 text-[10.5px] font-medium text-zinc-700 dark:border-white/[0.1] dark:bg-zinc-900 dark:text-zinc-300"
                                >
                                    <Printer class="h-3 w-3" />
                                    Export PDF
                                </span>
                            </div>

                            <!-- Overall Average Strip -->
                            <div class="grid grid-cols-3 gap-2">
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white p-2.5 dark:border-white/[0.08] dark:bg-zinc-900/90"
                                >
                                    <p
                                        class="text-[10px] text-zinc-500 dark:text-zinc-400"
                                    >
                                        Overall average
                                    </p>
                                    <p
                                        class="mt-0.5 text-[16px] font-semibold text-zinc-900 dark:text-zinc-100"
                                    >
                                        94.5%
                                    </p>
                                </div>
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white p-2.5 dark:border-white/[0.08] dark:bg-zinc-900/90"
                                >
                                    <p
                                        class="text-[10px] text-zinc-500 dark:text-zinc-400"
                                    >
                                        Subjects
                                    </p>
                                    <p
                                        class="mt-0.5 text-[16px] font-semibold text-zinc-900 dark:text-zinc-100"
                                    >
                                        4
                                    </p>
                                </div>
                                <div
                                    class="rounded-xl border border-black/[0.06] bg-white p-2.5 dark:border-white/[0.08] dark:bg-zinc-900/90"
                                >
                                    <p
                                        class="text-[10px] text-zinc-500 dark:text-zinc-400"
                                    >
                                        Status
                                    </p>
                                    <p
                                        class="mt-0.5 text-[13px] font-semibold text-emerald-600 dark:text-emerald-400"
                                    >
                                        Passed
                                    </p>
                                </div>
                            </div>

                            <!-- Per-Quarter Subject Grade Table -->
                            <div
                                class="rounded-2xl border bg-white p-3 shadow-sm transition-all duration-500 dark:bg-zinc-900/90"
                                :class="
                                    isZoomed
                                        ? 'border-[#d97757]/55 ring-2 ring-[#d97757]/20'
                                        : 'border-black/[0.06] dark:border-white/[0.08]'
                                "
                            >
                                <div
                                    class="grid grid-cols-12 border-b border-black/[0.05] pb-1.5 text-[10px] font-semibold text-zinc-400 dark:border-white/[0.06] dark:text-zinc-500"
                                >
                                    <span class="col-span-6">Subject</span>
                                    <span class="col-span-2 text-right"
                                        >Q1</span
                                    >
                                    <span class="col-span-2 text-right"
                                        >Q2</span
                                    >
                                    <span class="col-span-2 text-right"
                                        >Final</span
                                    >
                                </div>
                                <div
                                    class="mt-2 space-y-2 text-[11.5px] font-medium"
                                >
                                    <div
                                        class="grid grid-cols-12 items-center text-zinc-800 dark:text-zinc-200"
                                    >
                                        <span class="col-span-6 truncate"
                                            >Web Development</span
                                        >
                                        <span
                                            class="col-span-2 text-right text-zinc-500 dark:text-zinc-400"
                                            >95</span
                                        >
                                        <span
                                            class="col-span-2 text-right text-zinc-500 dark:text-zinc-400"
                                            >97</span
                                        >
                                        <span
                                            class="col-span-2 text-right font-semibold text-emerald-600 dark:text-emerald-400"
                                            >96</span
                                        >
                                    </div>
                                    <div
                                        class="grid grid-cols-12 items-center text-zinc-800 dark:text-zinc-200"
                                    >
                                        <span class="col-span-6 truncate"
                                            >Database Systems</span
                                        >
                                        <span
                                            class="col-span-2 text-right text-zinc-500 dark:text-zinc-400"
                                            >92</span
                                        >
                                        <span
                                            class="col-span-2 text-right text-zinc-500 dark:text-zinc-400"
                                            >94</span
                                        >
                                        <span
                                            class="col-span-2 text-right font-semibold text-emerald-600 dark:text-emerald-400"
                                            >93</span
                                        >
                                    </div>
                                </div>
                            </div>
                        </div>
                    </Transition>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.preview-camera {
    transition: transform 850ms cubic-bezier(0.22, 1, 0.36, 1);
}

@media (prefers-reduced-motion: reduce) {
    .preview-camera {
        transition: none;
    }
}

@keyframes pointer-ripple {
    0% {
        opacity: 0.9;
        transform: scale(0.95);
    }
    100% {
        opacity: 0;
        transform: scale(1.45);
    }
}

.pointer-ring {
    animation: pointer-ripple 520ms cubic-bezier(0.22, 1, 0.36, 1) forwards;
}
</style>
