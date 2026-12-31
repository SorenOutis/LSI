<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    Award,
    Check,
    Copy,
    Download,
    Loader2,
    ShieldCheck,
    Sparkles,
    X,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useId,
    watch,
} from 'vue';
import { downloadReceiptPdf } from '@/lib/receiptPdf';

export interface PaymentConfirmationData {
    status: 'succeeded';
    badgeLabel?: string | null;
    title?: string | null;
    planLabel?: string | null;
    accessLabel?: string | null;
    invoiceNumber?: string | null;
    reference: string;
    amountLabel: string;
    paidAt: string;
    provider: string;
    receiptEmail?: string | null;
    courseName?: string | null;
    message: string;
    certificateRenderUrl?: string | null;
    certificateDownloadUrl?: string | null;
    certificateCode?: string | null;
}

const props = defineProps<{
    open: boolean;
    confirmation: PaymentConfirmationData | null;
    courseName?: string | null;
}>();

const emit = defineEmits<{
    close: [];
}>();

const page = usePage();
const dialogEl = ref<HTMLDialogElement | null>(null);
const copiedReference = ref(false);
const downloadingPdf = ref(false);
const certImageLoaded = ref(false);
const certImageError = ref(false);
const animationKey = ref(0);
const badgeUid = useId();
let copyResetTimer: ReturnType<typeof setTimeout> | null = null;

const isCertificateConfirmation = computed(() =>
    Boolean(
        props.confirmation?.badgeLabel?.toUpperCase().includes('CERTIFICATE'),
    ),
);

const showCertificateImage = computed(
    () =>
        isCertificateConfirmation.value &&
        Boolean(props.confirmation?.certificateRenderUrl) &&
        !certImageError.value,
);

watch(
    () => props.confirmation?.certificateRenderUrl,
    () => {
        certImageLoaded.value = false;
        certImageError.value = false;
    },
);

const resolvedReceiptEmail = computed(() => {
    const email =
        props.confirmation?.receiptEmail ||
        (page?.props?.auth as { user?: { email?: string } } | undefined)?.user
            ?.email ||
        null;
    return typeof email === 'string' && email.trim() !== ''
        ? email.trim()
        : null;
});

const downloadPdf = async (): Promise<void> => {
    const c = props.confirmation;
    if (!c || downloadingPdf.value) {
        return;
    }

    downloadingPdf.value = true;

    try {
        const schoolName =
            (page?.props?.schoolBranding as { name?: string } | undefined)
                ?.name || 'LSI Engine';
        const customerName =
            (page?.props?.auth as { user?: { name?: string } } | undefined)
                ?.user?.name || null;

        await downloadReceiptPdf({
            schoolName,
            badgeLabel: c.badgeLabel || null,
            planLabel: c.planLabel || 'LSI Pro · Lifetime',
            accessLabel: c.accessLabel || 'All Modules & Certificates',
            amountLabel: c.amountLabel,
            provider: c.provider,
            invoiceNumber: c.invoiceNumber || null,
            reference: c.reference,
            paidAtLabel: formattedDate.value,
            customerName,
            receiptEmail: resolvedReceiptEmail.value,
            courseName: resolvedCourseName.value,
        });
    } catch (error) {
        console.error('Receipt PDF generation failed:', error);
    } finally {
        downloadingPdf.value = false;
    }
};

const copyReference = async (): Promise<void> => {
    const reference = props.confirmation?.reference;
    if (!reference) {
        return;
    }

    try {
        await navigator.clipboard.writeText(reference);
        copiedReference.value = true;
        if (copyResetTimer) {
            clearTimeout(copyResetTimer);
        }
        copyResetTimer = setTimeout(() => {
            copiedReference.value = false;
        }, 2000);
    } catch {
        // Ignore clipboard errors in restricted contexts.
    }
};

const resolvedCourseName = computed(
    () => props.courseName || props.confirmation?.courseName || null,
);

const formattedDate = computed(() => {
    const raw = props.confirmation?.paidAt;
    if (!raw) {
        return '';
    }

    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }

    return new Intl.DateTimeFormat(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(parsed);
});

const syncDialog = (isOpen: boolean): void => {
    const dialog = dialogEl.value;
    if (!dialog) {
        return;
    }

    if (isOpen && props.confirmation) {
        if (!dialog.open) {
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }
        }
    } else if (dialog.open) {
        if (typeof dialog.close === 'function') {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    }
};

