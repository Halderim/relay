<script setup lang="ts">
import { router, useHttp, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { onBeforeUnmount, onMounted } from 'vue';
import ChannelController from '@/actions/App/Http/Controllers/Chat/ChannelController';
import { useTranslations } from '@/composables/useTranslations';
import { useUnread } from '@/composables/useUnread';
import { ensureEcho } from '@/lib/echo';
import { notify } from '@/lib/notifications';

/**
 * Listens on the Member's own broadcast channel: new Messages elsewhere mark
 * Channels unread, Mentions add to the badge and show a browser notification,
 * and reading in another tab clears the marker here too. Mounted once, in the
 * sidebar.
 */
const page = usePage();
const { t } = useTranslations();
const unread = useUnread();

/** The Channel on screen, if a Channel page is open and the tab is visible. */
function watchedChannel(): number | null {
    if (
        document.visibilityState !== 'visible' ||
        page.component !== 'channels/Show'
    ) {
        return null;
    }

    return (page.props.channel as { id: number } | undefined)?.id ?? null;
}

/** The newest Message that arrived for a Channel while it wasn't watched. */
const pending = new Map<number, number>();
const read = useHttp<{ message_id: number }>('post', '', { message_id: 0 });

function markRead(channelId: number, messageId: number): void {
    read.message_id = messageId;
    read.post(ChannelController.read(channelId).url).catch(() => {
        // Only the marker is lost; the next visit to the Channel sets it again.
    });
}

function onVisible(): void {
    const channelId = watchedChannel();
    const messageId = channelId === null ? undefined : pending.get(channelId);

    if (channelId !== null && messageId !== undefined) {
        pending.delete(channelId);
        unread.clear(channelId);
        markRead(channelId, messageId);
    }
}

onMounted(() => document.addEventListener('visibilitychange', onVisible));
onBeforeUnmount(() =>
    document.removeEventListener('visibilitychange', onVisible),
);

if (page.props.reverb) {
    ensureEcho(page.props.reverb.key);
    const channel = `members.${page.props.auth.member.id}`;

    useEcho<{ channel_id: number; message_id: number }>(
        channel,
        '.unread.updated',
        ({ channel_id, message_id }) => {
            if (watchedChannel() === channel_id) {
                markRead(channel_id, message_id);

                return;
            }

            pending.set(channel_id, message_id);
            unread.add(channel_id, 'unread');
        },
    );

    useEcho<{
        channel_id: number;
        channel_name: string;
        message_id: number;
        author: string | null;
        excerpt: string;
    }>(channel, '.mention.received', (mention) => {
        if (watchedChannel() === mention.channel_id) {
            return;
        }

        unread.add(mention.channel_id, 'mentions');
        notify(
            t('chat.mentioned_in', { channel: mention.channel_name }),
            `${mention.author ?? t('chat.deleted_member')}: ${mention.excerpt}`,
            `mention-${mention.message_id}`,
            () => router.visit(ChannelController.show(mention.channel_id)),
        );
    });

    useEcho<{ channel_id: number }>(
        channel,
        '.read.updated',
        ({ channel_id }) => {
            pending.delete(channel_id);
            unread.clear(channel_id);
        },
    );
}
</script>

<template>
    <span hidden />
</template>
