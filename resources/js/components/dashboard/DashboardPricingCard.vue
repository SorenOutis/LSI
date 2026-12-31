<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Award,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Lock,
    ReceiptText,
    Sparkles,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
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
        sectionName?: string | null;
    }>(),
    {
        compact: false,
        sectionName: null,
    },
);

const emit = defineEmits<{
    'open-paywall': [];
    'view-receipt': [];
}>();

const page = usePage();
const activeSlide = ref<0 | 1>(0);

const authUser = computed(() => {
    const raw = (
        page?.props?.auth as
            | {
                  user?: {
                      name?: string;
                      public_id?: string;
                      created_at?: string;
                  };
              }
            | undefined
    )?.user;

    return {
        name: raw?.name?.trim() || 'LSI LEARNER',
        publicId: raw?.public_id?.trim() || '',
        createdAt: raw?.created_at || null,
    };
});

const maskedMemberNumber = computed(() => {
    const clean = authUser.value.publicId
        .replace(/[^a-zA-Z0-9]/g, '')
        .toUpperCase();
    const tail = clean.length >= 4 ? clean.slice(-4) : '0001';

    return `LSI •••• ${tail}`;
});

const cardHolderName = computed(() =>
    authUser.value.name.slice(0, 26).toUpperCase(),
);

const memberSinceLabel = computed(() => {
    const raw = props.pricing.latestReceipt?.paidAt || authUser.value.createdAt;
    if (!raw) {
        return props.pricing.hasPaidCourseAccess ? 'LIFETIME' : 'ONE-TIME';
    }

    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) {
        return props.pricing.hasPaidCourseAccess ? 'LIFETIME' : 'ONE-TIME';
    }

    return parsed
        .toLocaleDateString('en-US', { month: 'short', year: 'numeric' })
        .toUpperCase();
});

const cycleSlide = (direction: -1 | 1): void => {
    activeSlide.value = activeSlide.value === 0 ? 1 : 0;
    void direction;
};
</script>

