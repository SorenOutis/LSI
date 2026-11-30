<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, Layers, Sparkles } from 'lucide-vue-next';

defineProps<{
    study: {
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
    <section
        class="surface-card w-full min-w-0 p-3 sm:p-4"
        data-tour="dashboard-study"
    >
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex min-w-0 items-center gap-2">
                <span
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand/10 text-brand"
                >
                    <Layers class="h-4 w-4" />
                </span>
                <div class="min-w-0">
                    <h2
                        class="truncate text-[15px] font-semibold text-foreground"
                    >
                        Today's review
                    </h2>
                    <p class="text-[12px] text-muted-foreground">
                        <template v-if="study.due + study.new > 0">
                            {{ study.due }} due · {{ study.new }} new cards
                        </template>
                        <template v-else>
                            You're all caught up — no cards due right now.
                        </template>
                    </p>
                </div>
            </div>

            <div
                class="flex items-center gap-3 text-[12px] text-muted-foreground"
            >
                <span>{{ study.reviews_today }} reviewed today</span>
                <span
                    v-if="study.xp_today > 0"
                    class="inline-flex items-center gap-1 rounded-full bg-brand/[0.07] px-2 py-0.5 font-semibold text-brand"
                >
                    <Sparkles class="h-3 w-3" />
                    +{{ study.xp_today }} XP
                </span>
                <Link
                    href="/study"
                    class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-[13px] font-semibold text-brand transition-colors hover:bg-brand/10"
                >
                    Study hub
                    <ArrowRight class="h-3.5 w-3.5" />
                </Link>
            </div>
        </div>

        <ul
            v-if="study.decks.length > 0"
            class="mt-3 flex flex-wrap gap-2 border-t border-border/40 pt-3"
        >
            <li v-for="deck in study.decks" :key="deck.id">
                <Link
                    :href="`/study/decks/${deck.id}`"
                    class="inline-flex items-center gap-2 rounded-full border border-border/50 bg-card px-3 py-1.5 text-[12px] font-medium text-foreground transition-colors hover:border-brand/40 hover:bg-brand/[0.07]"
                >
                    <span class="max-w-[14rem] truncate">{{ deck.title }}</span>
                    <span v-if="deck.due + deck.new > 0" class="text-brand">
                        {{ deck.due + deck.new }}
                    </span>
                </Link>
            </li>
        </ul>
    </section>
</template>
