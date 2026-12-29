<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Clock,
    Copy,
    Eye,
    EyeOff,
    FileCheck2,
    GraduationCap,
    Hash,
    Loader2,
    School,
    Sparkles,
    Users,
    Volume2,
    VolumeX,
} from 'lucide-vue-next';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import EducatorAccessRequestCard from '@/components/educator/EducatorAccessRequestCard.vue';
import type { WelcomePricingData } from '@/components/welcome/PricingSection.vue';
import {
    playIncomingMessagePop,
    unlockCreatorChatAudio,
} from '@/lib/creatorChatSound';

const props = withDefaults(
    defineProps<{
        preferredCycle: 'monthly' | 'semester';
        initialMonths?: number;
        stripeConfigured?: boolean;
        trialDays: number;
        trialMaxStudents: number;
        pricing: WelcomePricingData;
        currentUser: {
            name: string;
            email: string;
        } | null;
        isLoggedInStudent?: boolean;
        approvalRequired?: boolean;
        invite?: {
            token: string;
            name: string;
            email: string;
            workspaceName: string;
            schoolLevel: 'senior_high' | 'college';
            expiresAtLabel: string | null;
        } | null;
        inviteError?: string | null;
        pendingCheckout?: {
            workspaceName: string;
            sectionName: string;
            schoolLevel: 'senior_high' | 'college';
            months: number;
            canceled: boolean;
        } | null;
    }>(),
    {
        initialMonths: 6,
        stripeConfigured: false,
        isLoggedInStudent: false,
        approvalRequired: false,
        invite: null,
        inviteError: null,
        pendingCheckout: null,
    },
);

interface PaidPlanInfo {
    months: number;
    label: string;
    totalPhp: number;
    expiresAtLabel: string | null;
    invoiceNumber: string;
}

interface ProvisionedResult {
    subscribed?: boolean;
    checkoutUrl?: string | null;
    paidPlan?: PaidPlanInfo | null;
    workspace: {
        name: string;
        trialDays: number;
        trialEndsAtLabel: string;
        preferredCycle: 'monthly' | 'semester';
    };
    section: {
        name: string;
        schoolLevel: 'senior_high' | 'college';
        joinCode: string;
        formattedJoinCode: string;
        shareUrl: string;
    };
    sampleSeeded: boolean;
    adminUrl: string;
}

type StepKey =
    | 'account'
    | 'workspace'
    | 'section'
    | 'subscribe'
    | 'months'
    | 'done';

const BUBBLE_SURFACE_CLASS =
    'bg-white text-zinc-900 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_0_0_1px_rgba(0,0,0,0.045)] dark:bg-zinc-900/95 dark:text-zinc-100 dark:shadow-[0_1px_2px_rgba(0,0,0,0.35),0_0_0_1px_rgba(255,255,255,0.08)]';

const INTRO_BUBBLES = 4;
const INTRO_TYPING_DURATIONS = [450, 520, 680, 700] as const;
const PAUSE_BETWEEN_MS = 220;

const introVisibleCount = ref(0);
const isTyping = ref(false);
const soundEnabled = ref(true);

const initialStep: StepKey = props.currentUser ? 'workspace' : 'account';
const step = ref<StepKey>(initialStep);
const accountPromptVisible = ref(false);
const workspacePromptVisible = ref(false);
const sectionPromptVisible = ref(false);
const subscribePromptVisible = ref(false);
const monthsPromptVisible = ref(false);

const name = ref(props.currentUser?.name ?? props.invite?.name ?? '');
const email = ref(props.currentUser?.email ?? props.invite?.email ?? '');
const password = ref('');
const passwordConfirmation = ref('');
const showPassword = ref(false);
const showPasswordConfirmation = ref(false);
const acceptedTerms = ref(false);

const workspaceName = ref(props.invite?.workspaceName ?? '');
const preferredBillingCycle = ref<'monthly' | 'semester'>(props.preferredCycle);
const schoolLevel = ref<'senior_high' | 'college'>(
    props.invite?.schoolLevel ?? 'senior_high',
);
const sectionName = ref('');
const seedSampleContent = ref(true);
const wantsToSubscribe = ref<boolean | null>(null);
const selectedMonths = ref<number>(
    Math.min(12, Math.max(1, Math.round(props.initialMonths ?? 6))),
);

const touched = ref({
    name: false,
    email: false,
    password: false,
    passwordConfirmation: false,
    terms: false,
    workspaceName: false,
    sectionName: false,
});

const nameInputRef = ref<HTMLInputElement | null>(null);
const emailInputRef = ref<HTMLInputElement | null>(null);
const passwordInputRef = ref<HTMLInputElement | null>(null);
const passwordConfirmInputRef = ref<HTMLInputElement | null>(null);
const workspaceInputRef = ref<HTMLInputElement | null>(null);
const sectionInputRef = ref<HTMLInputElement | null>(null);

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const fieldErrors = computed(() => {
    const trimmedName = name.value.trim();
    const trimmedEmail = email.value.trim();
    const trimmedWorkspace = workspaceName.value.trim();
    const trimmedSection = sectionName.value.trim();

    return {
        name: !trimmedName ? 'Please enter your full name.' : '',
        email: !trimmedEmail
            ? 'Please enter your work or school email.'
            : !trimmedEmail.includes('@')
              ? "Please include an '@' in your email address (e.g. you@school.edu)."
              : !EMAIL_PATTERN.test(trimmedEmail)
                ? 'Please enter a valid email address (e.g. you@school.edu).'
                : '',
        password: !password.value
            ? 'Please create a password.'
            : password.value.length < 8
              ? 'Password must be at least 8 characters.'
              : '',
        passwordConfirmation: !passwordConfirmation.value
            ? 'Please confirm your password.'
            : passwordConfirmation.value !== password.value
              ? 'Passwords do not match.'
              : '',
        terms: !acceptedTerms.value
            ? 'Please accept the Terms and Conditions and Privacy Policy to continue.'
            : '',
        workspaceName: !trimmedWorkspace
            ? 'Please give your school or class workspace a name.'
            : '',
        sectionName: !trimmedSection
            ? 'Please enter the name of your first class section.'
            : '',
    };
});

const visibleError = (field: keyof typeof touched.value): string =>
    touched.value[field] ? fieldErrors.value[field] : '';

const inputStateClass = (hasError: boolean): string =>
    hasError
        ? 'ring-2 ring-rose-500/60 shadow-[0_1px_2px_rgba(0,0,0,0.04)] focus:ring-rose-500/70 dark:ring-rose-400/60'
        : 'shadow-[0_1px_2px_rgba(0,0,0,0.04),0_0_0_1px_rgba(0,0,0,0.08)] focus:ring-2 focus:ring-zinc-400/40 dark:shadow-[0_1px_2px_rgba(0,0,0,0.35),0_0_0_1px_rgba(255,255,255,0.12)]';

const totalSteps = computed(() => (props.currentUser ? 3 : 4));

const currentStepNumber = computed(() => {
    if (step.value === 'done') {
        return null;
    }

    const offset = props.currentUser ? 0 : 1;

    switch (step.value) {
        case 'account':
            return 1;
        case 'workspace':
            return offset + 1;
        case 'section':
            return offset + 2;
        case 'subscribe':
        case 'months':
            return offset + 3;
        default:
            return null;
    }
});

const canGoBack = computed(() => {
    if (props.pendingCheckout) {
        return false;
    }
    if (step.value === 'done' || step.value === 'account') {
        return false;
    }
    if (props.currentUser && step.value === 'workspace') {
        return false;
    }
    return true;
});

const goBackStep = (): void => {
    if (!canGoBack.value || submitting.value) {
        return;
    }

    stepError.value = '';
    clearTimer();
    isTyping.value = false;

    if (step.value === 'months') {
        step.value = 'subscribe';
        subscribePromptVisible.value = true;
    } else if (step.value === 'subscribe') {
        step.value = 'section';
        sectionPromptVisible.value = true;
        void nextTick(() => sectionInputRef.value?.focus());
    } else if (step.value === 'section') {
        step.value = 'workspace';
        workspacePromptVisible.value = true;
        void nextTick(() => workspaceInputRef.value?.focus());
    } else if (step.value === 'workspace' && !props.currentUser) {
        step.value = 'account';
        accountPromptVisible.value = true;
        void nextTick(() => nameInputRef.value?.focus());
    }
};

const focusStepInput = (targetStep: StepKey): void => {
    void nextTick(() => {
        if (targetStep === 'account') {
            nameInputRef.value?.focus();
        } else if (targetStep === 'workspace') {
            workspaceInputRef.value?.focus();
        } else if (targetStep === 'section') {
            sectionInputRef.value?.focus();
        }
    });
};

const stepError = ref('');
const submitting = ref(false);
const provisioned = ref<ProvisionedResult | null>(null);
const copiedCode = ref(false);
const copiedLink = ref(false);
const threadEndRef = ref<HTMLElement | null>(null);

