<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';

const STORAGE_KEY = 'lsi-cookie-consent';

const visible = ref(false);

const hasStoredChoice = (): boolean => {
    try {
        return localStorage.getItem(STORAGE_KEY) !== null;
    } catch {
        return false;
    }
};

const saveChoice = (): void => {
    try {
        localStorage.setItem(
            STORAGE_KEY,
            JSON.stringify({
                choice: 'acknowledged',
                at: new Date().toISOString(),
            }),
        );
    } catch {
        // Storage may be blocked. The notice simply hides for this visit.
    }

    visible.value = false;
};

const openSettings = (): void => {
    visible.value = true;
};

onMounted(() => {
    if (!hasStoredChoice()) {
        visible.value = true;
    }

    window.addEventListener('lsi:open-cookie-settings', openSettings);
});

onBeforeUnmount(() => {
    window.removeEventListener('lsi:open-cookie-settings', openSettings);
});
</script>

<template>
    <div
        v-if="visible"
        role="dialog"
        aria-live="polite"
        aria-label="Cookie notice"
        class="fixed inset-x-0 bottom-0 z-[80] px-4 pb-4 sm:px-6 sm:pb-6"
    >
        <div
            class="mx-auto flex max-w-3xl flex-col gap-4 rounded-2xl border border-border bg-card p-5 shadow-2xl sm:p-6"
        >
            <div>
                <p class="text-sm font-semibold text-foreground">
                    Cookies and ads
                </p>
                <p class="mt-1.5 text-sm leading-relaxed text-muted-foreground">
                    LSI uses strictly necessary cookies for sign in and
                    security, plus functional storage for preferences such as
                    theme. Public pages may show ads served by Google, which can
                    set advertising cookies. Read the
                    <Link
                        href="/cookies"
                        class="font-medium text-primary underline underline-offset-4 hover:text-foreground"
                    >
                        Cookie Policy
                    </Link>
                    for details and ad settings.
                </p>
            </div>
            <div class="flex justify-end">
                <button
                    type="button"
                    class="inline-flex min-h-10 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90"
                    @click="saveChoice"
                >
                    Got it
                </button>
            </div>
        </div>
    </div>
</template>
