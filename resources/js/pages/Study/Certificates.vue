<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRight,
    Award,
    CheckCircle2,
    LockKeyhole,
    Medal,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { CertificateRecord } from '@/components/study/CertificatePreview.vue';
import CertificatePreview from '@/components/study/CertificatePreview.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { dashboard } from '@/routes';
import {
    certificates as studyCertificates,
    index as studyIndex,
} from '@/routes/study';
import type { BreadcrumbItem } from '@/types';

interface InProgressCourse {
    id: number;
    name: string;
    description: string | null;
    cover_photo: string | null;
    totalLessons: number;
    completedLessons: number;
    progress: number;
    url: string;
    learner_badge_name: string | null;
    learner_badge_image_url: string | null;
}

const props = defineProps<{
    certificates: CertificateRecord[];
    inProgressCourses: InProgressCourse[];
    previewCertificateId?: number | null;
    studentName: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Study', href: studyIndex() },
    { title: 'Certificates', href: studyCertificates() },
];

type TabKey = 'all' | 'certificates' | 'badges';
const activeTab = ref<TabKey>('all');
const selectedCertificate = ref<CertificateRecord | null>(null);
const previewDialogEl = ref<HTMLDialogElement | null>(null);
let pressedOutsideDialog = false;

const isOutsideDialog = (
    e: PointerEvent,
    dialog: HTMLDialogElement,
): boolean => {
    const rect = dialog.getBoundingClientRect();

    return (
        e.clientX < rect.left ||
        e.clientX > rect.right ||
        e.clientY < rect.top ||
        e.clientY > rect.bottom
    );
};

const syncPreviewDialog = (cert: CertificateRecord | null): void => {
    const dialog = previewDialogEl.value;

    if (!dialog) return;

    if (cert !== null && !dialog.open) {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
        } else {
            dialog.setAttribute('open', '');
        }
    } else if (cert === null && dialog.open) {
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }
};

const isCertificatePreviewable = (cert: CertificateRecord): boolean =>
    (cert.certificate_status ?? 'enabled') === 'enabled';

const openPreview = (cert: CertificateRecord): void => {
    if (!isCertificatePreviewable(cert)) {
        return;
    }

    selectedCertificate.value = cert;
};

const closePreview = (): void => {
    selectedCertificate.value = null;
};

const handleDialogClose = (): void => {
    if (selectedCertificate.value !== null) {
        selectedCertificate.value = null;
    }
};

const handleDialogPointerDown = (e: PointerEvent): void => {
    const dialog = previewDialogEl.value;

    if (!dialog || 'closedBy' in HTMLDialogElement.prototype) return;

    pressedOutsideDialog = isOutsideDialog(e, dialog);
};

const handleDialogPointerUp = (e: PointerEvent): void => {
    const dialog = previewDialogEl.value;

    if (!dialog || 'closedBy' in HTMLDialogElement.prototype) return;

    if (pressedOutsideDialog && isOutsideDialog(e, dialog)) {
        closePreview();
    }

    pressedOutsideDialog = false;
};

const showCertificatesSection = computed(
    () => activeTab.value === 'all' || activeTab.value === 'certificates',
);

const showBadgesSection = computed(
    () => activeTab.value === 'all' || activeTab.value === 'badges',
);

watch(selectedCertificate, (cert) => {
    syncPreviewDialog(cert);
});

const page = usePage();

onMounted(() => {
    if (props.previewCertificateId && !page.props.paymentConfirmation) {
        const match = props.certificates.find(
            (cert) =>
                cert.id === props.previewCertificateId &&
                isCertificatePreviewable(cert),
        );

        if (match) {
            selectedCertificate.value = match;
            syncPreviewDialog(match);
        }
    }
});

onBeforeUnmount(() => {
    const dialog = previewDialogEl.value;

    if (dialog?.open && typeof dialog.close === 'function') {
        dialog.close();
    }
});
</script>

