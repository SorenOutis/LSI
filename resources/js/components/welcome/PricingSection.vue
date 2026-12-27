<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Building2, Sparkles, UserRound } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import RevealGroup from '@/components/welcome/RevealGroup.vue';

export interface WelcomePricingData {
    courseAccessPricePhp: number;
    courseAccessPriceLabel: string;
    certificateReleasePricePhp: number;
    certificateReleasePriceLabel: string;
    sectionCertificatePaymentRequired: boolean;
    workspaceSeatMonthlyPricePhp: number;
    workspaceSeatMonthlyPriceLabel: string;
    workspaceSeatSemesterPricePhp: number;
    workspaceSeatSemesterPriceLabel: string;
    workspaceSeatSemesterSavingsPercent: number;
    workspaceTrialDays?: number;
}

const DEFAULT_PRICING: WelcomePricingData = {
    courseAccessPricePhp: 499,
    courseAccessPriceLabel: '₱499',
    certificateReleasePricePhp: 199,
    certificateReleasePriceLabel: '₱199',
    sectionCertificatePaymentRequired: true,
    workspaceSeatMonthlyPricePhp: 49,
    workspaceSeatMonthlyPriceLabel: '₱49',
    workspaceSeatSemesterPricePhp: 199,
    workspaceSeatSemesterPriceLabel: '₱199',
    workspaceSeatSemesterSavingsPercent: 19,
};

const props = withDefaults(
    defineProps<{
        auth?: { user?: any };
        dashboard: () => string;
        register: () => string;
        pricing?: WelcomePricingData | null;
        isCoarsePointer?: boolean;
        prefersReducedMotion?: boolean;
    }>(),
    {
        auth: undefined,
        pricing: null,
        isCoarsePointer: false,
        prefersReducedMotion: false,
    },
);

const billingCycle = ref<'monthly' | 'semester'>('semester');

const resolvedPricing = computed<WelcomePricingData>(
    () => props.pricing ?? DEFAULT_PRICING,
);

const savingsPercent = computed(
    () => resolvedPricing.value.workspaceSeatSemesterSavingsPercent,
);

const certificateCaption = computed(() =>
    resolvedPricing.value.sectionCertificatePaymentRequired
        ? `Section certificate release: ${resolvedPricing.value.certificateReleasePriceLabel} per certificate (included free with LSI Pro).`
        : 'Section certificate release: Included free for all verified learners.',
);

const tiers = computed(() => {
    const p = resolvedPricing.value;
    const isSemester = billingCycle.value === 'semester';

    return [
        {
            key: 'starter',
            name: 'Starter',
            audience: 'For self-study & class sections',
            price: 'Free',
            priceSuffix: null as string | null,
            priceNote: null as string | null,
            description:
                'Begin with Module 1 previews, daily progress tracking, and class section enrollment.',
            icon: UserRound,
            features: [
                'Module 1 preview across courses',
                'Daily XP & streak tracking',
                'Join any class section by code',
                p.sectionCertificatePaymentRequired
                    ? `Certificate release: ${p.certificateReleasePriceLabel}`
                    : 'Verified certificates included free',
            ],
            featured: false,
            ctaKind: 'account' as const,
            ctaLabelGuest: 'Create free account',
            ctaLabelAuth: 'Open dashboard',
        },
        {
            key: 'pro',
            name: 'LSI Pro',
            audience: 'For individual learners',
            price: p.courseAccessPriceLabel,
            priceSuffix: 'one-time · lifetime',
            priceNote: null as string | null,
            description:
                'One-time payment that unlocks every course module and clean certificate downloads forever.',
            icon: Sparkles,
            features: [
                'All Modules 2+ across every course',
                'PRO badge on leaderboards & profile',
                'Clean verified certificate downloads included',
                'No recurring fees',
            ],
            featured: true,
            ctaKind: 'account' as const,
            ctaLabelGuest: 'Get Lifetime Pro',
            ctaLabelAuth: 'Open dashboard',
        },
        {
            key: 'workspace',
            name: 'School Workspace',
            audience: 'For classrooms & schools',
            price: isSemester
                ? p.workspaceSeatSemesterPriceLabel
                : p.workspaceSeatMonthlyPriceLabel,
            priceSuffix: isSemester ? '/ seat / sem' : '/ seat / mo',
            priceNote: `Monthly: ${p.workspaceSeatMonthlyPriceLabel}/seat · Semester: ${p.workspaceSeatSemesterPriceLabel}/seat`,
            description:
                'A tenant-isolated workspace with AI grading assistance and live per-seat billing.',
            icon: Building2,
            features: [
                'Tenant-isolated school workspace',
                'AI-assisted grading & Echo copilot',
                'Live per-seat billing on admin dashboard',
                'Custom branding & priority support',
            ],
            featured: false,
            ctaKind: 'educator' as const,
            ctaLabelGuest: `Start ${p.workspaceTrialDays ?? 14}-day free trial`,
            ctaLabelAuth: 'Launch a workspace',
        },
    ];
});
</script>

