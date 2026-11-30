<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Layers } from 'lucide-vue-next';

defineProps<{
    summary?: {
        due: number;
        new: number;
        reviews_today: number;
        xp_today: number;
        practice_today: number;
        decks: {
            id: number;
            title: string;
            slug: string;
            due: number;
            new: number;
        }[];
    };
}>();
</script>

<template>
    <div>
        <div
            v-if="!summary"
            class="surface-card p-4 text-sm text-muted-foreground"
        >
            Study is not available right now. Open the study hub from the
            sidebar.
        </div>

        <div v-else class="space-y-3 sm:space-y-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="surface-card p-4">
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        Due now
                    </p>
                    <p class="mt-1 text-2xl font-bold text-foreground">
                        {{ summary.due }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        cards ready for review
                    </p>
                </div>
                <div class="surface-card p-4">
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        New
                    </p>
                    <p class="mt-1 text-2xl font-bold text-foreground">
                        {{ summary.new }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        cards waiting to be learned
                    </p>
                </div>
                <div class="surface-card p-4">
                    <p
                        class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                    >
                        Today
                    </p>
                    <p class="mt-1 text-2xl font-bold text-foreground">
                        {{ summary.reviews_today }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        reviewed<template v-if="summary.xp_today > 0">
                            · +{{ summary.xp_today }} XP</template
                        ><template v-if="summary.practice_today > 0">
                            · {{ summary.practice_today }} practice</template
                        >
                    </p>
                </div>
            </div>

            <div class="surface-card p-4">
                <div class="flex items-center justify-between gap-3">
                    <h3
                        class="flex items-center gap-2 text-sm font-semibold text-foreground"
                    >
                        <Layers class="h-4 w-4 text-brand" />
                        Your decks
                    </h3>
                    <Link
                        href="/study"
                        class="inline-flex items-center gap-1 text-[13px] font-semibold text-brand hover:underline"
                    >
                        Open study hub
                        <ArrowRight class="h-3.5 w-3.5" />
                    </Link>
                </div>

                <ul
                    v-if="summary.decks.length > 0"
                    class="mt-3 divide-y divide-border/40"
                >
                    <li
                        v-for="deck in summary.decks"
                        :key="deck.id"
                        class="flex items-center justify-between gap-3 py-2.5"
                    >
                        <Link
                            :href="`/study/decks/${deck.id}`"
                            class="min-w-0 truncate text-sm font-medium text-foreground hover:text-brand"
                        >
                            {{ deck.title }}
                        </Link>
                        <span class="shrink-0 text-xs text-muted-foreground">
                            <span v-if="deck.due > 0">{{ deck.due }} due</span>
                            <span v-if="deck.due > 0 && deck.new > 0"> · </span>
                            <span v-if="deck.new > 0">{{ deck.new }} new</span>
                            <span v-if="deck.due + deck.new === 0"
                                >caught up</span
                            >
                        </span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm text-muted-foreground">
                    No published decks are visible to your sections yet.
                </p>
            </div>
        </div>
    </div>
</template>
