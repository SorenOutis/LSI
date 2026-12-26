<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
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
    watch,
} from 'vue';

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
let copyResetTimer: ReturnType<typeof setTimeout> | null = null;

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

const escapeHtml = (value: string): string =>
    value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

const downloadPdf = async (): Promise<void> => {
    const c = props.confirmation;
    if (!c || downloadingPdf.value) {
        return;
    }

    downloadingPdf.value = true;
    let container: HTMLDivElement | null = null;

    try {
        const schoolName =
            (page?.props?.schoolBranding as { name?: string } | undefined)
                ?.name || 'LSI Engine';
        const planLabel = c.planLabel || 'LSI Pro · Lifetime';
        const accessLabel = c.accessLabel || 'All Modules & Certificates';
        const invoiceRow = c.invoiceNumber
            ? `<tr><td style="padding:10px 14px;color:#71717a;border-bottom:1px solid #f4f4f5;">Invoice</td><td style="padding:10px 14px;text-align:right;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;color:#09090b;border-bottom:1px solid #f4f4f5;">${escapeHtml(c.invoiceNumber)}</td></tr>`
            : '';
        const emailRow = resolvedReceiptEmail.value
            ? `<tr><td style="padding:10px 14px;color:#71717a;border-bottom:1px solid #f4f4f5;">Sent To</td><td style="padding:10px 14px;text-align:right;font-weight:500;color:#09090b;border-bottom:1px solid #f4f4f5;">${escapeHtml(resolvedReceiptEmail.value)}</td></tr>`
            : '';

        container = document.createElement('div');
        container.style.position = 'fixed';
        container.style.left = '-99999px';
        container.style.top = '0';
        container.style.width = '640px';
        container.style.background = '#ffffff';
        container.style.color = '#09090b';
        container.style.padding = '36px';
        container.style.fontFamily =
            '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';
        container.innerHTML = `
            <div style="border:1px solid #e4e4e7;border-radius:20px;overflow:hidden;">
                <div style="padding:24px 28px;border-bottom:1px solid #f4f4f5;display:flex;justify-content:space-between;align-items:flex-start;">
                    <div>
                        <p style="margin:0;font-size:11px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#71717a;">${escapeHtml(schoolName)}</p>
                        <h1 style="margin:6px 0 0;font-size:22px;font-weight:700;color:#09090b;">Payment Receipt</h1>
                        ${c.invoiceNumber ? `<p style="margin:4px 0 0;font-size:12px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;color:#71717a;">${escapeHtml(c.invoiceNumber)}</p>` : ''}
                    </div>
                    <span style="padding:5px 12px;border-radius:999px;background:#ecfdf5;border:1px solid #a7f3d0;color:#047857;font-size:11px;font-weight:700;letter-spacing:0.06em;">PAID</span>
                </div>
                <div style="padding:24px 28px;text-align:center;background:#fafafa;border-bottom:1px solid #f4f4f5;">
                    <p style="margin:0;font-size:12px;color:#71717a;">Amount Paid</p>
                    <p style="margin:6px 0 4px;font-size:34px;font-weight:700;color:#09090b;">${escapeHtml(c.amountLabel)}</p>
                    <p style="margin:0;font-size:12px;color:#52525b;">${escapeHtml(planLabel)}</p>
                </div>
                <div style="padding:20px 28px 28px;">
                    <table style="width:100%;border-collapse:separate;border-spacing:0;border:1px solid #e4e4e7;border-radius:14px;overflow:hidden;font-size:13px;">
                        <tr><td style="padding:10px 14px;color:#71717a;border-bottom:1px solid #f4f4f5;">Plan</td><td style="padding:10px 14px;text-align:right;font-weight:600;color:#09090b;border-bottom:1px solid #f4f4f5;">${escapeHtml(planLabel)}</td></tr>
                        <tr><td style="padding:10px 14px;color:#71717a;border-bottom:1px solid #f4f4f5;">Access</td><td style="padding:10px 14px;text-align:right;font-weight:500;color:#09090b;border-bottom:1px solid #f4f4f5;">${escapeHtml(accessLabel)}</td></tr>
                        <tr><td style="padding:10px 14px;color:#71717a;border-bottom:1px solid #f4f4f5;">Method</td><td style="padding:10px 14px;text-align:right;font-weight:500;color:#09090b;border-bottom:1px solid #f4f4f5;">${escapeHtml(c.provider)}</td></tr>
                        ${invoiceRow}
                        <tr><td style="padding:10px 14px;color:#71717a;border-bottom:1px solid #f4f4f5;">Reference</td><td style="padding:10px 14px;text-align:right;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;color:#09090b;border-bottom:1px solid #f4f4f5;">${escapeHtml(c.reference)}</td></tr>
                        ${emailRow}
                        <tr><td style="padding:10px 14px;color:#71717a;">Date</td><td style="padding:10px 14px;text-align:right;font-weight:500;color:#09090b;">${escapeHtml(formattedDate.value)}</td></tr>
                    </table>
                    <p style="margin:20px 0 0;font-size:11px;color:#71717a;text-align:center;">One-time payment &middot; No recurring charges &middot; Keep this receipt for your records.</p>
                </div>
            </div>
        `;
        document.body.appendChild(container);

        const safeName = (
            c.invoiceNumber ||
            c.reference ||
            'LSI-Receipt'
        ).replace(/[^a-zA-Z0-9_-]/g, '');
        const html2pdf = (await import('html2pdf.js')).default;
        await html2pdf()
            .set({
                margin: [0.4, 0.4, 0.4, 0.4],
                filename: `${safeName}.pdf`,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true, logging: false },
                jsPDF: {
                    unit: 'in',
                    format: 'letter',
                    orientation: 'portrait',
                },
            })
            .from(container)
            .save();
    } catch {
        // Ignore PDF generation failures gracefully.
    } finally {
        if (container && container.parentNode) {
            container.parentNode.removeChild(container);
        }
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
    ([isOpen]) => {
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
        class="payment-confirmation-dialog m-auto w-[min(calc(100vw-1.5rem),28rem)] overflow-hidden rounded-[28px] border border-border/70 bg-card p-0 text-foreground shadow-[0_24px_64px_-16px_rgb(0_0_0/0.28)]"
        aria-labelledby="payment-confirmation-title"
        @cancel.prevent="close"
        @click="handleBackdropClick"
        @close="close"
    >
        <div v-if="confirmation" class="relative p-6 sm:p-7">
            <button
                type="button"
                aria-label="Close payment confirmation"
                class="absolute top-4 right-4 inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted/80 hover:text-foreground focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                @click="close"
            >
                <X class="h-4.5 w-4.5" />
            </button>

            <div class="pt-2 text-center">
                <span
                    class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-500/12 text-emerald-600 ring-8 ring-emerald-500/6 dark:text-emerald-400"
                >
                    <Check class="h-7 w-7 stroke-[2.5]" />
                </span>

                <div class="mt-4 flex justify-center">
                    <span
                        class="inline-flex items-center gap-1 rounded-full border border-brand/30 bg-brand/10 px-2.5 py-0.5 text-[10px] font-bold tracking-[0.12em] text-brand uppercase"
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

            <dl
                class="mt-6 divide-y divide-border/60 rounded-2xl border border-border/70 bg-muted/35 text-xs sm:text-[13px]"
            >
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-muted-foreground">Plan</dt>
                    <dd class="font-semibold text-foreground">
                        {{ confirmation.planLabel || 'LSI Pro · Lifetime' }}
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-muted-foreground">Access</dt>
                    <dd class="font-medium text-foreground">
                        {{
                            confirmation.accessLabel ||
                            'All Modules & Certificates'
                        }}
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-muted-foreground">Amount</dt>
                    <dd class="font-semibold text-foreground tabular-nums">
                        {{ confirmation.amountLabel }}
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-muted-foreground">Method</dt>
                    <dd class="font-medium text-foreground">
                        {{ confirmation.provider }}
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-muted-foreground">Status</dt>
                    <dd>
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300"
                        >
                            <Check class="h-3 w-3" />
                            Paid
                        </span>
                    </dd>
                </div>
                <div
                    v-if="confirmation.invoiceNumber"
                    class="flex items-center justify-between gap-4 px-4 py-3"
                >
                    <dt class="text-muted-foreground">Invoice</dt>
                    <dd
                        class="font-mono text-[11px] font-medium text-foreground sm:text-xs"
                    >
                        {{ confirmation.invoiceNumber }}
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-muted-foreground">Reference</dt>
                    <dd class="flex min-w-0 items-center gap-1.5">
                        <span
                            class="max-w-[11rem] truncate font-mono text-[11px] font-medium text-foreground sm:text-xs"
                            :title="confirmation.reference"
                        >
                            {{ confirmation.reference }}
                        </span>
                        <button
                            type="button"
                            data-testid="payment-confirmation-copy-ref"
                            class="inline-flex h-7 shrink-0 cursor-pointer items-center gap-1 rounded-full border border-border/70 bg-background px-2 text-[10px] font-semibold text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                            :aria-label="
                                copiedReference
                                    ? 'Reference copied'
                                    : 'Copy reference'
                            "
                            @click="copyReference"
                        >
                            <Check
                                v-if="copiedReference"
                                class="h-3 w-3 text-emerald-600 dark:text-emerald-400"
                            />
                            <Copy v-else class="h-3 w-3" />
                            <span>{{
                                copiedReference ? 'Copied' : 'Copy'
                            }}</span>
                        </button>
                    </dd>
                </div>
                <div
                    v-if="formattedDate"
                    class="flex items-center justify-between gap-4 px-4 py-3"
                >
                    <dt class="text-muted-foreground">Date</dt>
                    <dd class="font-medium text-foreground tabular-nums">
                        {{ formattedDate }}
                    </dd>
                </div>
            </dl>

            <div class="mt-6 flex flex-col gap-2.5">
                <button
                    type="button"
                    data-testid="payment-confirmation-continue"
                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-2xl bg-brand px-4 text-sm font-semibold text-white transition-opacity hover:opacity-92 focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                    @click="close"
                >
                    {{
                        confirmation.badgeLabel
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
            </div>

            <p
                data-testid="payment-confirmation-email-footer"
                class="mt-3 flex flex-wrap items-center justify-center gap-1.5 text-center text-[11px] text-muted-foreground"
            >
                <ShieldCheck class="h-3.5 w-3.5 shrink-0 text-emerald-600" />
                <span>
                    {{
                        resolvedReceiptEmail
                            ? `Receipt sent to ${resolvedReceiptEmail}`
                            : 'Receipt sent to your email'
                    }}
                    &middot; One-time payment &middot; No recurring charges
                </span>
            </p>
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
    background: rgb(0 0 0 / 0.45);
    backdrop-filter: blur(12px);
}

@media (prefers-reduced-motion: no-preference) {
    .payment-confirmation-dialog[open] {
        animation: payment-sheet-in 240ms cubic-bezier(0.22, 1, 0.36, 1);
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
}
</style>
