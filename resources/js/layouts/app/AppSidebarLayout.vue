<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, useSlots, watch } from 'vue';
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import CookieConsentBanner from '@/components/CookieConsentBanner.vue';
import PaymentConfirmationModal from '@/components/courses/PaymentConfirmationModal.vue';
import type { PaymentConfirmationData } from '@/components/courses/PaymentConfirmationModal.vue';
import FloatingWidget from '@/components/FloatingWidget.vue';
import MobileNav from '@/components/MobileNav.vue';
import ChristmasGarland from '@/components/seasonal/ChristmasGarland.vue';
import SnowfallOverlay from '@/components/seasonal/SnowfallOverlay.vue';
import SeoHead from '@/components/Seo/SeoHead.vue';
import WhatsNewModal from '@/components/WhatsNewModal.vue';
import { useLoader } from '@/composables/useLoader';
import { useSeasonalTheme } from '@/composables/useSeasonalTheme';
import { consumeDestinationReveal } from '@/lib/destinationReveal';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
    hideSidebar?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
    hideSidebar: false,
});

const slots = useSlots();

const { isChristmasActive, isSnowActive } = useSeasonalTheme();

const { isVisible: isLoaderVisible } = useLoader();
const isRevealingDestination = ref(false);
let destinationRevealTimer: number | null = null;

/**
 * Reveal the page content once the curtain loader lifts, but only when the
 * student picked this page from the creator chat.
 */
const playDestinationReveal = async (): Promise<void> => {
    if (!consumeDestinationReveal()) {
        return;
    }

    if (
        typeof window !== 'undefined' &&
        window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
    ) {
        return;
    }

    if (destinationRevealTimer !== null) {
        window.clearTimeout(destinationRevealTimer);
        destinationRevealTimer = null;
    }

    isRevealingDestination.value = false;
    await nextTick();
    isRevealingDestination.value = true;
    destinationRevealTimer = window.setTimeout(() => {
        isRevealingDestination.value = false;
        destinationRevealTimer = null;
    }, 700);
};

watch(
    isLoaderVisible,
    (visible) => {
        if (!visible) {
            void playDestinationReveal();
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (destinationRevealTimer !== null) {
        window.clearTimeout(destinationRevealTimer);
        destinationRevealTimer = null;
    }
});

const page = usePage();
const paymentConfirmation = computed(
    () =>
        (page.props.paymentConfirmation as
            | PaymentConfirmationData
            | null
            | undefined) ?? null,
);
const dismissedPaymentRef = ref<string | null>(null);
const paymentConfirmationOpen = computed(
    () =>
        Boolean(paymentConfirmation.value) &&
        paymentConfirmation.value?.reference !== dismissedPaymentRef.value,
);
const closePaymentConfirmation = (): void => {
    dismissedPaymentRef.value = paymentConfirmation.value?.reference ?? null;
};
watch(paymentConfirmation, (next) => {
    if (next && next.reference !== dismissedPaymentRef.value) {
        dismissedPaymentRef.value = null;
    }
});
const currentStudentPage = computed(
    () => page.props.studentPageControls?.current,
);
const isStaff = computed(
    () =>
        Boolean(page.props.auth?.user?.is_admin) ||
        Boolean(page.props.auth?.user?.is_super_admin),
);
const isLearningRoute = computed(() =>
    /^\/(study|courses)(\/|$)/.test(page.url.split('?')[0]),
);
const isBlurred = computed(
    () => !isStaff.value && currentStudentPage.value?.mode === 'blurred',
);
const blurMessage = computed(
    () =>
        currentStudentPage.value?.message ||
        'This page is temporarily blurred by your teacher.',
);
const contentClass = computed(() =>
    [
        'pb-[calc(4.5rem+env(safe-area-inset-bottom,0px))] md:pb-0',
        // clip, not hidden: hidden makes this the scroll container and breaks
        // the sticky rails in lessons and course overviews.
        isLearningRoute.value ? 'overflow-x-clip' : 'overflow-x-hidden',
        props.hideSidebar ? 'w-full ml-0' : '',
    ]
        .filter(Boolean)
        .join(' '),
);
</script>

<template>
    <SeoHead noindex />
    <AppShell variant="sidebar">
        <AppSidebar v-if="!props.hideSidebar">
            <template v-if="slots['chat-navigation']" #chat-navigation>
                <slot name="chat-navigation" />
            </template>
        </AppSidebar>
        <AppContent variant="sidebar" :class="contentClass">
            <AppSidebarHeader
                v-if="!props.hideSidebar"
                :breadcrumbs="props.breadcrumbs"
            />
            <ChristmasGarland v-if="isChristmasActive && !isLearningRoute" />
            <div class="relative min-h-0 flex-1">
                <div
                    :class="{
                        'pointer-events-none blur-md select-none': isBlurred,
                        'destination-reveal': isRevealingDestination,
                    }"
                >
                    <slot />
                </div>

                <div
                    v-if="isBlurred"
                    class="absolute inset-0 z-40 flex items-center justify-center bg-background/35 px-4 backdrop-blur-sm"
                >
                    <section
                        class="w-full max-w-md rounded-lg border border-border bg-card/95 p-6 text-center shadow-lg"
                    >
                        <p
                            class="text-xs font-bold tracking-[0.25em] text-primary uppercase"
                        >
                            Page Blurred
                        </p>
                        <h2 class="mt-3 text-xl font-bold tracking-tight">
                            {{ currentStudentPage?.label }}
                        </h2>
                        <p class="mt-2 text-sm leading-6 text-muted-foreground">
                            {{ blurMessage }}
                        </p>
                    </section>
                </div>
            </div>
            <MobileNav v-if="!props.hideSidebar" />
            <FloatingWidget />
            <CookieConsentBanner />
            <WhatsNewModal />
            <PaymentConfirmationModal
                :open="paymentConfirmationOpen"
                :confirmation="paymentConfirmation"
                @close="closePaymentConfirmation"
            />
            <SnowfallOverlay v-if="isSnowActive && !isLearningRoute" />
        </AppContent>
    </AppShell>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .destination-reveal {
        animation: destination-reveal-in 620ms cubic-bezier(0.22, 1, 0.36, 1)
            backwards;
    }
}

@keyframes destination-reveal-in {
    from {
        opacity: 0;
        transform: translateY(14px) scale(0.985);
    }

    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}
</style>
