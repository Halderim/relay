<script setup lang="ts">
import { computed } from 'vue';
import MessageBody from '@/components/chat/MessageBody.vue';
import { useTranslations } from '@/composables/useTranslations';
import type { Message } from '@/types';

const props = defineProps<{
    message: Message;
}>();

const { t } = useTranslations();

const createdAt = computed(() => new Date(props.message.created_at));
const time = computed(() =>
    createdAt.value.toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }),
);
</script>

<template>
    <article class="px-4 py-1.5 hover:bg-muted/40">
        <header class="flex items-baseline gap-2">
            <span
                class="font-medium"
                :class="{ 'text-muted-foreground italic': !message.author }"
                :title="message.author ? `@${message.author.username}` : ''"
            >
                {{ message.author?.display_name ?? t('chat.deleted_member') }}
            </span>
            <time
                class="text-xs text-muted-foreground"
                :datetime="message.created_at"
                >{{ time }}</time
            >
            <span
                v-if="message.edited_at"
                class="text-xs text-muted-foreground"
                >{{ t('chat.edited') }}</span
            >
        </header>
        <MessageBody :body="message.body" />
    </article>
</template>
