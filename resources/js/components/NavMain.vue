<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

defineProps<{
    items: NavItem[];
}>();

const { currentUrl, isCurrentUrl } = useCurrentUrl();

const isNavItemActive = (item: NavItem): boolean => {
    if (isCurrentUrl(item.href)) {
        return true;
    }

    const href = toUrl(item.href);
    const path = currentUrl.value;

    if (href === '/activities') {
        return (
            path === '/exams' ||
            path.startsWith('/exams/') ||
            path.startsWith('/activities/')
        );
    }

    return false;
};
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>Platform</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isNavItemActive(item)"
                    :tooltip="item.title"
                >
                    <!--
                        prefetch="hover" warms the Inertia cache while the
                        pointer is still travelling to the link, so the click
                        renders from cache instead of waiting on a round trip.
                        cache-for keeps it for 30s — long enough to cover an
                        accidental back-and-forth, short enough that XP,
                        streaks and the leaderboard stay fresh.
                    -->
                    <Link :href="item.href" prefetch="hover" cache-for="30s">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
