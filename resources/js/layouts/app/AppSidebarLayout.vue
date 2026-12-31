<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import MemberEvents from '@/components/chat/MemberEvents.vue';
import PresenceTracker from '@/components/chat/PresenceTracker.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
    ownBar?: boolean;
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
    ownBar: false,
});
</script>

<template>
    <AppShell variant="sidebar">
        <!--
            Outside the sidebar: on a phone it is a drawer that isn't rendered while
            closed, and these must keep listening whether it is open or not.
        -->
        <MemberEvents />
        <PresenceTracker />
        <AppSidebar />
        <AppContent variant="sidebar" class="min-w-0 overflow-x-clip">
            <AppSidebarHeader v-if="!ownBar" :breadcrumbs="breadcrumbs" />
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
