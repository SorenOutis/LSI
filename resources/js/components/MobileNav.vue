<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useTimeoutFn } from '@vueuse/core';
import { gsap } from 'gsap';
import {
    LayoutGrid,
    ClipboardList,
    GraduationCap,
    Award,
    MessageSquareText,
    CalendarDays,
    Library,
    Layers,
    Ellipsis,
    Gamepad2,
} from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, ref, onMounted, watch, nextTick } from 'vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dashboard, grades } from '@/routes';
import { index as assignmentsIndex } from '@/routes/assignments';
import { index as chatsIndex } from '@/routes/chats';

interface MobileNavItem {
    label: string;
    shortLabel?: string;
    href: string;
    icon: Component;
    studentPageKey: string;
    primary?: boolean;
}

const page = usePage();
const showMore = ref(false);

const SELF_STUDY_PAGE_KEYS = new Set(['dashboard', 'study']);

const hasEnrolledSection = computed<boolean>(() => {
    const user = page.props.auth?.user;
    if (user?.is_admin || user?.is_super_admin) {
        return true;
    }

    const sectionName = (page.props as Record<string, unknown>).sectionName;
    if (sectionName === undefined) {
        return true;
    }

    return typeof sectionName === 'string' && sectionName.trim().length > 0;
});

const isPageVisible = (key: string): boolean => {
    const user = page.props.auth?.user;

    if (user?.is_admin || user?.is_super_admin) {
        return true;
    }

    if (!hasEnrolledSection.value && !SELF_STUDY_PAGE_KEYS.has(key)) {
        return false;
    }

    return page.props.studentPageControls?.pages?.[key]?.mode !== 'disabled';
};

const navItems = computed<MobileNavItem[]>(() =>
    [
        {
            label: 'Home',
            href: dashboard.url(),
            icon: LayoutGrid,
            studentPageKey: 'dashboard',
            primary: true,
        },
        {
            label: 'Activity Hub',
            shortLabel: 'Activity',
            href: '/activities',
            icon: GraduationCap,
            studentPageKey: 'exams',
            primary: true,
        },
        {
            label: 'Study',
            href: '/study',
            icon: Layers,
            studentPageKey: 'study',
            primary: true,
        },
        {
            label: 'Chats',
            href: chatsIndex().url,
            icon: MessageSquareText,
            studentPageKey: 'chats',
            primary: true,
        },
        {
            label: 'Calendar',
            shortLabel: 'Agenda',
            href: '/calendar',
            icon: CalendarDays,
            studentPageKey: 'calendar',
        },
        {
            label: 'Assignments',
            shortLabel: 'Tasks',
            href: assignmentsIndex().url,
            icon: ClipboardList,
            studentPageKey: 'assignments',
        },
        {
            label: 'Library',
            href: '/library',
            icon: Library,
            studentPageKey: 'library',
        },
        {
            label: 'Grades',
            href: grades().url,
            icon: Award,
            studentPageKey: 'grades',
        },
        {
            label: 'Games',
            href: '/games',
            icon: Gamepad2,
            studentPageKey: 'games',
        },
    ].filter((item) => isPageVisible(item.studentPageKey)),
);

// Keep the phone bar to four destinations plus a More button. Any enabled
// pages that do not fit are still one tap away in the sheet below.
const primaryItems = computed<MobileNavItem[]>(() => {
    const preferred = navItems.value.filter((item) => item.primary);
    const fallback = navItems.value.filter((item) => !item.primary);

    return [...preferred, ...fallback].slice(0, 4);
});

const overflowItems = computed<MobileNavItem[]>(() =>
    navItems.value.filter((item) => !primaryItems.value.includes(item)),
);

const hasOverflow = computed(() => overflowItems.value.length > 0);

// The bar has five slots at most, so short labels keep every item inside its
// share of the width on 320px screens.
const isCompact = computed(
    () => primaryItems.value.length + (hasOverflow.value ? 1 : 0) > 4,
);

const labelFor = (item: { label: string; shortLabel?: string }) =>
    isCompact.value ? (item.shortLabel ?? item.label) : item.label;

