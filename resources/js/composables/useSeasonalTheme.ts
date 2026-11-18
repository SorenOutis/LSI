import * as inertiaVue3 from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import { useMobile } from '@/composables/useMobile';
import type { SeasonalTheme } from '@/types/seasonalTheme';

const STORAGE_KEY = 'seasonal_effects_enabled';
const CHRISTMAS_CLASS = 'theme-christmas';

const readStoredPreference = (): boolean => {
    if (typeof window === 'undefined') {
        return true;
    }

    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        return raw === null ? true : raw === 'true';
    } catch {
        return true;
    }
};

const seasonalEffectsEnabled = ref<boolean>(readStoredPreference());

const readInertiaPage = () => {
    try {
        const getPage = (
            inertiaVue3 as {
                usePage?: () => {
                    props?: Record<string, unknown>;
                    url?: string;
                };
            }
        ).usePage;
        return typeof getPage === 'function' ? getPage() : null;
    } catch {
        return null;
    }
};

export function useSeasonalTheme() {
    const page = readInertiaPage();
    const { prefersReducedMotion } = useMobile();

    const serverTheme = computed<SeasonalTheme>(
        () =>
            (page?.props?.seasonalTheme as SeasonalTheme | undefined) ?? {
                active: false,
                theme: null,
                snow: false,
                greeting: null,
            },
    );

    const isExamRoute = computed(() => {
        const url = page?.url ?? '';
        return /^\/exams?(\/|$|\?)/i.test(url);
    });

    const isServerActive = computed(
        () =>
            serverTheme.value.active && serverTheme.value.theme === 'christmas',
    );

    const isChristmasActive = computed(
        () =>
            isServerActive.value &&
            seasonalEffectsEnabled.value &&
            !isExamRoute.value,
    );

    const isSnowActive = computed(
        () =>
            isChristmasActive.value &&
            serverTheme.value.snow &&
            !prefersReducedMotion.value,
    );

    const greeting = computed(() =>
        isChristmasActive.value
            ? (serverTheme.value.greeting ?? 'Happy Holidays')
            : null,
    );

    const syncHtmlClass = (active: boolean): void => {
        if (typeof document === 'undefined') {
            return;
        }
        document.documentElement.classList.toggle(CHRISTMAS_CLASS, active);
    };

    const setSeasonalEffects = (enabled: boolean): void => {
        seasonalEffectsEnabled.value = enabled;
        if (typeof window !== 'undefined') {
            try {
                window.localStorage.setItem(STORAGE_KEY, String(enabled));
            } catch {
                // Ignore storage quota / privacy mode errors
            }
        }
    };

    const toggleSeasonalEffects = (): void => {
        setSeasonalEffects(!seasonalEffectsEnabled.value);
    };

    onMounted(() => {
        seasonalEffectsEnabled.value = readStoredPreference();
        syncHtmlClass(isChristmasActive.value);
    });

    watch(isChristmasActive, (active) => {
        syncHtmlClass(active);
    });

    return {
        isServerActive,
        isChristmasActive,
        isSnowActive,
        seasonalEffectsEnabled,
        greeting,
        setSeasonalEffects,
        toggleSeasonalEffects,
    };
}
