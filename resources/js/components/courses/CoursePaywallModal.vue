<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AlertCircle,
    Check,
    CheckCircle2,
    CreditCard,
    Info,
    KeyRound,
    Loader2,
    Lock,
    ShieldCheck,
    Sparkles,
    Smartphone,
    Ticket,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

export interface CoursePaywallState {
    locked: boolean;
    isGuest: boolean;
    hasPaidAccess: boolean;
    freeModulesCount: number;
    lockedModulesCount: number;
    priceLabel: string;
    certificateReleasePriceLabel?: string;
    sectionCertificatePaymentRequired?: boolean;
    checkoutUrl: string;
    joinSectionUrl: string;
    stripeEnabled?: boolean;
    courseUuid?: string;
    returnTo?: 'dashboard' | 'study';
}

export interface PaymentNoticeData {
    tone: 'neutral' | 'warning';
    title: string;
    message: string;
}

const props = defineProps<{
    open: boolean;
    paywall: CoursePaywallState;
    courseName: string;
    initialTab?: 'checkout' | 'section';
    notice?: PaymentNoticeData | null;
}>();

const emit = defineEmits<{
    close: [];
    unlocked: [];
}>();

const page = usePage();
const dialogEl = ref<HTMLDialogElement | null>(null);
const activeTab = ref<'checkout' | 'section'>(props.initialTab ?? 'checkout');

const paymentMethod = ref<'gcash' | 'maya' | 'card'>('gcash');
const billingName = ref(
    String((page.props.auth as { user?: { name?: string } })?.user?.name ?? ''),
);
const checkoutLoading = ref(false);
const checkoutError = ref('');

const joinCode = ref('');
const joinLoading = ref(false);
const joinError = ref('');

const successMessage = ref('');
const isStripeEnabled = computed(() => Boolean(props.paywall.stripeEnabled));

interface AppliedVoucher {
    code: string;
    name: string | null;
    discountLabel: string;
    originalPriceLabel: string;
    finalPriceLabel: string;
    isFree: boolean;
}

const showVoucherInput = ref(false);
const voucherInput = ref('');
const voucherLoading = ref(false);
const voucherError = ref('');
const appliedVoucher = ref<AppliedVoucher | null>(null);

const effectivePriceLabel = computed(
    () => appliedVoucher.value?.finalPriceLabel ?? props.paywall.priceLabel,
);

const applyVoucher = async (): Promise<void> => {
    const code = voucherInput.value.trim().toUpperCase();
    if (!code) {
        voucherError.value = 'Enter a voucher code.';
        return;
    }

    voucherError.value = '';
    voucherLoading.value = true;

    try {
        const response = await axios.post<AppliedVoucher>('/vouchers/preview', {
            voucher_code: code,
            purpose: 'course_access',
        });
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

const clearVoucher = (): void => {
    appliedVoucher.value = null;
    voucherInput.value = '';
    voucherError.value = '';
};

const methods = computed(() => [
    {
        id: 'gcash' as const,
        label: 'GCash',
        hint: 'Instant demo confirmation',
        icon: Smartphone,
    },
    {
        id: 'maya' as const,
        label: 'Maya',
        hint: 'Instant demo confirmation',
        icon: Smartphone,
    },
    {
        id: 'card' as const,
        label: 'Card',
        hint: 'Visa / Mastercard (demo)',
        icon: CreditCard,
    },
]);

watch(
    () => props.open,
    (isOpen) => {
        const dialog = dialogEl.value;
        if (!dialog) {
            return;
        }

        if (isOpen) {
            activeTab.value = props.initialTab ?? 'checkout';
            checkoutError.value = '';
            joinError.value = '';
            successMessage.value = '';
            voucherError.value = '';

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
    },
);

watch(
    () => props.initialTab,
    (tab) => {
        if (tab) {
            activeTab.value = tab;
        }
    },
);

onBeforeUnmount(() => {
    const dialog = dialogEl.value;
    if (dialog?.open && typeof dialog.close === 'function') {
        dialog.close();
    }
});

const close = (): void => {
    emit('close');
};

const submitCheckout = (): void => {
    checkoutError.value = '';

    if (appliedVoucher.value?.isFree) {
        checkoutLoading.value = true;

        router.post(
            props.paywall.checkoutUrl,
            {
                voucher_code: appliedVoucher.value.code,
                course_uuid: props.paywall.courseUuid ?? null,
                return_to: props.paywall.returnTo ?? null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    successMessage.value =
                        'Voucher applied! Full course access unlocked.';
                    emit('unlocked');
                    emit('close');
                },
                onError: (errors) => {
                    checkoutError.value =
                        (errors.voucher_code as string) ||
                        'Could not redeem this voucher. Please try again.';
                },
                onFinish: () => {
                    checkoutLoading.value = false;
                },
            },
        );
        return;
    }

    if (isStripeEnabled.value) {
        checkoutLoading.value = true;

        router.post(
            props.paywall.checkoutUrl,
            {
                voucher_code: appliedVoucher.value?.code ?? null,
                course_uuid: props.paywall.courseUuid ?? null,
                return_to: props.paywall.returnTo ?? null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    const flashError = (
                        page.props as { flash?: { error?: string | null } }
                    )?.flash?.error;
                    if (flashError) {
                        checkoutError.value = flashError;
                    }
                },
                onError: (errors) => {
                    checkoutError.value =
                        (errors.checkout as string) ||
                        (errors.voucher_code as string) ||
                        (errors.course_uuid as string) ||
                        'Could not start Polar checkout. Please try again.';
                },
                onFinish: () => {
                    checkoutLoading.value = false;
                },
            },
        );
        return;
    }

    const name = billingName.value.trim();

    if (!name) {
        checkoutError.value = 'Please enter your billing name.';
        return;
    }

    checkoutLoading.value = true;

    router.post(
        props.paywall.checkoutUrl,
        {
            payment_method: paymentMethod.value,
            billing_name: name,
            voucher_code: appliedVoucher.value?.code ?? null,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                successMessage.value =
                    'Full course access unlocked! Loading all modules...';
                emit('unlocked');
                emit('close');
            },
            onError: (errors) => {
                checkoutError.value =
                    (errors.billing_name as string) ||
                    (errors.payment_method as string) ||
                    'Could not complete checkout. Please try again.';
            },
            onFinish: () => {
                checkoutLoading.value = false;
            },
        },
    );
};

