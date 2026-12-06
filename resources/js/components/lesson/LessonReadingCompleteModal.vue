<script setup lang="ts">
import { ArrowRight, CheckCheck } from 'lucide-vue-next';
import { computed } from 'vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';
import { Button } from '@/components/ui/button';

interface ReadingCompleteDeck {
    title: string;
    unseen: number;
    learnable: boolean;
}

const props = defineProps<{
    open: boolean;
    topics: number;
    deck: ReadingCompleteDeck | null;
}>();

const emit = defineEmits<{
    close: [];
    start: [];
}>();

const newCards = computed(() => props.deck?.unseen ?? 0);

const description = computed(() => {
    const reading =
        props.topics === 1 ? 'the reading' : `all ${props.topics} topics`;

    if (newCards.value === 0) {
        return `Nice work — you finished ${reading}. The flashcards are ready for a quick review.`;
    }

    const cards = `${newCards.value} new flashcard${newCards.value === 1 ? '' : 's'}`;

    return `Nice work — you finished ${reading}. You can now answer ${cards}.`;
});

const newCardsLabel = computed(() =>
    newCards.value === 0
        ? 'Ready to review'
        : `${newCards.value} new card${newCards.value === 1 ? '' : 's'}`,
);

const primaryLabel = computed(() =>
    props.deck?.learnable ? 'Start to answer' : 'Review cards',
);
</script>

<template>
    <ResponsiveModal
        :open="open"
        title="Reading complete"
        :description="description"
        content-class="border-border/70 bg-card shadow-2xl sm:max-w-md"
        @close="emit('close')"
    >
        <div
            v-if="deck"
            class="flex items-center gap-3 rounded-2xl border border-border/50 bg-muted/40 p-4"
        >
            <span
                class="grid size-10 shrink-0 place-items-center rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400"
            >
                <CheckCheck class="size-5" />
            </span>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold text-foreground">
                    {{ deck.title }}
                </p>
                <p class="mt-0.5 text-xs text-muted-foreground">
                    {{ newCardsLabel }}
                </p>
            </div>
        </div>

        <template #footer>
            <Button
                type="button"
                variant="outline"
                class="min-h-11 w-full sm:w-auto"
                @click="emit('close')"
            >
                Not now
            </Button>
            <Button
                type="button"
                class="min-h-11 w-full sm:w-auto"
                data-testid="reading-complete-start"
                @click="emit('start')"
            >
                {{ primaryLabel }}
                <ArrowRight class="size-4" />
            </Button>
        </template>
    </ResponsiveModal>
</template>
