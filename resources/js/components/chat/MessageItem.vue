<script setup lang="ts">
import { useHttp, usePage } from '@inertiajs/vue3';
import { CornerUpLeft, Pencil, Smile, Trash2 } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import { toast } from 'vue-sonner';
import AttachmentList from '@/components/chat/AttachmentList.vue';
import EmojiPicker from '@/components/chat/EmojiPicker.vue';
import EmojiSuggestions from '@/components/chat/EmojiSuggestions.vue';
import EmojiText from '@/components/chat/EmojiText.vue';
import MemberAvatar from '@/components/chat/MemberAvatar.vue';
import MessageBody from '@/components/chat/MessageBody.vue';
import ReactionBar from '@/components/chat/ReactionBar.vue';
import { useBlocked } from '@/composables/useBlocked';
import { useEmojiInput } from '@/composables/useEmojiInput';
import { useTranslations } from '@/composables/useTranslations';
import { conversationRoutes } from '@/lib/conversation';
import { scrollToMessage } from '@/lib/scrollToMessage';
import type { ConversationRef } from '@/lib/conversation';
import type { Message, ReactionGroup } from '@/types';

const props = defineProps<{
    message: Message;
    conversation: ConversationRef;
    canPost: boolean;
    canReact: boolean;
    /** Whether the reader may delete this Message as a moderator. */
    canModerate?: boolean;
}>();

const routes = computed(() => conversationRoutes(props.conversation));

const emit = defineEmits<{
    reply: [message: Message];
    edited: [message: Message];
    deleted: [id: number];
    reactions: [messageId: number, reactions: ReactionGroup[]];
}>();

const { t, locale } = useTranslations();
const page = usePage();

const memberId = computed(() => page.props.auth.member.id);
const mentionables = computed(() => page.props.sidebar?.mentionables);
const ownMentions = computed(() =>
    mentionables.value
        ? [mentionables.value.username, ...mentionables.value.roleNames]
        : [],
);
/** Whether the Message Mentions the reader, directly or through a Role. */
const mentionsMe = computed(
    () =>
        props.message.mentions.member_ids.includes(memberId.value) ||
        props.message.mentions.role_ids.some((id) =>
            mentionables.value?.roleIds.includes(id),
        ),
);
const own = computed(() => props.message.author?.id === memberId.value);

// A blocked author's Message stays folded unless the reader opens it.
const { isBlocked } = useBlocked();
const hidden = computed(() => isBlocked(props.message.author?.id));
const revealed = ref(false);
const replyHidden = computed(() =>
    isBlocked(props.message.reply_to?.author?.id),
);

const time = computed(() =>
    new Date(props.message.created_at).toLocaleString(locale(), {
        dateStyle: 'medium',
        timeStyle: 'short',
    }),
);

const editing = ref(false);
const editor = ref<HTMLTextAreaElement | null>(null);
const emojiInput = useEmojiInput(editor);
const { suggestions, active: activeSuggestion } = emojiInput;
const edit = useHttp<{ body: string }, { message: Message }>(
    'patch',
    () => routes.value.updateMessage(props.message.id).url,
    { body: props.message.body },
);

async function startEditing(): Promise<void> {
    edit.body = props.message.body;
    edit.clearErrors();
    editing.value = true;
    await nextTick();
    editor.value?.focus();
}

async function save(): Promise<void> {
    // A Message of only Attachments may be left without text.
    if (
        edit.processing ||
        (edit.body.trim() === '' && props.message.attachments.length === 0)
    ) {
        return;
    }

    try {
        const { message } = await edit.patch(
            routes.value.updateMessage(props.message.id).url,
        );
        emit('edited', message);
        editing.value = false;
    } catch {
        // Validation errors show under the editor; anything else is reported.
        if (!edit.hasErrors) {
            toast.error(t('chat.action_failed'));
        }
    }
}

function onEditKeydown(event: KeyboardEvent): void {
    if (emojiInput.onKeydown(event)) {
        return;
    }

    if (event.key === 'Escape') {
        editing.value = false;
    } else if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        void save();
    }
}

