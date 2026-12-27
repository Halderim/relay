<script setup lang="ts">
import { router, useHttp, usePage } from '@inertiajs/vue3';
import { echo, useEcho } from '@laravel/echo-vue';
import { onBeforeUnmount, onMounted } from 'vue';
import { useBlocked } from '@/composables/useBlocked';
import { useTranslations } from '@/composables/useTranslations';
import { useUnread } from '@/composables/useUnread';
import {
    broadcastName,
    conversationKey,
    conversationRoutes,
} from '@/lib/conversation';
import type { ConversationRef } from '@/lib/conversation';
import { ensureEcho } from '@/lib/echo';
import { notify } from '@/lib/notifications';
import { dashboard } from '@/routes';

/**
 * Listens on the Member's own broadcast channel: new Messages elsewhere mark
 * Channels and Direct Conversations unread, Mentions and Direct Messages show
 * a browser notification, reading in another tab clears the marker here too,
 * being added to a Direct Conversation lists it in the sidebar, and losing view
 * of a conversation stops its live delivery at once. Mounted once, in the sidebar.
 */
const page = usePage();
const { t } = useTranslations();
const unread = useUnread();
const { isBlocked } = useBlocked();

/** The Conversation on screen, if one is open and the tab is visible. */
function watched(): ConversationRef | null {
    if (
        document.visibilityState !== 'visible' ||
        !['channels/Show', 'direct/Show'].includes(page.component)
    ) {
        return null;
    }

    return (page.props.conversation as ConversationRef | undefined) ?? null;
}

function isWatched(ref: ConversationRef): boolean {
    const current = watched();

    return (
        current !== null && conversationKey(current) === conversationKey(ref)
    );
}

/** The conversation the page shows, its settings included, visible or not. */
function openKey(): string | null {
    if (['channels/Show', 'direct/Show'].includes(page.component)) {
        const ref = page.props.conversation as ConversationRef | undefined;

        return ref === undefined ? null : conversationKey(ref);
    }

    if (page.component === 'channels/Settings') {
        const settings = page.props.channel as { id: number } | undefined;

        return settings === undefined
            ? null
            : conversationKey({ type: 'channel', id: settings.id });
    }

    return null;
}

/** The newest Message that arrived for a Conversation while it wasn't watched. */
const pending = new Map<string, { ref: ConversationRef; messageId: number }>();
const read = useHttp<{ message_id: number }>('post', '', { message_id: 0 });

function markRead(ref: ConversationRef, messageId: number): void {
    read.message_id = messageId;
    read.post(conversationRoutes(ref).read().url).catch(() => {
        // Only the marker is lost; the next visit sets it again.
    });
}

function onVisible(): void {
    const current = watched();
    const waiting =
        current === null ? undefined : pending.get(conversationKey(current));

    if (current !== null && waiting !== undefined) {
        pending.delete(conversationKey(current));
        unread.clear(current);
        markRead(current, waiting.messageId);
    }
}

onMounted(() => document.addEventListener('visibilitychange', onVisible));
onBeforeUnmount(() =>
    document.removeEventListener('visibilitychange', onVisible),
);

if (page.props.reverb) {
    ensureEcho(page.props.reverb.key);
    const channel = `members.${page.props.auth.member.id}`;

    type Activity = ConversationRef & {
        message_id: number;
        /** Only for Direct Conversations, for the notification. */
        author_id?: number | null;
        author?: string | null;
        excerpt?: string;
    };

    useEcho<Activity>(channel, '.unread.updated', (activity) => {
        const ref: ConversationRef = { type: activity.type, id: activity.id };

        if (isWatched(ref)) {
            markRead(ref, activity.message_id);

            return;
        }

        pending.set(conversationKey(ref), {
            ref,
            messageId: activity.message_id,
        });
        unread.add(ref, 'unread');

        // Every Direct Message is meant for its reader, like a Mention,
        // unless it comes from a Member they Blocked.
        if (ref.type === 'direct' && !isBlocked(activity.author_id)) {
            const author = activity.author ?? t('chat.deleted_member');
            notify(
                t('chat.direct_message_from', { author }),
                activity.excerpt ?? '',
                `direct-${activity.message_id}`,
                () => router.visit(conversationRoutes(ref).show()),
            );
        }
    });

    useEcho<
        ConversationRef & {
            name: string | null;
            message_id: number;
            author: string | null;
            excerpt: string;
        }
    >(channel, '.mention.received', (mention) => {
        const ref: ConversationRef = { type: mention.type, id: mention.id };

        if (isWatched(ref)) {
            return;
        }

        unread.add(ref, 'mentions');

        // A Direct Message already notifies when it arrives.
        if (ref.type === 'channel') {
            notify(
                t('chat.mentioned_in', { channel: mention.name ?? '' }),
                `${mention.author ?? t('chat.deleted_member')}: ${mention.excerpt}`,
                `mention-${mention.message_id}`,
                () => router.visit(conversationRoutes(ref).show()),
            );
        }
    });

    useEcho<ConversationRef>(channel, '.read.updated', ({ type, id }) => {
        pending.delete(conversationKey({ type, id }));
        unread.clear({ type, id });
    });

    // Put in or out of Timeout, or Banned: the page reloads, so the composer
    // locks or unlocks, or the server logs a Banned Member out.
    useEcho(channel, '.moderation.updated', () => router.reload());

    // The data export finished: an open profile page offers it.
    useEcho(channel, '.export.ready', () => {
        if (page.component === 'settings/Profile') {
            router.reload({ only: ['dataExport'] });
        }
    });

    // What this Member can see changed. Reverb can't unsubscribe from the
    // server, so the tab leaves the lost conversations' channels itself and
    // moves away from one that is open; the sidebar shows what is left.
    useEcho<{ lost: ConversationRef[] }>(
        channel,
        '.access.changed',
        ({ lost }) => {
            const lostKeys = lost.map((ref) => {
                echo().leave(broadcastName(ref));
                pending.delete(conversationKey(ref));
                unread.clear(ref);

                return conversationKey(ref);
            });

            if (lostKeys.includes(openKey() ?? '')) {
                router.visit(dashboard(), { replace: true });

                return;
            }

            router.reload({ only: ['sidebar'] });
        },
    );

    // Someone started a Direct Conversation with this Member or added them.
    useEcho(channel, '.direct.joined', () =>
        router.reload({ only: ['sidebar'] }),
    );
}
</script>

<template>
    <span hidden />
</template>