<template>
    <Head title="Certificates & Learner Badges" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="student-ui mobile-ui-page w-full min-w-0 overflow-x-hidden bg-background p-3 sm:p-6 md:p-8"
        >
            <div class="w-full min-w-0 space-y-8">
                <!-- Header -->
                <header
                    class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"
                >
                    <div>
                        <Link
                            :href="studyIndex().url"
                            class="-ml-2 inline-flex min-h-11 items-center gap-1.5 px-2 text-xs font-semibold text-muted-foreground transition-colors hover:text-foreground"
                        >
                            <ArrowLeft class="h-3.5 w-3.5" />
                            Back to Study
                        </Link>
                        <p
                            class="mt-1 text-[11px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Credentials · {{ studentName }}
                        </p>
                        <h1
                            class="mt-0.5 text-3xl font-semibold tracking-tight sm:text-4xl"
                        >
                            Certificates &amp; Learner Badges
                        </h1>
                        <p
                            class="mt-1.5 max-w-2xl text-sm leading-6 text-muted-foreground"
                        >
                            Complete all lessons in a course to automatically
                            unlock your personalized course certificate and
                            learner badge.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/25 bg-emerald-500/10 px-3 py-1.5 text-xs font-semibold text-emerald-700 tabular-nums dark:text-emerald-300"
                        >
                            <Award class="h-3.5 w-3.5" />
                            {{ certificates.length }}
                            {{
                                certificates.length === 1
                                    ? 'certificate'
                                    : 'certificates'
                            }}
                        </span>
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-card px-3 py-1.5 text-xs font-semibold text-foreground tabular-nums"
                        >
                            <Medal class="h-3.5 w-3.5 text-brand" />
                            {{ certificates.length }} learner
                            {{ certificates.length === 1 ? 'badge' : 'badges' }}
                        </span>
                    </div>
                </header>

                <!-- Filter Tabs -->
                <div
                    class="flex flex-wrap items-center gap-2 border-b border-border/60 pb-3"
                    role="tablist"
                    aria-label="Credentials filter"
                >
                    <button
                        v-for="tab in [
                            { key: 'all', label: 'All credentials' },
                            {
                                key: 'certificates',
                                label: `Certificates (${certificates.length})`,
                            },
                            {
                                key: 'badges',
                                label: `Learner Badges (${certificates.length})`,
                            },
                        ]"
                        :key="tab.key"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.key"
                        class="inline-flex min-h-11 cursor-pointer items-center rounded-xl px-4 text-xs font-semibold transition-colors sm:min-h-9"
                        :class="
                            activeTab === tab.key
                                ? 'bg-foreground text-background'
                                : 'bg-muted/60 text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                        @click="activeTab = tab.key as TabKey"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <!-- Course Certificates Section -->
                <section v-if="showCertificatesSection" class="space-y-4">
                    <div class="flex items-center gap-2">
                        <Award class="h-4 w-4 text-muted-foreground" />
                        <h2 class="text-base font-semibold tracking-tight">
                            Course Certificates
                        </h2>
                    </div>

                    <div
                        v-if="certificates.length > 0"
                        class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                    >
                        <article
                            v-for="cert in certificates"
                            :key="cert.id"
                            data-testid="earned-certificate-card"
                            class="surface-card group flex flex-col justify-between overflow-hidden transition-[border-color,transform] duration-150 hover:border-foreground/20"
                        >
                            <div
                                class="relative aspect-[16/10] w-full overflow-hidden border-b border-border/50 bg-zinc-950 select-none"
                                @contextmenu.prevent
                                @dragstart.prevent
                            >
                                <img
                                    v-if="isCertificatePreviewable(cert)"
                                    :src="cert.render_url"
                                    :alt="`${cert.course_name} certificate`"
                                    draggable="false"
                                    class="pointer-events-none h-full w-full object-cover select-none"
                                />
                                <div
                                    v-else
                                    class="flex h-full w-full flex-col items-center justify-center bg-gradient-to-br from-emerald-500/15 via-brand/10 to-muted p-4 text-center"
                                >
                                    <Award class="h-10 w-10 text-emerald-600" />
                                    <p
                                        class="mt-2 font-serif text-sm font-bold text-foreground"
                                    >
                                        {{ cert.student_name }}
                                    </p>
                                </div>
                                <div
                                    class="absolute inset-0 z-10 cursor-default"
                                    aria-hidden="true"
                                    @contextmenu.prevent
                                    @dragstart.prevent
                                ></div>
                                <div
                                    class="pointer-events-none absolute inset-x-3 top-3 z-20 flex flex-wrap items-start justify-between gap-1.5"
                                >
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[10px] font-semibold text-white shadow-xs sm:text-[11px]"
                                        :class="
                                            cert.requires_payment
                                                ? 'bg-amber-600'
                                                : 'bg-emerald-600'
                                        "
                                    >
                                        <LockKeyhole
                                            v-if="cert.requires_payment"
                                            class="h-3 w-3"
                                        />
                                        <CheckCircle2 v-else class="h-3 w-3" />
                                        {{
                                            !isCertificatePreviewable(cert)
                                                ? 'Completed'
                                                : cert.requires_payment
                                                  ? `Release for ${cert.release_price_label || '₱199'}`
                                                  : 'Certified'
                                        }}
                                    </span>
                                    <span
                                        v-if="
                                            cert.certificate_status ===
                                            'coming_soon'
                                        "
                                        class="ml-auto inline-flex items-center rounded-full border border-amber-500/30 bg-amber-500/15 px-2.5 py-1 text-[10px] font-semibold text-amber-800 backdrop-blur-xs sm:text-[11px] dark:bg-amber-950/80 dark:text-amber-300"
                                    >
                                        Coming soon
                                    </span>
                                    <span
                                        v-else-if="
                                            cert.certificate_status ===
                                            'disabled'
                                        "
                                        class="ml-auto inline-flex items-center rounded-full border border-border/60 bg-card/90 px-2.5 py-1 text-[10px] font-semibold text-muted-foreground backdrop-blur-xs sm:text-[11px]"
                                    >
                                        Disabled
                                    </span>
                                </div>
                            </div>

                            <div
                                class="flex flex-1 flex-col justify-between gap-4 p-5"
                            >
                                <div>
                                    <p
                                        class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                                    >
                                        Course Certificate
                                    </p>
                                    <h3
                                        class="mt-1 text-base leading-snug font-semibold tracking-tight text-foreground"
                                    >
                                        {{ cert.course_name }}
                                    </h3>
                                    <p
                                        class="mt-1.5 text-xs text-muted-foreground"
                                    >
                                        Awarded to
                                        <span
                                            class="font-semibold text-foreground"
                                        >
                                            {{ cert.student_name }}
                                        </span>
                                        · {{ cert.issued_date_label }}
                                    </p>
                                    <p
                                        class="mt-1 font-mono text-[11px] text-muted-foreground"
                                    >
                                        ID: {{ cert.certificate_code }}
                                    </p>
                                    <p
                                        v-if="cert.verification_code"
                                        class="mt-0.5 font-mono text-[11px] text-emerald-700 dark:text-emerald-400"
                                    >
                                        Verify: {{ cert.verification_code }}
                                    </p>
                                </div>

                                <button
                                    v-if="
                                        cert.certificate_status ===
                                        'coming_soon'
                                    "
                                    type="button"
                                    disabled
                                    data-testid="certificate-coming-soon-btn"
                                    class="inline-flex min-h-11 w-full cursor-not-allowed items-center justify-center gap-1.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 text-xs font-semibold text-amber-700 dark:text-amber-300"
                                >
                                    Certificate coming soon
                                </button>
                                <button
                                    v-else-if="
                                        cert.certificate_status === 'disabled'
                                    "
                                    type="button"
                                    disabled
                                    data-testid="certificate-disabled-btn"
                                    class="inline-flex min-h-11 w-full cursor-not-allowed items-center justify-center gap-1.5 rounded-xl border border-border/70 bg-muted/60 px-4 text-xs font-semibold text-muted-foreground"
                                >
                                    Certificate disabled
                                </button>
                                <button
                                    v-else
                                    type="button"
                                    data-testid="preview-certificate-btn"
                                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-4 text-xs font-semibold text-background transition-opacity hover:opacity-90"
                                    @click="openPreview(cert)"
                                >
                                    {{
                                        cert.requires_payment
                                            ? `Preview & Release (${cert.release_price_label || '₱199'})`
                                            : 'Preview certificate'
                                    }}
                                    <ArrowRight class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </article>
                    </div>

                    <div
                        v-else
                        class="surface-card flex flex-col items-center gap-2 px-5 py-10 text-center"
                    >
                        <Award class="h-8 w-8 text-muted-foreground/60" />
                        <p class="text-sm font-semibold">
                            No certificates earned yet
                        </p>
                        <p class="max-w-sm text-sm text-muted-foreground">
                            Finish all lessons in any course to unlock your
                            personalized course certificate.
                        </p>
                    </div>
                </section>

                <!-- Learner Badges Section -->
                <section v-if="showBadgesSection" class="space-y-4">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <Medal class="h-4 w-4 text-muted-foreground" />
                            <h2 class="text-base font-semibold tracking-tight">
                                Course Learner Badges
                            </h2>
                        </div>
                        <span class="text-xs text-muted-foreground">
                            Earned from completing courses
                        </span>
                    </div>

                    <div
                        v-if="certificates.length > 0"
                        class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
                    >
                        <article
                            v-for="cert in certificates"
                            :key="`badge-${cert.id}`"
                            data-testid="earned-learner-badge-card"
                            class="surface-card flex items-start gap-4 p-5"
                        >
                            <div
                                class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-border/70 bg-muted/50"
                            >
                                <img
                                    v-if="cert.learner_badge.image_url"
                                    :src="cert.learner_badge.image_url"
                                    :alt="cert.learner_badge.name"
                                    class="h-full w-full object-contain p-1.5"
                                />
                                <Medal v-else class="h-8 w-8 text-brand" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <span
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300"
                                >
                                    <CheckCircle2 class="h-3 w-3" />
                                    Unlocked
                                </span>
                                <h3
                                    class="mt-1.5 text-sm font-semibold text-foreground"
                                >
                                    {{ cert.learner_badge.name }}
                                </h3>
                                <p
                                    v-if="cert.learner_badge.description"
                                    class="mt-1 text-xs leading-relaxed text-muted-foreground"
                                >
                                    {{ cert.learner_badge.description }}
                                </p>
                                <p
                                    class="mt-2 text-[11px] font-medium text-muted-foreground"
                                >
                                    {{ cert.course_name }} ·
                                    {{ cert.issued_date_label }}
                                </p>
                            </div>
                        </article>
                    </div>

                    <div
                        v-else
                        class="surface-card px-5 py-8 text-center text-sm text-muted-foreground"
                    >
                        Complete a course to earn your first learner badge.
                    </div>
                </section>

                <!-- In-Progress Courses (Locked Certificates & Learner Badges) -->
                <section
                    v-if="inProgressCourses.length > 0"
                    class="space-y-4 border-t border-border/60 pt-6"
                >
                    <div class="flex items-center gap-2">
                        <LockKeyhole class="h-4 w-4 text-muted-foreground" />
                        <h2 class="text-base font-semibold tracking-tight">
                            In Progress
                        </h2>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3"
                    >
                        <article
                            v-for="course in inProgressCourses"
                            :key="course.id"
                            class="surface-card flex flex-col justify-between gap-4 p-5 opacity-95"
                        >
                            <div>
                                <div class="flex items-center gap-3">
                                    <div
                                        class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-border/60 bg-muted/60"
                                    >
                                        <img
                                            v-if="
                                                course.learner_badge_image_url
                                            "
                                            :src="
                                                course.learner_badge_image_url
                                            "
                                            :alt="
                                                course.learner_badge_name ??
                                                course.name
                                            "
                                            class="h-full w-full object-contain p-1 opacity-55 grayscale"
                                        />
                                        <LockKeyhole
                                            v-else
                                            class="h-4 w-4 text-muted-foreground"
                                        />
                                    </div>
                                    <div class="min-w-0">
                                        <p
                                            class="text-[10px] font-semibold tracking-wider text-muted-foreground uppercase"
                                        >
                                            Course Certificate
                                        </p>
                                        <h3
                                            class="truncate text-sm font-semibold text-foreground"
                                        >
                                            {{ course.name }}
                                        </h3>
                                    </div>
                                </div>

                                <div class="mt-4">
                                    <div
                                        class="flex items-center justify-between text-xs text-muted-foreground tabular-nums"
                                    >
                                        <span>
                                            {{ course.completedLessons }}/{{
                                                course.totalLessons
                                            }}
                                            lessons completed
                                        </span>
                                        <span
                                            class="font-semibold text-foreground"
                                        >
                                            {{ course.progress }}%
                                        </span>
                                    </div>
                                    <div
                                        class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"
                                    >
                                        <div
                                            class="h-full rounded-full bg-brand transition-[width] duration-500"
                                            :style="{
                                                width: `${course.progress}%`,
                                            }"
                                        ></div>
                                    </div>
                                </div>
                            </div>

                            <Link
                                :href="course.url"
                                class="inline-flex min-h-10 w-full items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-4 text-xs font-semibold text-foreground transition-colors hover:bg-muted"
                            >
                                {{
                                    course.progress > 0
                                        ? 'Continue course'
                                        : 'Start course'
                                }}
                                <ArrowRight class="h-3.5 w-3.5" />
                            </Link>
                        </article>
                    </div>
                </section>
            </div>
        </div>

        <!-- Zero-Scroll Native Certificate Preview Dialog -->
        <dialog
            ref="previewDialogEl"
            closedby="any"
            aria-labelledby="certificate-preview-title"
            data-testid="certificate-preview-dialog"
            class="certificate-preview-dialog m-auto max-h-[92dvh] w-[min(calc(100vw-1.25rem),54rem)] overflow-hidden rounded-3xl border border-border/80 bg-card p-0 text-foreground shadow-2xl"
            @close="handleDialogClose"
            @pointerdown="handleDialogPointerDown"
            @pointerup="handleDialogPointerUp"
        >
            <div
                v-if="selectedCertificate"
                class="flex max-h-[92dvh] flex-col overflow-hidden p-4 sm:p-5"
            >
                <div
                    class="mb-3 flex shrink-0 items-center justify-between gap-3 print:hidden"
                >
                    <div class="min-w-0">
                        <p
                            class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Certificate Preview
                        </p>
                        <h1
                            id="certificate-preview-title"
                            class="truncate text-sm font-semibold text-foreground sm:text-base"
                        >
                            {{ selectedCertificate.course_name }}
                        </h1>
                    </div>
                    <button
                        type="button"
                        autofocus
                        aria-label="Close certificate preview"
                        class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-border bg-background/60 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        @click="closePreview"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <CertificatePreview
                    class="min-h-0 flex-1"
                    :certificate="selectedCertificate"
                />
            </div>
        </dialog>
    </AppLayout>
</template>

<style>
.certificate-preview-dialog:modal {
    overscroll-behavior: contain;
}

.certificate-preview-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
    background: rgb(0 0 0 / 0.6);
    backdrop-filter: blur(8px);
}

@media (prefers-reduced-transparency: reduce) {
    .certificate-preview-dialog::backdrop {
        background: rgb(0 0 0 / 0.78);
        backdrop-filter: none;
    }
}
</style>
