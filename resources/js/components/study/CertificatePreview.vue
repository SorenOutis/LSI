<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import {
    Download,
    ExternalLink,
    Loader2,
    Lock,
    Printer,
    ShieldCheck,
    Ticket,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

export interface CertificateConfig {
    name_x: number;
    name_y: number;
    name_color: string;
    name_size: 'sm' | 'md' | 'lg' | 'xl' | string;
    show_date: boolean;
    date_x?: number;
    date_y: number;
    signature_x?: number;
    signature_y?: number;
    show_qr?: boolean;
    qr_x?: number;
    qr_y?: number;
    qr_size?: number;
    show_code: boolean;
    code_size?: 'sm' | 'md' | 'lg' | 'xl' | string;
    code_x?: number;
    code_y?: number;
    verify_x?: number;
    verify_y?: number;
}

export interface CertificateRecord {
    id: number;
    uuid?: string;
    certificate_code: string;
    verification_code: string;
    public_url?: string;
    verify_url?: string;
    render_url: string;
    download_url: string;
    is_released?: boolean;
    requires_payment?: boolean;
    release_price_label?: string;
    checkout_url?: string;
    stripe_enabled?: boolean;
    watermark_text?: string;
    issued_at: string;
    issued_date_label: string;
    student_name: string;
    course_id: number;
    course_name: string;
    course_description: string | null;
    certificate_status?: 'enabled' | 'coming_soon' | 'disabled';
    total_lessons: number;
    has_template?: boolean;
    signatory_name?: string | null;
    signatory_title?: string | null;
    config: CertificateConfig;
    learner_badge: {
        name: string;
        description: string | null;
        image_url: string | null;
    };
}

const props = defineProps<{
    certificate: CertificateRecord;
}>();

const imageLoaded = ref(false);
const imageError = ref(false);
const releaseLoading = ref(false);
const releaseError = ref('');

interface AppliedCertVoucher {
    code: string;
    discountLabel: string;
    originalPriceLabel: string;
    finalPriceLabel: string;
    isFree: boolean;
}

const voucherInput = ref('');
const voucherLoading = ref(false);
const voucherError = ref('');
const appliedVoucher = ref<AppliedCertVoucher | null>(null);

const effectiveReleasePrice = computed(
    () =>
        appliedVoucher.value?.finalPriceLabel ??
        props.certificate.release_price_label ??
        '₱199',
);

const applyCertVoucher = async (): Promise<void> => {
    const code = voucherInput.value.trim().toUpperCase();
    if (!code) {
        voucherError.value = 'Enter a voucher code.';
        return;
    }

    voucherError.value = '';
    voucherLoading.value = true;

    try {
        const response = await axios.post<AppliedCertVoucher>(
            '/vouchers/preview',
            {
                voucher_code: code,
                purpose: 'certificate_release',
                certificate_uuid: props.certificate.uuid ?? null,
            },
        );
        appliedVoucher.value = response.data;
        voucherInput.value = response.data.code;
    } catch (error: unknown) {
        const data = (
            error as {
                response?: {
                    data?: {
                        message?: string;
                        errors?: { voucher_code?: string[] };
                    };
                };
            }
        )?.response?.data;
        voucherError.value =
            data?.errors?.voucher_code?.[0] ||
            data?.message ||
            'Invalid or expired voucher code.';
        appliedVoucher.value = null;
    } finally {
        voucherLoading.value = false;
    }
};

const clearCertVoucher = (): void => {
    appliedVoucher.value = null;
    voucherInput.value = '';
    voucherError.value = '';
};

watch(
    () => props.certificate.render_url,
    () => {
        imageLoaded.value = false;
        imageError.value = false;
        releaseError.value = '';
        clearCertVoucher();
    },
);

const printCertificate = (): void => {
    if (props.certificate.requires_payment) {
        return;
    }

    if (typeof window !== 'undefined') {
        window.print();
    }
};

const releaseCertificate = (): void => {
    if (!props.certificate.checkout_url || releaseLoading.value) {
        return;
    }

    releaseError.value = '';
    releaseLoading.value = true;

    router.post(
        props.certificate.checkout_url,
        {
            voucher_code: appliedVoucher.value?.code ?? null,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                releaseError.value =
                    (errors.voucher_code as string) ||
                    (errors.checkout as string) ||
                    'Could not start certificate checkout. Please try again.';
            },
            onFinish: () => {
                releaseLoading.value = false;
            },
        },
    );
};
</script>

