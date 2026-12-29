<script setup lang="ts">
import { Award, CalendarDays, Gift, Sparkles, Zap } from 'lucide-vue-next';
import { computed, ref } from 'vue';

export interface XpHistoryItem {
    id: number;
    reason: string;
    description: string | null;
    amount: number;
    createdAt: string;
    isClaim: boolean;
}

const props = defineProps<{
    items: XpHistoryItem[];
}>();

const emit = defineEmits<{
    'open-calendar': [];
}>();

const filter = ref<'all' | 'claims' | 'earned'>('all');

const filteredItems = computed(() => {
    const source = props.items ?? [];
    if (filter.value === 'claims') {
        return source.filter((item) => item.isClaim);
    }
    if (filter.value === 'earned') {
        return source.filter((item) => !item.isClaim);
    }
    return source;
});

const visibleItems = computed(() => filteredItems.value.slice(0, 8));

const isToday = (raw: string): boolean => {
    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) {
        return false;
    }
    const now = new Date();
    return (
        parsed.getFullYear() === now.getFullYear() &&
        parsed.getMonth() === now.getMonth() &&
        parsed.getDate() === now.getDate()
    );
};

const todayItems = computed(() =>
    visibleItems.value.filter((item) => isToday(item.createdAt)),
);

const earlierItems = computed(() =>
    visibleItems.value.filter((item) => !isToday(item.createdAt)),
);

const formatTime = (raw: string): string => {
    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }
    return new Intl.DateTimeFormat(undefined, {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(parsed);
};

const iconFor = (item: XpHistoryItem) => {
    if (item.isClaim) {
        return Gift;
    }
    const reason = item.reason.toLowerCase();
    if (reason.includes('badge') || reason.includes('cert')) {
        return Award;
    }
    if (reason.includes('study') || reason.includes('streak')) {
        return Zap;
    }
    return Sparkles;
};
</script>

<template>
    <section
        data-testid="dashboard-activity-ledger"
        class="surface-card flex w-full min-w-0 flex-col gap-4 rounded-[24px] border border-border/80 bg-card p-4 shadow-sm sm:p-5 dark:border-white/[0.08] dark:bg-[#111113]"
        aria-label="Recent XP activity"
    >
        <div class="flex items-center justify-between gap-2">
            <h3
                class="text-[15px] font-semibold tracking-tight text-foreground"
            >
                Activity
            </h3>
            <button
                type="button"
                class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-border/70 bg-background/70 px-2.5 py-1 text-[11px] font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground dark:border-white/10 dark:bg-white/[0.04]"
                @click="emit('open-calendar')"
            >
                <CalendarDays class="h-3 w-3" />
                Calendar
            </button>
        </div>

        <!-- Segmented filter pills (matches Image 1 "All | Income | Spendings") -->
        <div
            class="flex items-center gap-1 rounded-full border border-border/60 bg-muted/45 p-1 dark:border-white/[0.07] dark:bg-white/[0.04]"
            role="tablist"
            aria-label="Filter recent activity"
        >
            <button
                v-for="tab in [
                    { id: 'all', label: 'All' },
                    { id: 'claims', label: 'Claims' },
                    { id: 'earned', label: 'Earned' },
                ] as const"
                :key="tab.id"
                type="button"
                role="tab"
                :aria-selected="filter === tab.id"
                :data-testid="`activity-filter-${tab.id}`"
                class="flex-1 cursor-pointer rounded-full px-2.5 py-1 text-[11.5px] font-semibold transition-all"
                :class="
                    filter === tab.id
                        ? 'bg-foreground text-background shadow-xs'
                        : 'text-muted-foreground hover:text-foreground'
                "
                @click="filter = tab.id"
            >
                {{ tab.label }}
            </button>
        </div>

        <div
            v-if="visibleItems.length === 0"
            class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border/70 px-4 py-8 text-center dark:border-white/10"
        >
            <Sparkles class="h-5 w-5 text-muted-foreground/60" />
            <p class="mt-2 text-xs font-medium text-foreground">
                No activity yet
            </p>
            <p class="mt-0.5 text-[11.5px] text-muted-foreground">
                Complete a lesson or claim daily XP to build your ledger.
            </p>
        </div>

        <div v-else class="space-y-4">
            <div v-if="todayItems.length > 0" class="space-y-2.5">
                <p
                    class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    Today
                </p>
                <div
                    v-for="item in todayItems"
                    :key="item.id"
                    class="flex items-center gap-3"
                >
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border/60 bg-muted/50 text-foreground dark:border-white/[0.08] dark:bg-white/[0.06]"
                    >
                        <component :is="iconFor(item)" class="h-4 w-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p
                            class="truncate text-[12.5px] font-semibold text-foreground"
                        >
                            {{ item.reason }}
                        </p>
                        <p class="truncate text-[11px] text-muted-foreground">
                            {{ formatTime(item.createdAt) }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 text-[12.5px] font-bold text-emerald-600 tabular-nums dark:text-emerald-400"
                    >
                        +{{ Math.round(item.amount) }} XP
                    </span>
                </div>
            </div>

            <div v-if="earlierItems.length > 0" class="space-y-2.5">
                <p
                    class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    Earlier
                </p>
                <div
                    v-for="item in earlierItems"
                    :key="item.id"
                    class="flex items-center gap-3"
                >
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border/60 bg-muted/50 text-foreground dark:border-white/[0.08] dark:bg-white/[0.06]"
                    >
                        <component :is="iconFor(item)" class="h-4 w-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p
                            class="truncate text-[12.5px] font-semibold text-foreground"
                        >
                            {{ item.reason }}
                        </p>
                        <p class="truncate text-[11px] text-muted-foreground">
                            {{ formatTime(item.createdAt) }}
                        </p>
                    </div>
                    <span
                        class="shrink-0 text-[12.5px] font-bold text-emerald-600 tabular-nums dark:text-emerald-400"
                    >
                        +{{ Math.round(item.amount) }} XP
                    </span>
                </div>
            </div>
        </div>
    </section>
</template>
