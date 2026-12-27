<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Hash, Plus } from '@lucide/vue';
import { computed } from 'vue';
import ChannelController from '@/actions/App/Http/Controllers/Chat/ChannelController';
import CreateCategoryDialog from '@/components/chat/CreateCategoryDialog.vue';
import CategoryMenu from '@/components/chat/CategoryMenu.vue';
import ChannelMenu from '@/components/chat/ChannelMenu.vue';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useTranslations } from '@/composables/useTranslations';

const page = usePage();
const { t } = useTranslations();
const { isCurrentUrl } = useCurrentUrl();

const categories = computed(() => page.props.sidebar?.categories ?? []);
const canManageChannels = computed(
    () => page.props.sidebar?.canManageChannels ?? false,
);
</script>

<template>
    <SidebarGroup
        v-for="category in categories"
        :key="category.id"
        class="py-0"
    >
        <SidebarGroupLabel>{{ category.name }}</SidebarGroupLabel>
        <CategoryMenu v-if="canManageChannels" :category="category" />
        <SidebarMenu>
            <SidebarMenuItem
                v-for="channel in category.channels"
                :key="channel.id"
            >
                <SidebarMenuButton
                    as-child
                    :is-active="
                        isCurrentUrl(ChannelController.show(channel.id))
                    "
                    :tooltip="channel.name"
                >
                    <Link :href="ChannelController.show(channel.id)">
                        <Hash />
                        <span>{{ channel.name }}</span>
                    </Link>
                </SidebarMenuButton>
                <ChannelMenu v-if="canManageChannels" :channel="channel" />
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>

    <SidebarGroup v-if="canManageChannels" class="py-0">
        <SidebarMenu>
            <SidebarMenuItem>
                <CreateCategoryDialog>
                    <SidebarMenuButton
                        class="text-muted-foreground"
                        :tooltip="t('chat.create_category')"
                    >
                        <Plus />
                        <span>{{ t('chat.create_category') }}</span>
                    </SidebarMenuButton>
                </CreateCategoryDialog>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
