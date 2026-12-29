<script setup lang="ts">
import { X } from 'lucide-vue-next';
import { onBeforeUnmount, ref, watch } from 'vue';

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

const dialogEl = ref<HTMLDialogElement | null>(null);

const syncDialog = (isOpen: boolean): void => {
    const dialog = dialogEl.value;
    if (!dialog) {
        return;
    }

    if (isOpen) {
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
};

watch(
    () => props.open,
    (isOpen) => syncDialog(isOpen),
    { immediate: true },
);

onBeforeUnmount(() => {
    syncDialog(false);
});

const handleBackdropClick = (event: MouseEvent): void => {
    if (event.target === dialogEl.value) {
        emit('close');
    }
};

const handleCancel = (event: Event): void => {
    event.preventDefault();
    emit('close');
};
</script>

<template>
    <dialog
        ref="dialogEl"
        :data-testid="props.testId"
        :aria-label="props.title"
        class="dashboard-quick-modal m-auto w-[calc(100%-2rem)] overflow-visible bg-transparent p-0 text-foreground"
        :class="props.maxWidthClass"
        @click="handleBackdropClick"
        @cancel="handleCancel"
    >
        <div
            class="max-h-[85vh] overflow-y-auto rounded-[28px] border border-border/80 bg-card p-5 shadow-[0_24px_80px_rgba(0,0,0,0.42)] sm:p-6 dark:border-white/[0.1] dark:bg-[#111113]"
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
                    class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-full border border-border/70 bg-background/70 text-muted-foreground transition hover:bg-muted hover:text-foreground dark:border-white/10 dark:bg-white/[0.05]"
                    @click="emit('close')"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <slot />
        </div>
    </dialog>
</template>

<style scoped>
.dashboard-quick-modal::backdrop {
    background: rgb(0 0 0 / 0.55);
    backdrop-filter: blur(10px);
}

@media (prefers-reduced-motion: no-preference) {
    .dashboard-quick-modal[open] {
        animation: quick-modal-in 200ms cubic-bezier(0.22, 1, 0.36, 1) backwards;
    }

    @keyframes quick-modal-in {
        from {
            opacity: 0;
            transform: translateY(8px) scale(0.98);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }
}
</style>
