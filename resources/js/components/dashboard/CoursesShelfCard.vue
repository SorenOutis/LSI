<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Award,
    BookOpen,
    CheckCircle2,
    Lock,
    Plus,
} from 'lucide-vue-next';

export interface DashboardCourseItem {
    id: number;
    uuid: string;
    name: string;
    totalLessons: number;
    completedLessons: number;
    progress: number;
    url: string;
    isCompleted: boolean;
}

export interface CertificateSummaryData {
    total: number;
    released: number;
    pendingPaymentCount: number;
    pendingCert: {
        id: number;
        courseName: string;
        url: string;
    } | null;
}

withDefaults(
    defineProps<{
        courses: DashboardCourseItem[];
        certificateSummary?: CertificateSummaryData | null;
        compact?: boolean;
        canAddCourses?: boolean;
    }>(),
    {
        certificateSummary: null,
        compact: false,
        canAddCourses: false,
    },
);

const emit = defineEmits<{
    'add-courses': [];
}>();
</script>

<template>
    <section
        v-if="
            courses.length > 0 ||
            (certificateSummary?.total ?? 0) > 0 ||
            canAddCourses
        "
        data-testid="dashboard-courses-shelf"
        class="surface-card flex w-full min-w-0 flex-col gap-3 border border-border/70 bg-card dark:border-white/[0.09] dark:bg-[#0c0c0c]"
        :class="compact ? 'p-3.5' : 'p-4 sm:p-5'"
        aria-label="My courses"
    >
        <div
            class="flex items-center justify-between gap-2"
            :class="compact && canAddCourses ? 'flex-wrap' : ''"
        >
            <div class="flex min-w-0 items-center gap-2.5">
                <span
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand/12 text-brand"
                >
                    <BookOpen class="h-4 w-4" />
                </span>
                <div class="min-w-0">
                    <h2
                        class="truncate text-[15px] font-semibold text-foreground sm:text-[16px]"
                    >
                        My courses
                    </h2>
                    <p
                        v-if="!compact || !canAddCourses"
                        class="truncate text-[12px] text-muted-foreground"
                    >
                        Pick up where you left off.
                    </p>
                </div>
            </div>

            <div
                class="flex shrink-0 items-center gap-1.5"
                :class="
                    compact && canAddCourses ? 'w-full justify-between' : ''
                "
            >
                <button
                    v-if="canAddCourses"
                    type="button"
                    data-testid="shs-add-more-courses"
                    class="inline-flex min-h-[36px] shrink-0 cursor-pointer items-center gap-1 rounded-full border border-border/70 bg-background/70 px-3 py-1 text-[12px] font-semibold text-foreground transition-colors hover:bg-muted dark:border-white/12 dark:bg-white/[0.05] dark:hover:bg-white/10"
                    @click="emit('add-courses')"
                >
                    <Plus class="h-3.5 w-3.5" />
                    Add courses
                </button>
                <Link
                    href="/study"
                    class="inline-flex min-h-[36px] shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-[12.5px] font-semibold text-brand transition-colors hover:bg-brand/10"
                >
                    View all
                    <ArrowRight class="h-3.5 w-3.5" />
                </Link>
            </div>
        </div>

        <div
            v-if="courses.length > 0"
            class="grid min-w-0 gap-2.5"
            :class="compact ? 'grid-cols-1' : 'grid-cols-1 sm:grid-cols-2'"
        >
            <Link
                v-for="course in courses"
                :key="course.id"
                :href="course.url"
                class="group flex min-w-0 flex-col justify-between gap-3 rounded-xl border border-border/60 bg-background/60 p-3.5 transition-colors hover:border-brand/40 hover:bg-muted/40 dark:border-white/[0.08] dark:bg-[#141414] dark:hover:border-white/20 dark:hover:bg-[#191919]"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3
                            class="line-clamp-2 text-[14px] leading-snug font-semibold text-foreground transition-colors group-hover:text-brand"
                        >
                            {{ course.name }}
                        </h3>
                        <p
                            class="mt-0.5 text-[12px] text-muted-foreground tabular-nums"
                        >
                            {{ course.completedLessons }}/{{
                                course.totalLessons
                            }}
                            {{
                                course.totalLessons === 1 ? 'lesson' : 'lessons'
                            }}
                        </p>
                    </div>

                    <span
                        v-if="course.isCompleted"
                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-500/12 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300"
                    >
                        <CheckCircle2 class="h-3 w-3" />
                        Done
                    </span>
                    <span
                        v-else
                        class="shrink-0 text-[12px] font-semibold text-muted-foreground tabular-nums"
                    >
                        {{ course.progress }}%
                    </span>
                </div>

                <div
                    class="h-1.5 w-full overflow-hidden rounded-full bg-muted dark:bg-white/10"
                >
                    <div
                        class="h-full rounded-full transition-[width] duration-300"
                        :class="
                            course.isCompleted ? 'bg-emerald-500' : 'bg-brand'
                        "
                        :style="{
                            width: `${Math.min(100, Math.max(0, course.progress))}%`,
                        }"
                    />
                </div>
            </Link>
        </div>

        <div
            v-else-if="canAddCourses"
            data-testid="dashboard-courses-empty-add"
            class="flex flex-col items-start justify-between gap-3 rounded-xl border border-dashed border-border/80 bg-background/50 p-4 sm:flex-row sm:items-center dark:border-white/15 dark:bg-[#141414]"
        >
            <div class="min-w-0 space-y-0.5">
                <p class="text-[13.5px] font-semibold text-foreground">
                    Add courses to your dashboard
                </p>
                <p class="text-[12px] text-muted-foreground">
                    Pick published courses to track lessons and earn verified
                    certificates.
                </p>
            </div>
            <button
                type="button"
                class="inline-flex min-h-11 w-full shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-full bg-brand px-4 text-[12.5px] font-semibold text-white transition-opacity hover:opacity-90 sm:w-auto"
                @click="emit('add-courses')"
            >
                <Plus class="h-4 w-4" />
                Add courses
            </button>
        </div>

        <Link
            v-if="certificateSummary && certificateSummary.pendingCert"
            :href="certificateSummary.pendingCert.url"
            data-testid="dashboard-certificate-callout"
            class="flex min-w-0 items-center justify-between gap-3 rounded-xl border border-amber-500/30 bg-amber-500/[0.07] px-3.5 py-2.5 transition-colors hover:bg-amber-500/[0.12] dark:border-amber-400/25 dark:bg-amber-400/[0.08] dark:hover:bg-amber-400/[0.14]"
        >
            <div class="flex min-w-0 items-center gap-2.5">
                <span
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-amber-700 dark:text-amber-300"
                >
                    <Lock class="h-4 w-4" />
                </span>
                <div class="min-w-0">
                    <p
                        class="truncate text-[13px] font-semibold text-foreground"
                    >
                        Certificate ready to release
                    </p>
                    <p class="truncate text-[12px] text-muted-foreground">
                        {{ certificateSummary.pendingCert.courseName }}
                        <template
                            v-if="certificateSummary.pendingPaymentCount > 1"
                        >
                            + {{ certificateSummary.pendingPaymentCount - 1 }}
                            more
                        </template>
                    </p>
                </div>
            </div>
            <span
                class="inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-600 px-3 py-1 text-[12px] font-semibold text-white dark:bg-amber-400 dark:text-black"
            >
                Unlock
                <ArrowRight class="h-3.5 w-3.5" />
            </span>
        </Link>

        <Link
            v-else-if="certificateSummary && certificateSummary.released > 0"
            href="/study/certificates"
            data-testid="dashboard-certificate-callout"
            class="flex min-w-0 items-center justify-between gap-3 rounded-xl border border-emerald-500/25 bg-emerald-500/[0.06] px-3.5 py-2.5 transition-colors hover:bg-emerald-500/[0.1] dark:border-emerald-400/20 dark:bg-emerald-400/[0.07] dark:hover:bg-emerald-400/[0.12]"
        >
            <div class="flex min-w-0 items-center gap-2.5">
                <span
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-500/15 text-emerald-700 dark:text-emerald-300"
                >
                    <Award class="h-4 w-4" />
                </span>
                <p class="truncate text-[13px] font-medium text-foreground">
                    {{ certificateSummary.released }} verified
                    {{
                        certificateSummary.released === 1
                            ? 'certificate'
                            : 'certificates'
                    }}
                    ready to download
                </p>
            </div>
            <span
                class="inline-flex shrink-0 items-center gap-1 text-[12.5px] font-semibold text-emerald-700 dark:text-emerald-300"
            >
                View
                <ArrowRight class="h-3.5 w-3.5" />
            </span>
        </Link>
    </section>
</template>
