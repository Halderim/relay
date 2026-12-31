<script setup lang="ts">
import type { CustomEmoji } from '@/types';

defineProps<{
    emoji: CustomEmoji;
    /** As large as the Unicode emojis of Reactions. */
    small?: boolean;
}>();
</script>

<template>
    <picture>
        <source
            v-if="emoji.still_url !== emoji.url"
            media="(prefers-reduced-motion: reduce)"
            :srcset="emoji.still_url"
        />
        <img
            class="custom-emoji"
            :class="{ 'custom-emoji-small': small }"
            :src="emoji.url"
            :alt="`:${emoji.name}:`"
            :title="`:${emoji.name}:`"
            :width="emoji.width"
            :height="emoji.height"
        />
    </picture>
</template>
