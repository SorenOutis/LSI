<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BookOpen,
    CheckCircle2,
    ChevronDown,
    Clock,
    Lock,
    X,
} from 'lucide-vue-next';
import { ref } from 'vue';

export interface SidebarLesson {
    id: number;
    uuid?: string;
    title: string;
    sortOrder: number;
    completed: boolean;
    locked?: boolean;
    quizScore: number | null;
    hasQuiz: boolean;
    estimatedMinutes?: number | null;
}

export interface SidebarModule {
    id: number;
    title: string;
    description: string | null;
    sortOrder: number;
    lessons: SidebarLesson[];
}

const props = defineProps<{
    course: { id: number; uuid?: string; name: string };
    modules: SidebarModule[];
    activeLessonId: number;
    courseProgress: {
        totalLessons: number;
        completedLessons: number;
        progress: number;
    };
    mobileOpen: boolean;
}>();

const emit = defineEmits<{
    close: [];
}>();

const collapsedModules = ref<Set<number>>(new Set());

const isExpanded = (moduleId: number): boolean =>
    !collapsedModules.value.has(moduleId);

const toggleModule = (moduleId: number): void => {
    const next = new Set(collapsedModules.value);

    if (next.has(moduleId)) {
        next.delete(moduleId);
    } else {
        next.add(moduleId);
    }

    collapsedModules.value = next;
};

const lessonUrl = (lesson: SidebarLesson): string =>
    `/courses/${props.course.uuid ?? props.course.id}/lessons/${lesson.uuid ?? lesson.id}`;

const lessonNumberMap = (): Map<number, number> => {
    const map = new Map<number, number>();
    let n = 0;

    for (const mod of props.modules) {
        for (const l of mod.lessons) {
            n += 1;
            map.set(l.id, n);
        }
    }

    return map;
};

const positionOf = (lessonId: number): number =>
    lessonNumberMap().get(lessonId) ?? 0;
</script>