let timer: number | null = null;

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    typeof window.matchMedia === 'function' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const clearTimer = (): void => {
    if (timer !== null) {
        window.clearTimeout(timer);
        timer = null;
    }
};

const activeRateShortLabel = computed(() =>
    preferredBillingCycle.value === 'semester'
        ? `${props.pricing.workspaceSeatSemesterPriceLabel}/seat/sem`
        : `${props.pricing.workspaceSeatMonthlyPriceLabel}/seat/mo`,
);

const formatPhp = (amount: number): string =>
    `₱${Math.max(0, Math.round(amount)).toLocaleString('en-US')}`;

const computeDurationSummary = (monthsInput: number) => {
    const months = Math.min(12, Math.max(1, Math.round(monthsInput)));
    const baseMonthlyPhp = Math.max(
        1,
        props.pricing.workspaceSeatMonthlyPricePhp ?? 49,
    );
    const discountPercent =
        months >= 12
            ? (props.pricing.workspaceDiscount12mPercent ?? 25)
            : months >= 6
              ? (props.pricing.workspaceDiscount6mPercent ?? 18)
              : months >= 3
                ? (props.pricing.workspaceDiscount3mPercent ?? 10)
                : 0;
    const originalTotalPhp = baseMonthlyPhp * months;
    const totalPhp =
        discountPercent > 0
            ? Math.max(
                  1,
                  Math.round(originalTotalPhp * (1 - discountPercent / 100)),
              )
            : originalTotalPhp;
    const savingsPhp = Math.max(0, originalTotalPhp - totalPhp);
    const effectiveMonthlyPhp = Math.max(1, Math.round(totalPhp / months));

    return {
        months,
        baseMonthlyPhp,
        discountPercent,
        originalTotalPhp,
        totalPhp,
        savingsPhp,
        effectiveMonthlyPhp,
        label: months === 1 ? '1 Month' : `${months} Months`,
        badge: discountPercent > 0 ? `Save ${discountPercent}%` : null,
    };
};

const durationOptions = computed(() => {
    if (
        props.pricing.workspaceDurationOptions &&
        props.pricing.workspaceDurationOptions.length > 0
    ) {
        return props.pricing.workspaceDurationOptions;
    }

    return [1, 3, 6, 12].map((m) => computeDurationSummary(m));
});

const selectedDurationSummary = computed(() =>
    computeDurationSummary(selectedMonths.value),
);

const studentsPerSeat = computed(
    () =>
        props.pricing.workspaceStudentsPerSeat ??
        props.pricing.workspaceTrialMaxStudents ??
        props.trialMaxStudents ??
        35,
);

const introDone = computed(() => introVisibleCount.value >= INTRO_BUBBLES);

const scrollToBottom = (): void => {
    void nextTick(() => {
        threadEndRef.value?.scrollIntoView({
            behavior: prefersReducedMotion() ? 'auto' : 'smooth',
            block: 'end',
        });
    });
};

const toggleSound = (): void => {
    soundEnabled.value = !soundEnabled.value;
    if (soundEnabled.value) {
        unlockCreatorChatAudio();
        playIncomingMessagePop(0);
    }
};

const revealCurrentStepPrompt = (): void => {
    if (step.value === 'account') {
        accountPromptVisible.value = true;
    } else if (step.value === 'workspace') {
        workspacePromptVisible.value = true;
    } else if (step.value === 'section') {
        sectionPromptVisible.value = true;
    } else if (step.value === 'subscribe') {
        subscribePromptVisible.value = true;
    } else if (step.value === 'months') {
        monthsPromptVisible.value = true;
    }
    focusStepInput(step.value);
    scrollToBottom();
};

const revealIntroImmediately = (): void => {
    clearTimer();
    isTyping.value = false;
    introVisibleCount.value = INTRO_BUBBLES;
    revealCurrentStepPrompt();
};

const scheduleIntro = (index: number): void => {
    if (index >= INTRO_BUBBLES) {
        isTyping.value = true;
        timer = window.setTimeout(() => {
            isTyping.value = false;
            revealCurrentStepPrompt();
            if (soundEnabled.value) {
                playIncomingMessagePop(index);
            }
        }, 380);
        return;
    }

    isTyping.value = true;
    scrollToBottom();

    timer = window.setTimeout(() => {
        introVisibleCount.value = index + 1;
        isTyping.value = false;

        if (soundEnabled.value) {
            playIncomingMessagePop(index);
        }

        scrollToBottom();

        timer = window.setTimeout(() => {
            scheduleIntro(index + 1);
        }, PAUSE_BETWEEN_MS);
    }, INTRO_TYPING_DURATIONS[index] ?? 550);
};

const handleSurfaceTap = (): void => {
    if (!introDone.value || isTyping.value) {
        revealIntroImmediately();
    }
};

const bubbleRadiusClass = (
    position: 'first' | 'middle' | 'last' | 'single',
): string => {
    if (position === 'single') {
        return 'rounded-[21px] rounded-bl-[5px]';
    }
    if (position === 'first') {
        return 'rounded-[21px] rounded-bl-[7px]';
    }
    if (position === 'last') {
        return 'rounded-[21px] rounded-tl-[7px] rounded-bl-[5px]';
    }
    return 'rounded-[21px] rounded-l-[7px]';
};

const continueFromAccount = (): void => {
    stepError.value = '';
    touched.value.name = true;
    touched.value.email = true;
    touched.value.password = true;
    touched.value.passwordConfirmation = true;
    touched.value.terms = true;

    if (fieldErrors.value.name) {
        void nextTick(() => nameInputRef.value?.focus());
        return;
    }
    if (fieldErrors.value.email) {
        void nextTick(() => emailInputRef.value?.focus());
        return;
    }
    if (fieldErrors.value.password) {
        void nextTick(() => passwordInputRef.value?.focus());
        return;
    }
    if (fieldErrors.value.passwordConfirmation) {
        void nextTick(() => passwordConfirmInputRef.value?.focus());
        return;
    }
    if (fieldErrors.value.terms) {
        return;
    }

    unlockCreatorChatAudio();
    step.value = 'workspace';

    if (prefersReducedMotion()) {
        workspacePromptVisible.value = true;
        focusStepInput('workspace');
        scrollToBottom();
        return;
    }

    isTyping.value = true;
    scrollToBottom();
    clearTimer();
    timer = window.setTimeout(() => {
        isTyping.value = false;
        workspacePromptVisible.value = true;
        if (soundEnabled.value) {
            playIncomingMessagePop(2);
        }
        focusStepInput('workspace');
        scrollToBottom();
    }, 360);
};

const continueFromWorkspace = (): void => {
    stepError.value = '';
    touched.value.workspaceName = true;
    if (fieldErrors.value.workspaceName) {
        void nextTick(() => workspaceInputRef.value?.focus());
        return;
    }

    unlockCreatorChatAudio();
    step.value = 'section';

    if (prefersReducedMotion()) {
        sectionPromptVisible.value = true;
        focusStepInput('section');
        scrollToBottom();
        return;
    }

    isTyping.value = true;
    scrollToBottom();
    clearTimer();
    timer = window.setTimeout(() => {
        isTyping.value = false;
        sectionPromptVisible.value = true;
        if (soundEnabled.value) {
            playIncomingMessagePop(3);
        }
        focusStepInput('section');
        scrollToBottom();
    }, 360);
};

const continueFromSection = (): void => {
    stepError.value = '';
    touched.value.sectionName = true;
    if (fieldErrors.value.sectionName) {
        void nextTick(() => sectionInputRef.value?.focus());
        return;
    }

    unlockCreatorChatAudio();
    step.value = 'subscribe';

    if (prefersReducedMotion()) {
        subscribePromptVisible.value = true;
        scrollToBottom();
        return;
    }

    isTyping.value = true;
    scrollToBottom();
    clearTimer();
    timer = window.setTimeout(() => {
        isTyping.value = false;
        subscribePromptVisible.value = true;
        if (soundEnabled.value) {
            playIncomingMessagePop(4);
        }
        scrollToBottom();
    }, 360);
};

const chooseSubscribeYes = (): void => {
    stepError.value = '';
    wantsToSubscribe.value = true;
    unlockCreatorChatAudio();
    step.value = 'months';

    if (prefersReducedMotion()) {
        monthsPromptVisible.value = true;
        scrollToBottom();
        return;
    }

    isTyping.value = true;
    scrollToBottom();
    clearTimer();
    timer = window.setTimeout(() => {
        isTyping.value = false;
        monthsPromptVisible.value = true;
        if (soundEnabled.value) {
            playIncomingMessagePop(4);
        }
        scrollToBottom();
    }, 340);
};

const chooseSubscribeNo = (): void => {
    wantsToSubscribe.value = false;
    void submitOnboarding(false);
};

