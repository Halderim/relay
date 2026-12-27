<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { SendHorizontal } from '@lucide/vue';
import MessageController from '@/actions/App/Http/Controllers/Chat/MessageController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useTranslations } from '@/composables/useTranslations';
import type { Channel } from '@/types';

const props = defineProps<{
    channel: Channel;
}>();

const emit = defineEmits<{
    posted: [];
}>();

const { t } = useTranslations();
const form = useForm({ body: '' });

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
            emit('posted');
        },
    });
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}
</script>

<template>
    <form class="border-t px-4 py-3" @submit.prevent="send">
        <div
            class="flex items-end gap-2 rounded-lg border bg-background px-3 py-2 focus-within:ring-2 focus-within:ring-ring/50"
        >
            <label :for="`composer-${channel.id}`" class="sr-only">{{
                t('chat.message')
            }}</label>
            <textarea
                :id="`composer-${channel.id}`"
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
        <p
            :id="`composer-hint-${channel.id}`"
            class="mt-1 text-xs text-muted-foreground"
        >
            {{ t('chat.composer_hint') }}
        </p>
    </form>
</template>