const isActive = (href: string): boolean => {
    const currentPath = page.url.split('?')[0];

    if (href === '/' || href === dashboard.url()) {
        return (
            currentPath === href ||
            currentPath === '/dashboard' ||
            currentPath === '/'
        );
    }

    if (href === '/activities') {
        return (
            currentPath === '/activities' ||
            currentPath.startsWith('/activities/') ||
            currentPath === '/exams' ||
            currentPath.startsWith('/exams/')
        );
    }

    return currentPath === href || currentPath.startsWith(`${href}/`);
};

const activeNavIndex = computed(() =>
    navItems.value.findIndex((item) => isActive(item.href)),
);

const activePrimaryIndex = computed(() =>
    primaryItems.value.findIndex((item) => isActive(item.href)),
);

const isMoreActive = computed(
    () =>
        hasOverflow.value &&
        activePrimaryIndex.value === -1 &&
        activeNavIndex.value !== -1,
);

const activeSlot = computed(() => {
    if (activePrimaryIndex.value !== -1) {
        return activePrimaryIndex.value;
    }

    if (isMoreActive.value) {
        return primaryItems.value.length;
    }

    return -1;
});

// --- GSAP Animated Indicator ---
const indicatorRef = ref<HTMLElement | null>(null);
const itemRefs = ref<(HTMLElement | null)[]>([]);

function animateIndicator() {
    const target =
        activeSlot.value >= 0 ? itemRefs.value[activeSlot.value] : null;

    if (
        target &&
        indicatorRef.value &&
        typeof target.getBoundingClientRect === 'function'
    ) {
        const targetRect = target.getBoundingClientRect();
        const parentRect = target.parentElement?.getBoundingClientRect() ?? {
            left: 0,
        };

        gsap.to(indicatorRef.value, {
            x: targetRect.left - parentRect.left + targetRect.width / 2 - 16,
            opacity: 1,
            width: 32,
            duration: 0.6,
            ease: 'power4.out',
        });
    } else if (indicatorRef.value) {
        gsap.to(indicatorRef.value, {
            opacity: 0,
            duration: 0.3,
        });
    }
}

function setItemRef(el: any, index: number) {
    // <Link> exposes a component instance, while the More button is a plain
    // element. Resolve both to the DOM node so the indicator can measure it.
    const element = el?.$el instanceof HTMLElement ? el.$el : el;

    itemRefs.value[index] = element instanceof HTMLElement ? element : null;
}

onMounted(() => {
    // Small delay to let DOM paint. useTimeoutFn cancels on unmount — a bare
    // setTimeout would fire into a destroyed component after navigation.
    useTimeoutFn(animateIndicator, 150);
});

watch(activeSlot, () => {
    nextTick(animateIndicator);
});

watch(
    () => page.url,
    () => {
        showMore.value = false;
    },
);
</script>