const submitOnboarding = async (subscribeNow = false): Promise<void> => {
    stepError.value = '';
    if (!sectionName.value.trim()) {
        stepError.value = 'enter the name of your first class section.';
        step.value = 'section';
        sectionPromptVisible.value = true;
        return;
    }

    unlockCreatorChatAudio();
    submitting.value = true;

    try {
        const effectiveCycle =
            selectedMonths.value === 6
                ? 'semester'
                : preferredBillingCycle.value;
        const payload: Record<string, unknown> = {
            workspace_name: workspaceName.value.trim(),
            school_level: schoolLevel.value,
            section_name: sectionName.value.trim(),
            preferred_billing_cycle: effectiveCycle,
            seed_sample_content: seedSampleContent.value,
            subscribe_now: subscribeNow,
            months: selectedMonths.value,
        };

        if (!props.currentUser) {
            payload.name = name.value.trim();
            payload.email = email.value.trim();
            payload.password = password.value;
            payload.password_confirmation = passwordConfirmation.value;
            payload.terms = acceptedTerms.value;
        }

        if (props.invite?.token) {
            payload.invite_token = props.invite.token;
        }

        const { data } = await axios.post<ProvisionedResult>(
            '/educator/onboarding',
            payload,
        );

        if (data.checkoutUrl) {
            window.location.href = data.checkoutUrl;
            return;
        }

        provisioned.value = data;
        step.value = 'done';
        if (soundEnabled.value) {
            playIncomingMessagePop(4);
        }
        scrollToBottom();
    } catch (error: unknown) {
        const responseData = (
            error as {
                response?: {
                    data?: {
                        message?: string;
                        errors?: Record<string, string[]>;
                    };
                };
            }
        )?.response?.data;

        const firstError = responseData?.errors
            ? Object.values(responseData.errors)[0]?.[0]
            : null;
        stepError.value =
            firstError ||
            responseData?.message ||
            'could not create your workspace. check your details and try again.';

        if (
            responseData?.errors?.email ||
            responseData?.errors?.password ||
            responseData?.errors?.name
        ) {
            step.value = 'account';
            accountPromptVisible.value = true;
        }
    } finally {
        submitting.value = false;
    }
};

const copyText = async (
    value: string,
    target: 'code' | 'link',
): Promise<void> => {
    try {
        await navigator.clipboard.writeText(value);
        if (target === 'code') {
            copiedCode.value = true;
            setTimeout(() => {
                copiedCode.value = false;
            }, 1800);
        } else {
            copiedLink.value = true;
            setTimeout(() => {
                copiedLink.value = false;
            }, 1800);
        }
    } catch {
        // Ignore clipboard errors in restricted browsers.
    }
};

const handlePageShow = (event: PageTransitionEvent): void => {
    if (event.persisted) {
        window.location.reload();
    }
};

watch(step, () => {
    scrollToBottom();
});

