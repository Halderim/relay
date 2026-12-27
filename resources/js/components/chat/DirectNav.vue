<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import MemberAvatar from '@/components/chat/MemberAvatar.vue';
import PickMembersDialog from '@/components/chat/PickMembersDialog.vue';
import {
    SidebarGroup,
    SidebarGroupAction,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useTranslations } from '@/composables/useTranslations';
import { useUnread } from '@/composables/useUnread';
import { show, store } from '@/routes/direct';

/** One's Direct Conversations in the sidebar, newest activity first. */
const page = usePage();
const { t } = useTranslations();
const { isCurrentUrl } = useCurrentUrl();
const unread = useUnread();

const conversations = computed(
    () => page.props.sidebar?.directConversations ?? [],
);
const canStart = computed(() => page.props.sidebar?.canStartDirect ?? false);
// Oneself is the other participant.
const maxOthers = computed(
    () => (page.props.sidebar?.directMaxParticipants ?? 10) - 1,
);
</script>

<template>
    <SidebarGroup v-if="canStart || conversations.length > 0" class="py-0">
        <SidebarGroupLabel>{{ t('chat.direct_messages') }}</SidebarGroupLabel>
        <PickMembersDialog
            v-if="canStart"
            :title="t('chat.direct_start')"
            :description="
                t('chat.direct_start_description', { max: maxOthers })
            "
            :submit-label="t('chat.start')"
            :action="store()"
            :max="maxOthers"
        >
            <SidebarGroupAction :title="t('chat.direct_start')">
                <Plus />
                <span class="sr-only">{{ t('chat.direct_start') }}</span>
            </SidebarGroupAction>
        </PickMembersDialog>
        <SidebarMenu>
            <SidebarMenuItem
                v-for="conversation in conversations"
                :key="conversation.id"
            >
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(show(conversation.id))"
                    :tooltip="conversation.title"
                >
                    <Link
                        :href="show(conversation.id)"
                        :class="{
                            'font-semibold text-sidebar-foreground':
                                unread.get({
                                    type: 'direct',
                                    id: conversation.id,
                                }).unread > 0,
                        }"
                    >
                        <MemberAvatar
                            :member="conversation.participants[0] ?? null"
                            size="sm"
                            class="!size-4 text-[8px]"
                        />
                        <span class="flex-1 truncate">{{
                            conversation.title
                        }}</span>
                        <span
                            v-if="
                                unread.get({
                                    type: 'direct',
                                    id: conversation.id,
                                }).unread > 0
                            "
                            class="ml-auto rounded-full bg-red-600 px-1.5 text-[10px] leading-4 font-semibold text-white tabular-nums"
                            :aria-label="t('chat.unread')"
                        >
                            {{
                                unread.get({
                                    type: 'direct',
                                    id: conversation.id,
                                }).unread > 99
                                    ? '99+'
                                    : unread.get({
                                          type: 'direct',
                                          id: conversation.id,
                                      }).unread
                            }}
                        </span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