<template>
    <section
        id="pricing"
        class="welcome-pricing scroll-mt-32 border-b border-border/70 py-20 sm:py-28"
        aria-labelledby="pricing-heading"
    >
        <RevealGroup class="mx-auto max-w-3xl px-4 text-center">
            <span
                class="rv inline-flex items-center gap-3 font-mono text-xs font-medium tracking-widest text-muted-foreground uppercase"
                :style="{ '--rv-i': 0 }"
            >
                <span class="text-brand">06</span>
                <span class="h-px w-8 bg-border" aria-hidden="true"></span>
                Pricing
            </span>
            <h2
                id="pricing-heading"
                class="rv mt-4 font-sans text-3xl font-semibold tracking-tight text-foreground sm:text-4xl lg:text-5xl"
                :style="{ '--rv-i': 1 }"
            >
                Start small. Grow with your school.
            </h2>
            <p
                class="rv mx-auto mt-4 max-w-2xl text-sm leading-relaxed text-muted-foreground sm:text-base"
                :style="{ '--rv-i': 2 }"
            >
                Transparent pricing for learners and schools — synced live with
                platform settings.
            </p>
        </RevealGroup>

        <div class="mx-auto mt-8 flex justify-center px-4 sm:mt-10">
            <div
                class="inline-flex items-center rounded-full border border-border/80 bg-muted/60 p-1 shadow-xs"
                role="group"
                aria-label="Workspace billing cycle"
                data-testid="welcome-pricing-cycle-toggle"
            >
                <button
                    type="button"
                    class="min-h-10 cursor-pointer rounded-full px-4 text-xs font-semibold transition-colors"
                    :class="
                        billingCycle === 'monthly'
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="billingCycle === 'monthly'"
                    @click="billingCycle = 'monthly'"
                >
                    Monthly
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-full px-4 text-xs font-semibold transition-colors"
                    :class="
                        billingCycle === 'semester'
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="billingCycle === 'semester'"
                    @click="billingCycle = 'semester'"
                >
                    <span>Per Semester</span>
                    <span
                        v-if="savingsPercent > 0"
                        class="rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10px] font-bold text-emerald-700 tabular-nums dark:bg-emerald-400/15 dark:text-emerald-300"
                    >
                        Save {{ savingsPercent }}%
                    </span>
                </button>
            </div>
        </div>

        <RevealGroup
            :stagger="90"
            class="mx-auto mt-8 grid max-w-6xl gap-4 px-4 sm:mt-10 sm:px-6 md:grid-cols-3 lg:gap-6 xl:max-w-7xl"
        >
            <article
                v-for="(tier, index) in tiers"
                :key="tier.key"
                class="rv relative flex flex-col rounded-3xl border bg-card p-6 shadow-xs transition-all duration-300 hover:shadow-md sm:p-8"
                :style="{ '--rv-i': index }"
                :data-testid="`welcome-pricing-tier-${tier.key}`"
                :class="
                    tier.featured
                        ? 'border-foreground/40 ring-1 ring-foreground/20'
                        : 'border-border/80'
                "
            >
                <div class="flex items-start justify-between gap-4">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-full border border-border/80 bg-secondary/30 text-foreground"
                    >
                        <component
                            :is="tier.icon"
                            class="h-5 w-5"
                            stroke-width="1.5"
                            aria-hidden="true"
                        />
                    </div>
                    <span
                        v-if="tier.featured"
                        class="rounded-full bg-foreground px-2.5 py-0.5 text-xs font-semibold text-background"
                        >Most popular</span
                    >
                </div>
                <h3
                    class="mt-6 font-sans text-xl font-medium tracking-[-0.03em] text-foreground"
                >
                    {{ tier.name }}
                </h3>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ tier.audience }}
                </p>
                <div class="mt-5 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                    <p
                        class="font-sans text-3xl font-semibold tracking-[-0.035em] text-foreground tabular-nums"
                    >
                        {{ tier.price }}
                    </p>
                    <span
                        v-if="tier.priceSuffix"
                        class="text-xs font-medium text-muted-foreground"
                    >
                        {{ tier.priceSuffix }}
                    </span>
                </div>
                <p
                    v-if="tier.priceNote"
                    class="mt-1.5 text-[11px] font-medium text-muted-foreground tabular-nums"
                >
                    {{ tier.priceNote }}
                </p>
                <p class="mt-3 text-xs leading-relaxed text-muted-foreground">
                    {{ tier.description }}
                </p>
                <ul class="mt-5 space-y-2.5 text-xs text-muted-foreground">
                    <li
                        v-for="feature in tier.features"
                        :key="feature"
                        class="flex items-start gap-2"
                    >
                        <span
                            class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-foreground"
                        ></span>
                        <span>{{ feature }}</span>
                    </li>
                </ul>
                <div class="mt-auto pt-8">
                    <Link
                        v-if="tier.ctaKind === 'account' && !auth?.user"
                        :href="props.register()"
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full px-4 text-xs font-medium shadow-xs transition-all active:scale-[0.98]"
                        :class="
                            tier.featured
                                ? 'bg-foreground text-background hover:opacity-90'
                                : 'border border-border/80 bg-card text-foreground hover:border-foreground/30'
                        "
                    >
                        {{ tier.ctaLabelGuest }}
                        <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                    <Link
                        v-else-if="tier.ctaKind === 'account'"
                        :href="props.dashboard()"
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full px-4 text-xs font-medium shadow-xs transition-all active:scale-[0.98]"
                        :class="
                            tier.featured
                                ? 'bg-foreground text-background hover:opacity-90'
                                : 'border border-border/80 bg-card text-foreground hover:border-foreground/30'
                        "
                    >
                        {{ tier.ctaLabelAuth }}
                        <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                    <Link
                        v-else-if="tier.ctaKind === 'educator'"
                        :href="`/educator/onboarding?cycle=${billingCycle}`"
                        data-testid="welcome-pricing-workspace-cta"
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full border border-border/80 bg-card px-4 text-xs font-medium text-foreground shadow-xs transition-all hover:border-foreground/30 active:scale-[0.98]"
                    >
                        {{
                            auth?.user ? tier.ctaLabelAuth : tier.ctaLabelGuest
                        }}
                        <ArrowRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                </div>
            </article>
        </RevealGroup>

        <p
            data-testid="welcome-pricing-certificate-note"
            class="mx-auto mt-6 max-w-3xl px-4 text-center text-xs text-muted-foreground tabular-nums"
        >
            {{ certificateCaption }}
        </p>
    </section>
</template>
