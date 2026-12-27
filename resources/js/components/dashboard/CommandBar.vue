<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    Megaphone,
    RefreshCw,
    Sparkles,
    Users,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

import CurtainWipeOverlay from '@/components/common/CurtainWipeOverlay.vue';
import ClaimXpButton from '@/components/dashboard/ClaimXpButton.vue';
import ProBadge from '@/components/ProBadge.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { getInitials } from '@/composables/useInitials';

interface Announcement {
    id: number;
    title: string;
    description?: string;
    link?: string;
    sectionName?: string | null;
    createdAt?: string | null;
}

interface ClaimXp {
    enabled?: boolean;
    canClaim: boolean;
    amount: number;
    baseXp?: number;
    nextClaimAt: string | null;
    showPrompt?: boolean;
}

interface Props {
    userName: string;
    userAvatar?: string;
    profileHref?: string;
    level: number;
    currentXp: number;
    maxXpForLevel: number;
    greeting: string;
    statusLine: string;
    announcements: Announcement[];
    isRefreshing?: boolean;
    claimXp?: ClaimXp;
    streak: number;
    showYearWrap?: boolean;
}

const props = defineProps<Props>();
const emit = defineEmits<{
    'close-announcement': [id: number];
    refresh: [];
    'open-section-modal': [];
    claimed: [];
    'prompt-open': [];
    'prompt-close': [];
    'open-community': [];
    'open-year-wrap': [];
}>();

const page = usePage();
const curtainRef = ref<InstanceType<typeof CurtainWipeOverlay> | null>(null);
const isPro = computed(() => Boolean(page.props.auth?.user?.is_pro));

const isCommunityDisabled = computed(() => {
    const controls = (page.props as any).studentPageControls?.pages;
    return controls?.community?.mode === 'disabled';
});

const handleOpenCommunity = () => {
    emit('open-community');
    if (curtainRef.value) {
        curtainRef.value.wipeTo('/community', 'to_community');
    } else {
        router.visit('/community', { preserveScroll: false });
    }
};

const initials = computed(() => getInitials(props.userName));

const xpPercent = computed(() => {
    if (!props.maxXpForLevel) return 0;
    return Math.min(
        100,
        Math.round((props.currentXp / props.maxXpForLevel) * 100),
    );
});

// ─── Announcements: one-line pill + expandable list ───────────────────────
const isListOpen = ref(false);
const firstAnnouncement = computed(() => props.announcements[0] ?? null);
const overflowCount = computed(() =>
    Math.max(0, props.announcements.length - 1),
);
const toggleList = () => {
    isListOpen.value = !isListOpen.value;
};
</script>

