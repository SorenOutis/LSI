<script setup lang="ts">
import { ArrowRight, Check, Eye } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import ResponsiveModal from '@/components/ResponsiveModal.vue';
import { Button } from '@/components/ui/button';

export interface DeckReviewCard {
    id: number;
    front: string;
    image_url?: string | null;
    image_alt?: string | null;
    back: string;
    options?: Array<{ label: string; text: string }> | null;
}

const props = withDefaults(
    defineProps<{
        open: boolean;
        deckTitle: string;
        cards: DeckReviewCard[];
        processing?: boolean;
    }>(),
    {
        processing: false,
    },
);

const emit = defineEmits<{
    close: [];
    pass: [];
}>();

const index = ref(0);
const revealed = ref(false);

const card = computed(() => props.cards[index.value] ?? null);
const isLast = computed(() => index.value >= props.cards.length - 1);
const progress = computed(() =>
    props.cards.length === 0
        ? 0
        : Math.round(((index.value + 1) / props.cards.length) * 100),
);

const positionLabel = computed(
    () => `Card ${index.value + 1} of ${props.cards.length}`,
);

watch(
    () => props.open,
    (open) => {
        if (open) {
            index.value = 0;
            revealed.value = false;
        }
    },
);

const advance = (): void => {
    if (!revealed.value) {
        revealed.value = true;

        return;
    }

    if (!isLast.value) {
        index.value += 1;
        revealed.value = false;
    }
};

const pass = (): void => {
    if (!isLast.value || !revealed.value || props.processing) return;

    emit('pass');
};
</script>

<template>
    <ResponsiveModal
        :open="open"
        title="Review before you answer"
        :description="`Look through all ${cards.length} cards, then unlock the answer step.`"
        content-class="border-border/70 bg-card shadow-2xl sm:max-w-lg"
        @close="emit('close')"
    >
        <div v-if="card" class="space-y-4">
            <div class="flex items-center justify-between gap-3">
                <p class="text-xs font-semibold text-muted-foreground">
                    {{ positionLabel }}
                </p>
                <p class="truncate text-xs text-muted-foreground">
                    {{ deckTitle }}
                </p>
            </div>

            <div
                class="h-1.5 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                :aria-valuenow="index + 1"
                aria-valuemin="1"
                :aria-valuemax="cards.length"
                :aria-label="positionLabel"
            >
                <div
                    class="h-full rounded-full bg-foreground transition-[width] duration-200"
                    :style="{ width: `${progress}%` }"
                ></div>
            </div>

            <div
                class="flex min-h-56 flex-col justify-between rounded-2xl border border-border/60 bg-muted/30 p-5"
            >
                <div>
                    <p
                        class="text-[11px] font-bold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Front
                    </p>
                    <p
                        class="mt-2 text-lg leading-7 font-semibold whitespace-pre-line text-foreground"
                    >
                        {{ card.front }}
                    </p>
                    <img
                        v-if="card.image_url"
                        :src="card.image_url"
                        :alt="card.image_alt || 'Flashcard diagram'"
                        loading="lazy"
                        class="mx-auto mt-3 max-h-56 w-auto max-w-full rounded-xl border border-border/50 bg-white/95 object-contain"
                        data-testid="deck-review-card-image"
                    />
                    <ul
                        v-if="card.options?.length"
                        class="mt-3 space-y-1.5"
                        data-testid="deck-review-options"
                    >
                        <li
                            v-for="option in card.options"
                            :key="option.label"
                            class="flex gap-2 text-sm leading-6 text-muted-foreground"
                        >
                            <span class="font-semibold text-foreground"
                                >{{ option.label }}.</span
                            >
                            <span>{{ option.text }}</span>
                        </li>
                    </ul>
                </div>

                <div
                    v-if="revealed"
                    class="mt-6 border-t border-border/60 pt-4"
                    aria-live="polite"
                >
                    <p
                        class="text-[11px] font-bold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Back
                    </p>
                    <p
                        class="mt-2 text-sm leading-6 whitespace-pre-line text-foreground"
                    >
                        {{ card.back }}
                    </p>
                </div>
            </div>
        </div>

        <p v-else class="py-8 text-center text-sm text-muted-foreground">
            This deck has no cards to review yet.
        </p>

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
                v-if="!revealed"
                type="button"
                class="min-h-11 w-full sm:w-auto"
                data-testid="deck-review-reveal"
                @click="advance"
            >
                <Eye class="size-4" />
                Show answer
            </Button>
            <Button
                v-else-if="!isLast"
                type="button"
                class="min-h-11 w-full sm:w-auto"
                data-testid="deck-review-next"
                @click="advance"
            >
                Next card
                <ArrowRight class="size-4" />
            </Button>
            <Button
                v-else
                type="button"
                class="min-h-11 w-full sm:w-auto"
                data-testid="deck-review-pass"
                :disabled="processing"
                @click="pass"
            >
                <Check class="size-4" />
                {{ processing ? 'Unlocking…' : 'Pass review' }}
            </Button>
        </template>
    </ResponsiveModal>
</template>
