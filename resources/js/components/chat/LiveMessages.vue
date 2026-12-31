<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { broadcastName } from '@/lib/conversation';
import type { ConversationRef } from '@/lib/conversation';
import { ensureEcho } from '@/lib/echo';
import {
    addReaction,
    removeMessage,
    removeReaction,
    replaceMessage,
    updateReactions,
} from '@/lib/messageUpdates';
import type { Message } from '@/types';

/**
 * Applies what happens in the open Conversation to its history as it arrives: new,
 * edited and deleted Messages, and added and removed Reactions. Render
 * it keyed by the Conversation, so switching leaves the old subscription.
 */
const props = defineProps<{
    conversation: ConversationRef;
}>();

const page = usePage();

if (page.props.reverb) {
    ensureEcho(page.props.reverb.key);

    useEcho<{ message: Message }>(
        broadcastName(props.conversation),
        '.message.posted',
        ({ message }) => {
            // History is newest first; the page shows it reversed and drops duplicates,
            // such as the author's own Message arriving here and in the reload.
            // ConversationView keeps the newest Message in view.
            router.prependToProp('messages.data', message);
        },
    );

    type ReactionEvent = {
        message_id: number;
        member_id: number;
        emoji: string;
    };
    const channel = broadcastName(props.conversation);

    useEcho<{ message: Message }>(channel, '.message.edited', ({ message }) =>
        router.replaceProp('messages.data', (messages: Message[]) =>
            replaceMessage(messages, message),
        ),
    );

    useEcho<{ id: number }>(channel, '.message.deleted', ({ id }) =>
        router.replaceProp('messages.data', (messages: Message[]) =>
            removeMessage(messages, id),
        ),
    );

    useEcho<ReactionEvent>(channel, '.reaction.added', (event) =>
        router.replaceProp('messages.data', (messages: Message[]) =>
            updateReactions(messages, event.message_id, (reactions) =>
                addReaction(reactions, event.emoji, event.member_id),
            ),
        ),
    );

    useEcho<ReactionEvent>(channel, '.reaction.removed', (event) =>
        router.replaceProp('messages.data', (messages: Message[]) =>
            updateReactions(messages, event.message_id, (reactions) =>
                removeReaction(reactions, event.emoji, event.member_id),
            ),
        ),
    );
}
</script>

<template>
    <span hidden />
</template>
