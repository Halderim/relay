<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { nextTick } from 'vue';
import { ensureEcho } from '@/lib/echo';
import type { Message } from '@/types';

/**
 * Adds Messages posted in the open Channel to its history as they arrive. Render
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
}
</script>

<template>
    <span hidden />
</template>
