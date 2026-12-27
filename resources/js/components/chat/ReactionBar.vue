<script setup lang="ts">
import { SmilePlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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

/** A small palette; any other emoji can be typed into the field below it. */
const palette = [
    '👍',
    '👎',
    '😂',
    '❤️',
    '🎉',
    '😮',
    '😢',
    '🙏',
    '🔥',
    '👀',
    '✅',
    '❌',
    '🤔',
    '😅',
    '🙌',
    '💯',
];

const custom = ref('');
const open = ref(false);

const groups = computed(() =>
    props.reactions.map((group) => ({
        ...group,
        reacted: group.member_ids.includes(props.memberId),
    })),
);

function pick(emoji: string): void {
    const reacted = groups.value.some(
        (group) => group.emoji === emoji && group.reacted,
    );

    emit('toggle', emoji, reacted);
    open.value = false;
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
                    emoji: group.emoji,
                    count: group.member_ids.length,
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
            <span>{{ group.emoji }}</span>
            <span class="tabular-nums">{{ group.member_ids.length }}</span>
        </button>

        <DropdownMenu v-if="canReact" v-model:open="open">
            <DropdownMenuTrigger as-child>
                <button
                    type="button"
                    class="flex h-6 items-center rounded-full border px-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                    :title="t('chat.add_reaction')"
                >
                    <SmilePlus class="size-3.5" />
                    <span class="sr-only">{{ t('chat.add_reaction') }}</span>
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" class="w-56 p-2">
                <div class="grid grid-cols-8 gap-1">
                    <button
                        v-for="emoji in palette"
                        :key="emoji"
                        type="button"
                        class="rounded p-1 text-lg hover:bg-muted"
                        @click="pick(emoji)"
                    >
                        {{ emoji }}
                    </button>
                </div>
                <form
                    class="mt-2"
                    @submit.prevent="custom.trim() && pick(custom.trim())"
                >
                    <input
                        v-model="custom"
                        maxlength="16"
                        class="h-8 w-full rounded-md border bg-transparent px-2 text-sm"
                        :placeholder="t('chat.add_reaction')"
                        :aria-label="t('chat.add_reaction')"
                        @keydown.stop
                    />
                </form>
            </DropdownMenuContent>
        </DropdownMenu>
    </div>
</template>
