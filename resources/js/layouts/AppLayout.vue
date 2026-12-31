<script setup lang="ts">
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItem } from '@/types';

const { breadcrumbs = [], ownBar = false } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
    /** The page has its own bar with the sidebar trigger, as conversations do. */
    ownBar?: boolean;
}>();
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs" :own-bar="ownBar">
        <slot />
    </AppLayout>
</template>
