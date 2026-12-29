<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Check, Copy, Download, Receipt, Sparkles } from 'lucide-vue-next';
import { ref } from 'vue';
import type { PaymentConfirmationData } from '@/components/courses/PaymentConfirmationModal.vue';
import PaymentConfirmationModal from '@/components/courses/PaymentConfirmationModal.vue';
import Heading from '@/components/Heading.vue';
import ProBadge from '@/components/ProBadge.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { downloadReceiptPdf } from '@/lib/receiptPdf';
import type { BreadcrumbItem } from '@/types';

interface BillingTransaction {
    id: number;
    invoiceNumber: string;
    type: string;
    typeLabel: string;
    description: string;
    amountLabel: string;
    provider: string;
    reference: string;
    status: string;
    paidAt: string | null;
    paidAtLabel: string;
    receiptEmail: string;
    courseName: string | null;
}

defineProps<{
    transactions: BillingTransaction[];
    accountPlan: {
        hasCourseAccess: boolean;
        courseAccessPriceLabel: string;
        paidAtLabel: string | null;
    };
}>();

const page = usePage();
const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Billing & receipts',
        href: '/settings/billing',
    },
];

const activeReceipt = ref<PaymentConfirmationData | null>(null);
const receiptOpen = ref(false);
const copiedId = ref<number | null>(null);
const downloadingId = ref<number | null>(null);

const openReceipt = (tx: BillingTransaction): void => {
    const isCert = tx.type === 'certificate_release';
    activeReceipt.value = {
        status: 'succeeded',
        badgeLabel: isCert ? 'CERTIFICATE RELEASED' : 'LSI PRO UNLOCKED',
        title: isCert ? 'Certificate Receipt' : 'Payment Receipt',
        planLabel: tx.description,
        accessLabel: isCert
            ? 'Clean PNG Download & QR Verification'
            : 'All Modules & Certificates',
        invoiceNumber: tx.invoiceNumber,
        reference: tx.reference,
        amountLabel: tx.amountLabel,
        paidAt: tx.paidAt ?? new Date().toISOString(),
        provider: tx.provider,
        receiptEmail: tx.receiptEmail,
        courseName: tx.courseName,
        message: 'Verified official payment receipt.',
    };
    receiptOpen.value = true;
};

const copyReference = async (tx: BillingTransaction): Promise<void> => {
    try {
        await navigator.clipboard.writeText(tx.reference);
        copiedId.value = tx.id;
        setTimeout(() => {
            if (copiedId.value === tx.id) {
                copiedId.value = null;
            }
        }, 1800);
    } catch {
        // Ignore clipboard errors in restricted browsers.
    }
};

const handleDownloadPdf = async (tx: BillingTransaction): Promise<void> => {
    if (downloadingId.value !== null) {
        return;
    }

    downloadingId.value = tx.id;
    try {
        const isCert = tx.type === 'certificate_release';
        const schoolName =
            (page?.props?.schoolBranding as { name?: string } | undefined)
                ?.name || 'LSI Engine';
        const customerName =
            (page?.props?.auth as { user?: { name?: string } } | undefined)
                ?.user?.name || null;

        await downloadReceiptPdf({
            schoolName,
            badgeLabel: isCert ? 'CERTIFICATE RELEASED' : 'LSI PRO UNLOCKED',
            planLabel: tx.description,
            accessLabel: isCert
                ? 'Clean PNG Download & QR Verification'
                : 'All Modules & Certificates',
            amountLabel: tx.amountLabel,
            provider: tx.provider,
            invoiceNumber: tx.invoiceNumber,
            reference: tx.reference,
            paidAtLabel: tx.paidAtLabel,
            customerName,
            receiptEmail: tx.receiptEmail,
            courseName: tx.courseName,
        });
    } finally {
        downloadingId.value = null;
    }
};
</script>

