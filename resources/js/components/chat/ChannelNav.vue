<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Hash, Plus, Search } from '@lucide/vue';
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
import { useUnread } from '@/composables/useUnread';
import DirectNav from '@/components/chat/DirectNav.vue';
import MemberEvents from '@/components/chat/MemberEvents.vue';
import PresenceTracker from '@/components/chat/PresenceTracker.vue';
import { search } from '@/routes';
import NotificationPrompt from '@/components/chat/NotificationPrompt.vue';

const page = usePage();
const { t } = useTranslations();
const { isCurrentUrl } = useCurrentUrl();
const unread = useUnread();

const categories = computed(() => page.props.sidebar?.categories ?? []);
const canManageChannels = computed(
    () => page.props.sidebar?.canManageChannels ?? false,
);
</script>

<template>
    <MemberEvents />
    <PresenceTracker />

    <SidebarGroup class="py-0">
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(search())"
                    :tooltip="t('search.title')"
                >
                    <Link :href="search()">
                        <Search />
                        <span>{{ t('search.title') }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>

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
                    <Link
                        :href="ChannelController.show(channel.id)"
                        :class="{
                            'font-semibold text-sidebar-foreground':
                                unread.get({ type: 'channel', id: channel.id })
                                    .unread > 0,
                        }"
                    >
                        <Hash />
                        <span class="flex-1 truncate">{{ channel.name }}</span>
                        <span
                            v-if="
                                unread.get({ type: 'channel', id: channel.id })
                                    .mentions > 0
                            "
                            class="ml-auto rounded-full bg-red-600 px-1.5 text-[10px] leading-4 font-semibold text-white tabular-nums"
                            :aria-label="
                                t('chat.unread_mentions', {
                                    count: unread.get({
                                        type: 'channel',
                                        id: channel.id,
                                    }).mentions,
                                })
                            "
                        >
                            {{
                                unread.get({ type: 'channel', id: channel.id })
                                    .mentions > 99
                                    ? '99+'
                                    : unread.get({
                                          type: 'channel',
                                          id: channel.id,
                                      }).mentions
                            }}
                        </span>
                        <span
                            v-else-if="
                                unread.get({ type: 'channel', id: channel.id })
                                    .unread > 0
                            "
                            class="ml-auto size-2 rounded-full bg-sidebar-foreground"
                            :aria-label="t('chat.unread')"
                        />
                    </Link>
                </SidebarMenuButton>
                <ChannelMenu v-if="canManageChannels" :channel="channel" />
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>

    <DirectNav />

    <SidebarGroup class="py-0">
        <SidebarMenu>
            <NotificationPrompt />
            <SidebarMenuItem v-if="canManageChannels">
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
