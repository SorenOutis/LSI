<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { LoaderCircle, LogOut } from 'lucide-vue-next';
import { ref } from 'vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';
import { Button } from '@/components/ui/button';
import { isStandaloneDisplay } from '@/composables/useCommunityPwa';
import { logout } from '@/routes';

type Props = {
    open: boolean;
};

defineProps<Props>();

const emit = defineEmits<{
    close: [];
}>();

const loggingOut = ref(false);

const close = () => {
    if (loggingOut.value) return;

    emit('close');
};

const confirmLogout = () => {
    if (loggingOut.value) return;

    loggingOut.value = true;
    sessionStorage.setItem('logged_out', 'true');

    const payload = isStandaloneDisplay() ? { app: 'community' } : {};

    router.post(logout(), payload, {
        onFinish: () => {
            loggingOut.value = false;
            emit('close');
        },
    });
};
</script>

<template>
    <ResponsiveModal
        :open="open"
        content-class="w-[92vw] max-w-[400px] overflow-hidden rounded-3xl border border-border bg-card p-6 shadow-[0_24px_60px_-24px_rgb(0_0_0/0.35)] sm:p-7"
        @close="close"
    >
        <div class="px-1 sm:px-0">
            <div class="flex items-center gap-3.5">
                <div
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-destructive/10 text-destructive"
                    aria-hidden="true"
                >
                    <LogOut class="h-5 w-5" />
                </div>
                <div class="min-w-0">
                    <h2
                        class="text-lg leading-tight font-semibold tracking-tight text-foreground"
                    >
                        Sign out?
                    </h2>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        Your progress is saved for next time.
                    </p>
                </div>
            </div>

            <div class="mt-6 grid grid-cols-2 gap-2.5">
                <Button
                    type="button"
                    variant="outline"
                    class="h-11 rounded-xl font-medium"
                    :disabled="loggingOut"
                    data-test="logout-cancel-button"
                    @click="close"
                >
                    Stay signed in
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    class="h-11 rounded-xl font-semibold"
                    :disabled="loggingOut"
                    data-test="logout-confirm-button"
                    @click="confirmLogout"
                >
                    <LoaderCircle
                        v-if="loggingOut"
                        class="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    <LogOut v-else class="size-4" aria-hidden="true" />
                    {{ loggingOut ? 'Signing out…' : 'Sign out' }}
                </Button>
            </div>
        </div>
    </ResponsiveModal>
</template>