watch(
    [() => props.open, () => props.confirmation],
    ([isOpen], [wasOpen]) => {
        if (isOpen && !wasOpen) {
            animationKey.value++;
        }
        syncDialog(isOpen);
    },
    { flush: 'post' },
);

onMounted(() => {
    void nextTick(() => {
        syncDialog(props.open);
    });
});

const handleBackdropClick = (event: MouseEvent): void => {
    if (event.target === dialogEl.value) {
        close();
    }
};

onBeforeUnmount(() => {
    if (copyResetTimer) {
        clearTimeout(copyResetTimer);
    }
    const dialog = dialogEl.value;
    if (dialog?.open && typeof dialog.close === 'function') {
        dialog.close();
    }
});

const close = (): void => {
    emit('close');
};
</script>

<template>
    <dialog
        ref="dialogEl"
        data-testid="payment-confirmation-modal"
        data-lenis-prevent
        class="payment-confirmation-dialog m-auto max-h-[calc(100dvh-1.5rem)] overflow-y-auto rounded-2xl border border-border/80 bg-card p-0 text-foreground shadow-[0_20px_50px_-12px_rgba(0,0,0,0.55)] dark:border-white/[0.08] dark:bg-[#111113]"
        :class="
            showCertificateImage
                ? 'w-[min(calc(100vw-1rem),26rem)] md:w-[min(calc(100vw-2rem),46rem)]'
                : 'w-[min(calc(100vw-1.5rem),26rem)]'
        "
        aria-labelledby="payment-confirmation-title"
        @cancel.prevent="close"
        @click="handleBackdropClick"
        @close="close"
        @wheel.stop
    >
        <div
            v-if="confirmation"
            class="relative p-4 sm:p-5 md:p-6"
            :class="
                showCertificateImage
                    ? 'md:grid md:grid-cols-[1.12fr_1fr] md:items-center md:gap-6'
                    : ''
            "
        >
            <button
                type="button"
                aria-label="Close payment confirmation"
                class="absolute top-3.5 right-3.5 z-10 inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                @click="close"
            >
                <X class="h-4 w-4" />
            </button>

            <!-- Certificate release hero (distinct from LSI Pro crest) -->
            <div v-if="isCertificateConfirmation" class="pt-1 text-center">
                <div class="flex justify-center">
                    <span
                        class="inline-flex items-center gap-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-0.5 text-[10px] font-bold tracking-[0.12em] text-emerald-700 uppercase dark:border-emerald-400/30 dark:bg-emerald-500/12 dark:text-emerald-300"
                    >
                        <Award class="h-3 w-3" />
                        {{ confirmation.badgeLabel || 'CERTIFICATE RELEASED' }}
                    </span>
                </div>

                <h2
                    id="payment-confirmation-title"
                    class="mt-2 text-lg font-bold tracking-tight text-foreground"
                >
                    {{
                        confirmation.title ||
                        'Congratulations! Certificate Released'
                    }}
                </h2>
                <p
                    class="mx-auto mt-1 max-w-[36ch] text-xs leading-relaxed text-muted-foreground"
                >
                    {{ confirmation.message }}
                </p>

                <!-- Actual unlocked (unwatermarked) certificate preview -->
                <div
                    v-if="showCertificateImage"
                    class="relative mt-3 overflow-hidden rounded-xl border border-border/70 bg-zinc-950 shadow-sm select-none"
                    @contextmenu.prevent
                    @dragstart.prevent
                >
                    <div
                        v-if="!certImageLoaded"
                        class="flex aspect-[1600/1130] max-h-[200px] w-full animate-pulse items-center justify-center bg-muted/40 text-xs text-muted-foreground sm:max-h-[230px] md:max-h-[270px]"
                    >
                        Loading your certificate…
                    </div>
                    <img
                        :src="confirmation.certificateRenderUrl!"
                        :alt="
                            resolvedCourseName
                                ? `${resolvedCourseName} certificate`
                                : 'Released certificate'
                        "
                        data-testid="payment-confirmation-certificate-image"
                        class="mx-auto block h-auto max-h-[200px] w-full object-contain sm:max-h-[230px] md:max-h-[270px]"
                        :class="certImageLoaded ? 'opacity-100' : 'opacity-0 absolute inset-0'"
                        @load="certImageLoaded = true"
                        @error="certImageError = true"
                    />
                </div>
                <div
                    v-else
                    class="mx-auto mt-3 flex h-16 w-16 items-center justify-center rounded-full border border-emerald-500/30 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
                >
                    <Award class="h-8 w-8" />
                </div>
            </div>

            <!-- LSI Pro crest hero -->
            <div v-else class="pt-2 text-center">
                <div
                    :key="animationKey"
                    class="payment-pro-wrap relative mx-auto flex h-20 w-20 items-center justify-center"
                >
                    <svg
                        viewBox="0 0 80 80"
                        fill="none"
                        class="h-20 w-20 overflow-visible"
                        data-testid="payment-confirmation-pro-badge"
                        aria-hidden="true"
                    >
                        <defs>
                            <radialGradient
                                :id="`pro-crest-glow-${badgeUid}`"
                                cx="50%"
                                cy="50%"
                                r="50%"
                            >
                                <stop
                                    offset="0%"
                                    stop-color="#3b82f6"
                                    stop-opacity="0.34"
                                />
                                <stop
                                    offset="65%"
                                    stop-color="#1d4ed8"
                                    stop-opacity="0.08"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="#1e3a8a"
                                    stop-opacity="0"
                                />
                            </radialGradient>
                            <linearGradient
                                :id="`pro-crest-fill-${badgeUid}`"
                                x1="16"
                                y1="8"
                                x2="64"
                                y2="72"
                                gradientUnits="userSpaceOnUse"
                            >
                                <stop offset="0%" stop-color="#60a5fa" />
                                <stop offset="48%" stop-color="#2563eb" />
                                <stop offset="100%" stop-color="#1e3a8a" />
                            </linearGradient>
                            <linearGradient
                                :id="`pro-crest-rim-${badgeUid}`"
                                x1="14"
                                y1="10"
                                x2="66"
                                y2="70"
                                gradientUnits="userSpaceOnUse"
                            >
                                <stop
                                    offset="0%"
                                    stop-color="#dbeafe"
                                    stop-opacity="0.88"
                                />
                                <stop
                                    offset="50%"
                                    stop-color="#60a5fa"
                                    stop-opacity="0.35"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="#1e3a8a"
                                    stop-opacity="0.65"
                                />
                            </linearGradient>
                            <linearGradient
                                :id="`pro-crest-inner-${badgeUid}`"
                                x1="40"
                                y1="15"
                                x2="40"
                                y2="65"
                                gradientUnits="userSpaceOnUse"
                            >
                                <stop
                                    offset="0%"
                                    stop-color="#1d4ed8"
                                    stop-opacity="0.18"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="#0f172a"
                                    stop-opacity="0.46"
                                />
                            </linearGradient>
                            <linearGradient
                                :id="`pro-crest-sheen-${badgeUid}`"
                                x1="0"
                                y1="0"
                                x2="1"
                                y2="0"
                            >
                                <stop
                                    offset="0%"
                                    stop-color="#ffffff"
                                    stop-opacity="0"
                                />
                                <stop
                                    offset="45%"
                                    stop-color="#e0f2fe"
                                    stop-opacity="0.42"
                                />
                                <stop
                                    offset="55%"
                                    stop-color="#ffffff"
                                    stop-opacity="0.52"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="#ffffff"
                                    stop-opacity="0"
                                />
                            </linearGradient>
                            <clipPath :id="`pro-crest-clip-${badgeUid}`">
                                <path
                                    d="M40 9.5 C46 9.5 57.5 13 62.5 15.8 C64.2 16.7 65 18.4 65 20.3 L65 37.8 C65 52.8 54.6 64 41.9 69.7 C40.7 70.2 39.3 70.2 38.1 69.7 C25.4 64 15 52.8 15 37.8 L15 20.3 C15 18.4 15.8 16.7 17.5 15.8 C22.5 13 34 9.5 40 9.5 Z"
                                />
                            </clipPath>
                        </defs>

                        <!-- Soft ambient cobalt backlight -->
                        <circle
                            cx="40"
                            cy="41"
                            r="38"
                            :fill="`url(#pro-crest-glow-${badgeUid})`"
                        />

                        <!-- Outer metallic crest silhouette -->
                        <path
                            d="M40 9.5 C46 9.5 57.5 13 62.5 15.8 C64.2 16.7 65 18.4 65 20.3 L65 37.8 C65 52.8 54.6 64 41.9 69.7 C40.7 70.2 39.3 70.2 38.1 69.7 C25.4 64 15 52.8 15 37.8 L15 20.3 C15 18.4 15.8 16.7 17.5 15.8 C22.5 13 34 9.5 40 9.5 Z"
                            :fill="`url(#pro-crest-fill-${badgeUid})`"
                            :stroke="`url(#pro-crest-rim-${badgeUid})`"
                            stroke-width="1.5"
                        />

                        <!-- Recessed inner shield facet -->
                        <path
                            d="M40 14.5 C45.2 14.5 54.6 17.5 59.1 19.8 C59.7 20.1 60 20.8 60 21.5 L60 37.6 C60 49.9 51.5 59.3 40.9 64.2 C40.3 64.5 39.7 64.5 39.1 64.2 C28.5 59.3 20 49.9 20 37.6 L20 21.5 C20 20.8 20.3 20.1 20.9 19.8 C25.4 17.5 34.8 14.5 40 14.5 Z"
                            :fill="`url(#pro-crest-inner-${badgeUid})`"
                            stroke="#bfdbfe"
                            stroke-opacity="0.24"
                            stroke-width="0.9"
                        />

                        <!-- Center emblem: PRO crest or Certificate ribbon star -->
                        <template v-if="isCertificateConfirmation">
                            <path
                                d="M40 23.5 L42.9 31.2 L51 31.6 L44.7 36.7 L46.8 44.6 L40 40.1 L33.2 44.6 L35.3 36.7 L29 31.6 L37.1 31.2 Z"
                                fill="#f0f9ff"
                            />
                            <path
                                d="M34.5 44.5 L32 54 L40 50.2 L48 54 L45.5 44.5"
                                stroke="#bae6fd"
                                stroke-width="2"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                fill="none"
                            />
                        </template>
                        <template v-else>
                            <!-- Clean 4-point north-star emblem -->
                            <path
                                d="M40 21.5 L42.7 29.3 L50.5 32 L42.7 34.7 L40 42.5 L37.3 34.7 L29.5 32 L37.3 29.3 Z"
                                fill="#f0f9ff"
                            />
                            <text
                                x="40"
                                y="54.5"
                                text-anchor="middle"
                                fill="#eff6ff"
                                font-size="11.5"
                                font-weight="800"
                                letter-spacing="1.8"
                                font-family="ui-sans-serif, system-ui, -apple-system, sans-serif"
                            >
                                PRO
                            </text>
                        </template>

                        <!-- Clipped diagonal foil-sheen pass -->
                        <g :clip-path="`url(#pro-crest-clip-${badgeUid})`">
                            <rect
                                x="-34"
                                y="-4"
                                width="22"
                                height="90"
                                :fill="`url(#pro-crest-sheen-${badgeUid})`"
                                class="payment-pro-sheen"
                            />
                        </g>
                    </svg>
                </div>

                <div class="mt-3.5 flex justify-center">
                    <span
                        class="inline-flex items-center gap-1 rounded-full border border-blue-500/30 bg-blue-500/10 px-2.5 py-0.5 text-[10px] font-bold tracking-[0.12em] text-blue-600 uppercase dark:border-sky-400/30 dark:bg-sky-500/12 dark:text-sky-300"
                    >
                        <Sparkles class="h-3 w-3" />
                        {{ confirmation.badgeLabel || 'LSI PRO UNLOCKED' }}
                    </span>
                </div>

                <h2
                    id="payment-confirmation-title"
                    class="mt-2.5 text-xl font-bold tracking-tight text-foreground"
                >
                    {{
                        confirmation.title ||
                        'Congratulations! Payment Confirmed'
                    }}
                </h2>
                <p
                    class="mx-auto mt-1.5 max-w-[34ch] text-xs leading-relaxed text-muted-foreground sm:text-sm"
                >
                    <template v-if="confirmation.badgeLabel">
                        {{ confirmation.message }}
                    </template>
                    <template v-else-if="resolvedCourseName">
                        You're now an LSI Pro learner. All modules in
                        <span class="font-medium text-foreground">{{
                            resolvedCourseName
                        }}</span
                        >, every other course, and verified certificates are
                        unlocked.
                    </template>
                    <template v-else>
                        You're now an LSI Pro learner. All modules across every
                        course and verified completion certificates are now
                        unlocked.
                    </template>
                </p>
            </div>

            <div :class="showCertificateImage ? 'mt-4 md:mt-0 md:pt-4' : ''">
                <dl
                    class="divide-y divide-border/60 rounded-2xl border border-border/70 bg-muted/35 text-xs"
                    :class="showCertificateImage ? '' : 'mt-4'"
                >
                    <template v-if="isCertificateConfirmation">
                        <div
                            v-if="resolvedCourseName"
                            class="flex items-center justify-between gap-3 px-3.5 py-2"
                        >
                            <dt class="shrink-0 text-muted-foreground">
                                Course
                            </dt>
                            <dd
                                class="truncate text-right font-semibold text-foreground"
                                :title="resolvedCourseName"
                            >
                                {{ resolvedCourseName }}
                            </dd>
                        </div>
                        <div
                            v-if="confirmation.certificateCode"
                            class="flex items-center justify-between gap-3 px-3.5 py-2"
                        >
                            <dt class="shrink-0 text-muted-foreground">
                                Certificate ID
                            </dt>
                            <dd
                                class="font-mono text-[11px] font-semibold text-foreground"
                            >
                                {{ confirmation.certificateCode }}
                            </dd>
                        </div>
                    </template>
                    <template v-else>
                        <div
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5"
                        >
                            <dt class="text-muted-foreground">Plan</dt>
                            <dd class="font-semibold text-foreground">
                                {{
                                    confirmation.planLabel ||
                                    'LSI Pro · Lifetime'
                                }}
                            </dd>
                        </div>
                        <div
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5"
                        >
                            <dt class="text-muted-foreground">Access</dt>
                            <dd class="font-medium text-foreground">
                                {{
                                    confirmation.accessLabel ||
                                    'All Modules & Certificates'
                                }}
                            </dd>
                        </div>
                    </template>
                    <div
                        class="flex items-center justify-between gap-3 px-3.5 py-2"
                    >
                        <dt class="text-muted-foreground">Amount</dt>
                        <dd class="flex items-center gap-2">
                            <span
                                class="font-semibold text-foreground tabular-nums"
                            >
                                {{ confirmation.amountLabel }}
                            </span>
                            <span
                                class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300"
                            >
                                <Check class="h-2.5 w-2.5" />
                                Paid
                            </span>
                        </dd>
                    </div>
                    <div
                        class="flex items-center justify-between gap-3 px-3.5 py-2"
                    >
                        <dt class="text-muted-foreground">Method</dt>
                        <dd class="font-medium text-foreground">
                            {{ confirmation.provider }}
                        </dd>
                    </div>
                    <div
                        v-if="confirmation.invoiceNumber"
                        class="flex items-center justify-between gap-3 px-3.5 py-2"
                    >
                        <dt class="text-muted-foreground">Invoice</dt>
                        <dd class="font-mono text-[11px] font-medium text-foreground">
                            {{ confirmation.invoiceNumber }}
                        </dd>
                    </div>
                    <div
                        class="flex items-center justify-between gap-3 px-3.5 py-2"
                    >
                        <dt class="shrink-0 text-muted-foreground">
                            Reference
                        </dt>
                        <dd class="flex min-w-0 items-center gap-1.5">
                            <span
                                class="max-w-[9rem] truncate font-mono text-[11px] font-medium text-foreground"
                                :title="confirmation.reference"
                            >
                                {{ confirmation.reference }}
                            </span>
                            <button
                                type="button"
                                data-testid="payment-confirmation-copy-ref"
                                class="inline-flex h-6 shrink-0 cursor-pointer items-center gap-1 rounded-full border border-border/70 bg-background px-2 text-[10px] font-semibold text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                                :aria-label="
                                    copiedReference
                                        ? 'Reference copied'
                                        : 'Copy reference'
                                "
                                @click="copyReference"
                            >
                                <Check
                                    v-if="copiedReference"
                                    class="h-2.5 w-2.5 text-emerald-600 dark:text-emerald-400"
                                />
                                <Copy v-else class="h-2.5 w-2.5" />
                                <span>{{
                                    copiedReference ? 'Copied' : 'Copy'
                                }}</span>
                            </button>
                        </dd>
                    </div>
                    <div
                        v-if="formattedDate"
                        class="flex items-center justify-between gap-3 px-3.5 py-2"
                    >
                        <dt class="text-muted-foreground">Date</dt>
                        <dd class="font-medium text-foreground tabular-nums">
                            {{ formattedDate }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-3.5 flex flex-col gap-2">
                    <template
                        v-if="
                            isCertificateConfirmation &&
                            confirmation.certificateDownloadUrl
                        "
                    >
                        <a
                            :href="confirmation.certificateDownloadUrl"
                            download
                            data-testid="payment-confirmation-download-cert"
                            class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-4 text-sm font-semibold text-white transition-opacity hover:opacity-92 focus-visible:ring-2 focus-visible:ring-emerald-500/40 focus-visible:outline-none sm:min-h-11"
                        >
                            <Download class="h-4 w-4" />
                            Download Certificate (PNG)
                        </a>

                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                data-testid="payment-confirmation-download-pdf"
                                :disabled="downloadingPdf"
                                class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center gap-1.5 rounded-2xl border border-border/80 bg-muted/40 px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                                @click="downloadPdf"
                            >
                                <Loader2
                                    v-if="downloadingPdf"
                                    class="h-3.5 w-3.5 animate-spin"
                                />
                                <Download v-else class="h-3.5 w-3.5" />
                                {{
                                    downloadingPdf
                                        ? 'Preparing…'
                                        : 'Receipt (PDF)'
                                }}
                            </button>

                            <button
                                type="button"
                                data-testid="payment-confirmation-continue"
                                class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center rounded-2xl border border-border/80 bg-background px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                                @click="close"
                            >
                                Done
                            </button>
                        </div>
                    </template>
                    <template v-else>
                        <button
                            type="button"
                            data-testid="payment-confirmation-continue"
                            class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-2xl bg-brand px-4 text-sm font-semibold text-white transition-opacity hover:opacity-92 focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                            @click="close"
                        >
                            {{
                                isCertificateConfirmation
                                    ? 'View Certificate'
                                    : 'Start Learning'
                            }}
                        </button>

                        <button
                            type="button"
                            data-testid="payment-confirmation-download-pdf"
                            :disabled="downloadingPdf"
                            class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl border border-border/80 bg-muted/40 px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                            @click="downloadPdf"
                        >
                            <Loader2
                                v-if="downloadingPdf"
                                class="h-4 w-4 animate-spin"
                            />
                            <Download v-else class="h-4 w-4" />
                            {{
                                downloadingPdf
                                    ? 'Preparing PDF…'
                                    : 'Download Receipt (PDF)'
                            }}
                        </button>
                    </template>
                </div>

                <p
                    data-testid="payment-confirmation-email-footer"
                    class="mt-2.5 flex flex-wrap items-center justify-center gap-1.5 text-center text-[11px] text-muted-foreground"
                >
                    <ShieldCheck class="h-3.5 w-3.5 shrink-0 text-emerald-600" />
                    <span>
                        {{
                            resolvedReceiptEmail
                                ? `Receipt sent to ${resolvedReceiptEmail}`
                                : 'Receipt sent to your email'
                        }}
                        &middot; One-time payment
                    </span>
                </p>
            </div>
        </div>
    </dialog>
</template>

<style>
.payment-confirmation-dialog:modal {
    overscroll-behavior: contain;
}

.payment-confirmation-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
    background: rgb(0 0 0 / 0.6);
    backdrop-filter: blur(4px);
}