<template>
    <div class="w-full">
        <AppLayout :breadcrumbs="breadcrumbItems">
            <Head title="Billing & receipts" />

            <h1 class="sr-only">Billing &amp; receipts</h1>

            <SettingsLayout>
                <div class="space-y-6">
                    <Heading
                        variant="small"
                        title="Billing & receipts"
                        description="Review your active plan and download official PDF receipts."
                    />

                    <!-- Active Plan Banner -->
                    <div
                        class="flex flex-col gap-3 rounded-[24px] border p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5"
                        :class="
                            accountPlan.hasCourseAccess
                                ? 'border-blue-500/30 bg-blue-500/8 dark:border-sky-400/25 dark:bg-sky-500/10'
                                : 'border-border/80 bg-card dark:border-white/[0.08] dark:bg-[#111113]'
                        "
                        data-testid="billing-plan-banner"
                    >
                        <div class="flex items-start gap-3">
                            <span
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                                :class="
                                    accountPlan.hasCourseAccess
                                        ? 'bg-blue-500/12 dark:bg-sky-500/15'
                                        : 'bg-brand/15 text-brand'
                                "
                            >
                                <ProBadge
                                    v-if="accountPlan.hasCourseAccess"
                                    crest-only
                                    size="md"
                                />
                                <Sparkles v-else class="h-4.5 w-4.5" />
                            </span>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <p
                                        class="text-sm font-semibold"
                                        :class="
                                            accountPlan.hasCourseAccess
                                                ? 'text-blue-600 dark:text-sky-300'
                                                : 'text-foreground'
                                        "
                                    >
                                        {{
                                            accountPlan.hasCourseAccess
                                                ? 'LSI Pro · Lifetime Active'
                                                : 'Free Tier'
                                        }}
                                    </p>
                                    <ProBadge
                                        v-if="accountPlan.hasCourseAccess"
                                        size="xs"
                                        data-testid="billing-pro-badge"
                                    />
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    <template
                                        v-if="accountPlan.hasCourseAccess"
                                    >
                                        All course modules and verified
                                        certificates are unlocked
                                        <span v-if="accountPlan.paidAtLabel">
                                            since {{ accountPlan.paidAtLabel }}
                                        </span>
                                        .
                                    </template>
                                    <template v-else>
                                        Upgrade once for
                                        {{ accountPlan.courseAccessPriceLabel }}
                                        to unlock every module and certificate.
                                    </template>
                                </p>
                            </div>
                        </div>

                        <Link
                            v-if="!accountPlan.hasCourseAccess"
                            href="/dashboard"
                            class="inline-flex shrink-0 items-center justify-center rounded-xl bg-foreground px-4 py-2 text-xs font-semibold text-background transition-opacity hover:opacity-90"
                        >
                            View Upgrade
                        </Link>
                    </div>

                    <!-- Receipts Ledger -->
                    <div v-if="transactions.length > 0" class="space-y-3">
                        <article
                            v-for="tx in transactions"
                            :key="tx.id"
                            data-testid="billing-receipt-row"
                            class="rounded-[24px] border border-border/80 bg-card p-4 shadow-xs sm:p-5 dark:border-white/[0.08] dark:bg-[#111113]"
                        >
                            <div
                                class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                            >
                                <div class="min-w-0 space-y-1">
                                    <div
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <span
                                            class="font-mono text-xs font-semibold text-foreground"
                                        >
                                            {{ tx.invoiceNumber }}
                                        </span>
                                        <span
                                            class="inline-flex items-center rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 capitalize dark:text-emerald-300"
                                        >
                                            {{ tx.status }}
                                        </span>
                                    </div>
                                    <p
                                        class="text-sm font-medium text-foreground"
                                    >
                                        {{ tx.description }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ tx.paidAtLabel }} &middot;
                                        {{ tx.provider }}
                                    </p>
                                    <p
                                        class="truncate font-mono text-[11px] text-muted-foreground"
                                        :title="tx.reference"
                                    >
                                        Ref: {{ tx.reference }}
                                    </p>
                                </div>

                                <div
                                    class="flex flex-col items-start gap-2 sm:items-end"
                                >
                                    <span
                                        class="text-lg font-bold tracking-tight text-foreground tabular-nums"
                                    >
                                        {{ tx.amountLabel }}
                                    </span>
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            type="button"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border/80 bg-background px-2.5 py-1.5 text-[11px] font-medium text-foreground transition-colors hover:bg-muted"
                                            @click="copyReference(tx)"
                                        >
                                            <Check
                                                v-if="copiedId === tx.id"
                                                class="h-3 w-3 text-emerald-600"
                                            />
                                            <Copy v-else class="h-3 w-3" />
                                            {{
                                                copiedId === tx.id
                                                    ? 'Copied'
                                                    : 'Copy Ref'
                                            }}
                                        </button>
                                        <button
                                            type="button"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border/80 bg-background px-2.5 py-1.5 text-[11px] font-medium text-foreground transition-colors hover:bg-muted"
                                            @click="openReceipt(tx)"
                                        >
                                            <Receipt class="h-3 w-3" />
                                            View
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="downloadingId === tx.id"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-foreground px-2.5 py-1.5 text-[11px] font-semibold text-background transition-opacity hover:opacity-90 disabled:opacity-60"
                                            @click="handleDownloadPdf(tx)"
                                        >
                                            <Download class="h-3 w-3" />
                                            PDF
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </article>
                    </div>

                    <div
                        v-else
                        data-testid="billing-empty-state"
                        class="flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-border/80 px-6 py-10 text-center"
                    >
                        <Receipt class="h-7 w-7 text-muted-foreground/60" />
                        <p class="text-sm font-semibold text-foreground">
                            No receipts yet
                        </p>
                        <p class="max-w-xs text-xs text-muted-foreground">
                            Your LSI Pro unlocks, voucher redemptions, and
                            certificate release receipts will appear here.
                        </p>
                    </div>
                </div>
            </SettingsLayout>

            <PaymentConfirmationModal
                :open="receiptOpen"
                :confirmation="activeReceipt"
                @close="receiptOpen = false"
            />
        </AppLayout>
    </div>
</template>
