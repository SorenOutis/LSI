<script setup lang="ts">
import {
    BarChart3,
    BookOpen,
    Calendar,
    ChevronDown,
    FileText,
    Globe,
    Image as ImageIcon,
    Megaphone,
    PenLine,
    ShieldCheck,
    Sparkles,
    Trophy,
    Users,
} from 'lucide-vue-next';
import { computed } from 'vue';
import type { Component } from 'vue';
import { formatThinkingTimer } from '@/lib/chatActivity';
import type { ChatActivityStep } from '@/lib/chatActivity';

const props = withDefaults(
    defineProps<{
        active: boolean;
        elapsedMs?: number;
        thinkingSeconds?: number;
        steps: ChatActivityStep[];
        thinking?: string;
        open?: boolean;
    }>(),
    {
        elapsedMs: 100,
        thinkingSeconds: undefined,
        thinking: undefined,
        open: true,
    },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const isOpen = computed({
    get: () => props.open,
    set: (value: boolean) => emit('update:open', value),
});

const timerLabel = computed(() =>
    formatThinkingTimer(props.elapsedMs, props.active),
);

const completedLabel = computed(() => {
    const secs =
        props.thinkingSeconds ??
        Math.max(1, Math.round((props.elapsedMs || 1000) / 1000));
    return `Thought for ${secs}s`;
});

const ICON_MAP: Record<string, Component> = {
    'file-text': FileText,
    image: ImageIcon,
    pen: PenLine,
    users: Users,
    globe: Globe,
    calendar: Calendar,
    trophy: Trophy,
    book: BookOpen,
    chart: BarChart3,
    shield: ShieldCheck,
    megaphone: Megaphone,
    sparkles: Sparkles,
};

const iconFor = (name?: string): Component =>
    (name && ICON_MAP[name]) || Sparkles;

const dotClassFor = (dot: string): string => {
    switch (dot) {
        case 'violet':
            return 'bg-violet-500';
        case 'emerald':
            return 'bg-emerald-500';
        case 'amber':
            return 'bg-amber-500';
        case 'blue':
            return 'bg-blue-500';
        default:
            return 'bg-slate-600 dark:bg-slate-400';
    }
};

const hasTrailingRow = (index: number): boolean =>
    index < props.steps.length - 1 || Boolean(props.thinking);
</script>

<template>
    <div class="space-y-2.5">
        <button
            type="button"
            data-testid="chat-thought-trigger"
            class="group inline-flex cursor-pointer items-center gap-2 rounded-lg py-0.5 text-[13px] font-medium text-muted-foreground transition-colors hover:text-foreground"
            :aria-expanded="isOpen"
            @click="isOpen = !isOpen"
        >
            <ChevronDown
                class="h-3.5 w-3.5 shrink-0 text-muted-foreground/75 transition-transform duration-200 group-hover:text-foreground"
                :class="{ '-rotate-90': !isOpen }"
            />
            <span :class="active ? 'echo-thinking-shimmer' : ''">
                {{ active ? 'Thinking' : completedLabel }}
            </span>
            <span
                v-if="active"
                class="font-mono text-xs text-muted-foreground/70 tabular-nums"
            >
                {{ timerLabel }}
            </span>
        </button>

        <div v-show="isOpen" data-testid="chat-thought-rail" class="pl-0.5">
            <div
                v-for="(step, idx) in steps"
                :key="step.id"
                class="echo-trace-step flex items-stretch gap-3"
            >
                <div class="flex w-4 shrink-0 flex-col items-center">
                    <div
                        class="flex h-5 w-4 shrink-0 items-center justify-center"
                        :class="
                            step.status === 'failed'
                                ? 'text-destructive'
                                : step.status === 'running'
                                  ? 'text-foreground'
                                  : 'text-muted-foreground'
                        "
                    >
                        <component
                            :is="iconFor(step.icon)"
                            class="h-4 w-4"
                            :stroke-width="1.75"
                        />
                    </div>
                    <div
                        v-if="hasTrailingRow(idx)"
                        class="my-1 w-px flex-1 bg-border"
                    />
                </div>

                <div
                    class="min-w-0 flex-1"
                    :class="hasTrailingRow(idx) ? 'pb-3' : 'pb-0.5'"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="text-[13.5px] leading-snug"
                            :class="
                                step.status === 'running'
                                    ? 'echo-step-active font-medium text-foreground'
                                    : step.status === 'failed'
                                      ? 'text-destructive'
                                      : 'text-muted-foreground'
                            "
                        >
                            {{ step.label }}
                        </span>
                        <span
                            v-if="step.badge"
                            class="rounded-full border border-amber-500/25 bg-amber-500/10 px-2 py-0.5 text-[10px] font-medium text-amber-700 dark:text-amber-300"
                        >
                            {{ step.badge }}
                        </span>
                    </div>

                    <div
                        v-if="step.pills && step.pills.length > 0"
                        class="mt-2 flex flex-wrap items-center gap-1.5"
                    >
                        <component
                            :is="pill.url ? 'a' : 'span'"
                            v-for="(pill, pIdx) in step.pills"
                            :key="pIdx"
                            :href="pill.url || undefined"
                            class="inline-flex items-center gap-1.5 rounded-full border border-border/80 bg-card px-2.5 py-0.5 text-[11px] font-medium text-foreground shadow-2xs"
                            :class="
                                pill.url
                                    ? 'transition-colors hover:border-amber-500/45 hover:bg-amber-500/10'
                                    : ''
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 shrink-0 rounded-full"
                                :class="dotClassFor(pill.dot)"
                            />
                            <span
                                v-if="pill.code"
                                class="text-[10px] font-semibold tracking-wide text-muted-foreground"
                            >
                                {{ pill.code }}
                            </span>
                            <span class="max-w-[190px] truncate">
                                {{ pill.label }}
                            </span>
                            <span
                                v-if="pill.tag"
                                class="font-normal text-muted-foreground/80"
                            >
                                {{ pill.tag }}
                            </span>
                        </component>
                    </div>
                </div>
            </div>

            <div
                v-if="thinking"
                class="echo-trace-step flex items-stretch gap-3"
            >
                <div class="flex w-4 shrink-0 flex-col items-center">
                    <div
                        class="flex h-5 w-4 shrink-0 items-center justify-center text-muted-foreground"
                    >
                        <Sparkles class="h-4 w-4" :stroke-width="1.75" />
                    </div>
                </div>
                <div class="min-w-0 flex-1 pb-0.5">
                    <p
                        class="text-xs leading-relaxed whitespace-pre-wrap text-muted-foreground"
                    >
                        {{ thinking }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.echo-thinking-shimmer {
    background: linear-gradient(
        90deg,
        #71717a 0%,
        #71717a 36%,
        #18181b 50%,
        #71717a 64%,
        #71717a 100%
    );
    background-size: 240% 100%;
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    animation: echo-shimmer 2.1s linear infinite;
}

:global(.dark) .echo-thinking-shimmer {
    background: linear-gradient(
        90deg,
        #a1a1aa 0%,
        #a1a1aa 36%,
        #fafafa 50%,
        #a1a1aa 64%,
        #a1a1aa 100%
    );
    background-size: 240% 100%;
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.echo-step-active {
    animation: echo-step-pulse 1.9s ease-in-out infinite;
}

.echo-trace-step {
    animation: echo-step-in 0.22s cubic-bezier(0.23, 1, 0.32, 1) backwards;
}

@keyframes echo-shimmer {
    0% {
        background-position: 100% 0;
    }
    100% {
        background-position: -100% 0;
    }
}

@keyframes echo-step-pulse {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.58;
    }
}

@keyframes echo-step-in {
    from {
        opacity: 0;
        transform: translateY(4px);
        filter: blur(2px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
        filter: blur(0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .echo-thinking-shimmer {
        background: none;
        -webkit-background-clip: border-box;
        background-clip: border-box;
        color: var(--color-muted-foreground);
        animation: none;
    }

    .echo-step-active,
    .echo-trace-step {
        animation: none;
        filter: none;
    }
}
</style>
