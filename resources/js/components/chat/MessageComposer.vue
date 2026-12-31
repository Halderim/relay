<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import {
    CornerUpLeft,
    FileText,
    Paperclip,
    SendHorizontal,
    Smile,
    X,
} from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import EmojiPicker from '@/components/chat/EmojiPicker.vue';
import EmojiSuggestions from '@/components/chat/EmojiSuggestions.vue';
import FormattingHelp from '@/components/chat/FormattingHelp.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useEmojiInput } from '@/composables/useEmojiInput';
import { useTranslations } from '@/composables/useTranslations';
import { acceptFiles, formatSize } from '@/lib/attachments';
import { conversationRoutes } from '@/lib/conversation';
import type { ConversationRef } from '@/lib/conversation';
import { TYPING_INTERVAL_MS } from '@/lib/typing';
import type { AttachmentRules, Message } from '@/types';

const props = defineProps<{
    conversation: ConversationRef;
    /** "Message #general", "Message Ada". */
    placeholder: string;
    /** The Message being answered, chosen from its actions. */
    replyTo?: Message | null;
    /** Whether the Member may attach files here. */
    canAttach?: boolean;
    attachmentRules?: AttachmentRules;
}>();

const emit = defineEmits<{
    posted: [];
    cancelReply: [];
}>();

const { t } = useTranslations();
const form = useForm({
    body: '',
    reply_to_id: null as number | null,
    files: [] as File[],
});
const textarea = ref<HTMLTextAreaElement | null>(null);
const emojiInput = useEmojiInput(textarea);
const { suggestions, active: activeSuggestion } = emojiInput;
const fileInput = ref<HTMLInputElement | null>(null);
/** Files refused before upload, and why. */
const fileErrors = ref<string[]>([]);

const accept = computed(() =>
    (props.attachmentRules?.types ?? []).map((type) => `.${type}`).join(','),
);
const empty = computed(
    () => form.body.trim() === '' && form.files.length === 0,
);
/** The server's complaints about single files, keyed files.0, files.1, …. */
const serverFileErrors = computed(() =>
    Object.entries(form.errors)
        .filter(([key]) => key === 'files' || key.startsWith('files.'))
        .map(([, message]) => message),
);

let lastTyping = 0;

/** Tell the others, at most every few seconds, while there is text. */
function onInput(): void {
    const now = Date.now();

    if (form.body.trim() === '' || now - lastTyping < TYPING_INTERVAL_MS) {
        return;
    }

    lastTyping = now;
    const xsrf = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);

    fetch(conversationRoutes(props.conversation).typing().url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(xsrf ?? ''),
        },
    }).catch(() => {
        // Only the indicator is lost.
    });
}

function addFiles(added: File[]): void {
    if (!props.canAttach || !props.attachmentRules || added.length === 0) {
        return;
    }

    const { files, errors } = acceptFiles(
        form.files,
        added,
        props.attachmentRules,
        t,
    );
    form.files = files;
    fileErrors.value = errors;
}

function removeFile(index: number): void {
    form.files = form.files.filter((_, i) => i !== index);
    fileErrors.value = [];
}

function onPicked(event: Event): void {
    const input = event.target as HTMLInputElement;
    addFiles([...(input.files ?? [])]);
    // Picking the same file again after removing it still fires change.
    input.value = '';
}

function onPaste(event: ClipboardEvent): void {
    const files = [...(event.clipboardData?.files ?? [])];

    if (files.length > 0 && props.canAttach) {
        event.preventDefault();
        addFiles(files);
    }
}

/** Files dropped anywhere in the window; the Member goes on writing here. */
function attach(files: File[]): void {
    addFiles(files);
    textarea.value?.focus();
}

defineExpose({ attach });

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
    if (form.processing || empty.value) {
        return;
    }

    form.submit(conversationRoutes(props.conversation).storeMessage(), {
        // Files go as multipart form data; Inertia switches to it when there are any.
        preserveScroll: true,
        // The history is a merged scroll prop; start it over from the newest page
        // so the new Message shows up without being merged in twice.
        reset: ['messages'],
        onSuccess: () => {
            lastTyping = 0;
            form.reset();
            fileErrors.value = [];
            emit('cancelReply');
            emit('posted');
        },
        // Over the server's request limit, nginx or PHP answer 413 before Laravel
        // can validate anything. Say so here instead of showing the error page.
        onHttpException: (response) => {
            if (response.status !== 413) {
                return;
            }

            fileErrors.value = [t('chat.attachments_request_too_large')];

            return false;
        },
    });
}