onMounted(() => {
    window.addEventListener('pageshow', handlePageShow);

    if (props.pendingCheckout) {
        introVisibleCount.value = INTRO_BUBBLES;
        workspaceName.value = props.pendingCheckout.workspaceName;
        sectionName.value = props.pendingCheckout.sectionName;
        schoolLevel.value = props.pendingCheckout.schoolLevel;
        selectedMonths.value = Math.min(
            12,
            Math.max(1, Math.round(props.pendingCheckout.months)),
        );
        wantsToSubscribe.value = true;
        accountPromptVisible.value = true;
        workspacePromptVisible.value = true;
        sectionPromptVisible.value = true;
        subscribePromptVisible.value = true;
        monthsPromptVisible.value = true;
        step.value = 'months';
        scrollToBottom();
        return;
    }

    if (prefersReducedMotion()) {
        revealIntroImmediately();
    } else {
        scheduleIntro(0);
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('pageshow', handlePageShow);
    clearTimer();
});
</script>

<template>
    <div
        data-testid="educator-onboarding-page"
        class="relative flex min-h-screen items-center justify-center overflow-y-auto px-4 py-16 text-zinc-900 sm:px-6 sm:py-12 dark:text-zinc-100"
        @click="handleSurfaceTap"
    >
        <Head title="Launch Your School Workspace" />

        <!-- Calm atmospheric canvas matching CreatorWelcomeChat -->
        <div
            class="pointer-events-none fixed inset-0 bg-[radial-gradient(ellipse_at_top,rgba(255,255,255,0.85),rgba(247,246,243,1)_65%)] dark:bg-[radial-gradient(ellipse_at_top,rgba(39,39,42,0.35),rgba(9,9,11,1)_65%)]"
            aria-hidden="true"
        />

        <!-- Approval-gate Request Access view (when no valid invite link is present) -->
        <EducatorAccessRequestCard
            v-if="approvalRequired && !invite && !pendingCheckout"
            :invite-error="inviteError"
            :is-logged-in-student="isLoggedInStudent"
        />

        <!-- Floating top-left back pill -->
        <div class="fixed top-4 left-4 z-20" @click.stop>
            <Link
                href="/"
                class="inline-flex h-9 items-center gap-1.5 rounded-full bg-white/80 px-3.5 text-[12.5px] font-medium text-zinc-500 shadow-[0_1px_2px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] backdrop-blur-md transition-[color,background-color] duration-150 hover:text-zinc-900 dark:bg-zinc-900/80 dark:text-zinc-400 dark:ring-white/[0.08] dark:hover:text-zinc-100"
            >
                <ArrowLeft class="h-3.5 w-3.5" />
                Back
            </Link>
        </div>

        <!-- Floating top-right controls (Skip intro + Sound toggle) -->
        <div
            v-if="!(approvalRequired && !invite && !pendingCheckout)"
            class="fixed top-4 right-4 z-20 flex items-center gap-2"
            @click.stop
        >
            <button
                v-if="!introDone"
                type="button"
                data-testid="educator-skip-intro"
                class="inline-flex h-9 cursor-pointer items-center rounded-full bg-white/80 px-3.5 text-[12.5px] font-medium text-zinc-500 shadow-[0_1px_2px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] backdrop-blur-md transition-[color,background-color] duration-150 hover:text-zinc-900 dark:bg-zinc-900/80 dark:text-zinc-400 dark:ring-white/[0.08] dark:hover:text-zinc-100"
                @click="revealIntroImmediately"
            >
                Skip
            </button>
            <button
                type="button"
                :aria-label="
                    soundEnabled
                        ? 'Mute message sounds'
                        : 'Unmute message sounds'
                "
                :aria-pressed="soundEnabled"
                class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full bg-white/80 text-zinc-500 shadow-[0_1px_2px_rgba(0,0,0,0.06)] ring-1 ring-black/[0.06] backdrop-blur-md transition-[transform,color,background-color] duration-150 hover:text-zinc-900 active:scale-[0.94] dark:bg-zinc-900/80 dark:text-zinc-400 dark:ring-white/[0.08] dark:hover:text-zinc-100"
                @click="toggleSound"
            >
                <Volume2 v-if="soundEnabled" class="h-4 w-4" />
                <VolumeX v-else class="h-4 w-4" />
            </button>
        </div>

        <!-- Centered Chat Column -->
        <div
            v-if="!(approvalRequired && !invite && !pendingCheckout)"
            class="relative z-10 my-auto w-full max-w-[468px]"
            @click.stop
        >
            <!-- Sender header -->
            <div
                class="mb-2.5 flex items-center justify-between pr-1 pl-11 text-[12.5px] tracking-[-0.005em]"
            >
                <div class="flex items-center gap-1.5">
                    <span
                        class="font-semibold text-zinc-600 dark:text-zinc-300"
                    >
                        Soren
                    </span>
                    <span class="text-zinc-300 dark:text-zinc-700">·</span>
                    <span class="text-zinc-400 dark:text-zinc-500"
                        >Creator</span
                    >
                </div>
                <span
                    v-if="isTyping"
                    class="text-[12px] font-medium text-zinc-400 dark:text-zinc-500"
                >
                    is typing…
                </span>
                <span
                    v-else-if="currentStepNumber !== null"
                    data-testid="educator-step-counter"
                    class="text-[11.5px] font-medium text-zinc-400/90 tabular-nums dark:text-zinc-500"
                >
                    Step {{ currentStepNumber }} of {{ totalSteps }}
                </span>
                <span
                    v-else
                    class="text-[11.5px] text-zinc-400/90 dark:text-zinc-500"
                >
                    Just now
                </span>
            </div>

            <!-- Thread -->
            <div class="space-y-1.5">
                <!-- Intro Bubble 1 -->
                <div
                    v-if="introVisibleCount >= 1"
                    class="flex items-end gap-2.5"
                >
                    <div class="w-8 shrink-0"></div>
                    <div
                        class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.42] tracking-[-0.01em]"
                        :class="[
                            BUBBLE_SURFACE_CLASS,
                            bubbleRadiusClass('first'),
                        ]"
                    >
                        hey there, welcome to LSI 👋
                    </div>
                </div>

                <!-- Intro Bubble 2 -->
                <div
                    v-if="introVisibleCount >= 2"
                    class="flex items-end gap-2.5"
                >
                    <div class="w-8 shrink-0"></div>
                    <div
                        class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.42] tracking-[-0.01em]"
                        :class="[
                            BUBBLE_SURFACE_CLASS,
                            bubbleRadiusClass('middle'),
                        ]"
                    >
                        i’m soren. let’s spin up your school workspace in under
                        a minute.
                    </div>
                </div>

                <!-- Intro Bubble 3 (inline tinted chips) -->
                <div
                    v-if="introVisibleCount >= 3"
                    class="flex items-end gap-2.5"
                >
                    <div class="w-8 shrink-0"></div>
                    <div
                        class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.58] tracking-[-0.01em]"
                        :class="[
                            BUBBLE_SURFACE_CLASS,
                            bubbleRadiusClass('middle'),
                        ]"
                    >
                        you’ll get
                        <span
                            class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-sky-500/12 px-2 py-0.5 align-middle text-[12.5px] font-medium text-sky-700 ring-1 ring-sky-500/20 dark:bg-sky-400/15 dark:text-sky-300 dark:ring-sky-400/25"
                        >
                            <FileCheck2 class="h-3 w-3" />
                            exams
                        </span>
                        ,
                        <span
                            class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-rose-500/12 px-2 py-0.5 align-middle text-[12.5px] font-medium text-rose-700 ring-1 ring-rose-500/20 dark:bg-rose-400/15 dark:text-rose-300 dark:ring-rose-400/25"
                        >
                            <Check class="h-3 w-3" />
                            auto-grading
                        </span>
                        , and
                        <span
                            class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-violet-500/12 px-2 py-0.5 align-middle text-[12.5px] font-medium text-violet-700 ring-1 ring-violet-500/20 dark:bg-violet-400/15 dark:text-violet-300 dark:ring-violet-400/25"
                        >
                            <Sparkles class="h-3 w-3" />
                            AI essay drafts
                        </span>
                        — all isolated to your school.
                    </div>
                </div>

                <!-- Intro Bubble 4 (trial & pricing chips) -->
                <div
                    v-if="introVisibleCount >= 4"
                    class="flex items-end gap-2.5"
                >
                    <div class="w-8 shrink-0"></div>
                    <div
                        class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.58] tracking-[-0.01em]"
                        :class="[
                            BUBBLE_SURFACE_CLASS,
                            accountPromptVisible ||
                            workspacePromptVisible ||
                            sectionPromptVisible ||
                            step === 'done'
                                ? bubbleRadiusClass('middle')
                                : bubbleRadiusClass('last'),
                        ]"
                    >
                        it’s free for
                        <span
                            class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-amber-500/14 px-2 py-0.5 align-middle text-[12.5px] font-medium text-amber-800 ring-1 ring-amber-500/25 dark:bg-amber-400/15 dark:text-amber-300 dark:ring-amber-400/25"
                        >
                            <Clock class="h-3 w-3" />
                            {{ trialDays }} days
                        </span>
                        (up to
                        <span
                            class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2 py-0.5 align-middle text-[12.5px] font-medium text-emerald-700 ring-1 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/25"
                        >
                            <Users class="h-3 w-3" />
                            {{ trialMaxStudents }} students
                        </span>
                        , no card needed). after that it’s just
                        <span
                            class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-sky-500/12 px-2 py-0.5 align-middle text-[12.5px] font-medium text-sky-700 tabular-nums ring-1 ring-sky-500/20 dark:bg-sky-400/15 dark:text-sky-300 dark:ring-sky-400/25"
                        >
                            {{ activeRateShortLabel }}
                        </span>
                        .
                    </div>
                </div>

                <!-- Step 1: Account prompt (guest only) -->
                <template
                    v-if="
                        !currentUser &&
                        (accountPromptVisible || step !== 'account')
                    "
                >
                    <div class="flex items-end gap-2.5">
                        <div class="relative w-8 shrink-0">
                            <div
                                v-if="step === 'account' && !isTyping"
                                class="relative flex h-8 w-8 items-center justify-center rounded-full bg-zinc-900 text-[10.5px] font-bold tracking-tight text-white shadow-sm ring-1 ring-black/10 dark:bg-zinc-100 dark:text-zinc-900 dark:ring-white/20"
                            >
                                SO
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#f7f6f3] dark:ring-[#09090b]"
                                />
                            </div>
                        </div>
                        <div
                            class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.42] tracking-[-0.01em]"
                            :class="[
                                BUBBLE_SURFACE_CLASS,
                                bubbleRadiusClass('last'),
                            ]"
                        >
                            first, who should own this workspace?
                        </div>
                    </div>

                    <!-- Submitted user bubble for account -->
                    <div
                        v-if="step !== 'account'"
                        class="mt-3 flex justify-end"
                    >
                        <div
                            class="max-w-[82%] rounded-[21px] rounded-br-[5px] bg-zinc-900 px-4 py-2.5 text-[13.5px] font-medium text-white shadow-sm dark:bg-white dark:text-zinc-950"
                        >
                            {{ name }} · {{ email }}
                        </div>
                    </div>
                </template>
                <div
                    v-else-if="currentUser && introDone"
                    class="mt-3 flex justify-end"
                >
                    <div
                        class="max-w-[82%] rounded-[21px] rounded-br-[5px] bg-zinc-900 px-4 py-2.5 text-[13.5px] font-medium text-white shadow-sm dark:bg-white dark:text-zinc-950"
                    >
                        signed in as {{ currentUser.name }}
                    </div>
                </div>

                <!-- Step 2: Workspace prompt -->
                <template
                    v-if="
                        (step === 'workspace' && workspacePromptVisible) ||
                        step === 'section' ||
                        step === 'subscribe' ||
                        step === 'months' ||
                        step === 'done'
                    "
                >
                    <div class="mt-2.5 flex items-end gap-2.5">
                        <div class="relative w-8 shrink-0">
                            <div
                                v-if="step === 'workspace' && !isTyping"
                                class="relative flex h-8 w-8 items-center justify-center rounded-full bg-zinc-900 text-[10.5px] font-bold tracking-tight text-white shadow-sm ring-1 ring-black/10 dark:bg-zinc-100 dark:text-zinc-900 dark:ring-white/20"
                            >
                                SO
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#f7f6f3] dark:ring-[#09090b]"
                                />
                            </div>
                        </div>
                        <div
                            class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.42] tracking-[-0.01em]"
                            :class="[
                                BUBBLE_SURFACE_CLASS,
                                bubbleRadiusClass('single'),
                            ]"
                        >
                            nice! what should we call your school or class
                            workspace?
                        </div>
                    </div>

                    <div
                        v-if="
                            step === 'section' ||
                            step === 'subscribe' ||
                            step === 'months' ||
                            step === 'done'
                        "
                        class="mt-3 flex justify-end"
                    >
                        <div
                            class="max-w-[82%] rounded-[21px] rounded-br-[5px] bg-zinc-900 px-4 py-2.5 text-[13.5px] font-medium text-white shadow-sm dark:bg-white dark:text-zinc-950"
                        >
                            {{ workspaceName }}
                        </div>
                    </div>
                </template>

                <!-- Step 3: First section prompt -->
                <template
                    v-if="
                        (step === 'section' && sectionPromptVisible) ||
                        step === 'subscribe' ||
                        step === 'months' ||
                        step === 'done'
                    "
                >
                    <div class="mt-2.5 flex items-end gap-2.5">
                        <div class="relative w-8 shrink-0">
                            <div
                                v-if="step === 'section' && !isTyping"
                                class="relative flex h-8 w-8 items-center justify-center rounded-full bg-zinc-900 text-[10.5px] font-bold tracking-tight text-white shadow-sm ring-1 ring-black/10 dark:bg-zinc-100 dark:text-zinc-900 dark:ring-white/20"
                            >
                                SO
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#f7f6f3] dark:ring-[#09090b]"
                                />
                            </div>
                        </div>
                        <div
                            class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.42] tracking-[-0.01em]"
                            :class="[
                                BUBBLE_SURFACE_CLASS,
                                bubbleRadiusClass('single'),
                            ]"
                        >
                            last thing — what’s your first class section so i
                            can generate your join code?
                        </div>
                    </div>

                    <div
                        v-if="
                            step === 'subscribe' ||
                            step === 'months' ||
                            step === 'done'
                        "
                        class="mt-3 flex justify-end"
                    >
                        <div
                            class="max-w-[82%] rounded-[21px] rounded-br-[5px] bg-zinc-900 px-4 py-2.5 text-[13.5px] font-medium text-white shadow-sm dark:bg-white dark:text-zinc-950"
                        >
                            {{ sectionName }} ({{
                                schoolLevel === 'senior_high'
                                    ? 'Senior High School'
                                    : 'College'
                            }})
                        </div>
                    </div>
                </template>

                <!-- Step 3.5: Ask if they want to subscribe now -->
                <template
                    v-if="
                        (step === 'subscribe' && subscribePromptVisible) ||
                        step === 'months' ||
                        step === 'done'
                    "
                >
                    <div class="mt-2.5 flex items-end gap-2.5">
                        <div class="relative w-8 shrink-0">
                            <div
                                v-if="step === 'subscribe' && !isTyping"
                                class="relative flex h-8 w-8 items-center justify-center rounded-full bg-zinc-900 text-[10.5px] font-bold tracking-tight text-white shadow-sm ring-1 ring-black/10 dark:bg-zinc-100 dark:text-zinc-900 dark:ring-white/20"
                            >
                                SO
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#f7f6f3] dark:ring-[#09090b]"
                                />
                            </div>
                        </div>
                        <div
                            class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.42] tracking-[-0.01em]"
                            :class="[
                                BUBBLE_SURFACE_CLASS,
                                bubbleRadiusClass('single'),
                            ]"
                        >
                            want to subscribe now, or start with your
                            {{ trialDays }}-day free trial?
                        </div>
                    </div>

                    <div
                        v-if="step === 'months' || step === 'done'"
                        class="mt-3 flex justify-end"
                    >
                        <div
                            class="max-w-[82%] rounded-[21px] rounded-br-[5px] bg-zinc-900 px-4 py-2.5 text-[13.5px] font-medium text-white shadow-sm dark:bg-white dark:text-zinc-950"
                        >
                            {{
                                wantsToSubscribe &&
                                provisioned?.subscribed !== false
                                    ? "Yes, I'd like to subscribe"
                                    : `No, start the ${trialDays}-day free trial`
                            }}
                        </div>
                    </div>
                </template>

                <!-- Step 3.75: How many months prompt -->
                <template
                    v-if="
                        (step === 'months' && monthsPromptVisible) ||
                        (step === 'done' && provisioned?.subscribed)
                    "
                >
                    <div class="mt-2.5 flex items-end gap-2.5">
                        <div class="relative w-8 shrink-0">
                            <div
                                v-if="step === 'months' && !isTyping"
                                class="relative flex h-8 w-8 items-center justify-center rounded-full bg-zinc-900 text-[10.5px] font-bold tracking-tight text-white shadow-sm ring-1 ring-black/10 dark:bg-zinc-100 dark:text-zinc-900 dark:ring-white/20"
                            >
                                SO
                                <span
                                    class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#f7f6f3] dark:ring-[#09090b]"
                                />
                            </div>
                        </div>
                        <div
                            class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.42] tracking-[-0.01em]"
                            :class="[
                                BUBBLE_SURFACE_CLASS,
                                bubbleRadiusClass('single'),
                            ]"
                        >
                            <template
                                v-if="pendingCheckout && step === 'months'"
                            >
                                welcome back — no payment was charged. pick a
                                duration to retry checkout, or start with your
                                {{ trialDays }}-day free trial instead.
                            </template>
                            <template v-else>
                                awesome! how many months would you like to
                                subscribe for?
                            </template>
                        </div>
                    </div>

                    <div
                        v-if="step === 'done' && provisioned?.paidPlan"
                        class="mt-3 flex justify-end"
                    >
                        <div
                            class="max-w-[82%] rounded-[21px] rounded-br-[5px] bg-zinc-900 px-4 py-2.5 text-[13.5px] font-medium text-white shadow-sm dark:bg-white dark:text-zinc-950"
                        >
                            {{ provisioned.paidPlan.label }} ·
                            {{ formatPhp(provisioned.paidPlan.totalPhp) }}
                        </div>
                    </div>
                </template>

                <!-- Step 4: Handoff bubbles -->
                <template v-if="step === 'done' && provisioned">
                    <div
                        data-testid="educator-onboarding-complete"
                        class="mt-2.5 space-y-1.5"
                    >
                        <div class="flex items-end gap-2.5">
                            <div class="w-8 shrink-0"></div>
                            <div
                                class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.52] tracking-[-0.01em]"
                                :class="[
                                    BUBBLE_SURFACE_CLASS,
                                    bubbleRadiusClass('first'),
                                ]"
                            >
                                <template
                                    v-if="
                                        provisioned.subscribed &&
                                        provisioned.paidPlan
                                    "
                                >
                                    done!
                                    <strong class="font-semibold">{{
                                        provisioned.workspace.name
                                    }}</strong>
                                    is live on your
                                    <span
                                        class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2 py-0.5 align-middle text-[12.5px] font-medium text-emerald-700 ring-1 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/25"
                                    >
                                        <Check class="h-3 w-3" />
                                        {{ provisioned.paidPlan.label }} paid
                                        plan
                                    </span>
                                    ({{
                                        formatPhp(
                                            provisioned.paidPlan.totalPhp,
                                        )
                                    }}, Invoice
                                    {{ provisioned.paidPlan.invoiceNumber }})
                                    <template
                                        v-if="
                                            provisioned.paidPlan.expiresAtLabel
                                        "
                                    >
                                        until
                                        {{
                                            provisioned.paidPlan.expiresAtLabel
                                        }}.
                                    </template>
                                </template>
                                <template v-else>
                                    done!
                                    <strong class="font-semibold">{{
                                        provisioned.workspace.name
                                    }}</strong>
                                    is ready with a
                                    <span
                                        class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-2 py-0.5 align-middle text-[12.5px] font-medium text-emerald-700 ring-1 ring-emerald-500/20 dark:bg-emerald-400/15 dark:text-emerald-300 dark:ring-emerald-400/25"
                                    >
                                        <Check class="h-3 w-3" />
                                        {{
                                            provisioned.workspace.trialDays
                                        }}-day free trial
                                    </span>
                                    live until
                                    {{
                                        provisioned.workspace.trialEndsAtLabel
                                    }}.
                                </template>
                            </div>
                        </div>

                        <div class="flex items-end gap-2.5">
                            <div class="relative w-8 shrink-0">
                                <div
                                    class="relative flex h-8 w-8 items-center justify-center rounded-full bg-zinc-900 text-[10.5px] font-bold tracking-tight text-white shadow-sm ring-1 ring-black/10 dark:bg-zinc-100 dark:text-zinc-900 dark:ring-white/20"
                                >
                                    SO
                                    <span
                                        class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#f7f6f3] dark:ring-[#09090b]"
                                    />
                                </div>
                            </div>
                            <div
                                class="max-w-[88%] px-4 py-2.5 text-[14.5px] leading-[1.55] tracking-[-0.01em]"
                                :class="[
                                    BUBBLE_SURFACE_CLASS,
                                    bubbleRadiusClass('last'),
                                ]"
                            >
                                share this code with
                                <strong>{{ provisioned.section.name }}</strong>
                                so students can join:
                                <span
                                    data-testid="educator-join-code"
                                    class="mx-0.5 inline-flex items-center gap-1 rounded-full bg-amber-500/14 px-2.5 py-0.5 align-middle font-mono text-[13px] font-bold tracking-wider text-amber-800 ring-1 ring-amber-500/25 dark:bg-amber-400/15 dark:text-amber-300 dark:ring-amber-400/25"
                                >
                                    <Hash class="h-3 w-3" />
                                    {{ provisioned.section.formattedJoinCode }}
                                </span>
                                <template v-if="provisioned.sampleSeeded">
                                    i also dropped in a starter lesson &amp;
                                    quiz to test right away.
                                </template>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Typing Indicator -->
                <div v-if="isTyping" class="flex items-end gap-2.5">
                    <div class="relative w-8 shrink-0">
                        <div
                            class="relative flex h-8 w-8 items-center justify-center rounded-full bg-zinc-900 text-[10.5px] font-bold tracking-tight text-white shadow-sm ring-1 ring-black/10 dark:bg-zinc-100 dark:text-zinc-900 dark:ring-white/20"
                        >
                            SO
                            <span
                                class="absolute -right-0.5 -bottom-0.5 h-2.5 w-2.5 rounded-full bg-emerald-500 ring-2 ring-[#f7f6f3] dark:ring-[#09090b]"
                            />
                        </div>
                    </div>
                    <div
                        class="inline-flex items-center gap-1.5 rounded-[21px] rounded-bl-[5px] px-4 py-3.5"
                        :class="BUBBLE_SURFACE_CLASS"
                    >
                        <span
                            class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:-0.3s]"
                        />
                        <span
                            class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400 [animation-delay:-0.15s]"
                        />
                        <span
                            class="h-1.5 w-1.5 animate-bounce rounded-full bg-zinc-400"
                        />
                    </div>
                </div>
            </div>

            <!-- Interactive Reply Composer (right-aligned pill style matching screenshot 2) -->
            <div class="mt-5 pl-10">
                <!-- Account Reply Pills -->
                <form
                    v-if="
                        !currentUser &&
                        step === 'account' &&
                        accountPromptVisible &&
                        !isTyping
                    "
                    novalidate
                    class="space-y-2.5"
                    @submit.prevent="continueFromAccount"
                >
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <div>
                            <label for="educator-name" class="sr-only">
                                Full name
                            </label>
                            <input
                                id="educator-name"
                                ref="nameInputRef"
                                v-model="name"
                                name="name"
                                type="text"
                                required
                                autocomplete="name"
                                enterkeyhint="next"
                                placeholder="Full name"
                                data-testid="educator-name-input"
                                :aria-invalid="
                                    visibleError('name') ? 'true' : 'false'
                                "
                                :aria-describedby="
                                    visibleError('name')
                                        ? 'educator-name-error'
                                        : undefined
                                "
                                class="h-11 w-full rounded-full bg-white px-4 text-[13.5px] text-zinc-900 outline-none placeholder:text-zinc-400 dark:bg-zinc-900/95 dark:text-zinc-100"
                                :class="
                                    inputStateClass(
                                        Boolean(visibleError('name')),
                                    )
                                "
                                @blur="touched.name = true"
                            />
                            <p
                                v-if="visibleError('name')"
                                id="educator-name-error"
                                data-testid="educator-name-error"
                                class="mt-1 pl-3 text-[11.5px] font-medium text-rose-500 dark:text-rose-400"
                            >
                                {{ visibleError('name') }}
                            </p>
                        </div>
                        <div>
                            <label for="educator-email" class="sr-only">
                                Work or school email
                            </label>
                            <input
                                id="educator-email"
                                ref="emailInputRef"
                                v-model="email"
                                name="email"
                                type="email"
                                inputmode="email"
                                spellcheck="false"
                                autocapitalize="off"
                                required
                                :readonly="Boolean(invite)"
                                autocomplete="username"
                                enterkeyhint="next"
                                placeholder="Work / school email"
                                data-testid="educator-email-input"
                                :aria-invalid="
                                    visibleError('email') ? 'true' : 'false'
                                "
                                :aria-describedby="
                                    visibleError('email')
                                        ? 'educator-email-error'
                                        : undefined
                                "
                                class="h-11 w-full rounded-full bg-white px-4 text-[13.5px] text-zinc-900 outline-none placeholder:text-zinc-400 dark:bg-zinc-900/95 dark:text-zinc-100"
                                :class="
                                    inputStateClass(
                                        Boolean(visibleError('email')),
                                    )
                                "
                                @blur="touched.email = true"
                            />
                            <p
                                v-if="invite"
                                data-testid="educator-email-verified-hint"
                                class="mt-1 pl-3 text-[11.5px] font-medium text-emerald-600 dark:text-emerald-400"
                            >
                                Email verified via invite link
                            </p>
                            <p
                                v-if="visibleError('email')"
                                id="educator-email-error"
                                data-testid="educator-email-error"
                                class="mt-1 pl-3 text-[11.5px] font-medium text-rose-500 dark:text-rose-400"
                            >
                                {{ visibleError('email') }}
                            </p>
                        </div>
                        <div>
                            <label for="educator-password" class="sr-only">
                                Password (at least 8 characters)
                            </label>
                            <div class="relative">
                                <input
                                    id="educator-password"
                                    ref="passwordInputRef"
                                    v-model="password"
                                    name="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    enterkeyhint="next"
                                    placeholder="Password (8+ chars)"
                                    data-testid="educator-password-input"
                                    :aria-invalid="
                                        visibleError('password')
                                            ? 'true'
                                            : 'false'
                                    "
                                    :aria-describedby="
                                        visibleError('password')
                                            ? 'educator-password-error'
                                            : undefined
                                    "
                                    class="h-11 w-full rounded-full bg-white pr-11 pl-4 text-[13.5px] text-zinc-900 outline-none placeholder:text-zinc-400 dark:bg-zinc-900/95 dark:text-zinc-100"
                                    :class="
                                        inputStateClass(
                                            Boolean(visibleError('password')),
                                        )
                                    "
                                    @blur="touched.password = true"
                                />
                                <button
                                    type="button"
                                    data-testid="educator-toggle-password"
                                    :aria-label="
                                        showPassword
                                            ? 'Hide password'
                                            : 'Show password'
                                    "
                                    :aria-pressed="showPassword"
                                    class="absolute inset-y-0 right-1 my-auto inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full text-zinc-400 transition hover:text-zinc-700 focus-visible:ring-2 focus-visible:ring-zinc-400/50 focus-visible:outline-none dark:text-zinc-500 dark:hover:text-zinc-200"
                                    @click="showPassword = !showPassword"
                                >
                                    <EyeOff
                                        v-if="showPassword"
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                    <Eye
                                        v-else
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                            <p
                                v-if="visibleError('password')"
                                id="educator-password-error"
                                data-testid="educator-password-error"
                                class="mt-1 pl-3 text-[11.5px] font-medium text-rose-500 dark:text-rose-400"
                            >
                                {{ visibleError('password') }}
                            </p>
                        </div>
                        <div>
                            <label
                                for="educator-password-confirm"
                                class="sr-only"
                            >
                                Confirm password
                            </label>
                            <div class="relative">
                                <input
                                    id="educator-password-confirm"
                                    ref="passwordConfirmInputRef"
                                    v-model="passwordConfirmation"
                                    name="password_confirmation"
                                    :type="
                                        showPasswordConfirmation
                                            ? 'text'
                                            : 'password'
                                    "
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    enterkeyhint="next"
                                    placeholder="Confirm password"
                                    data-testid="educator-password-confirm-input"
                                    :aria-invalid="
                                        visibleError('passwordConfirmation')
                                            ? 'true'
                                            : 'false'
                                    "
                                    :aria-describedby="
                                        visibleError('passwordConfirmation')
                                            ? 'educator-password-confirm-error'
                                            : undefined
                                    "
                                    class="h-11 w-full rounded-full bg-white pr-11 pl-4 text-[13.5px] text-zinc-900 outline-none placeholder:text-zinc-400 dark:bg-zinc-900/95 dark:text-zinc-100"
                                    :class="
                                        inputStateClass(
                                            Boolean(
                                                visibleError(
                                                    'passwordConfirmation',
                                                ),
                                            ),
                                        )
                                    "
                                    @blur="touched.passwordConfirmation = true"
                                />
                                <button
                                    type="button"
                                    data-testid="educator-toggle-password-confirm"
                                    :aria-label="
                                        showPasswordConfirmation
                                            ? 'Hide confirm password'
                                            : 'Show confirm password'
                                    "
                                    :aria-pressed="showPasswordConfirmation"
                                    class="absolute inset-y-0 right-1 my-auto inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full text-zinc-400 transition hover:text-zinc-700 focus-visible:ring-2 focus-visible:ring-zinc-400/50 focus-visible:outline-none dark:text-zinc-500 dark:hover:text-zinc-200"
                                    @click="
                                        showPasswordConfirmation =
                                            !showPasswordConfirmation
                                    "
                                >
                                    <EyeOff
                                        v-if="showPasswordConfirmation"
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                    <Eye
                                        v-else
                                        class="h-4 w-4"
                                        aria-hidden="true"
                                    />
                                </button>
                            </div>
                            <p
                                v-if="visibleError('passwordConfirmation')"
                                id="educator-password-confirm-error"
                                data-testid="educator-password-confirm-error"
                                class="mt-1 pl-3 text-[11.5px] font-medium text-rose-500 dark:text-rose-400"
                            >
                                {{ visibleError('passwordConfirmation') }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="rounded-2xl bg-white/80 p-3 text-left shadow-[0_1px_2px_rgba(0,0,0,0.04),0_0_0_1px_rgba(0,0,0,0.06)] dark:bg-zinc-900/90 dark:shadow-[0_1px_2px_rgba(0,0,0,0.35),0_0_0_1px_rgba(255,255,255,0.08)]"
                    >
                        <div class="flex items-start gap-2.5">
                            <input
                                id="educator-terms"
                                v-model="acceptedTerms"
                                name="terms"
                                type="checkbox"
                                data-testid="educator-terms-checkbox"
                                class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded border-zinc-400 text-zinc-900 accent-zinc-900 focus-visible:ring-2 focus-visible:ring-zinc-500 focus-visible:outline-none dark:border-zinc-600 dark:accent-white"
                                @change="touched.terms = true"
                            />
                            <label
                                for="educator-terms"
                                class="cursor-pointer text-[12px] leading-relaxed text-zinc-600 dark:text-zinc-300"
                            >
                                I accept the
                                <a
                                    href="/terms"
                                    target="_blank"
                                    rel="noopener"
                                    class="font-medium text-zinc-900 underline underline-offset-2 hover:opacity-80 dark:text-white"
                                >
                                    Terms and Conditions
                                </a>
                                and
                                <a
                                    href="/privacy"
                                    target="_blank"
                                    rel="noopener"
                                    class="font-medium text-zinc-900 underline underline-offset-2 hover:opacity-80 dark:text-white"
                                >
                                    Privacy Policy </a
                                >, and confirm I have authority to enroll my
                                school and obtain guardian consent for learners
                                under 18.
                            </label>
                        </div>
                        <p
                            v-if="visibleError('terms')"
                            data-testid="educator-terms-error"
                            class="mt-1.5 pl-6 text-[11.5px] font-medium text-rose-500 dark:text-rose-400"
                        >
                            {{ visibleError('terms') }}
                        </p>
                    </div>
                    <p
                        v-if="stepError"
                        class="text-right text-xs font-medium text-rose-500 dark:text-rose-400"
                    >
                        {{ stepError }}
                    </p>
                    <div class="flex justify-end">
                        <button
                            type="submit"
                            data-testid="educator-account-next"
                            class="inline-flex h-11 cursor-pointer items-center gap-2 rounded-full bg-zinc-900 px-5 text-[13.5px] font-semibold text-white shadow-sm transition hover:opacity-90 active:scale-[0.98] dark:bg-white dark:text-zinc-950"
                        >
                            Continue
                            <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>
                </form>

                <!-- Workspace Name Reply Pills -->
                <form
                    v-else-if="
                        step === 'workspace' &&
                        workspacePromptVisible &&
                        !isTyping
                    "
                    novalidate
                    class="space-y-2.5"
                    @submit.prevent="continueFromWorkspace"
                >
                    <div>
                        <label for="educator-workspace" class="sr-only">
                            School or workspace name
                        </label>
                        <input
                            id="educator-workspace"
                            ref="workspaceInputRef"
                            v-model="workspaceName"
                            name="workspace_name"
                            type="text"
                            required
                            autocomplete="organization"
                            enterkeyhint="next"
                            placeholder="e.g. St. Jude STEM High School"
                            data-testid="educator-workspace-input"
                            :aria-invalid="
                                visibleError('workspaceName') ? 'true' : 'false'
                            "
                            :aria-describedby="
                                visibleError('workspaceName')
                                    ? 'educator-workspace-error'
                                    : undefined
                            "
                            class="h-11 w-full rounded-full bg-white px-4 text-[13.5px] text-zinc-900 outline-none placeholder:text-zinc-400 dark:bg-zinc-900/95 dark:text-zinc-100"
                            :class="
                                inputStateClass(
                                    Boolean(visibleError('workspaceName')),
                                )
                            "
                            @blur="touched.workspaceName = true"
                        />
                        <p
                            v-if="visibleError('workspaceName')"
                            id="educator-workspace-error"
                            class="mt-1 pl-3 text-[11.5px] font-medium text-rose-500 dark:text-rose-400"
                        >
                            {{ visibleError('workspaceName') }}
                        </p>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <button
                            v-if="canGoBack"
                            type="button"
                            data-testid="educator-step-back"
                            class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1 rounded-full bg-zinc-200/75 px-3.5 text-[12.5px] font-medium whitespace-nowrap text-zinc-700 transition hover:bg-zinc-200 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-1 dark:ring-white/10 dark:hover:bg-zinc-800"
                            @click="goBackStep"
                        >
                            <ArrowLeft class="h-3.5 w-3.5" />
                            Back
                        </button>
                        <div v-else></div>
                        <button
                            type="submit"
                            data-testid="educator-workspace-next"
                            class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-zinc-900 px-5 text-[13px] font-semibold whitespace-nowrap text-white shadow-sm transition hover:opacity-90 active:scale-[0.98] dark:bg-white dark:text-zinc-950"
                        >
                            Continue
                            <ArrowRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <p
                        v-if="stepError"
                        class="text-right text-xs font-medium text-rose-500 dark:text-rose-400"
                    >
                        {{ stepError }}
                    </p>
                </form>

                <!-- Section Reply Pills -->
                <form
                    v-else-if="
                        step === 'section' && sectionPromptVisible && !isTyping
                    "
                    novalidate
                    class="space-y-2.5"
                    @submit.prevent="continueFromSection"
                >
                    <div class="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            data-testid="educator-level-shs"
                            class="inline-flex h-10 cursor-pointer items-center gap-1.5 rounded-full px-4 text-[13px] font-medium transition"
                            :class="
                                schoolLevel === 'senior_high'
                                    ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-950'
                                    : 'bg-zinc-200/70 text-zinc-600 hover:bg-zinc-200 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-1 dark:ring-white/10'
                            "
                            @click="schoolLevel = 'senior_high'"
                        >
                            <School class="h-3.5 w-3.5" />
                            Senior High School
                        </button>
                        <button
                            type="button"
                            data-testid="educator-level-college"
                            class="inline-flex h-10 cursor-pointer items-center gap-1.5 rounded-full px-4 text-[13px] font-medium transition"
                            :class="
                                schoolLevel === 'college'
                                    ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-950'
                                    : 'bg-zinc-200/70 text-zinc-600 hover:bg-zinc-200 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-1 dark:ring-white/10'
                            "
                            @click="schoolLevel = 'college'"
                        >
                            <GraduationCap class="h-3.5 w-3.5" />
                            College
                        </button>
                    </div>
                    <div>
                        <label for="educator-section" class="sr-only">
                            First section name
                        </label>
                        <input
                            id="educator-section"
                            ref="sectionInputRef"
                            v-model="sectionName"
                            name="section_name"
                            type="text"
                            required
                            enterkeyhint="next"
                            placeholder="First section name (e.g. STEM 11-A)"
                            data-testid="educator-section-input"
                            :aria-invalid="
                                visibleError('sectionName') ? 'true' : 'false'
                            "
                            :aria-describedby="
                                visibleError('sectionName')
                                    ? 'educator-section-error'
                                    : undefined
                            "
                            class="h-11 w-full rounded-full bg-white px-4 text-[13.5px] text-zinc-900 outline-none placeholder:text-zinc-400 dark:bg-zinc-900/95 dark:text-zinc-100"
                            :class="
                                inputStateClass(
                                    Boolean(visibleError('sectionName')),
                                )
                            "
                            @blur="touched.sectionName = true"
                        />
                        <p
                            v-if="visibleError('sectionName')"
                            id="educator-section-error"
                            class="mt-1 pl-3 text-[11.5px] font-medium text-rose-500 dark:text-rose-400"
                        >
                            {{ visibleError('sectionName') }}
                        </p>
                    </div>
                    <div class="flex justify-end">
                        <label
                            class="inline-flex cursor-pointer items-center gap-2 rounded-full bg-zinc-200/60 px-3 py-1.5 text-[12px] font-medium text-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-1 dark:ring-white/10"
                        >
                            <input
                                v-model="seedSampleContent"
                                type="checkbox"
                                class="h-3.5 w-3.5 accent-zinc-900 dark:accent-white"
                            />
                            Add sample lesson &amp; quiz
                        </label>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <button
                            v-if="canGoBack"
                            type="button"
                            data-testid="educator-step-back"
                            class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1 rounded-full bg-zinc-200/75 px-3.5 text-[12.5px] font-medium whitespace-nowrap text-zinc-700 transition hover:bg-zinc-200 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-1 dark:ring-white/10 dark:hover:bg-zinc-800"
                            @click="goBackStep"
                        >
                            <ArrowLeft class="h-3.5 w-3.5" />
                            Back
                        </button>
                        <div v-else></div>
                        <button
                            type="submit"
                            :disabled="submitting"
                            data-testid="educator-section-next"
                            class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-zinc-900 px-5 text-[13px] font-semibold whitespace-nowrap text-white shadow-sm transition hover:opacity-90 active:scale-[0.98] disabled:opacity-60 dark:bg-white dark:text-zinc-950"
                        >
                            <span>Continue</span>
                            <ArrowRight class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <p
                        v-if="stepError"
                        class="text-right text-xs font-medium text-rose-500 dark:text-rose-400"
                    >
                        {{ stepError }}
                    </p>
                </form>

                <!-- Subscribe Yes / No Reply Pills -->
                <div
                    v-else-if="
                        step === 'subscribe' &&
                        subscribePromptVisible &&
                        !isTyping
                    "
                    class="space-y-2.5"
                >
                    <div class="flex items-center justify-between gap-2">
                        <button
                            v-if="canGoBack"
                            type="button"
                            data-testid="educator-step-back"
                            aria-label="Back"
                            title="Back"
                            :disabled="submitting"
                            class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full bg-zinc-200/60 text-zinc-600 transition hover:bg-zinc-200 disabled:opacity-60 dark:bg-zinc-900/70 dark:text-zinc-400 dark:ring-1 dark:ring-white/10 dark:hover:bg-zinc-800"
                            @click="goBackStep"
                        >
                            <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        </button>
                        <div v-else></div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                :disabled="submitting"
                                data-testid="educator-subscribe-no"
                                class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-zinc-200/75 px-3.5 text-[12.5px] font-medium whitespace-nowrap text-zinc-800 transition hover:bg-zinc-200 disabled:opacity-60 dark:bg-zinc-900 dark:text-zinc-200 dark:ring-1 dark:ring-white/10 dark:hover:bg-zinc-800"
                                @click="chooseSubscribeNo"
                            >
                                <Loader2
                                    v-if="
                                        submitting && wantsToSubscribe === false
                                    "
                                    class="h-3.5 w-3.5 animate-spin"
                                />
                                <span>Start {{ trialDays }}-day trial</span>
                            </button>
                            <button
                                type="button"
                                :disabled="submitting"
                                data-testid="educator-subscribe-yes"
                                class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-zinc-900 px-4 text-[13px] font-semibold whitespace-nowrap text-white shadow-sm transition hover:opacity-90 active:scale-[0.98] disabled:opacity-60 dark:bg-white dark:text-zinc-950"
                                @click="chooseSubscribeYes"
                            >
                                Subscribe now
                                <ArrowRight
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                    </div>
                    <p
                        v-if="stepError"
                        class="text-right text-xs font-medium text-rose-500"
                    >
                        {{ stepError }}
                    </p>
                </div>

                <!-- Months Selector & Checkout Card -->
                <div
                    v-else-if="
                        step === 'months' && monthsPromptVisible && !isTyping
                    "
                    class="space-y-3"
                >
                    <div
                        class="grid grid-cols-2 gap-2 sm:grid-cols-4"
                        role="group"
                        aria-label="Subscription duration"
                    >
                        <button
                            v-for="option in durationOptions"
                            :key="option.months"
                            type="button"
                            :data-testid="`educator-months-option-${option.months}`"
                            class="flex cursor-pointer flex-col items-start rounded-2xl px-3.5 py-2.5 text-left transition"
                            :class="
                                selectedMonths === option.months
                                    ? 'bg-zinc-900 text-white shadow-sm dark:bg-white dark:text-zinc-950'
                                    : 'bg-white text-zinc-800 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_0_0_1px_rgba(0,0,0,0.08)] hover:bg-zinc-50 dark:bg-zinc-900/95 dark:text-zinc-200 dark:shadow-[0_1px_2px_rgba(0,0,0,0.35),0_0_0_1px_rgba(255,255,255,0.1)] dark:hover:bg-zinc-800/80'
                            "
                            @click="selectedMonths = option.months"
                        >
                            <span
                                class="text-[12.5px] font-semibold tabular-nums"
                            >
                                {{ option.months }} mo
                            </span>
                            <span
                                v-if="option.discountPercent > 0"
                                class="mt-0.5 text-[10.5px] font-semibold tabular-nums"
                                :class="
                                    selectedMonths === option.months
                                        ? 'text-emerald-300 dark:text-emerald-700'
                                        : 'text-emerald-600 dark:text-emerald-400'
                                "
                            >
                                Save {{ option.discountPercent }}%
                            </span>
                        </button>
                    </div>

                    <div
                        class="rounded-2xl bg-white p-3.5 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_0_0_1px_rgba(0,0,0,0.08)] dark:bg-zinc-900/95 dark:shadow-[0_1px_2px_rgba(0,0,0,0.35),0_0_0_1px_rgba(255,255,255,0.1)]"
                    >
                        <div class="flex items-center justify-between text-xs">
                            <span
                                class="font-semibold text-zinc-900 tabular-nums dark:text-zinc-100"
                            >
                                {{ selectedDurationSummary.label }}
                            </span>
                            <span
                                v-if="selectedDurationSummary.badge"
                                class="rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10.5px] font-semibold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300"
                            >
                                {{ selectedDurationSummary.badge }}
                            </span>
                        </div>
                        <input
                            v-model.number="selectedMonths"
                            type="range"
                            min="1"
                            max="12"
                            step="1"
                            aria-label="Choose number of months"
                            data-testid="educator-months-slider"
                            class="mt-2.5 h-2 w-full cursor-pointer appearance-none rounded-full bg-zinc-200 accent-zinc-900 dark:bg-zinc-700 dark:accent-white"
                        />
                        <div
                            class="mt-1 flex justify-between text-[10px] text-zinc-400 tabular-nums"
                        >
                            <span>1m</span>
                            <span>3m</span>
                            <span>6m</span>
                            <span>9m</span>
                            <span>12m</span>
                        </div>
                    </div>

                    <div
                        data-testid="educator-checkout-summary"
                        class="rounded-2xl bg-white p-4 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_0_0_1px_rgba(0,0,0,0.08)] dark:bg-zinc-900/95 dark:shadow-[0_1px_2px_rgba(0,0,0,0.35),0_0_0_1px_rgba(255,255,255,0.1)]"
                    >
                        <div class="flex items-baseline justify-between gap-4">
                            <div
                                class="text-xs text-zinc-500 dark:text-zinc-400"
                            >
                                <p
                                    class="font-medium text-zinc-700 dark:text-zinc-200"
                                >
                                    1 seat &middot;
                                    {{ selectedDurationSummary.label }} &middot;
                                    Includes {{ studentsPerSeat }} students
                                </p>
                                <p
                                    v-if="
                                        selectedDurationSummary.savingsPhp > 0
                                    "
                                    class="mt-0.5 text-[11px] font-medium text-emerald-600 tabular-nums dark:text-emerald-400"
                                >
                                    Save
                                    {{
                                        formatPhp(
                                            selectedDurationSummary.savingsPhp,
                                        )
                                    }}
                                    ({{
                                        formatPhp(
                                            selectedDurationSummary.effectiveMonthlyPhp,
                                        )
                                    }}/seat/mo)
                                </p>
                            </div>
                            <span
                                data-testid="educator-checkout-total"
                                class="text-xl font-bold tracking-tight text-zinc-950 tabular-nums dark:text-white"
                            >
                                {{
                                    formatPhp(selectedDurationSummary.totalPhp)
                                }}
                            </span>
                        </div>
                    </div>

                    <p
                        v-if="stepError"
                        class="text-right text-xs font-medium text-rose-500"
                    >
                        {{ stepError }}
                    </p>

                    <div class="flex items-center justify-between gap-2">
                        <button
                            v-if="canGoBack"
                            type="button"
                            :disabled="submitting"
                            aria-label="Back"
                            title="Back"
                            data-testid="educator-step-back"
                            class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full bg-zinc-200/60 text-zinc-600 transition hover:bg-zinc-200 disabled:opacity-60 dark:bg-zinc-900/70 dark:text-zinc-400 dark:ring-1 dark:ring-white/10 dark:hover:bg-zinc-800"
                            @click="goBackStep"
                        >
                            <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        </button>
                        <div v-else></div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                :disabled="submitting"
                                data-testid="educator-switch-to-trial"
                                class="inline-flex h-10 shrink-0 cursor-pointer items-center rounded-full bg-zinc-200/75 px-3.5 text-[12.5px] font-medium whitespace-nowrap text-zinc-700 transition hover:bg-zinc-200 disabled:opacity-60 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-1 dark:ring-white/10 dark:hover:bg-zinc-800"
                                @click="chooseSubscribeNo"
                            >
                                Free trial
                            </button>
                            <button
                                type="button"
                                :disabled="submitting"
                                data-testid="educator-checkout-btn"
                                class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-zinc-900 px-4 text-[13px] font-semibold whitespace-nowrap text-white shadow-sm transition hover:opacity-90 active:scale-[0.98] disabled:opacity-60 dark:bg-white dark:text-zinc-950"
                                @click="submitOnboarding(true)"
                            >
                                <Loader2
                                    v-if="submitting"
                                    class="h-3.5 w-3.5 animate-spin"
                                />
                                <span v-else>
                                    {{
                                        stripeConfigured
                                            ? `Pay ${formatPhp(selectedDurationSummary.totalPhp)} via Polar`
                                            : `Checkout (${formatPhp(selectedDurationSummary.totalPhp)})`
                                    }}
                                </span>
                                <ArrowRight
                                    v-if="!submitting"
                                    class="h-3.5 w-3.5"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Final Action Pills -->
                <div
                    v-else-if="step === 'done' && provisioned"
                    class="flex items-center justify-end gap-2"
                >
                    <button
                        type="button"
                        class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-zinc-200/75 px-3.5 text-[12.5px] font-medium whitespace-nowrap text-zinc-800 transition hover:bg-zinc-200 dark:bg-zinc-900 dark:text-zinc-200 dark:ring-1 dark:ring-white/10 dark:hover:bg-zinc-800"
                        @click="copyText(provisioned.section.joinCode, 'code')"
                    >
                        <Check
                            v-if="copiedCode"
                            class="h-3.5 w-3.5 text-emerald-500"
                        />
                        <Copy v-else class="h-3.5 w-3.5" />
                        {{ copiedCode ? 'Copied' : 'Copy code' }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-full bg-zinc-200/75 px-3.5 text-[12.5px] font-medium whitespace-nowrap text-zinc-800 transition hover:bg-zinc-200 dark:bg-zinc-900 dark:text-zinc-200 dark:ring-1 dark:ring-white/10 dark:hover:bg-zinc-800"
                        @click="copyText(provisioned.section.shareUrl, 'link')"
                    >
                        <Check
                            v-if="copiedLink"
                            class="h-3.5 w-3.5 text-emerald-500"
                        />
                        <Copy v-else class="h-3.5 w-3.5" />
                        {{ copiedLink ? 'Copied' : 'Copy link' }}
                    </button>
                    <a
                        :href="provisioned.adminUrl"
                        data-testid="educator-enter-admin"
                        class="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-full bg-zinc-900 px-4 text-[13px] font-semibold whitespace-nowrap text-white shadow-sm transition hover:opacity-90 active:scale-[0.98] dark:bg-white dark:text-zinc-950"
                    >
                        Open Dashboard
                        <ArrowRight class="h-3.5 w-3.5" />
                    </a>
                </div>
            </div>

            <div ref="threadEndRef"></div>
        </div>
    </div>
</template>
