<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import { useBlocked } from '@/composables/useBlocked';
import { useTranslations } from '@/composables/useTranslations';
import { broadcastName } from '@/lib/conversation';
import type { ConversationRef } from '@/lib/conversation';
import { ensureEcho } from '@/lib/echo';
import type { Typist } from '@/lib/typing';
import { stillTyping, TYPING_TIMEOUT_MS, typingText } from '@/lib/typing';

/**
 * "Ada is typing…" for the open Conversation. Each typing event keeps a Member
 * listed for a few seconds; their Message arriving ends it at once.
 */
const props = defineProps<{ conversation: ConversationRef }>();

const page = usePage();
const { t } = useTranslations();
const typists = ref(new Map<number, Typist>());
const { isBlocked } = useBlocked();

const timer = setInterval(() => {
    if (typists.value.size > 0) {
        typists.value = stillTyping(typists.value, Date.now());
    }
}, 1_000);
onBeforeUnmount(() => clearInterval(timer));

const text = computed(() =>
    typingText(
        [...typists.value.values()].map((typist) => typist.name),
        t,
    ),
);

if (page.props.reverb) {
    ensureEcho(page.props.reverb.key);
    const channel = broadcastName(props.conversation);

    useEcho<{ member: { id: number; display_name: string } }>(
        channel,
        '.typing',
        ({ member }) => {
            if (
                member.id === page.props.auth.member.id ||
                isBlocked(member.id)
            ) {
                return;
            }

            const next = new Map(typists.value);
            next.set(member.id, {
                name: member.display_name,
                until: Date.now() + TYPING_TIMEOUT_MS,
            });
            typists.value = next;
        },
    );

    useEcho<{ message: { author: { id: number } | null } }>(
        channel,
        '.message.posted',
        ({ message }) => {
            if (message.author && typists.value.has(message.author.id)) {
                const next = new Map(typists.value);
                next.delete(message.author.id);
                typists.value = next;
            }
        },
    );
}
</script>

<template>
    <p
        class="h-5 truncate px-4 text-xs text-muted-foreground"
        aria-live="polite"
    >
        {{ text }}
    </p>
</template>