<template>
    <section
        data-testid="dashboard-pricing-card"
        class="surface-card relative flex w-full min-w-0 flex-col justify-between overflow-hidden rounded-[24px] border bg-card shadow-sm dark:bg-[#111113]"
        :class="[
            props.compact ? 'gap-3.5 p-4' : 'gap-4 p-4 sm:p-5',
            props.pricing.hasPaidCourseAccess
                ? 'border-sky-500/25 dark:border-sky-400/25'
                : 'border-border/80 dark:border-white/[0.08]',
        ]"
        aria-label="LSI Pro and certificate pricing"
    >
        <!-- Header row -->
        <div class="flex min-w-0 items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-2">
                <span
                    class="shrink-0 text-[12px] font-semibold tracking-tight text-muted-foreground"
                >
                    {{
                        props.pricing.hasPaidCourseAccess
                            ? 'Member Pass'
                            : 'LSI Pro Pass'
                    }}
                </span>
                <span
                    v-if="props.pricing.isSectionStudent && props.sectionName"
                    data-testid="dashboard-card-section-badge"
                    class="max-w-[140px] truncate rounded-full border border-border/70 bg-muted/50 px-2 py-0.5 text-[10px] font-semibold text-foreground dark:border-white/10 dark:bg-white/[0.06]"
                    :title="`Section · ${props.sectionName}`"
                >
                    {{ props.sectionName }}
                </span>
            </div>
            <ProBadge
                v-if="props.pricing.hasPaidCourseAccess"
                size="sm"
                label="LSI Pro · Lifetime Active"
                data-testid="dashboard-card-pro-badge"
            />
            <span
                v-else
                class="inline-flex items-center gap-1 rounded-full bg-brand/12 px-2.5 py-0.5 text-[10.5px] font-semibold tracking-[0.04em] text-brand uppercase"
            >
                <Sparkles class="h-3 w-3" />
                One-time
            </span>
        </div>

        <!-- Stacked brushed-metal card centerpiece -->
        <div
            class="relative mx-auto w-full"
            :class="props.compact ? 'max-w-[270px] py-1' : 'max-w-[290px] py-2'"
        >
            <!-- Back peeking card (adds stacked depth like Image 1) -->
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-y-3 right-0 left-5 translate-x-2.5 rotate-[2.5deg] rounded-[20px] border transition-transform duration-300 motion-reduce:transition-none"
                :class="
                    props.pricing.hasPaidCourseAccess
                        ? 'border-sky-300/35 bg-gradient-to-br from-sky-200 via-sky-300/80 to-indigo-300/80 dark:border-sky-300/20 dark:from-sky-400/35 dark:via-indigo-400/30 dark:to-violet-500/30'
                        : 'border-zinc-500/25 bg-gradient-to-br from-zinc-800 via-zinc-900 to-zinc-950 opacity-85 dark:border-white/10 dark:from-zinc-700/60 dark:via-zinc-800/70 dark:to-zinc-950/90'
                "
            />

            <!-- Slide 0: Brushed-titanium Metallic Card -->
            <div
                v-if="props.pricing.hasPaidCourseAccess || activeSlide === 0"
                data-testid="dashboard-metal-card"
                class="lsi-metal-card relative z-10 flex min-h-[156px] w-full flex-col justify-between overflow-hidden rounded-[20px] border border-white/60 p-4 text-zinc-900 shadow-[0_14px_30px_rgba(0,0,0,0.22)] transition-transform duration-300 hover:-translate-y-0.5 motion-reduce:transform-none motion-reduce:transition-none sm:p-5 dark:border-white/30"
                :class="[
                    props.compact ? 'aspect-[1.68/1]' : 'aspect-[1.58/1]',
                    {
                        'lsi-metal-card--locked cursor-pointer':
                            !props.pricing.hasPaidCourseAccess,
                    },
                ]"
                @click="
                    !props.pricing.hasPaidCourseAccess && emit('open-paywall')
                "
            >
                <!-- Brushed sheen sweep (reduced-motion safe, no fill-mode: both) -->
                <span
                    v-if="props.pricing.hasPaidCourseAccess"
                    class="lsi-metal-sheen"
                    aria-hidden="true"
                />

                <!-- Subtle frosted lock overlay when not yet unlocked -->
                <div
                    v-if="!props.pricing.hasPaidCourseAccess"
                    class="pointer-events-none absolute inset-0 z-20 flex items-center justify-center bg-white/30 backdrop-blur-[1.5px] dark:bg-zinc-950/30"
                >
                    <span
                        data-testid="dashboard-card-locked-badge"
                        class="inline-flex items-center gap-1.5 rounded-full border border-zinc-900/15 bg-zinc-900/85 px-3 py-1 text-[11px] font-semibold text-white shadow-sm backdrop-blur-md"
                    >
                        <Lock class="h-3.5 w-3.5" />
                        Not yet unlocked
                    </span>
                </div>

                <!-- Top row: Wordmark + EMV Chip -->
                <div class="relative z-10 flex items-center justify-between">
                    <div class="flex items-center gap-1.5">
                        <span
                            class="text-[15px] font-black tracking-[0.06em] text-zinc-900"
                        >
                            LSI
                        </span>
                        <span
                            class="rounded-full bg-zinc-900 px-2 py-0.5 text-[9.5px] font-bold tracking-[0.08em] text-white uppercase"
                        >
                            {{
                                props.pricing.hasPaidCourseAccess
                                    ? 'PRO'
                                    : 'PRO PASS'
                            }}
                        </span>
                    </div>

                    <!-- Minimal metallic EMV chip -->
                    <svg
                        viewBox="0 0 36 26"
                        class="h-6 w-8"
                        :class="
                            props.pricing.hasPaidCourseAccess
                                ? 'opacity-80'
                                : 'opacity-40'
                        "
                        fill="none"
                        aria-hidden="true"
                    >
                        <rect
                            x="1"
                            y="1"
                            width="34"
                            height="24"
                            rx="5"
                            stroke="rgba(24,24,27,0.5)"
                            stroke-width="1.5"
                            fill="rgba(255,255,255,0.35)"
                        />
                        <path
                            d="M1 10H35M1 16H35M12 1V25M24 1V25"
                            stroke="rgba(24,24,27,0.35)"
                            stroke-width="1.2"
                        />
                    </svg>
                </div>

                <!-- Middle: Member ID + Holder -->
                <div class="relative z-10 space-y-1">
                    <p
                        class="font-mono text-[13px] font-semibold tracking-[0.14em] text-zinc-800 sm:text-[14px]"
                        :class="{
                            'opacity-65 blur-[2px] select-none':
                                !props.pricing.hasPaidCourseAccess,
                        }"
                    >
                        {{ maskedMemberNumber }}
                    </p>
                    <p
                        class="truncate text-[11px] font-bold tracking-[0.08em] text-zinc-900/90 uppercase"
                    >
                        {{ cardHolderName }}
                    </p>
                </div>

                <!-- Bottom: Status / Since -->
                <div
                    class="relative z-10 flex items-end justify-between text-[9.5px] tracking-[0.08em] text-zinc-700 uppercase"
                >
                    <div>
                        <p class="font-medium opacity-75">
                            {{
                                props.pricing.hasPaidCourseAccess
                                    ? 'Active Since'
                                    : 'Plan Type'
                            }}
                        </p>
                        <p class="mt-0.5 text-[11px] font-bold text-zinc-900">
                            {{
                                props.pricing.hasPaidCourseAccess
                                    ? memberSinceLabel
                                    : 'LIFETIME'
                            }}
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="font-medium opacity-75">Status</p>
                        <p class="mt-0.5 text-[11px] font-bold text-zinc-900">
                            {{
                                props.pricing.hasPaidCourseAccess
                                    ? 'UNLOCKED'
                                    : 'LOCKED'
                            }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Slide 1: Enhanced obsidian card-back perks preview (for free learners only) -->
            <div
                v-else
                data-testid="dashboard-perks-card"
                class="lsi-perks-card relative z-10 flex w-full cursor-pointer flex-col overflow-hidden rounded-[20px] border border-white/12 text-white shadow-[0_14px_30px_rgba(0,0,0,0.34)] transition-transform duration-300 hover:-translate-y-0.5 motion-reduce:transform-none motion-reduce:transition-none"
                :class="props.compact ? 'aspect-[1.68/1]' : 'aspect-[1.58/1]'"
                @click="emit('open-paywall')"
            >
                <!-- Authentic card-back magnetic stripe -->
                <div
                    class="h-4 w-full shrink-0 border-b border-white/[0.06] bg-black/70"
                    aria-hidden="true"
                />

                <div
                    class="flex flex-1 flex-col justify-between px-4 pt-2.5 pb-3 sm:px-5 sm:pb-3.5"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            class="text-[10.5px] font-bold tracking-[0.08em] text-amber-300 uppercase"
                        >
                            What's Included
                        </span>
                        <span
                            class="inline-flex items-center gap-1 rounded-full border border-white/12 bg-white/[0.07] px-2 py-0.5 text-[9.5px] font-semibold tracking-[0.04em] text-zinc-200"
                        >
                            <Lock class="h-2.5 w-2.5" />
                            Locked
                        </span>
                    </div>

                    <ul class="grid grid-cols-2 gap-1.5">
                        <li
                            class="flex items-center gap-1.5 rounded-lg border border-white/[0.08] bg-white/[0.05] px-2 py-1.5 text-[10px] leading-tight font-medium text-zinc-100"
                        >
                            <CheckCircle2
                                class="h-3 w-3 shrink-0 text-emerald-400"
                            />
                            <span class="truncate">All Modules 2+</span>
                        </li>
                        <li
                            class="flex items-center gap-1.5 rounded-lg border border-white/[0.08] bg-white/[0.05] px-2 py-1.5 text-[10px] leading-tight font-medium text-zinc-100"
                        >
                            <CheckCircle2
                                class="h-3 w-3 shrink-0 text-emerald-400"
                            />
                            <span class="truncate">Future courses</span>
                        </li>
                        <li
                            class="flex items-center gap-1.5 rounded-lg border border-white/[0.08] bg-white/[0.05] px-2 py-1.5 text-[10px] leading-tight font-medium text-zinc-100"
                        >
                            <CheckCircle2
                                class="h-3 w-3 shrink-0 text-emerald-400"
                            />
                            <span class="truncate">PRO badge</span>
                        </li>
                        <li
                            class="flex items-center gap-1.5 rounded-lg border border-white/[0.08] bg-white/[0.05] px-2 py-1.5 text-[10px] leading-tight font-medium text-zinc-100"
                        >
                            <CheckCircle2
                                class="h-3 w-3 shrink-0 text-emerald-400"
                            />
                            <span class="truncate">Verified certs</span>
                        </li>
                    </ul>

                    <div class="flex items-center justify-between gap-2">
                        <p
                            class="text-[9.5px] font-medium tracking-[0.08em] text-zinc-400 uppercase"
                        >
                            No recurring fees
                        </p>
                        <span
                            class="inline-flex items-center gap-0.5 text-[9.5px] font-bold tracking-[0.08em] text-amber-300 uppercase"
                        >
                            Unlock
                            <ArrowRight class="h-2.5 w-2.5" />
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Readout & carousel switcher (matches Image 1 "Card balance" row) -->
        <div
            v-if="!props.pricing.hasPaidCourseAccess"
            class="flex items-center justify-between gap-3"
        >
            <div class="min-w-0">
                <p class="text-[11px] font-medium text-muted-foreground">
                    Lifetime access
                </p>
                <div class="flex items-baseline gap-1.5">
                    <span
                        data-testid="dashboard-course-access-price"
                        class="text-[22px] font-bold tracking-tight text-foreground tabular-nums sm:text-[25px]"
                    >
                        {{ props.pricing.courseAccessPriceLabel }}
                    </span>
                    <span
                        class="text-[11.5px] font-medium text-muted-foreground"
                    >
                        / lifetime
                    </span>
                </div>
            </div>

            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    aria-label="Previous card view"
                    data-testid="dashboard-card-prev"
                    class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full border border-border/70 bg-background/70 text-muted-foreground transition hover:bg-muted hover:text-foreground dark:border-white/10 dark:bg-white/[0.04]"
                    @click="cycleSlide(-1)"
                >
                    <ChevronLeft class="h-4 w-4" />
                </button>
                <button
                    type="button"
                    aria-label="Next card view"
                    data-testid="dashboard-card-next"
                    class="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full border border-border/70 bg-background/70 text-muted-foreground transition hover:bg-muted hover:text-foreground dark:border-white/10 dark:bg-white/[0.04]"
                    @click="cycleSlide(1)"
                >
                    <ChevronRight class="h-4 w-4" />
                </button>
            </div>
        </div>

        <!-- Pagination dots for locked card -->
        <div
            v-if="!props.pricing.hasPaidCourseAccess"
            class="-mt-2 flex items-center gap-1.5"
            aria-hidden="true"
        >
            <span
                class="h-1.5 rounded-full transition-all duration-200"
                :class="
                    activeSlide === 0
                        ? 'w-5 bg-foreground'
                        : 'w-1.5 bg-muted-foreground/30'
                "
            />
            <span
                class="h-1.5 rounded-full transition-all duration-200"
                :class="
                    activeSlide === 1
                        ? 'w-5 bg-foreground'
                        : 'w-1.5 bg-muted-foreground/30'
                "
            />
        </div>

        <!-- Unlocked state copy + actions -->
        <div
            v-if="props.pricing.hasPaidCourseAccess"
            class="flex flex-col gap-3"
        >
            <div class="space-y-0.5">
                <h3
                    class="text-[15.5px] font-semibold tracking-tight text-foreground"
                >
                    Full access unlocked
                </h3>
                <p class="text-[12.5px] leading-relaxed text-muted-foreground">
                    All course modules and verified certificate downloads are
                    included on your account.
                </p>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row">
                <button
                    v-if="props.pricing.latestReceipt"
                    type="button"
                    data-testid="dashboard-view-receipt-cta"
                    class="inline-flex min-h-11 flex-1 cursor-pointer items-center justify-center gap-2 rounded-full border border-border/80 bg-card px-4 text-[13px] font-semibold text-foreground transition-colors hover:bg-muted/70 dark:border-white/12 dark:bg-white/[0.05] dark:hover:bg-white/10"
                    @click="emit('view-receipt')"
                >
                    <ReceiptText class="h-4 w-4" />
                    View Receipt
                </button>
                <Link
                    href="/study/certificates"
                    class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-full bg-foreground px-4 text-[13px] font-semibold text-background transition-opacity hover:opacity-90"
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

        <!-- Locked state actions -->
        <div v-else class="flex flex-col gap-2.5">
            <button
                type="button"
                data-testid="dashboard-unlock-pro-cta"
                class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-foreground px-4 text-[13.5px] font-semibold text-background shadow-sm transition-all hover:opacity-90 focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                @click="emit('open-paywall')"
            >
                <Sparkles class="h-4 w-4" />
                Unlock Lifetime Access
            </button>

            <Link
                href="/study/certificates"
                class="flex min-h-11 items-center justify-between gap-3 rounded-2xl border border-border/70 bg-muted/35 px-3.5 py-2.5 text-xs transition-colors hover:bg-muted/60 dark:border-white/[0.08] dark:bg-white/[0.03]"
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

<style scoped>
.lsi-metal-card {
    background:
        radial-gradient(
            120% 90% at 15% 10%,
            rgba(255, 255, 255, 0.96) 0%,
            rgba(218, 220, 226, 0.92) 38%,
            rgba(166, 170, 178, 0.9) 70%,
            rgba(228, 230, 235, 0.95) 100%
        ),
        linear-gradient(135deg, #f4f4f5 0%, #b4b8c0 48%, #f0f1f3 100%);
}

.lsi-metal-card--locked {
    filter: saturate(0.25) brightness(0.96);
    border-style: dashed;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
}

.lsi-perks-card {
    background:
        radial-gradient(
            120% 90% at 18% 0%,
            rgba(255, 255, 255, 0.12) 0%,
            rgba(24, 24, 27, 0.96) 46%,
            rgba(9, 9, 11, 1) 100%
        ),
        linear-gradient(145deg, #27272a 0%, #09090b 65%, #18181b 100%);
}

.lsi-metal-sheen {
    position: absolute;
    inset: -30% -60%;
    pointer-events: none;
    background: linear-gradient(
        110deg,
        transparent 35%,
        rgba(255, 255, 255, 0.52) 50%,
        transparent 65%
    );
    transform: translateX(-40%) skewX(-18deg);
    opacity: 0;
}

@media (prefers-reduced-motion: no-preference) {
    .lsi-metal-card--locked {
        filter: saturate(0.25) brightness(0.96);
        border-style: dashed;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
    }

    .lsi-metal-sheen {
        animation: lsi-card-sheen 6s cubic-bezier(0.4, 0, 0.2, 1) 1.2s infinite;
    }

    @keyframes lsi-card-sheen {
        0% {
            opacity: 0;
            transform: translateX(-42%) skewX(-18deg);
        }
        10% {
            opacity: 1;
        }
        30% {
            opacity: 0.7;
            transform: translateX(42%) skewX(-18deg);
        }
        34%,
        100% {
            opacity: 0;
            transform: translateX(42%) skewX(-18deg);
        }
    }
}
</style>
