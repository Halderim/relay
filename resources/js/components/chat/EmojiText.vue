<script setup lang="ts">
import { computed } from 'vue';
import CustomEmojiImage from '@/components/chat/CustomEmojiImage.vue';
import { useCustomEmojis } from '@/composables/useCustomEmojis';
import { splitEmojis } from '@/lib/customEmojis';
import type { EmojiPart } from '@/lib/customEmojis';
import { highlight } from '@/lib/search';

/**
 * An excerpt of a Message as plain text, only with its Custom Emojis as images
 * and, in search results, the words of the query marked.
 */
const props = defineProps<{ text: string; query?: string }>();

const { emojis } = useCustomEmojis();
type Part = EmojiPart & { match: boolean };

const parts = computed(() =>
    splitEmojis(props.text, emojis.value).flatMap((part): Part[] => {
        if ('text' in part) {
            return highlight(part.text, props.query ?? '');
        }

        const name = highlight(part.emoji.name, props.query ?? '');

        return [{ ...part, match: name.some(({ match }) => match) }];
    }),
);
</script>

<template>
    <component
        :is="part.match ? 'mark' : 'span'"
        v-for="(part, index) in parts"
        :key="index"
        :class="{
            'rounded-sm bg-amber-300/60 text-inherit dark:bg-amber-500/40':
                part.match,
        }"
        ><CustomEmojiImage
            v-if="'emoji' in part"
            :emoji="part.emoji"
        /><template v-else>{{ part.text }}</template></component
    >
</template>
