<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { nextTick } from 'vue';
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
 * Applies what happens in the open Channel to its history as it arrives: new,
 * edited and deleted Messages, and added and removed Reactions. Render
 * it keyed by the Channel id, so switching Channels leaves the old subscription.
 */
const props = defineProps<{
    channelId: number;
}>();

const page = usePage();

if (page.props.reverb) {
    ensureEcho(page.props.reverb.key);

    useEcho<{ message: Message }>(
        `channels.${props.channelId}`,
        '.message.posted',
        async ({ message }) => {
            const root = document.documentElement;
            const atNewest =
                window.innerHeight + window.scrollY >= root.scrollHeight - 150;

            // History is newest first; the page shows it reversed and drops duplicates,
            // such as the author's own Message arriving here and in the reload.
            router.prependToProp('messages.data', message);

            if (atNewest) {
                await nextTick();
                window.scrollTo({ top: root.scrollHeight });
            }
        },
    );

    type ReactionEvent = {
        message_id: number;
        member_id: number;
        emoji: string;
    };
    const channel = `channels.${props.channelId}`;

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
