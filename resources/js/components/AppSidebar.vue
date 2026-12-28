<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { onUnmounted } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import ChannelNav from '@/components/chat/ChannelNav.vue';
import NavMember from '@/components/NavMember.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';

// On a phone the sidebar is a drawer: picking a Channel or page closes it.
const { setOpenMobile } = useSidebar();
onUnmounted(router.on('navigate', () => setOpenMobile(false)));
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <ChannelNav />
        </SidebarContent>

        <SidebarFooter>
            <NavMember />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
