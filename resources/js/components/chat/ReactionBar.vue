<script setup lang="ts">
import { SmilePlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import CustomEmojiImage from '@/components/chat/CustomEmojiImage.vue';
import EmojiPicker from '@/components/chat/EmojiPicker.vue';
import { useCustomEmojis } from '@/composables/useCustomEmojis';
import { useTranslations } from '@/composables/useTranslations';
import { cn } from '@/lib/utils';
import type { ReactionGroup } from '@/types';

const props = defineProps<{
    reactions: ReactionGroup[];
    memberId: number;
    canReact: boolean;
    /** Show the add button even without Reactions (from the hover actions). */
    showAdd?: boolean;
}>();

const emit = defineEmits<{
    toggle: [emoji: string, reacted: boolean];
}>();

const { t } = useTranslations();
const { emojis } = useCustomEmojis();

const custom = ref('');

const groups = computed(() =>
    props.reactions.map((group) => ({
        ...group,
        image: emojis.value.get(group.emoji.replace(/^:|:$/g, '')),
        reacted: group.member_ids.includes(props.memberId),
    })),
);

function pick(emoji: string): void {
    const reacted = groups.value.some(
        (group) => group.emoji === emoji && group.reacted,
    );

    emit('toggle', emoji, reacted);
    custom.value = '';
}
</script>

<template>
    <div
        v-if="groups.length > 0 || (showAdd && canReact)"
        class="mt-1 flex flex-wrap items-center gap-1"
    >
        <button
            v-for="group in groups"
            :key="group.emoji"
            type="button"
            :disabled="!canReact && !group.reacted"
            :aria-pressed="group.reacted"
            :title="
                t('chat.reacted_by', {
                    count: group.member_ids.length,
                    emoji: group.emoji,
                })
            "
            :class="
                cn(
                    'flex h-6 items-center gap-1 rounded-full border px-2 text-xs transition-colors disabled:cursor-default',
                    group.reacted
                        ? 'border-primary/50 bg-primary/10'
                        : 'hover:bg-muted',
                )
            "
            @click="emit('toggle', group.emoji, group.reacted)"
        >
            <CustomEmojiImage v-if="group.image" :emoji="group.image" small />
            <span v-else>{{ group.emoji }}</span>
            <span class="tabular-nums">{{ group.member_ids.length }}</span>
        </button>

        <EmojiPicker v-if="canReact" @pick="pick">
            <button
                type="button"
                class="flex h-6 items-center rounded-full border px-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                :title="t('chat.add_reaction')"
            >
                <SmilePlus class="size-3.5" />
                <span class="sr-only">{{ t('chat.add_reaction') }}</span>
            </button>
            <template #footer="{ pick: choose }">
                <form
                    class="mt-2"
                    @submit.prevent="custom.trim() && choose(custom.trim())"
                >
                    <input
                        v-model="custom"
                        maxlength="34"
                        class="h-8 w-full rounded-md border bg-transparent px-2 text-base md:text-sm"
                        :placeholder="t('chat.other_emoji')"
                        :aria-label="t('chat.other_emoji')"
                    />
                </form>
            </template>
        </EmojiPicker>
    </div>
</template>
