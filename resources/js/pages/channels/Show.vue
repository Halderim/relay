<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Hash, Settings } from '@lucide/vue';
import ChannelController from '@/actions/App/Http/Controllers/Chat/ChannelController';
import ConversationView from '@/components/chat/ConversationView.vue';
import { useTranslations } from '@/composables/useTranslations';
import type { ConversationRef } from '@/lib/conversation';
import type {
    AttachmentRules,
    Channel,
    ListedMember,
    Message,
    ModerationRights,
} from '@/types';

// ConversationView's bar holds the sidebar trigger.
defineOptions({ layout: { ownBar: true } });

defineProps<{
    conversation: ConversationRef;
    channel: Channel;
    canPost: boolean;
    canManage: boolean;
    canReact: boolean;
    canAttach: boolean;
    members: ListedMember[];
    moderation: ModerationRights;
    attachmentRules: AttachmentRules;
    lastReadId: number;
    focusId: number | null;
    messages: { data: Message[] };
}>();

const { t } = useTranslations();
</script>

<template>
    <Head :title="`#${channel.name}`" />

    <ConversationView
        :conversation="conversation"
        :placeholder="t('chat.message_placeholder', { channel: channel.name })"
        :beginning="t('chat.beginning', { channel: channel.name })"
        :can-post="canPost"
        :can-react="canReact"
        :can-attach="canAttach"
        :members="members"
        :moderation="moderation"
        :attachment-rules="attachmentRules"
        :last-read-id="lastReadId"
        :focus-id="focusId"
        :messages="messages"
    >
        <template #header>
            <div
                class="flex min-w-0 items-center gap-2"
                :title="channel.description ?? undefined"
            >
                <Hash class="size-4 shrink-0 text-muted-foreground" />
                <h1 class="truncate font-semibold">{{ channel.name }}</h1>
                <!-- On a phone the description is only in the title tooltip. -->
                <p
                    v-if="channel.description"
                    class="hidden truncate border-l pl-2 text-muted-foreground sm:block"
                >
                    {{ channel.description }}
                </p>
            </div>
        </template>
        <template #actions>
            <Link
                v-if="canManage"
                :href="ChannelController.settings(channel.id)"
                class="bar-button"
                :title="t('chat.channel_settings')"
            >
                <Settings class="size-4" />
                <span class="sr-only">{{ t('chat.channel_settings') }}</span>
            </Link>
        </template>
    </ConversationView>
</template>