const submitJoinSection = async (): Promise<void> => {
    joinError.value = '';
    const code = joinCode.value.trim();

    if (!code) {
        joinError.value = 'Enter the join code from your teacher.';
        return;
    }

    joinLoading.value = true;

    try {
        await axios.post(props.paywall.joinSectionUrl, { join_code: code });
        successMessage.value = 'Section joined! Unlocking all modules...';
        router.reload({
            onFinish: () => {
                emit('unlocked');
                emit('close');
            },
        });
    } catch (error: unknown) {
        const message = (
            error as { response?: { data?: { message?: string } } }
        )?.response?.data?.message;
        joinError.value =
            message ||
            'That join code was not found. Double-check it with your teacher.';
    } finally {
        joinLoading.value = false;
    }
};
</script>

<template>
    <dialog
        ref="dialogEl"
        data-testid="course-paywall-modal"
        class="paywall-dialog m-auto w-[min(calc(100vw-1.5rem),30rem)] overflow-hidden rounded-3xl border border-border/80 bg-card p-0 text-foreground shadow-2xl"
        aria-labelledby="course-paywall-title"
        @cancel.prevent="close"
        @close="close"
    >
        <div class="p-5 sm:p-6">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-amber-500/15 text-amber-600 dark:text-amber-400"
                    >
                        <Lock class="h-5 w-5" />
                    </span>
                    <div>
                        <p
                            class="text-[10px] font-semibold tracking-[0.14em] text-muted-foreground uppercase"
                        >
                            Unlock Full Course
                        </p>
                        <h2
                            id="course-paywall-title"
                            class="mt-0.5 text-lg font-semibold tracking-tight"
                        >
                            Continue beyond Module 1
                        </h2>
                        <p
                            class="mt-1 text-xs leading-relaxed text-muted-foreground"
                        >
                            <template v-if="paywall.lockedModulesCount > 0">
                                You have free access to Module 1 of
                                <span class="font-medium text-foreground">{{
                                    courseName
                                }}</span
                                >. Upgrade to LSI Pro to unlock all
                                {{ paywall.lockedModulesCount }} remaining
                                {{
                                    paywall.lockedModulesCount === 1
                                        ? 'module'
                                        : 'modules'
                                }}
                                and verified certificates — or join a class
                                section to unlock course modules for free.
                            </template>
                            <template v-else>
                                You have free access to Module 1 across
                                <span class="font-medium text-foreground">{{
                                    courseName
                                }}</span
                                >. Upgrade to LSI Pro to unlock every module and
                                verified certificates — or join a class section
                                to unlock course modules for free.
                            </template>
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    aria-label="Close unlock dialog"
                    class="inline-flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted/80 hover:text-foreground focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none"
                    @click="close"
                >
                    <X class="h-4.5 w-4.5" />
                </button>
            </div>

            <div
                v-if="notice"
                data-testid="paywall-notice"
                class="mt-4 flex items-start gap-2.5 rounded-2xl border px-3.5 py-3 text-xs leading-relaxed"
                :class="
                    notice.tone === 'warning'
                        ? 'border-amber-500/30 bg-amber-500/10 text-amber-900 dark:text-amber-200'
                        : 'border-border/70 bg-muted/45 text-muted-foreground'
                "
            >
                <AlertCircle
                    v-if="notice.tone === 'warning'"
                    class="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400"
                />
                <Info
                    v-else
                    class="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
                />
                <div>
                    <p class="font-semibold text-foreground">
                        {{ notice.title }}
                    </p>
                    <p class="mt-0.5">{{ notice.message }}</p>
                </div>
            </div>

            <div
                class="mt-5 grid grid-cols-2 gap-1.5 rounded-2xl border border-border/70 bg-muted/50 p-1"
                role="tablist"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'checkout'"
                    data-testid="paywall-tab-checkout"
                    class="flex min-h-10 cursor-pointer items-center justify-center gap-1.5 rounded-xl text-xs font-semibold transition-colors"
                    :class="
                        activeTab === 'checkout'
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'checkout'"
                >
                    <Sparkles class="h-3.5 w-3.5" />
                    Pay {{ paywall.priceLabel }}
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'section'"
                    data-testid="paywall-tab-section"
                    class="flex min-h-10 cursor-pointer items-center justify-center gap-1.5 rounded-xl text-xs font-semibold transition-colors"
                    :class="
                        activeTab === 'section'
                            ? 'bg-card text-foreground shadow-xs'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="activeTab = 'section'"
                >
                    <KeyRound class="h-3.5 w-3.5" />
                    Join Section (Free)
                </button>
            </div>

            <div
                v-if="successMessage"
                class="mt-4 flex items-center gap-2 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3.5 py-2.5 text-xs font-medium text-emerald-700 dark:text-emerald-300"
            >
                <CheckCircle2 class="h-4 w-4 shrink-0" />
                {{ successMessage }}
            </div>

            <form
                v-if="activeTab === 'checkout'"
                class="mt-5 space-y-4"
                @submit.prevent="submitCheckout"
            >
                <template v-if="isStripeEnabled">
                    <div
                        class="overflow-hidden rounded-2xl border border-border/70 bg-muted/35"
                    >
                        <div
                            class="flex items-center justify-between gap-3 border-b border-border/60 px-4 py-3.5"
                        >
                            <div>
                                <p
                                    class="text-sm font-semibold text-foreground"
                                >
                                    LSI Full Course Access
                                </p>
                                <p class="text-[11px] text-muted-foreground">
                                    One-time &middot; All courses
                                </p>
                            </div>
                            <span
                                class="text-lg font-bold tracking-tight text-foreground tabular-nums"
                            >
                                {{ effectivePriceLabel }}
                            </span>
                        </div>
                        <ul
                            class="divide-y divide-border/50 text-xs text-foreground/90"
                        >
                            <li class="flex items-center gap-2.5 px-4 py-2.5">
                                <span
                                    class="flex h-4.5 w-4.5 shrink-0 items-center justify-center rounded-full bg-emerald-500/12 text-emerald-600 dark:text-emerald-400"
                                >
                                    <Check class="h-3 w-3 stroke-[2.5]" />
                                </span>
                                All remaining modules unlocked immediately
                            </li>
                            <li class="flex items-center gap-2.5 px-4 py-2.5">
                                <span
                                    class="flex h-4.5 w-4.5 shrink-0 items-center justify-center rounded-full bg-emerald-500/12 text-emerald-600 dark:text-emerald-400"
                                >
                                    <Check class="h-3 w-3 stroke-[2.5]" />
                                </span>
                                Interactive practice labs &amp; mastery decks
                            </li>
                            <li class="flex items-center gap-2.5 px-4 py-2.5">
                                <span
                                    class="flex h-4.5 w-4.5 shrink-0 items-center justify-center rounded-full bg-emerald-500/12 text-emerald-600 dark:text-emerald-400"
                                >
                                    <Check class="h-3 w-3 stroke-[2.5]" />
                                </span>
                                Verified QR-coded completion certificates
                            </li>
                            <li class="flex items-center gap-2.5 px-4 py-2.5">
                                <span
                                    class="flex h-4.5 w-4.5 shrink-0 items-center justify-center rounded-full bg-emerald-500/12 text-emerald-600 dark:text-emerald-400"
                                >
                                    <Check class="h-3 w-3 stroke-[2.5]" />
                                </span>
                                Future courses &amp; upcoming platform upgrades
                                included
                            </li>
                        </ul>
                    </div>

                    <p
                        class="flex items-center justify-center gap-1.5 text-[11px] text-muted-foreground"
                    >
                        <ShieldCheck
                            class="h-3.5 w-3.5 shrink-0 text-emerald-600"
                        />
                        Secured by Polar &middot; No recurring subscription
                    </p>
                </template>
                <template v-else>
                    <div>
                        <p class="mb-2 text-xs font-semibold text-foreground">
                            Payment method
                        </p>
                        <div class="grid grid-cols-3 gap-2">
                            <button
                                v-for="method in methods"
                                :key="method.id"
                                type="button"
                                :data-testid="`paywall-method-${method.id}`"
                                class="flex cursor-pointer flex-col items-center gap-1.5 rounded-2xl border p-3 text-center transition-colors"
                                :class="
                                    paymentMethod === method.id
                                        ? 'border-brand bg-brand/10 text-foreground'
                                        : 'border-border/70 bg-background/60 text-muted-foreground hover:border-border hover:text-foreground'
                                "
                                @click="paymentMethod = method.id"
                            >
                                <component :is="method.icon" class="h-4 w-4" />
                                <span class="text-xs font-semibold">{{
                                    method.label
                                }}</span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label
                            for="paywall-billing-name"
                            class="mb-1.5 block text-xs font-semibold text-foreground"
                        >
                            Billing name
                        </label>
                        <input
                            id="paywall-billing-name"
                            v-model="billingName"
                            type="text"
                            required
                            placeholder="Full name"
                            data-testid="paywall-billing-name"
                            class="w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm text-foreground outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
                        />
                    </div>

                    <div
                        class="flex items-start gap-2 rounded-xl border border-border/70 bg-muted/40 px-3 py-2 text-[11px] text-muted-foreground"
                    >
                        <ShieldCheck
                            class="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-600"
                        />
                        <span>
                            Built-in demo checkout — no real card or wallet will
                            be charged. Unlocks Modules 2+ across all courses
                            immediately.
                        </span>
                    </div>
                </template>

                <div
                    class="rounded-2xl border border-border/70 bg-muted/30 p-3"
                >
                    <div
                        v-if="appliedVoucher"
                        data-testid="paywall-voucher-applied"
                        class="flex items-center justify-between gap-2"
                    >
                        <div class="flex min-w-0 items-center gap-2 text-xs">
                            <Ticket
                                class="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                            />
                            <div class="min-w-0">
                                <p
                                    class="truncate font-semibold text-foreground"
                                >
                                    <span class="font-mono">{{
                                        appliedVoucher.code
                                    }}</span>
                                    applied · {{ appliedVoucher.discountLabel }}
                                </p>
                                <p class="text-[11px] text-muted-foreground">
                                    {{ appliedVoucher.originalPriceLabel }} →
                                    <strong
                                        class="text-emerald-700 dark:text-emerald-300"
                                        >{{
                                            appliedVoucher.isFree
                                                ? '₱0 (Free)'
                                                : appliedVoucher.finalPriceLabel
                                        }}</strong
                                    >
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            aria-label="Remove voucher"
                            class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                            @click="clearVoucher"
                        >
                            <X class="h-3.5 w-3.5" />
                        </button>
                    </div>
                    <template v-else>
                        <button
                            v-if="!showVoucherInput"
                            type="button"
                            data-testid="paywall-voucher-toggle"
                            class="flex w-full cursor-pointer items-center gap-1.5 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
                            @click="showVoucherInput = true"
                        >
                            <Ticket class="h-3.5 w-3.5" />
                            Have a voucher or scholarship code?
                        </button>
                        <div v-else class="space-y-2">
                            <div class="flex gap-2">
                                <input
                                    v-model="voucherInput"
                                    type="text"
                                    placeholder="Enter voucher code"
                                    data-testid="paywall-voucher-input"
                                    class="min-w-0 flex-1 rounded-xl border border-border bg-background px-3 py-2 font-mono text-xs tracking-wider text-foreground uppercase outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
                                    @keydown.enter.prevent="applyVoucher"
                                />
                                <button
                                    type="button"
                                    :disabled="voucherLoading"
                                    data-testid="paywall-voucher-apply"
                                    class="inline-flex shrink-0 cursor-pointer items-center justify-center rounded-xl bg-foreground px-3.5 py-2 text-xs font-semibold text-background transition-opacity hover:opacity-90 disabled:opacity-60"
                                    @click="applyVoucher"
                                >
                                    <Loader2
                                        v-if="voucherLoading"
                                        class="h-3.5 w-3.5 animate-spin"
                                    />
                                    <span v-else>Apply</span>
                                </button>
                            </div>
                            <p
                                v-if="voucherError"
                                data-testid="paywall-voucher-error"
                                class="text-[11px] font-medium text-rose-600 dark:text-rose-400"
                            >
                                {{ voucherError }}
                            </p>
                        </div>
                    </template>
                </div>

                <p
                    v-if="checkoutError"
                    class="text-xs font-medium text-rose-600 dark:text-rose-400"
                >
                    {{ checkoutError }}
                </p>

                <button
                    type="submit"
                    :disabled="checkoutLoading"
                    data-testid="paywall-submit-checkout"
                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-brand px-4 text-sm font-semibold text-white transition-all hover:opacity-90 focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:outline-none disabled:cursor-wait disabled:opacity-60"
                >
                    <template v-if="checkoutLoading">
                        <Loader2 class="h-4 w-4 animate-spin" />
                        <span>{{
                            isStripeEnabled && !appliedVoucher?.isFree
                                ? 'Opening Polar Checkout…'
                                : 'Processing…'
                        }}</span>
                    </template>
                    <span v-else-if="appliedVoucher?.isFree">
                        Unlock Free with Voucher ({{ appliedVoucher.code }})
                    </span>
                    <span v-else-if="isStripeEnabled">
                        Continue to Polar Checkout — {{ effectivePriceLabel }}
                    </span>
                    <span v-else>
                        Pay {{ effectivePriceLabel }} &amp; Unlock Full Access
                        (Demo)
                    </span>
                </button>
            </form>

            <form
                v-else
                class="mt-5 space-y-4"
                @submit.prevent="submitJoinSection"
            >
                <p class="text-xs leading-relaxed text-muted-foreground">
                    <template
                        v-if="
                            paywall.sectionCertificatePaymentRequired !== false
                        "
                    >
                        Enrolled in a class? Enter your instructor’s join code
                        to unlock all course modules for free. Verified
                        certificate release is
                        <span class="font-medium text-foreground">{{
                            paywall.certificateReleasePriceLabel ?? '₱199'
                        }}</span>
                        per certificate (or included free with LSI Pro).
                    </template>
                    <template v-else>
                        Enrolled in a class? Enter your instructor’s join code
                        to unlock every module and verified certificate for
                        free.
                    </template>
                </p>
                <div>
                    <label
                        for="paywall-join-code"
                        class="mb-1.5 block text-xs font-semibold text-foreground"
                    >
                        Section join code
                    </label>
                    <input
                        id="paywall-join-code"
                        v-model="joinCode"
                        type="text"
                        required
                        placeholder="e.g. JPRN-JXSZ"
                        data-testid="paywall-join-code"
                        class="w-full rounded-xl border border-border bg-background px-3.5 py-2.5 font-mono text-sm tracking-wider text-foreground uppercase outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
                    />
                </div>

                <p
                    v-if="joinError"
                    class="text-xs font-medium text-rose-600 dark:text-rose-400"
                >
                    {{ joinError }}
                </p>

                <button
                    type="submit"
                    :disabled="joinLoading"
                    data-testid="paywall-submit-join"
                    class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl bg-foreground px-4 text-sm font-semibold text-background transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    <Loader2 v-if="joinLoading" class="h-4 w-4 animate-spin" />
                    <span v-else>{{
                        paywall.sectionCertificatePaymentRequired !== false
                            ? 'Join section & unlock modules'
                            : 'Join section & unlock free'
                    }}</span>
                </button>
            </form>
        </div>
    </dialog>
</template>

<style>
.paywall-dialog:modal {
    overscroll-behavior: contain;
}

.paywall-dialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
    background: rgb(0 0 0 / 0.6);
    backdrop-filter: blur(6px);
}
</style>