function onKeydown(event: KeyboardEvent): void {
    if (emojiInput.onKeydown(event)) {
        return;
    }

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
        <ul v-if="form.files.length > 0" class="mb-2 flex flex-wrap gap-1.5">
            <li
                v-for="(file, index) in form.files"
                :key="`${file.name}-${index}`"
                class="flex max-w-60 items-center gap-1.5 rounded-md border bg-muted/40 py-1 pr-1 pl-2 text-xs"
            >
                <FileText class="size-3.5 shrink-0 text-muted-foreground" />
                <span class="truncate">{{ file.name }}</span>
                <span class="shrink-0 text-muted-foreground">{{
                    formatSize(file.size)
                }}</span>
                <button
                    type="button"
                    class="rounded p-0.5 hover:bg-muted hover:text-foreground"
                    :title="t('chat.remove_attachment', { name: file.name })"
                    @click="removeFile(index)"
                >
                    <X class="size-3" />
                    <span class="sr-only">{{
                        t('chat.remove_attachment', { name: file.name })
                    }}</span>
                </button>
            </li>
        </ul>
        <EmojiSuggestions
            :id="`composer-emojis-${conversation.type}-${conversation.id}`"
            :suggestions="suggestions"
            :active="activeSuggestion"
            @choose="emojiInput.choose"
        >
            <div
                class="flex items-end gap-2 rounded-lg border bg-background px-3 py-2 focus-within:ring-2 focus-within:ring-ring/50"
            >
                <template v-if="canAttach">
                    <input
                        ref="fileInput"
                        type="file"
                        multiple
                        class="hidden"
                        :accept="accept"
                        @change="onPicked"
                    />
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        :title="t('chat.attach_files')"
                        @click="fileInput?.click()"
                    >
                        <Paperclip />
                        <span class="sr-only">{{
                            t('chat.attach_files')
                        }}</span>
                    </Button>
                </template>
                <label
                    :for="`composer-${conversation.type}-${conversation.id}`"
                    class="sr-only"
                    >{{ t('chat.message') }}</label
                >
                <textarea
                    :id="`composer-${conversation.type}-${conversation.id}`"
                    ref="textarea"
                    v-model="form.body"
                    rows="1"
                    maxlength="4000"
                    class="field-sizing-content max-h-48 min-h-6 flex-1 resize-none bg-transparent text-base outline-none placeholder:text-muted-foreground md:text-sm"
                    :placeholder="placeholder"
                    :aria-describedby="`composer-hint-${conversation.type}-${conversation.id}`"
                    :aria-controls="
                        suggestions.length > 0
                            ? `composer-emojis-${conversation.type}-${conversation.id}`
                            : undefined
                    "
                    :aria-activedescendant="
                        suggestions.length > 0
                            ? `composer-emojis-${conversation.type}-${conversation.id}-${activeSuggestion}`
                            : undefined
                    "
                    v-focus
                    @keydown="onKeydown"
                    @input="onInput"
                    @paste="onPaste"
                />
                <EmojiPicker
                    align="end"
                    @pick="emojiInput.insert"
                    @close-focus="
                        (event) => {
                            event.preventDefault();
                            textarea?.focus();
                        }
                    "
                >
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        :title="t('chat.insert_emoji')"
                    >
                        <Smile />
                        <span class="sr-only">{{
                            t('chat.insert_emoji')
                        }}</span>
                    </Button>
                </EmojiPicker>
                <Button
                    type="submit"
                    size="icon"
                    variant="ghost"
                    :disabled="form.processing || empty"
                    :title="t('chat.send')"
                >
                    <SendHorizontal />
                    <span class="sr-only">{{ t('chat.send') }}</span>
                </Button>
            </div>
        </EmojiSuggestions>
        <InputError class="mt-1" :message="form.errors.body" />
        <InputError class="mt-1" :message="form.errors.reply_to_id" />
        <InputError
            v-for="error in [...fileErrors, ...serverFileErrors]"
            :key="error"
            class="mt-1"
            :message="error"
        />
        <progress
            v-if="form.progress && form.files.length > 0"
            class="mt-1 h-1 w-full"
            :value="form.progress.percentage"
            max="100"
        />
        <div
            class="mt-1 flex items-start justify-between gap-3 text-xs text-muted-foreground"
        >
            <p :id="`composer-hint-${conversation.type}-${conversation.id}`">
                {{ t('chat.composer_hint') }}
            </p>
            <FormattingHelp
                @close-focus="
                    (event) => {
                        event.preventDefault();
                        textarea?.focus();
                    }
                "
            >
                <!-- The padding makes room for a finger without a taller line. -->
                <button
                    type="button"
                    class="-m-2 shrink-0 rounded p-2 underline-offset-2 hover:text-foreground hover:underline"
                >
                    {{ t('chat.formatting.button') }}
                </button>
            </FormattingHelp>
        </div>
    </form>
</template>