.payment-pro-wrap {
    transform-origin: center;
}

.payment-pro-sheen {
    transform: translateX(0) skewX(-22deg);
    opacity: 0;
}

@media (prefers-reduced-motion: no-preference) {
    .payment-confirmation-dialog[open] {
        animation: payment-sheet-in 240ms cubic-bezier(0.22, 1, 0.36, 1);
    }

    .payment-confirmation-dialog[open] .payment-pro-wrap {
        animation: payment-pro-enter 440ms cubic-bezier(0.22, 1, 0.36, 1)
            backwards;
    }

    .payment-confirmation-dialog[open] .payment-pro-sheen {
        animation: payment-pro-sheen 3.6s cubic-bezier(0.4, 0, 0.2, 1) 420ms
            infinite;
    }

    @keyframes payment-sheet-in {
        from {
            opacity: 0;
            transform: translateY(10px) scale(0.97);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    @keyframes payment-pro-enter {
        from {
            opacity: 0;
            transform: translateY(6px) scale(0.9);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    @keyframes payment-pro-sheen {
        0% {
            opacity: 0;
            transform: translateX(0) skewX(-22deg);
        }
        12% {
            opacity: 1;
        }
        42% {
            opacity: 0.9;
            transform: translateX(132px) skewX(-22deg);
        }
        48%,
        100% {
            opacity: 0;
            transform: translateX(132px) skewX(-22deg);
        }
    }
}
</style>
