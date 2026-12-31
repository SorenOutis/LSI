<script setup lang="ts">
import { X } from 'lucide-vue-next';
import { onBeforeUnmount, onMounted, watch } from 'vue';
import { getLenis } from '@/composables/useLenis';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        subtitle?: string | null;
        testId?: string;
        maxWidthClass?: string;
    }>(),
    {
        subtitle: null,
        testId: 'dashboard-quick-modal',
        maxWidthClass: 'max-w-xl',
    },
);

const emit = defineEmits<{
    close: [];
}>();

// Close on Escape only when no other dialog (e.g. XP History /
// Streak Calendar rendered by ResponsiveModal) is open on top of this modal.
const handleKeydown = (event: KeyboardEvent): void => {
    if (!props.open || event.key !== 'Escape') {
        return;
    }

    const otherDialogs = Array.from(
        document.querySelectorAll('[role="dialog"], dialog[open]'),
    ).filter((el) => el.getAttribute('data-testid') !== props.testId);

    if (otherDialogs.length > 0) {
        return;
    }

    emit('close');
};

watch(
    () => props.open,
    (isOpen) => {
        if (typeof document !== 'undefined') {
            document.body.style.overflow = isOpen ? 'hidden' : '';
            if (isOpen) {
                getLenis()?.stop();
            } else {
                getLenis()?.start();
            }
        }
    },
    { immediate: true },
);

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
    if (typeof document !== 'undefined') {
        document.body.style.overflow = '';
        if (props.open) {
            getLenis()?.start();
        }
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="props.open"
            :data-testid="props.testId"
            data-lenis-prevent
            role="dialog"
            aria-modal="true"
            :aria-label="props.title"
            class="fixed inset-0 z-40 flex items-center justify-center bg-black/60 p-4 backdrop-blur-[4px]"
            @click.self="emit('close')"
        >
            <div
                data-lenis-prevent
                @wheel.stop
                class="dashboard-quick-modal-panel max-h-[85vh] w-full overflow-y-auto overscroll-contain rounded-2xl border border-border/80 bg-card p-5 text-foreground shadow-[0_20px_50px_-12px_rgba(0,0,0,0.55)] sm:p-6 dark:border-white/[0.08] dark:bg-[#111113]"
                :class="props.maxWidthClass"
            >
                <div class="mb-4 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            class="text-[18px] font-semibold tracking-tight text-foreground"
                        >
                            {{ props.title }}
                        </h2>
                        <p
                            v-if="props.subtitle"
                            class="mt-0.5 text-[12.5px] text-muted-foreground"
                        >
                            {{ props.subtitle }}
                        </p>
                    </div>
                    <button
                        type="button"
                        aria-label="Close modal"
                        :data-testid="`${props.testId}-close`"
                        class="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                        @click="emit('close')"
                    >
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <slot />
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
@media (prefers-reduced-motion: no-preference) {
    .dashboard-quick-modal-panel {
        animation: quick-modal-in 0.18s cubic-bezier(0.23, 1, 0.32, 1) backwards;
    }
}

@keyframes quick-modal-in {
    from {
        opacity: 0;
        transform: translateY(8px) scale(0.97);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}
</style>
