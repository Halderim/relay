<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { LogOut, UserPlus, Users } from '@lucide/vue';
import { computed } from 'vue';
import ConversationView from '@/components/chat/ConversationView.vue';
import PickMembersDialog from '@/components/chat/PickMembersDialog.vue';
import { useTranslations } from '@/composables/useTranslations';
import { broadcastName } from '@/lib/conversation';
import type { ConversationRef } from '@/lib/conversation';
import { ensureEcho } from '@/lib/echo';
import { leave } from '@/routes/direct';
import { store as addParticipants } from '@/routes/direct/participants';
import type {
    AttachmentRules,
    ListedMember,
    Message,
    ModerationRights,
} from '@/types';

// ConversationView's bar holds the sidebar trigger.
defineOptions({ layout: { ownBar: true } });

const props = defineProps<{
    conversation: ConversationRef;
    direct: { id: number; title: string };
    canPost: boolean;
    canReact: boolean;
    canAttach: boolean;
    /** Only one participant left: a read-only archive. */
    archived: boolean;
    canAddParticipants: boolean;
    maxParticipants: number;
    members: ListedMember[];
    moderation: ModerationRights;
    attachmentRules: AttachmentRules;
    lastReadId: number;
    focusId: number | null;
    messages: { data: Message[] };
}>();

const page = usePage();
const { t } = useTranslations();

const room = computed(() => props.maxParticipants - props.members.length);

function leaveConversation(): void {
    if (window.confirm(t('chat.direct_leave_confirm'))) {
        router.delete(leave(props.direct.id).url);
    }
}

// Someone joined or left: the name, the member list and the limit change.
if (page.props.reverb) {
    ensureEcho(page.props.reverb.key);
    useEcho(broadcastName(props.conversation), '.participants.updated', () =>
        router.reload({
            only: [
                'direct',
                'members',
                'archived',
                'canAddParticipants',
                'canPost',
                'canReact',
                'canAttach',
                'sidebar',
            ],
        }),
    );
}
</script>

<template>
    <Head :title="direct.title" />

    <ConversationView
        :key="direct.id"
        :conversation="conversation"
        :placeholder="
            t('chat.message_placeholder_direct', { name: direct.title })
        "
        :beginning="t('chat.beginning_direct', { name: direct.title })"
        :can-post="canPost"
        :can-react="canReact"
        :can-attach="canAttach"
        :read-only-notice="archived ? t('chat.direct_archived') : undefined"
        :members="members"
        :moderation="moderation"
        :attachment-rules="attachmentRules"
        :last-read-id="lastReadId"
        :focus-id="focusId"
        :messages="messages"
    >
        <template #header>
            <div class="flex min-w-0 items-center gap-2">
                <Users class="size-4 shrink-0 text-muted-foreground" />
                <h1 class="truncate font-semibold">{{ direct.title }}</h1>
            </div>
        </template>
        <template #actions>
            <PickMembersDialog
                v-if="canAddParticipants"
                :title="t('chat.direct_add')"
                :description="
                    t('chat.direct_add_description', { max: maxParticipants })
                "
                :submit-label="t('chat.add')"
                :action="addParticipants(direct.id)"
                :max="room"
                :exclude="members.map((m) => m.id)"
            >
                <button
                    type="button"
                    class="bar-button"
                    :title="t('chat.direct_add')"
                >
                    <UserPlus class="size-4" />
                    <span class="sr-only">{{ t('chat.direct_add') }}</span>
                </button>
            </PickMembersDialog>
            <button
                type="button"
                class="bar-button"
                :title="t('chat.direct_leave')"
                @click="leaveConversation"
            >
                <LogOut class="size-4" />
                <span class="sr-only">{{ t('chat.direct_leave') }}</span>
            </button>
        </template>
    </ConversationView>
</template>