const removal = useHttp<{ reason: string }, { id: number }>(
    'delete',
    () => routes.value.destroyMessage(props.message.id).url,
    { reason: '' },
);

async function destroy(): Promise<void> {
    if (own.value) {
        if (!window.confirm(t('chat.delete_message_confirm'))) {
            return;
        }
    } else {
        // Someone else's: the optional reason goes to the Moderation Log.
        const reason = window.prompt(t('moderation.delete_reason_prompt'), '');

        if (reason === null) {
            return;
        }

        removal.reason = reason;
    }

    try {
        const { id } = await removal.delete(
            routes.value.destroyMessage(props.message.id).url,
        );
        emit('deleted', id);
    } catch {
        toast.error(t('chat.action_failed'));
    }
}

const reaction = useHttp<
    { emoji: string },
    { message_id: number; reactions: ReactionGroup[] }
>('post', '', { emoji: '' });

async function toggleReaction(emoji: string, reacted: boolean): Promise<void> {
    reaction.emoji = emoji;

    try {
        const response = reacted
            ? await reaction.delete(
                  routes.value.removeReaction(props.message.id).url,
              )
            : await reaction.post(
                  routes.value.addReaction(props.message.id).url,
              );
        emit('reactions', response.message_id, response.reactions);
    } catch {
        toast.error(reaction.errors.emoji ?? t('chat.action_failed'));
    }
}

function jumpToOriginal(): void {
    const original = scrollToMessage(props.message.reply_to?.id, 'smooth');

    original?.classList.add('bg-primary/10');
    window.setTimeout(() => original?.classList.remove('bg-primary/10'), 1500);
}

const actionClass =
    'rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground';
</script>

