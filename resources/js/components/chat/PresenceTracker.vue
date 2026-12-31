<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { echo } from '@laravel/echo-vue';
import { onBeforeUnmount, onMounted } from 'vue';
import { usePresence } from '@/composables/usePresence';
import { addEmojis } from '@/lib/customEmojis';
import { ensureEcho } from '@/lib/echo';
import { dropReactions } from '@/lib/messageUpdates';
import type { CustomEmoji, Message } from '@/types';

/**
 * Joins the Instance-wide presence channel and tells the others when this
 * Member goes idle or comes back. Also applies changes of the Custom Emojis. Mounted once, in the app layout.
 */

type PresenceMember = { id: number };
type StatusWhisper = { status: 'idle' | 'online' };

const page = usePage();
const { state } = usePresence();
const self = page.props.auth.member.id;

/** Without input or a visible tab for this long, a Member counts as idle (a Setting). */
function idleAfterMs(): number {
    return (page.props.presence?.idleAfterMinutes ?? 5) * 60_000;
}

let lastActive = Date.now();
let idle = false;
let timer: ReturnType<typeof setInterval> | undefined;
// eslint-disable-next-line @typescript-eslint/no-explicit-any
let channel: any = null;

function tell(): void {
    channel?.whisper('status', { status: idle ? 'idle' : 'online' });
}

function setIdle(value: boolean): void {
    if (idle === value) {
        return;
    }

    idle = value;

    if (value) {
        state.idle.add(self);
    } else {
        state.idle.delete(self);
    }

    tell();
}

function onActivity(): void {
    lastActive = Date.now();
    setIdle(false);
}

function onVisibility(): void {
    if (document.visibilityState === 'visible') {
        onActivity();
    }
}

const activityEvents = [
    'pointerdown',
    'keydown',
    'wheel',
    'touchstart',
] as const;

onMounted(() => {
    if (!page.props.reverb) {
        return;
    }

    ensureEcho(page.props.reverb.key);
    channel = echo()
        .join('instance')
        .here((members: PresenceMember[]) => {
            state.online = new Set(members.map((member) => member.id));
        })
        .joining((member: PresenceMember) => {
            state.online.add(member.id);
            // The newcomer doesn't know who is idle; tell them.
            if (idle) {
                tell();
            }
        })
        .leaving((member: PresenceMember) => {
            state.online.delete(member.id);
            state.idle.delete(member.id);
        })
        // The same channel reaches every open tab, so changes of the Custom Emojis come here.
        .listen('.emojis.added', ({ emojis }: { emojis: CustomEmoji[] }) =>
            router.replaceProp(
                'customEmojis',
                (current: CustomEmoji[] | null) =>
                    addEmojis(current ?? [], emojis),
            ),
        )
        .listen('.emojis.deleted', ({ name }: { name: string }) => {
            router.replaceProp(
                'customEmojis',
                (current: CustomEmoji[] | null) =>
                    (current ?? []).filter((emoji) => emoji.name !== name),
            );

            // Its Reactions went with it; only conversations have Messages.
            if (page.props.messages) {
                router.replaceProp('messages.data', (messages: Message[]) =>
                    dropReactions(messages, `:${name}:`),
                );
            }
        })
        // Reverb adds the sender's authenticated user id to client events on
        // presence channels, so a client can only change its own status.
        .listenForWhisper(
            'status',
            (data: StatusWhisper, metadata?: { user_id?: string | number }) => {
                const id = Number(metadata?.user_id);

                if (!id) {
                    return;
                }

                if (data.status === 'idle') {
                    state.idle.add(id);
                } else {
                    state.idle.delete(id);
                }
            },
        );

    for (const event of activityEvents) {
        window.addEventListener(event, onActivity, { passive: true });
    }

    document.addEventListener('visibilitychange', onVisibility);
    timer = setInterval(() => {
        if (Date.now() - lastActive >= idleAfterMs()) {
            setIdle(true);
        }
    }, 30_000);
});

onBeforeUnmount(() => {
    for (const event of activityEvents) {
        window.removeEventListener(event, onActivity);
    }

    document.removeEventListener('visibilitychange', onVisibility);
    clearInterval(timer);
    echo().leave('instance');
    state.online.clear();
    state.idle.clear();
});
</script>

<template>
    <span hidden />
</template>
