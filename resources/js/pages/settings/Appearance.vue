<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Snowflake } from 'lucide-vue-next';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import OnboardingTour from '@/components/OnboardingTour.vue';
import { useSeasonalTheme } from '@/composables/useSeasonalTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import type { TourStep } from '@/lib/onboarding';
import { edit } from '@/routes/appearance';
import type { BreadcrumbItem } from '@/types';

const {
    isServerActive: isSeasonalAvailable,
    seasonalEffectsEnabled,
    setSeasonalEffects,
} = useSeasonalTheme();

const breadcrumbItems: BreadcrumbItem[] = [
    {
        title: 'Appearance settings',
        href: edit(),
    },
];

// Per user + per device (localStorage) — replays on a new device.
const appearanceTourSteps: TourStep[] = [
    {
        id: 'welcome',
        title: 'Make it yours',
        body: 'This is where you control how the app looks. Your choice is saved on this device and follows you across pages.',
    },
    {
        id: 'themes',
        target: 'appearance-tabs',
        title: 'Light, dark, or system',
        body: 'Pick Light or Dark, or choose System to follow your device automatically. Every page — dashboard, activities, grades and chats — adapts instantly.',
    },
];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbItems">
        <Head title="Appearance settings" />

        <h1 class="sr-only">Appearance settings</h1>

        <SettingsLayout>
            <div class="space-y-6">
                <Heading
                    variant="small"
                    title="Appearance settings"
                    description="Update your account's appearance settings"
                />
                <div data-tour="appearance-tabs" class="inline-block">
                    <AppearanceTabs />
                </div>

                <div
                    v-if="isSeasonalAvailable"
                    class="flex items-center justify-between gap-4 rounded-xl border border-border bg-card p-4"
                >
                    <div class="flex items-start gap-3">
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand/10 text-brand"
                        >
                            <Snowflake class="h-4 w-4" />
                        </div>
                        <div>
                            <p class="text-sm font-semibold text-foreground">
                                Seasonal Christmas effects
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Show festive colors, garland, and falling snow
                                while the holiday season is active.
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="seasonalEffectsEnabled"
                        class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border-2 border-transparent transition-colors focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                        :class="
                            seasonalEffectsEnabled
                                ? 'bg-brand'
                                : 'bg-muted-foreground/30'
                        "
                        @click="setSeasonalEffects(!seasonalEffectsEnabled)"
                    >
                        <span class="sr-only">Toggle seasonal effects</span>
                        <span
                            class="pointer-events-none inline-block h-5 w-5 rounded-full bg-white shadow-sm transition-transform"
                            :class="
                                seasonalEffectsEnabled
                                    ? 'translate-x-5'
                                    : 'translate-x-0'
                            "
                        />
                    </button>
                </div>
            </div>
        </SettingsLayout>

        <!-- First-visit walkthrough (per user, per device) -->
        <OnboardingTour
            tour-id="appearance"
            :steps="appearanceTourSteps"
            :start-delay="700"
        />
    </AppLayout>
</template>