<template>
    <div
        v-if="hidden && !revealed"
        :id="`message-${message.id}`"
        class="flex below-top-bar items-center gap-2 px-4 py-1 text-xs text-muted-foreground italic"
    >
        {{ t('blocking.hidden_message') }}
        <button
            type="button"
            class="not-italic underline hover:text-foreground"
            @click="revealed = true"
        >
            {{ t('blocking.show') }}
        </button>
    </div>
    <article
        v-else
        :id="`message-${message.id}`"
        class="group relative below-top-bar px-4 py-1.5 transition-colors outline-none focus-within:bg-muted/40 hover:bg-muted/40"
        tabindex="-1"
        :class="{
            'border-l-2 border-amber-500 bg-amber-500/10 hover:bg-amber-500/15':
                mentionsMe,
        }"
    >
        <button
            v-if="message.reply_to"
            type="button"
            class="mb-0.5 ml-11 flex max-w-full items-center gap-1 truncate text-xs text-muted-foreground hover:text-foreground"
            :title="t('chat.jump_to_original')"
            @click="jumpToOriginal"
        >
            <CornerUpLeft class="size-3 shrink-0" />
            <span v-if="replyHidden" class="italic">{{
                t('blocking.hidden_message')
            }}</span>
            <template v-else>
                <span class="font-medium">{{
                    message.reply_to.author?.display_name ??
                    t('chat.deleted_member')
                }}</span>
                <span class="truncate"
                    ><EmojiText
                        v-if="message.reply_to.excerpt"
                        :text="message.reply_to.excerpt"
                    /><template v-else>{{
                        t('chat.attachments_only')
                    }}</template></span
                >
            </template>
        </button>
        <p
            v-else-if="message.is_reply"
            class="mb-0.5 ml-11 flex items-center gap-1 text-xs text-muted-foreground italic"
        >
            <CornerUpLeft class="size-3" />
            {{ t('chat.reply_deleted') }}
        </p>

        <div class="flex gap-3">
            <MemberAvatar class="mt-0.5" :member="message.author" />
            <div class="min-w-0 flex-1">
                <header class="flex items-baseline gap-2">
                    <span
                        class="font-medium"
                        :class="{
                            'text-muted-foreground italic': !message.author,
                        }"
                        :title="
                            message.author ? `@${message.author.username}` : ''
                        "
                    >
                        {{
                            message.author?.display_name ??
                            t('chat.deleted_member')
                        }}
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

                <form v-if="editing" class="mt-1" @submit.prevent="save">
                    <label :for="`edit-${message.id}`" class="sr-only">{{
                        t('chat.edit')
                    }}</label>
                    <EmojiSuggestions
                        :id="`edit-emojis-${message.id}`"
                        :suggestions="suggestions"
                        :active="activeSuggestion"
                        @choose="emojiInput.choose"
                    >
                        <div class="relative">
                            <textarea
                                :id="`edit-${message.id}`"
                                ref="editor"
                                v-model="edit.body"
                                maxlength="4000"
                                class="block field-sizing-content max-h-64 w-full resize-none rounded-md border bg-background py-2 pr-11 pl-3 text-sm outline-none focus:ring-2 focus:ring-ring/50"
                                :aria-controls="
                                    suggestions.length > 0
                                        ? `edit-emojis-${message.id}`
                                        : undefined
                                "
                                :aria-activedescendant="
                                    suggestions.length > 0
                                        ? `edit-emojis-${message.id}-${activeSuggestion}`
                                        : undefined
                                "
                                @keydown="onEditKeydown"
                            />
                            <EmojiPicker
                                align="end"
                                @pick="emojiInput.insert"
                                @close-focus="
                                    (event) => {
                                        event.preventDefault();
                                        editor?.focus();
                                    }
                                "
                            >
                                <button
                                    type="button"
                                    class="absolute right-1.5 bottom-1.5"
                                    :class="actionClass"
                                    :title="t('chat.insert_emoji')"
                                >
                                    <Smile class="size-4" />
                                    <span class="sr-only">{{
                                        t('chat.insert_emoji')
                                    }}</span>
                                </button>
                            </EmojiPicker>
                        </div>
                    </EmojiSuggestions>
                    <p
                        v-if="edit.errors.body"
                        class="text-sm text-red-600 dark:text-red-500"
                    >
                        {{ edit.errors.body }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ t('chat.editing_hint') }}
                    </p>
                </form>
                <MessageBody
                    v-else-if="message.body !== ''"
                    :body="message.body"
                    :own-mentions="ownMentions"
                />

                <AttachmentList
                    :conversation="conversation"
                    :message-id="message.id"
                    :attachments="message.attachments"
                />

                <ReactionBar
                    :reactions="message.reactions"
                    :member-id="memberId"
                    :can-react="canReact"
                    @toggle="toggleReaction"
                />
            </div>
        </div>

        <div
            v-if="!editing"
            class="absolute -top-3 right-4 hidden items-center gap-0.5 rounded-md border bg-background p-0.5 shadow-sm group-focus-within:flex group-hover:flex has-[[data-state=open]]:flex"
            role="toolbar"
            :aria-label="t('chat.message_actions')"
        >
            <ReactionBar
                v-if="canReact && message.reactions.length === 0"
                class="!mt-0"
                :reactions="[]"
                :member-id="memberId"
                :can-react="canReact"
                show-add
                @toggle="toggleReaction"
            />
            <button
                v-if="canPost"
                type="button"
                :class="actionClass"
                :title="t('chat.reply')"
                @click="emit('reply', message)"
            >
                <CornerUpLeft class="size-4" />
                <span class="sr-only">{{ t('chat.reply') }}</span>
            </button>
            <button
                v-if="own && canPost"
                type="button"
                :class="actionClass"
                :title="t('chat.edit')"
                @click="startEditing"
            >
                <Pencil class="size-4" />
                <span class="sr-only">{{ t('chat.edit') }}</span>
            </button>
            <button
                v-if="own || canModerate"
                type="button"
                :class="actionClass"
                :title="t('chat.delete')"
                @click="destroy"
            >
                <Trash2 class="size-4" />
                <span class="sr-only">{{ t('chat.delete') }}</span>
            </button>
        </div>
    </article>
</template>