<template>
    <div class="contents">
        <!-- Desktop Sticky Course Syllabus Rail -->
        <aside
            aria-label="Course syllabus"
            class="sticky top-20 hidden max-h-[calc(100vh-6rem)] flex-col overflow-hidden rounded-2xl border border-border/70 bg-card lg:flex"
        >
            <div class="border-b border-border/60 p-4">
                <Link
                    :href="`/courses/${course.uuid ?? course.id}`"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    Course overview
                </Link>
                <p
                    class="mt-2 line-clamp-2 text-sm leading-snug font-semibold text-foreground"
                >
                    {{ course.name }}
                </p>

                <div class="mt-3">
                    <div
                        class="flex items-center justify-between text-[11px] font-medium text-muted-foreground tabular-nums"
                    >
                        <span>
                            {{ courseProgress.completedLessons }}/{{
                                courseProgress.totalLessons
                            }}
                            lessons
                        </span>
                        <span class="font-semibold text-foreground">
                            {{ courseProgress.progress }}%
                        </span>
                    </div>
                    <div
                        class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="courseProgress.progress"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-label="Course completion"
                    >
                        <div
                            class="h-full rounded-full transition-[width] duration-500 ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none"
                            :class="
                                courseProgress.progress >= 100
                                    ? 'bg-emerald-500'
                                    : 'bg-brand'
                            "
                            :style="{ width: `${courseProgress.progress}%` }"
                        ></div>
                    </div>
                </div>
            </div>

            <nav class="flex-1 space-y-3 overflow-y-auto p-3">
                <div v-for="(mod, mIdx) in modules" :key="mod.id">
                    <button
                        type="button"
                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-left text-[11px] font-semibold tracking-wide text-muted-foreground uppercase transition-colors hover:bg-muted/60 hover:text-foreground"
                        :aria-expanded="isExpanded(mod.id)"
                        @click="toggleModule(mod.id)"
                    >
                        <span class="truncate">
                            {{ mIdx + 1 }}. {{ mod.title }}
                        </span>
                        <ChevronDown
                            class="h-3.5 w-3.5 shrink-0 transition-transform duration-150"
                            :class="isExpanded(mod.id) ? 'rotate-180' : ''"
                        />
                    </button>

                    <ul v-show="isExpanded(mod.id)" class="mt-1 space-y-0.5">
                        <li v-for="l in mod.lessons" :key="l.id">
                            <component
                                :is="l.locked ? 'div' : Link"
                                :href="l.locked ? undefined : lessonUrl(l)"
                                :aria-disabled="l.locked ? 'true' : undefined"
                                :title="
                                    l.locked
                                        ? 'Complete the previous lesson to unlock'
                                        : undefined
                                "
                                class="flex items-start gap-2.5 rounded-xl px-2.5 py-2 text-xs transition-colors"
                                :class="
                                    l.locked
                                        ? 'cursor-not-allowed text-muted-foreground/60'
                                        : l.id === activeLessonId
                                          ? 'bg-brand/12 font-semibold text-foreground ring-1 ring-brand/25'
                                          : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                                "
                                :aria-current="
                                    l.id === activeLessonId ? 'page' : undefined
                                "
                            >
                                <span
                                    class="mt-0.5 flex h-4.5 w-4.5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold tabular-nums"
                                    :class="
                                        l.completed
                                            ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                            : l.locked
                                              ? 'bg-muted text-muted-foreground/70'
                                              : l.id === activeLessonId
                                                ? 'bg-brand text-white'
                                                : 'bg-muted text-muted-foreground'
                                    "
                                >
                                    <CheckCircle2
                                        v-if="l.completed"
                                        class="h-3.5 w-3.5"
                                    />
                                    <Lock
                                        v-else-if="l.locked"
                                        class="h-2.5 w-2.5"
                                    />
                                    <template v-else>
                                        {{ positionOf(l.id) }}
                                    </template>
                                </span>
                                <span class="min-w-0 flex-1 leading-snug">
                                    <span class="block truncate">{{
                                        l.title
                                    }}</span>
                                    <span
                                        v-if="l.estimatedMinutes"
                                        class="mt-0.5 inline-flex items-center gap-1 text-[10px] font-normal text-muted-foreground/80 tabular-nums"
                                    >
                                        <Clock class="h-2.5 w-2.5" />
                                        {{ l.estimatedMinutes }}m
                                    </span>
                                </span>
                            </component>
                        </li>
                    </ul>
                </div>
            </nav>
        </aside>

        <!-- Mobile / Tablet Syllabus Drawer -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition-opacity duration-200 ease-out"
                enter-from-class="opacity-0"
                leave-active-class="transition-opacity duration-150 ease-out"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="mobileOpen"
                    class="fixed inset-0 z-50 flex bg-black/45 backdrop-blur-xs lg:hidden"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Course syllabus"
                    @click.self="emit('close')"
                >
                    <div
                        class="flex h-full w-full max-w-xs flex-col border-r border-border bg-card shadow-2xl"
                    >
                        <div
                            class="flex items-center justify-between gap-3 border-b border-border/60 p-4"
                        >
                            <div class="flex min-w-0 items-center gap-2">
                                <BookOpen class="h-4 w-4 shrink-0 text-brand" />
                                <p class="truncate text-sm font-semibold">
                                    {{ course.name }}
                                </p>
                            </div>
                            <button
                                type="button"
                                aria-label="Close syllabus"
                                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-muted-foreground hover:bg-muted hover:text-foreground"
                                @click="emit('close')"
                            >
                                <X class="h-4 w-4" />
                            </button>
                        </div>

                        <div class="border-b border-border/60 px-4 py-3">
                            <div
                                class="flex items-center justify-between text-xs font-medium text-muted-foreground tabular-nums"
                            >
                                <span>
                                    {{ courseProgress.completedLessons }}/{{
                                        courseProgress.totalLessons
                                    }}
                                    lessons complete
                                </span>
                                <span class="font-semibold text-foreground">
                                    {{ courseProgress.progress }}%
                                </span>
                            </div>
                            <div
                                class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
                            >
                                <div
                                    class="h-full rounded-full bg-brand"
                                    :style="{
                                        width: `${courseProgress.progress}%`,
                                    }"
                                ></div>
                            </div>
                        </div>

                        <nav class="flex-1 space-y-4 overflow-y-auto p-3">
                            <div v-for="(mod, mIdx) in modules" :key="mod.id">
                                <p
                                    class="px-2 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase"
                                >
                                    Module {{ mIdx + 1 }} · {{ mod.title }}
                                </p>
                                <ul class="mt-1.5 space-y-1">
                                    <li v-for="l in mod.lessons" :key="l.id">
                                        <component
                                            :is="l.locked ? 'div' : Link"
                                            :href="
                                                l.locked
                                                    ? undefined
                                                    : lessonUrl(l)
                                            "
                                            :aria-disabled="
                                                l.locked ? 'true' : undefined
                                            "
                                            :title="
                                                l.locked
                                                    ? 'Complete the previous lesson to unlock'
                                                    : undefined
                                            "
                                            class="flex items-center gap-2.5 rounded-xl px-2.5 py-2.5 text-sm transition-colors"
                                            :class="
                                                l.locked
                                                    ? 'cursor-not-allowed text-muted-foreground/60'
                                                    : l.id === activeLessonId
                                                      ? 'bg-brand/12 font-semibold text-foreground ring-1 ring-brand/25'
                                                      : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                                            "
                                            @click="!l.locked && emit('close')"
                                        >
                                            <span
                                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-bold tabular-nums"
                                                :class="
                                                    l.completed
                                                        ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                                        : l.locked
                                                          ? 'bg-muted text-muted-foreground/70'
                                                          : l.id ===
                                                              activeLessonId
                                                            ? 'bg-brand text-white'
                                                            : 'bg-muted text-muted-foreground'
                                                "
                                            >
                                                <CheckCircle2
                                                    v-if="l.completed"
                                                    class="h-3.5 w-3.5"
                                                />
                                                <Lock
                                                    v-else-if="l.locked"
                                                    class="h-3 w-3"
                                                />
                                                <template v-else>
                                                    {{ positionOf(l.id) }}
                                                </template>
                                            </span>
                                            <span
                                                class="min-w-0 flex-1 truncate"
                                            >
                                                {{ l.title }}
                                            </span>
                                        </component>
                                    </li>
                                </ul>
                            </div>
                        </nav>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
