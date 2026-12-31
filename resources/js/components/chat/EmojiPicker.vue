<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import CustomEmojiImage from '@/components/chat/CustomEmojiImage.vue';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useCustomEmojis } from '@/composables/useCustomEmojis';
import { useTranslations } from '@/composables/useTranslations';
import { findEmojis, PALETTE } from '@/lib/customEmojis';

/**
 * A button, given as the slot, that opens the standard emojis and the
 * Instance's Custom Emojis. A Custom Emoji is picked as :name:.
 */
defineProps<{ align?: 'start' | 'center' | 'end' }>();

const emit = defineEmits<{
    pick: [emoji: string];
    /** Closed; prevent the event to put the focus elsewhere than on the button. */
    closeFocus: [event: Event];
}>();

const { t } = useTranslations();
const { list } = useCustomEmojis();
const open = ref(false);
const search = ref('');
const found = computed(() => findEmojis(list.value, search.value));

watch(open, () => (search.value = ''));

function pick(emoji: string): void {
    emit('pick', emoji);
    open.value = false;
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <slot />
        </PopoverTrigger>
        <PopoverContent
            :align="align ?? 'start'"
            :collision-padding="8"
            class="w-64 p-2"
            :aria-label="t('chat.emojis')"
            @close-auto-focus="emit('closeFocus', $event)"
        >
            <div class="grid grid-cols-8 gap-0.5">
                <button
                    v-for="emoji in PALETTE"
                    :key="emoji"
                    type="button"
                    class="rounded p-0.5 text-lg hover:bg-muted"
                    @click="pick(emoji)"
                >
                    {{ emoji }}
                </button>
            </div>
            <template v-if="list.length > 0">
                <input
                    v-model="search"
                    type="search"
                    maxlength="34"
                    class="mt-2 h-8 w-full rounded-md border bg-transparent px-2 text-base md:text-sm"
                    :placeholder="t('chat.search_custom_emojis')"
                    :aria-label="t('chat.search_custom_emojis')"
                    @keydown.enter.prevent="
                        found.length > 0 && pick(`:${found[0].name}:`)
                    "
                />
                <div
                    v-if="found.length > 0"
                    class="mt-2 flex max-h-44 flex-wrap gap-0.5 overflow-y-auto"
                >
                    <button
                        v-for="emoji in found"
                        :key="emoji.name"
                        type="button"
                        class="flex h-8 min-w-8 items-center justify-center rounded p-1 hover:bg-muted"
                        @click="pick(`:${emoji.name}:`)"
                    >
                        <CustomEmojiImage :emoji="emoji" />
                    </button>
                </div>
                <p v-else class="mt-2 text-xs text-muted-foreground">
                    {{ t('chat.no_custom_emoji_found') }}
                </p>
            </template>
            <slot name="footer" :pick="pick" />
        </PopoverContent>
    </Popover>
</template>
