<script setup lang="ts">
import CustomEmojiImage from '@/components/chat/CustomEmojiImage.vue';
import {
    Popover,
    PopoverAnchor,
    PopoverContent,
} from '@/components/ui/popover';
import { useTranslations } from '@/composables/useTranslations';
import type { CustomEmoji } from '@/types';

/**
 * The Custom Emojis matching the name being typed in the field, given as the
 * slot. The focus stays in the field; useEmojiInput handles its keys.
 */
defineProps<{
    /** For aria-controls and, with "-" and the index, aria-activedescendant of the field. */
    id: string;
    suggestions: CustomEmoji[];
    active: number;
}>();

const emit = defineEmits<{ choose: [emoji: CustomEmoji] }>();

const { t } = useTranslations();
</script>

<template>
    <Popover :open="suggestions.length > 0">
        <PopoverAnchor as-child>
            <slot />
        </PopoverAnchor>
        <PopoverContent
            side="top"
            align="start"
            :collision-padding="8"
            class="w-64"
            @open-auto-focus.prevent
            @close-auto-focus.prevent
        >
            <div :id="id" role="listbox" :aria-label="t('chat.custom_emojis')">
                <!-- mousedown would take the focus, and with it the suggestions. -->
                <div
                    v-for="(emoji, index) in suggestions"
                    :id="`${id}-${index}`"
                    :key="emoji.name"
                    role="option"
                    :aria-selected="index === active"
                    class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm hover:bg-muted max-md:py-2"
                    :class="{ 'bg-muted': index === active }"
                    @mousedown.prevent
                    @click="emit('choose', emoji)"
                >
                    <CustomEmojiImage :emoji="emoji" />
                    <span class="truncate">:{{ emoji.name }}:</span>
                </div>
            </div>
        </PopoverContent>
    </Popover>
</template>