<template>
    <section
        class="surface-card relative w-full min-w-0 p-3 sm:p-4"
        aria-label="Dashboard overview"
    >
        <div class="flex flex-wrap items-center gap-2.5 sm:gap-3">
            <!-- Identity: avatar + greeting + level chip -->
            <component
                :is="profileHref ? Link : 'div'"
                :href="profileHref"
                class="flex min-w-0 items-center gap-2.5 rounded-xl sm:gap-3"
                :class="profileHref && 'transition-colors hover:bg-muted/40'"
            >
                <Avatar class="h-10 w-10 shrink-0 sm:h-11 sm:w-11">
                    <AvatarImage
                        v-if="userAvatar"
                        :src="userAvatar"
                        :alt="`${userName} avatar`"
                    />
                    <AvatarFallback
                        class="bg-brand/15 text-sm font-semibold text-brand"
                    >
                        {{ initials }}
                    </AvatarFallback>
                </Avatar>

                <div class="min-w-0">
                    <div class="flex min-w-0 items-center gap-2">
                        <h1
                            class="truncate text-[17px] leading-tight font-semibold tracking-tight text-foreground sm:text-xl"
                        >
                            {{ greeting }},
                            <span
                                :class="
                                    isPro
                                        ? 'text-blue-600 dark:text-sky-400'
                                        : ''
                                "
                                >{{ userName }}</span
                            >
                        </h1>
                        <ProBadge
                            v-if="isPro"
                            size="sm"
                            data-testid="dashboard-pro-badge"
                        />
                    </div>
                    <div class="mt-1.5 flex items-center gap-2">
                        <!-- Level is a label, not a pill: the bar carries the progress -->
                        <span
                            class="flex items-center gap-2"
                            :title="`Level ${level} · ${currentXp.toLocaleString()} / ${maxXpForLevel.toLocaleString()} XP`"
                        >
                            <span class="cmd-label">Lv {{ level }}</span>
                            <span
                                class="h-[3px] w-16 overflow-hidden rounded-full bg-muted sm:w-24"
                            >
                                <span
                                    class="block h-full rounded-full bg-brand"
                                    :style="{ width: `${xpPercent}%` }"
                                ></span>
                            </span>
                        </span>
                        <span
                            class="hidden truncate text-[12px] text-muted-foreground md:inline"
                            >{{ statusLine }}</span
                        >
                    </div>
                </div>
            </component>

            <!-- Announcement (first item): one quiet line, not a second brand pill -->
            <div
                v-if="firstAnnouncement"
                class="order-last flex w-full min-w-0 flex-1 items-center gap-2 border-t border-border/40 pt-2 sm:order-none sm:w-auto sm:border-t-0 sm:border-l sm:border-border/40 sm:pt-0 sm:pl-3"
            >
                <Megaphone
                    class="h-3.5 w-3.5 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <button
                    type="button"
                    class="min-w-0 flex-1 cursor-pointer truncate text-left text-[13px] font-medium text-foreground"
                    :title="firstAnnouncement.title"
                    @click="toggleList"
                >
                    {{ firstAnnouncement.title }}
                    <span v-if="overflowCount > 0" class="cmd-label"
                        >+{{ overflowCount }}</span
                    >
                </button>
                <button
                    type="button"
                    class="flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    :aria-expanded="isListOpen"
                    aria-label="Toggle announcement list"
                    @click="toggleList"
                >
                    <ChevronDown
                        class="h-3.5 w-3.5 transition-transform duration-200"
                        :class="{ 'rotate-180': isListOpen }"
                    />
                </button>
                <button
                    type="button"
                    class="flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    :aria-label="`Dismiss announcement: ${firstAnnouncement.title}`"
                    @click="emit('close-announcement', firstAnnouncement.id)"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>

            <div class="ml-auto flex items-center gap-2">
                <!-- Daily claim (modal opens from here; auto-prompt sequencing preserved) -->
                <div
                    v-if="claimXp?.canClaim"
                    data-tour="dashboard-daily-reward"
                    class="shrink-0 max-sm:hidden"
                >
                    <ClaimXpButton
                        :can-claim="claimXp.canClaim"
                        :amount="claimXp.amount"
                        :base-xp="claimXp.baseXp"
                        :next-claim-at="claimXp.nextClaimAt"
                        :streak="streak"
                        :show-prompt="claimXp.showPrompt"
                        @claimed="emit('claimed')"
                        @prompt-open="emit('prompt-open')"
                        @prompt-close="emit('prompt-close')"
                    />
                </div>

                <!-- 2026 Wrap Launcher Button -->
                <button
                    v-if="showYearWrap"
                    type="button"
                    data-testid="open-year-wrap-button"
                    class="flex h-9 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-blue-500/25 bg-blue-500/8 px-3 text-xs font-semibold text-blue-700 transition-colors hover:bg-blue-500/14 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:outline-none dark:border-sky-400/25 dark:bg-sky-400/10 dark:text-sky-300 dark:hover:bg-sky-400/16"
                    aria-label="Open 2026 Wrap"
                    title="Open your 2026 Wrap"
                    @click="emit('open-year-wrap')"
                >
                    <Sparkles class="h-3.5 w-3.5 shrink-0" />
                    <span>2026 Wrap</span>
                </button>

                <!-- Community Lounge Launcher Button -->
                <button
                    v-if="!isCommunityDisabled"
                    type="button"
                    data-test="community-lounge-button"
                    class="flex h-9 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-lg border border-border/60 bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-brand focus-visible:outline-none"
                    aria-label="Community Lounge"
                    title="Open Community Lounge"
                    @click="handleOpenCommunity"
                >
                    <Users class="h-4 w-4 shrink-0 text-brand" />
                    <span class="hidden lg:inline">Community</span>
                </button>

                <button
                    type="button"
                    class="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-border/60 bg-card text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    aria-label="Refresh dashboard"
                    :disabled="isRefreshing"
                    @click="emit('refresh')"
                >
                    <RefreshCw
                        class="h-4 w-4"
                        :class="{ 'animate-spin': isRefreshing }"
                    />
                </button>
            </div>
        </div>

        <CurtainWipeOverlay
            ref="curtainRef"
            title="Community Lounge"
            subtitle="Entering workspace lounge..."
            expected-mount-direction="to_dashboard"
        />

        <!-- Expanded announcement list -->
        <div
            v-if="isListOpen"
            class="mt-3 space-y-2 border-t border-border/40 pt-3"
        >
            <p class="cmd-label">Announcements</p>
            <div
                v-for="item in announcements"
                :key="item.id"
                class="flex items-start gap-2.5 rounded-lg bg-muted/40 p-3"
            >
                <Megaphone
                    class="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <p class="text-[14px] font-semibold text-foreground">
                            {{ item.title }}
                        </p>
                        <span
                            v-if="item.sectionName"
                            class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-muted-foreground"
                            >{{ item.sectionName }}</span
                        >
                        <span
                            v-if="item.createdAt"
                            class="cmd-label text-[11px] text-muted-foreground"
                            >{{ item.createdAt }}</span
                        >
                    </div>
                    <p
                        v-if="item.description"
                        class="mt-0.5 text-[13px] leading-5 text-muted-foreground"
                    >
                        {{ item.description }}
                    </p>
                    <a
                        v-if="item.link"
                        :href="item.link"
                        class="mt-1 inline-block text-[13px] font-medium text-foreground underline decoration-border underline-offset-2 hover:decoration-foreground"
                        >Read more</a
                    >
                </div>
                <button
                    type="button"
                    class="flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-full text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                    :aria-label="`Dismiss announcement: ${item.title}`"
                    @click="emit('close-announcement', item.id)"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>
            <p
                v-if="announcements.length === 0"
                class="text-[13px] text-muted-foreground"
            >
                You're all caught up on announcements.
            </p>
        </div>
    </section>
</template>

<style scoped>
/* Merch label: mono, small, sentence case. Used for the level and the
   announcement meta so the bar has one recurring "data" voice. */
.cmd-label {
    font-family: var(--font-mono, ui-monospace, monospace);
    font-size: 0.6875rem;
    font-weight: 500;
    letter-spacing: 0.02em;
    color: var(--color-muted-foreground);
    font-variant-numeric: tabular-nums;
}
</style>
