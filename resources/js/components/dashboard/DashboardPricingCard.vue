<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    Award,
    ReceiptText,
    Sparkles,
} from 'lucide-vue-next';
import type { PaymentConfirmationData } from '@/components/courses/PaymentConfirmationModal.vue';
import ProBadge from '@/components/ProBadge.vue';

export interface DashboardPricingData {
    hasPaidCourseAccess: boolean;
    isSectionStudent: boolean;
    courseAccessPricePhp: number;
    courseAccessPriceLabel: string;
    certificateReleasePricePhp: number;
    certificateReleasePriceLabel: string;
    sectionCertificatePaymentRequired: boolean;
    checkoutUrl: string;
    joinSectionUrl: string;
    stripeEnabled: boolean;
    latestReceipt?: PaymentConfirmationData | null;
}

const props = withDefaults(
    defineProps<{
        pricing: DashboardPricingData;
        compact?: boolean;
    }>(),
    {
        compact: false,
    },
);

const emit = defineEmits<{
    'open-paywall': [];
    'view-receipt': [];
}>();
</script>

<template>
    <section
        data-testid="dashboard-pricing-card"
        class="surface-card relative w-full min-w-0 overflow-hidden border bg-card shadow-sm dark:bg-[#111111]"
        :class="[
            props.compact ? 'p-4' : 'p-4 sm:p-5',
            props.pricing.hasPaidCourseAccess
                ? 'border-blue-500/25 dark:border-sky-400/25'
                : 'border-border/80 dark:border-white/[0.11]',
        ]"
        aria-label="LSI Pro and certificate pricing"
    >
        <div
            v-if="props.pricing.hasPaidCourseAccess"
            class="flex flex-col gap-3"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0 space-y-1.5">
                    <ProBadge
                        size="sm"
                        label="LSI Pro · Lifetime Active"
                        data-testid="dashboard-card-pro-badge"
                    />
                    <h3
                        class="text-[16px] font-semibold tracking-tight text-blue-600 dark:text-sky-300"
                    >
                        Full access unlocked
                    </h3>
                    <p
                        class="text-[12.5px] leading-relaxed text-muted-foreground"
                    >
                        All course modules and verified certificate downloads
                        are included on your account.
                    </p>
                </div>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row">
                <button
                    v-if="props.pricing.latestReceipt"
                    type="button"
                    data-testid="dashboard-view-receipt-cta"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-2 rounded-2xl border border-border/80 bg-card px-4 text-[13px] font-semibold text-foreground transition-colors hover:bg-muted/70"
                    @click="emit('view-receipt')"
                >
                    <ReceiptText class="h-4 w-4" />
                    View Receipt
                </button>
                <Link
                    href="/study/certificates"
                    class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-2xl border border-border/80 bg-muted/40 px-4 text-[13px] font-semibold text-foreground transition-colors hover:bg-muted"
                >
                    <Award class="h-4 w-4" />
                    View Certificates
                    <ArrowRight class="h-3.5 w-3.5" />
                </Link>
            </div>

            <p
                v-if="!props.pricing.isSectionStudent"
                class="text-center text-[11.5px] text-muted-foreground"
            >
                Have a class code?
                <Link
                    href="/settings/profile"
                    data-testid="dashboard-pro-join-section"
                    class="font-medium text-blue-600 underline decoration-blue-500/40 underline-offset-2 transition-colors hover:text-blue-700 dark:text-sky-400 dark:decoration-sky-400/40 dark:hover:text-sky-300"
                >
                    Join a class section
                </Link>
            </p>
        </div>

        <div v-else class="flex flex-col gap-4">
            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-brand/12 px-2.5 py-0.5 text-[11px] font-semibold tracking-[0.04em] text-brand uppercase"
                    >
                        <Sparkles class="h-3 w-3" />
                        LSI Pro &middot; Lifetime
                    </span>
                    <span class="text-[11px] font-medium text-muted-foreground">
                        One-time payment
                    </span>
                </div>

                <div class="flex items-baseline gap-1.5 pt-0.5">
                    <span
                        data-testid="dashboard-course-access-price"
                        class="text-2xl font-bold tracking-tight text-foreground tabular-nums sm:text-[26px]"
                    >
                        {{ props.pricing.courseAccessPriceLabel }}
                    </span>
                    <span class="text-xs font-medium text-muted-foreground">
                        / lifetime
                    </span>
                </div>

                <p class="text-[12.5px] leading-relaxed text-muted-foreground">
                    Unlock every course module, earn the PRO badge, and download
                    verified certificates with no recurring fees.
                </p>
            </div>

            <ul class="space-y-1.5 text-[12px] text-muted-foreground">
                <li class="flex items-center gap-2">
                    <CheckCircle2
                        class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400"
                    />
                    <span>All Modules 2+ across every course</span>
                </li>
                <li class="flex items-center gap-2">
                    <CheckCircle2
                        class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400"
                    />
                    <span>PRO badge on leaderboards &amp; profile</span>
                </li>
                <li class="flex items-center gap-2">
                    <CheckCircle2
                        class="h-3.5 w-3.5 shrink-0 text-emerald-600 dark:text-emerald-400"
                    />
                    <span>Clean verified certificate downloads included</span>
                </li>
            </ul>

            <button
                type="button"
                data-testid="dashboard-unlock-pro-cta"
                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-brand px-4 text-[13.5px] font-semibold text-white shadow-sm transition-opacity hover:opacity-92 focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                @click="emit('open-paywall')"
            >
                <Sparkles class="h-4 w-4" />
                Unlock Lifetime Access
            </button>

            <Link
                href="/study/certificates"
                class="flex min-h-11 items-center justify-between gap-3 rounded-2xl border border-border/70 bg-muted/35 px-3.5 py-2.5 text-xs transition-colors hover:bg-muted/60"
            >
                <span
                    class="flex min-w-0 items-center gap-2 font-medium text-foreground"
                >
                    <Award class="h-4 w-4 shrink-0 text-muted-foreground" />
                    <span class="truncate">Verified Certificate Release</span>
                </span>
                <span
                    data-testid="dashboard-certificate-price"
                    class="shrink-0 font-semibold tabular-nums"
                    :class="
                        props.pricing.sectionCertificatePaymentRequired
                            ? 'text-foreground'
                            : 'text-emerald-600 dark:text-emerald-400'
                    "
                >
                    {{
                        props.pricing.sectionCertificatePaymentRequired
                            ? props.pricing.certificateReleasePriceLabel
                            : 'Included free'
                    }}
                </span>
            </Link>
        </div>
    </section>
</template>
