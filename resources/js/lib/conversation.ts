import * as channelRoutes from '@/routes/channels';
import * as channelAttachments from '@/routes/channels/messages/attachments';
import * as channelMessages from '@/routes/channels/messages';
import * as channelReactions from '@/routes/channels/messages/reactions';
import * as directRoutes from '@/routes/direct';
import * as directAttachments from '@/routes/direct/messages/attachments';
import * as directMessages from '@/routes/direct/messages';
import * as directReactions from '@/routes/direct/messages/reactions';
import type { RouteDefinition } from '@/wayfinder';

/** A Channel or a Direct Conversation, as the server names it in props and events. */
export type ConversationRef = { type: 'channel' | 'direct'; id: number };

/** Where Messages of a Conversation are posted, changed and read. */
export type ConversationRoutes = {
    show: () => RouteDefinition<'get'>;
    typing: () => RouteDefinition<'post'>;
    read: () => RouteDefinition<'post'>;
    storeMessage: () => RouteDefinition<'post'>;
    updateMessage: (messageId: number) => RouteDefinition<'patch'>;
    destroyMessage: (messageId: number) => RouteDefinition<'delete'>;
    addReaction: (messageId: number) => RouteDefinition<'post'>;
    removeReaction: (messageId: number) => RouteDefinition<'delete'>;
    attachments: (messageId: number) => RouteDefinition<'get'>;
};

export function conversationRoutes(ref: ConversationRef): ConversationRoutes {
    const { id } = ref;

    if (ref.type === 'channel') {
        return {
            show: () => channelRoutes.show(id),
            typing: () => channelRoutes.typing(id),
            read: () => channelRoutes.read(id),
            storeMessage: () => channelMessages.store(id),
            updateMessage: (m) => channelMessages.update([id, m]),
            destroyMessage: (m) => channelMessages.destroy([id, m]),
            addReaction: (m) => channelReactions.store([id, m]),
            removeReaction: (m) => channelReactions.destroy([id, m]),
            attachments: (m) => channelAttachments.index([id, m]),
        };
    }

    return {
        show: () => directRoutes.show(id),
        typing: () => directRoutes.typing(id),
        read: () => directRoutes.read(id),
        storeMessage: () => directMessages.store(id),
        updateMessage: (m) => directMessages.update([id, m]),
        destroyMessage: (m) => directMessages.destroy([id, m]),
        addReaction: (m) => directReactions.store([id, m]),
        removeReaction: (m) => directReactions.destroy([id, m]),
        attachments: (m) => directAttachments.index([id, m]),
    };
}

/** The private broadcast channel its live Messages arrive on. */
export function broadcastName(ref: ConversationRef): string {
    return ref.type === 'channel' ? `channels.${ref.id}` : `direct.${ref.id}`;
}

/** A key that tells Channels and Direct Conversations apart, e.g. for unread counts. */
export function conversationKey(ref: ConversationRef): string {
    return `${ref.type}:${ref.id}`;
}