<template>
    <nav
        aria-label="Mobile navigation"
        class="mobile-ui-tabbar fixed right-0 bottom-0 left-0 z-50 mx-auto w-full md:hidden"
        style="padding-bottom: env(safe-area-inset-bottom, 0px)"
    >
        <div
            class="mobile-ui-tabbar-surface mobile-native-tabbar-surface relative mx-2 mb-1.5 flex h-14 items-center justify-between gap-0.5 overflow-hidden rounded-2xl border border-border/60 bg-background/95 px-1 shadow-lg shadow-black/10 dark:bg-zinc-950 dark:shadow-black/30"
        >
            <!-- Sliding Active Indicator -->
            <div
                ref="indicatorRef"
                class="pointer-events-none absolute top-1 z-0 h-1 w-8 rounded-full bg-primary opacity-0"
            />

            <Link
                v-for="(item, index) in primaryItems"
                :key="item.label"
                :href="item.href"
                :ref="(el) => setItemRef(el, index)"
                :aria-label="item.label"
                :title="item.label"
                :aria-current="activeSlot === index ? 'page' : undefined"
                prefetch="click"
                cache-for="30s"
                class="relative z-10 flex min-w-0 flex-1 basis-0 flex-col items-center justify-center gap-0.5 overflow-hidden px-0.5 py-1.5 transition-all outline-none active:scale-90"
            >
                <div
                    class="flex shrink-0 items-center justify-center transition-all duration-500"
                    :class="[activeSlot === index ? 'scale-110' : '']"
                >
                    <component
                        :is="item.icon"
                        class="transition-all duration-500"
                        :class="
                            activeSlot === index
                                ? 'size-5 stroke-[2.5px] text-primary'
                                : 'size-5 stroke-[1.5px] text-muted-foreground'
                        "
                    />
                </div>

                <span
                    class="w-full truncate text-center font-semibold uppercase transition-all duration-500"
                    :class="[
                        isCompact
                            ? 'text-[9px] tracking-tight'
                            : 'text-[10px] tracking-wide',
                        activeSlot === index
                            ? 'text-primary opacity-100'
                            : 'text-muted-foreground opacity-70',
                    ]"
                >
                    {{ labelFor(item) }}
                </span>
            </Link>

            <button
                v-if="hasOverflow"
                :ref="(el) => setItemRef(el, primaryItems.length)"
                type="button"
                class="relative z-10 flex min-w-0 flex-1 basis-0 flex-col items-center justify-center gap-0.5 overflow-hidden px-0.5 py-1.5 transition-all outline-none active:scale-90"
                :class="isMoreActive ? 'text-primary' : 'text-muted-foreground'"
                :aria-label="`More pages (${overflowItems.length})`"
                :aria-expanded="showMore"
                aria-haspopup="dialog"
                aria-controls="mobile-more-navigation"
                title="More pages"
                @click="showMore = true"
            >
                <div
                    class="flex shrink-0 items-center justify-center transition-all duration-500"
                    :class="[isMoreActive ? 'scale-110' : '']"
                >
                    <Ellipsis
                        class="transition-all duration-500"
                        :class="
                            isMoreActive
                                ? 'size-5 stroke-[2.5px] text-primary'
                                : 'size-5 stroke-[1.5px] text-muted-foreground'
                        "
                    />
                </div>
                <span
                    class="w-full truncate text-center text-[9px] font-semibold tracking-tight uppercase transition-all duration-500"
                    :class="
                        isMoreActive
                            ? 'text-primary opacity-100'
                            : 'text-muted-foreground opacity-70'
                    "
                >
                    More
                </span>
            </button>
        </div>

        <Sheet v-model:open="showMore">
            <SheetContent
                id="mobile-more-navigation"
                side="bottom"
                class="max-h-[85dvh] gap-0 rounded-t-[1.75rem] border-border/60 bg-background p-0 pb-[env(safe-area-inset-bottom,0px)] md:hidden"
            >
                <SheetHeader
                    class="border-b border-border/60 px-5 pt-5 pb-4 text-left"
                >
                    <SheetTitle class="text-lg font-semibold">
                        All pages
                    </SheetTitle>
                    <SheetDescription class="text-sm">
                        Jump to any part of your workspace.
                    </SheetDescription>
                </SheetHeader>

                <nav
                    aria-label="All mobile pages"
                    class="grid grid-cols-2 gap-2 overflow-y-auto p-4 sm:grid-cols-3"
                >
                    <Link
                        v-for="item in navItems"
                        :key="item.label"
                        :href="item.href"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                        prefetch="click"
                        cache-for="30s"
                        class="flex min-h-14 min-w-0 items-center gap-2 rounded-2xl border border-border/60 bg-card px-2.5 py-2.5 text-xs font-semibold transition-colors active:scale-[0.98] sm:gap-3 sm:px-3 sm:text-[13px]"
                        :class="
                            isActive(item.href)
                                ? 'border-primary/30 bg-primary/10 text-primary'
                                : 'text-foreground hover:bg-muted'
                        "
                    >
                        <span
                            class="flex size-8 shrink-0 items-center justify-center rounded-xl sm:size-9"
                            :class="
                                isActive(item.href)
                                    ? 'bg-primary/15 text-primary'
                                    : 'bg-muted text-muted-foreground'
                            "
                        >
                            <component :is="item.icon" class="size-4" />
                        </span>
                        <span class="truncate">{{ item.label }}</span>
                    </Link>
                </nav>
            </SheetContent>
        </Sheet>
    </nav>
</template>

<style scoped>
/* Ensure the actual padding from env() takes effect */
nav {
    padding-bottom: env(safe-area-inset-bottom, 0px);
}
</style>