<template>
    <div class="flex min-h-0 flex-col gap-3">
        <!-- Server-Rendered Personalized Certificate Stage (blank templates are never exposed to the browser) -->
        <div
            class="flex min-h-0 flex-1 items-center justify-center"
            :class="props.certificate.requires_payment ? 'print:hidden' : ''"
        >
            <div
                data-testid="certificate-rendered-preview"
                class="relative inline-flex max-w-full overflow-hidden rounded-2xl border border-border/70 bg-zinc-950 shadow-sm select-none"
                @contextmenu.prevent
                @dragstart.prevent
            >
                <div
                    v-if="!imageLoaded && !imageError"
                    data-testid="certificate-preview-loading"
                    class="flex aspect-[1600/1130] w-[min(100%,46rem)] flex-col items-center justify-center gap-3 p-8 text-center text-zinc-300"
                    role="status"
                    aria-live="polite"
                >
                    <Loader2 class="h-7 w-7 animate-spin text-zinc-400" />
                    <p class="text-sm font-medium text-zinc-200">
                        Rendering your certificate…
                    </p>
                    <p class="text-xs text-zinc-400">
                        This only takes a moment.
                    </p>
                </div>
                <img
                    v-if="!imageError"
                    :src="props.certificate.render_url"
                    :alt="`${props.certificate.course_name} certificate for ${props.certificate.student_name}`"
                    draggable="false"
                    class="pointer-events-none block max-h-[calc(92dvh-13.5rem)] w-auto max-w-full object-contain transition-opacity duration-200 select-none"
                    :class="
                        imageLoaded
                            ? 'opacity-100'
                            : 'pointer-events-none absolute inset-0 opacity-0'
                    "
                    @load="imageLoaded = true"
                    @error="imageError = true"
                />
                <div
                    v-else
                    class="flex aspect-[1600/1130] w-[min(100%,46rem)] flex-col items-center justify-center gap-2 p-8 text-center text-white"
                >
                    <p class="text-sm font-semibold">
                        Could not load certificate preview.
                    </p>
                    <p class="text-xs text-zinc-400">
                        {{
                            props.certificate.requires_payment
                                ? 'Complete payment below to release your certificate.'
                                : 'Use Download PNG below to save your verified certificate.'
                        }}
                    </p>
                </div>
                <!-- Transparent interaction shield prevents right-click "Open image in new tab" or dragging -->
                <div
                    class="absolute inset-0 z-10 cursor-default"
                    aria-hidden="true"
                    @contextmenu.prevent
                    @dragstart.prevent
                ></div>
            </div>
        </div>

        <!-- Locked state for section students: watermarked preview only -->
        <div
            v-if="props.certificate.requires_payment"
            data-testid="certificate-release-bar"
            class="flex shrink-0 flex-col gap-3 rounded-2xl border border-amber-500/30 bg-amber-500/8 p-4 print:hidden"
        >
            <div
                class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-start gap-2.5">
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-700 dark:text-amber-300"
                    >
                        <Lock class="h-4 w-4" />
                    </span>
                    <div>
                        <p
                            class="text-xs font-semibold text-foreground sm:text-sm"
                        >
                            Preview Only &middot;
                            {{
                                props.certificate.watermark_text || 'KOAMISHIN'
                            }}
                            Watermark
                        </p>
                        <p
                            class="mt-0.5 text-[11px] text-muted-foreground sm:text-xs"
                        >
                            One-time release removes the watermark and unlocks
                            clean PNG download, print/PDF, and public QR
                            verification.
                        </p>
                        <p
                            v-if="releaseError"
                            class="mt-1 text-xs font-medium text-rose-600 dark:text-rose-400"
                        >
                            {{ releaseError }}
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    :disabled="releaseLoading"
                    data-testid="certificate-release-pay-btn"
                    class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-2xl bg-brand px-5 text-xs font-semibold text-white transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 sm:text-sm"
                    @click="releaseCertificate"
                >
                    <Loader2
                        v-if="releaseLoading"
                        class="h-4 w-4 animate-spin"
                    />
                    <span v-else-if="appliedVoucher?.isFree">
                        Release Free ({{ appliedVoucher.code }})
                    </span>
                    <span v-else>
                        Pay {{ effectiveReleasePrice }} to Release &amp;
                        Download
                    </span>
                </button>
            </div>

            <div class="border-t border-amber-500/20 pt-2.5">
                <div
                    v-if="appliedVoucher"
                    class="flex items-center justify-between gap-2 text-xs"
                >
                    <span
                        class="inline-flex items-center gap-1.5 font-medium text-emerald-700 dark:text-emerald-300"
                    >
                        <Ticket class="h-3.5 w-3.5" />
                        <span class="font-mono font-semibold">{{
                            appliedVoucher.code
                        }}</span>
                        ({{ appliedVoucher.discountLabel }}) ·
                        {{ appliedVoucher.originalPriceLabel }} →
                        {{
                            appliedVoucher.isFree
                                ? '₱0'
                                : appliedVoucher.finalPriceLabel
                        }}
                    </span>
                    <button
                        type="button"
                        aria-label="Remove voucher"
                        class="inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded-full text-muted-foreground hover:bg-muted"
                        @click="clearCertVoucher"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>
                <div v-else class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="voucherInput"
                        type="text"
                        placeholder="Voucher code (optional)"
                        data-testid="certificate-voucher-input"
                        class="min-w-0 flex-1 rounded-xl border border-border/80 bg-background px-3 py-1.5 font-mono text-xs text-foreground uppercase outline-none focus:border-brand"
                        @keydown.enter.prevent="applyCertVoucher"
                    />
                    <button
                        type="button"
                        :disabled="voucherLoading"
                        data-testid="certificate-voucher-apply"
                        class="inline-flex shrink-0 cursor-pointer items-center justify-center rounded-xl bg-foreground px-3 py-1.5 text-xs font-semibold text-background hover:opacity-90 disabled:opacity-60"
                        @click="applyCertVoucher"
                    >
                        <Loader2
                            v-if="voucherLoading"
                            class="h-3 w-3 animate-spin"
                        />
                        <span v-else>Apply</span>
                    </button>
                    <p
                        v-if="voucherError"
                        class="w-full text-[11px] font-medium text-rose-600 dark:text-rose-400"
                    >
                        {{ voucherError }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Released state: full print, download, and public verification -->
        <div
            v-else
            class="flex shrink-0 flex-wrap items-center justify-between gap-2 print:hidden"
        >
            <div
                class="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground"
            >
                <span
                    class="inline-flex items-center gap-1 rounded-lg border border-border/70 bg-muted/50 px-2.5 py-1 font-mono font-medium text-foreground"
                >
                    ID: {{ props.certificate.certificate_code }}
                </span>
                <a
                    v-if="
                        props.certificate.verify_url &&
                        props.certificate.verification_code
                    "
                    :href="props.certificate.verify_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-testid="certificate-verify-link"
                    class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1 font-mono font-semibold text-emerald-700 transition-colors hover:bg-emerald-500/15 dark:text-emerald-300"
                >
                    <ShieldCheck class="h-3.5 w-3.5" />
                    Verify: {{ props.certificate.verification_code }}
                    <ExternalLink class="h-3 w-3 opacity-70" />
                </a>
            </div>

            <div
                class="flex flex-1 flex-wrap items-center justify-end gap-2 sm:flex-none"
            >
                <button
                    type="button"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-4 text-xs font-semibold text-foreground transition-colors hover:bg-muted sm:flex-none"
                    @click="printCertificate"
                >
                    <Printer class="h-4 w-4" />
                    Print / Save PDF
                </button>
                <a
                    :href="props.certificate.download_url"
                    download
                    data-testid="certificate-download-link"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-foreground px-4 text-xs font-semibold text-background transition-opacity hover:opacity-90 sm:flex-none"
                >
                    <Download class="h-4 w-4" />
                    Download PNG
                </a>
            </div>
        </div>
    </div>
</template>
