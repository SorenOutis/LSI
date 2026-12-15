<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import CookieConsentBanner from '@/components/CookieConsentBanner.vue';
import ChristmasGarland from '@/components/seasonal/ChristmasGarland.vue';
import SnowfallOverlay from '@/components/seasonal/SnowfallOverlay.vue';
import SeoHead from '@/components/Seo/SeoHead.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useSeasonalTheme } from '@/composables/useSeasonalTheme';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
    /** Expand the card to a wider, landscape width (e.g. for side-by-side layouts). */
    wide?: boolean;
}>();

interface SchoolBranding {
    name?: string;
    logoUrl?: string | null;
}

const page = usePage();
const branding = (page.props.schoolBranding ?? {}) as SchoolBranding;
const logoFailed = ref(false);
const { isChristmasActive, isSnowActive } = useSeasonalTheme();
</script>

<template>
    <SeoHead noindex />
    <div
        class="theme-neutral-page relative flex min-h-svh flex-col items-center justify-center overflow-hidden bg-background px-4 py-8 sm:p-8 md:p-10"
    >
        <div
            v-if="isChristmasActive"
            class="pointer-events-none absolute inset-x-0 top-0 z-20"
        >
            <ChristmasGarland />
        </div>
        <SnowfallOverlay v-if="isSnowActive" />

        <div
            class="relative z-10 flex w-full flex-col gap-5"
            :class="wide ? 'max-w-3xl' : 'max-w-[440px]'"
        >
            <Link
                :href="home()"
                class="group inline-flex items-center gap-2.5 self-center rounded-xl px-2 py-1 transition-opacity hover:opacity-80"
            >
                <div
                    class="flex h-9 w-9 items-center justify-center overflow-hidden rounded-xl border border-border bg-card p-1"
                >
                    <img
                        v-if="branding.logoUrl && !logoFailed"
                        :src="branding.logoUrl"
                        :alt="`${branding.name || 'LSIv2'} logo`"
                        class="h-full w-full rounded-lg object-contain"
                        @error="logoFailed = true"
                    />
                    <AppLogoIcon
                        v-else
                        class="size-5 fill-current text-foreground"
                    />
                </div>
                <span
                    class="max-w-[16rem] truncate text-sm font-semibold tracking-tight text-foreground"
                >
                    {{ branding.name || 'LSIv2' }}
                </span>
            </Link>

            <div class="flex flex-col gap-4">
                <Card
                    class="surface-card relative rounded-3xl border border-border bg-card py-0 shadow-[0_20px_50px_-24px_rgb(0_0_0/0.22)]"
                >
                    <CardHeader
                        v-if="title || description"
                        class="px-6 pt-7 pb-0 sm:px-8"
                    >
                        <CardTitle class="text-xl tracking-tight">
                            {{ title }}
                        </CardTitle>
                        <CardDescription>
                            {{ description }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="px-6 py-7 sm:px-8 sm:py-8">
                        <slot />
                    </CardContent>
                </Card>

                <p class="text-center text-xs text-muted-foreground">
                    By continuing you agree to our
                    <Link
                        href="/terms"
                        class="underline underline-offset-4 hover:text-foreground"
                    >
                        Terms
                    </Link>
                    and
                    <Link
                        href="/privacy"
                        class="underline underline-offset-4 hover:text-foreground"
                    >
                        Privacy Policy</Link
                    >.
                </p>
            </div>
        </div>
        <CookieConsentBanner />
    </div>
</template>
