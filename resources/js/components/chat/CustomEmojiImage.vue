<script setup lang="ts">
import type { CustomEmoji } from '@/types';

/** Size it by height; the width follows the image's proportions before it loads. */
defineProps<{ emoji: CustomEmoji }>();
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
            :src="emoji.url"
            :alt="`:${emoji.name}:`"
            :title="`:${emoji.name}:`"
            :width="emoji.width"
            :height="emoji.height"
        />
    </picture>
</template>
