<script setup lang="ts">
import { computed } from 'vue';
import { useCustomEmojis } from '@/composables/useCustomEmojis';
import { renderMessage } from '@/lib/markdown';

const props = defineProps<{
    body: string;
    /** Lowercased Mention names that refer to the reader. */
    ownMentions?: string[];
}>();

// renderMessage sanitises its output, so v-html only ever sees the allowed subset.
const { emojis } = useCustomEmojis();
const html = computed(() =>
    renderMessage(props.body, props.ownMentions, emojis.value),
);

function reveal(event: Event): void {
    const spoiler = (event.target as HTMLElement).closest('.spoiler');

    if (spoiler) {
        spoiler.classList.add('revealed');
    }
}

function revealWithKey(event: KeyboardEvent): void {
    if (event.key === 'Enter' || event.key === ' ') {
        if ((event.target as HTMLElement).closest('.spoiler')) {
            event.preventDefault();
            reveal(event);
        }
    }
}
</script>

<template>
    <!-- eslint-disable-next-line vue/no-v-html -->
    <div
        class="message-body"
        v-html="html"
        @click="reveal"
        @keydown="revealWithKey"
    />
</template>
