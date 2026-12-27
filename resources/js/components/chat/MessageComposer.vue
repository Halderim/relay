<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { CornerUpLeft, SendHorizontal, X } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';
import MessageController from '@/actions/App/Http/Controllers/Chat/MessageController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useTranslations } from '@/composables/useTranslations';
import type { Channel, Message } from '@/types';

const props = defineProps<{
    channel: Channel;
    /** The Message being answered, chosen from its actions. */
    replyTo?: Message | null;
}>();

const emit = defineEmits<{
    posted: [];
    cancelReply: [];
}>();

const { t } = useTranslations();
const form = useForm({ body: '', reply_to_id: null as number | null });
const textarea = ref<HTMLTextAreaElement | null>(null);

watch(
    () => props.replyTo,
    async (message) => {
        form.reply_to_id = message?.id ?? null;

        if (message) {
            await nextTick();
            textarea.value?.focus();
        }
    },
    { immediate: true },
);

function send(): void {
    if (form.processing || form.body.trim() === '') {
        return;
    }

    form.submit(MessageController.store(props.channel.id), {
        preserveScroll: true,
        // The history is a merged scroll prop; start it over from the newest page
        // so the new Message shows up without being merged in twice.
        reset: ['messages'],
        onSuccess: () => {
            form.reset();
            emit('cancelReply');
            emit('posted');
        },
    });
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.replyTo) {
        emit('cancelReply');
    } else if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}
</script>

<template>
    <form class="border-t px-4 py-3" @submit.prevent="send">
        <div
            v-if="replyTo"
            class="mb-2 flex items-center gap-2 text-xs text-muted-foreground"
        >
            <CornerUpLeft class="size-3 shrink-0" />
            <span class="truncate">{{
                t('chat.replying_to', {
                    author:
                        replyTo.author?.display_name ??
                        t('chat.deleted_member'),
                })
            }}</span>
            <button
                type="button"
                class="ml-auto rounded p-0.5 hover:bg-muted hover:text-foreground"
                :title="t('chat.cancel_reply')"
                @click="emit('cancelReply')"
            >
                <X class="size-3.5" />
                <span class="sr-only">{{ t('chat.cancel_reply') }}</span>
            </button>
        </div>
        <div
            class="flex items-end gap-2 rounded-lg border bg-background px-3 py-2 focus-within:ring-2 focus-within:ring-ring/50"
        >
            <label :for="`composer-${channel.id}`" class="sr-only">{{
                t('chat.message')
            }}</label>
            <textarea
                :id="`composer-${channel.id}`"
                ref="textarea"
                v-model="form.body"
                rows="1"
                maxlength="4000"
                class="field-sizing-content max-h-48 min-h-6 flex-1 resize-none bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                :placeholder="
                    t('chat.message_placeholder', { channel: channel.name })
                "
                :aria-describedby="`composer-hint-${channel.id}`"
                v-focus
                @keydown="onKeydown"
            />
            <Button
                type="submit"
                size="icon"
                variant="ghost"
                :disabled="form.processing || form.body.trim() === ''"
                :title="t('chat.send')"
            >
                <SendHorizontal />
                <span class="sr-only">{{ t('chat.send') }}</span>
            </Button>
        </div>
        <InputError class="mt-1" :message="form.errors.body" />
        <InputError class="mt-1" :message="form.errors.reply_to_id" />
        <p
            :id="`composer-hint-${channel.id}`"
            class="mt-1 text-xs text-muted-foreground"
        >
            {{ t('chat.composer_hint') }}
        </p>
    </form>
</template>
