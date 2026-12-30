<script setup lang="ts">
import { InfiniteScroll, router, usePage } from '@inertiajs/vue3';
import { Users } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import LiveMessages from '@/components/chat/LiveMessages.vue';
import MemberList from '@/components/chat/MemberList.vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import MessageComposer from '@/components/chat/MessageComposer.vue';
import TypingIndicator from '@/components/chat/TypingIndicator.vue';
import MessageItem from '@/components/chat/MessageItem.vue';
import { useTranslations } from '@/composables/useTranslations';
import type { ConversationRef } from '@/lib/conversation';
import { conversationKey } from '@/lib/conversation';
import {
    removeMessage,
    replaceMessage,
    setReactions,
} from '@/lib/messageUpdates';
import type {
    AttachmentRules,
    ListedMember,
    Message,
    ModerationRights,
} from '@/types';

/**
 * The body of a Channel or Direct Conversation page: history with older pages
 * loaded on scroll, live updates, the typing line, the composer and the member
 * list. The page puts its own title and actions into the header slot.
 */
const props = defineProps<{
    conversation: ConversationRef;
    /** For the composer: "Message #general". */
    placeholder: string;
    /** Shown above the oldest Message. */
    beginning: string;
    canPost: boolean;
    canReact: boolean;
    canAttach: boolean;
    /** Why nobody can post here, shown in place of the composer (an archived Direct Conversation). */
    readOnlyNotice?: string;
    members: ListedMember[];
    moderation: ModerationRights;
    attachmentRules: AttachmentRules;
    /** A Message to scroll to, when opened from a search result. */
    focusId?: number | null;
    /** The last Message read before opening it; 0 without a read marker. */
    lastReadId: number;
    messages: { data: Message[] };
}>();

const page = usePage();

/** The first Message someone else wrote after the read marker, marked "New". */
const firstUnreadId = computed(() => {
    if (props.lastReadId === 0) {
        return null;
    }

    return (
        history.value.find(
            (message) =>
                message.id > props.lastReadId &&
                message.author?.id !== page.props.auth.member.id,
        )?.id ?? null
    );
});

const replyTo = ref<Message | null>(null);

// Remembered across Conversations and visits.
const showMembers = ref(localStorage.getItem('chat.showMembers') !== '0');
const membersDrawer = ref(false);

function toggleMembers(): void {
    showMembers.value = !showMembers.value;
    localStorage.setItem('chat.showMembers', showMembers.value ? '1' : '0');
}

// The acting Member's own changes, from the responses; others' arrive live.
function apply(update: (messages: Message[]) => Message[]): void {
    router.replaceProp('messages.data', (messages: Message[]) =>
        update(messages),
    );
}

function onDeleted(id: number): void {
    apply((messages) => removeMessage(messages, id));

    if (replyTo.value?.id === id) {
        replyTo.value = null;
    }
}

const { t, locale } = useTranslations();
const key = computed(() => conversationKey(props.conversation));

const ranks = computed(
    () => new Map(props.members.map((member) => [member.id, member.rank])),
);

/**
 * Whether the reader may delete someone else's Message: with the Permission,
 * against a lower rank. An author no longer listed here is left to the server.
 */
function mayModerate(message: Message): boolean {
    if (!props.moderation.canDeleteOthers) {
        return false;
    }

    if (message.author === null) {
        return true;
    }

    const rank = ranks.value.get(message.author.id);

    return (
        message.author.id !== page.props.auth.member.id &&
        rank !== undefined &&
        rank < props.moderation.rank
    );
}

/** The end of the reader's Timeout, if they are in one. */
const timeoutUntil = computed(() => {
    const until = page.props.auth.member.timeout_until;

    return until && Date.parse(until) > Date.now() ? new Date(until) : null;
});

/** Why the composer is missing: an archive, a Timeout, or a missing Permission. */
const composerNotice = computed(() => {
    if (props.readOnlyNotice) {
        return props.readOnlyNotice;
    }

    if (timeoutUntil.value) {
        return t('moderation.in_timeout_until', {
            time: timeoutUntil.value.toLocaleString(locale()),
        });
    }

    return t('chat.cannot_post');
});

// The server sends history newest first and appends older pages; shown oldest first.
const history = computed(() => {
    const seen = new Set<number>();

    return props.messages.data
        .filter((message) => !seen.has(message.id) && seen.add(message.id))
        .reverse();
});

/**
 * Where a conversation opens: at the newest Message, or at the one a search
 * result points to.
 */
function showStart(): void {
    if (props.focusId) {
        document
            .getElementById(`message-${props.focusId}`)
            ?.scrollIntoView({ block: 'center' });
    } else {
        window.scrollTo({ top: document.documentElement.scrollHeight });
    }
}

// The reverse InfiniteScroll scrolls to the newest end when it mounts, but a
// visit resets the window's scroll after the new page has mounted, which put
// the view back at the oldest loaded Message. So the start is shown again
// once the visit has finished (navigate fires after that reset).
const stopWaitingForVisit = router.on('navigate', () => {
    stopWaitingForVisit();
    showStart();
});
onBeforeUnmount(stopWaitingForVisit);

onMounted(() => {
    showStart();

    if (!props.focusId) {
        return;
    }

    const target = document.getElementById(`message-${props.focusId}`);
    target?.classList.add('bg-primary/10');
    window.setTimeout(() => target?.classList.remove('bg-primary/10'), 2500);
});

async function scrollToNewest(): Promise<void> {
    await nextTick();
    window.scrollTo({ top: document.documentElement.scrollHeight });
}
</script>

<template>
    <div class="flex flex-1">
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex items-center gap-2 border-b px-4 py-3 text-sm">
                <slot name="header" />
                <button
                    type="button"
                    class="ml-auto hidden text-muted-foreground hover:text-foreground lg:block"
                    :class="{ 'text-foreground': showMembers }"
                    :title="
                        showMembers
                            ? t('chat.hide_members')
                            : t('chat.show_members')
                    "
                    :aria-pressed="showMembers"
                    @click="toggleMembers"
                >
                    <Users class="size-4" />
                    <span class="sr-only">{{ t('chat.members') }}</span>
                </button>
                <!-- Narrow screens have no room beside the Messages: the list opens as a drawer. -->
                <Sheet v-model:open="membersDrawer">
                    <SheetTrigger as-child>
                        <button
                            type="button"
                            class="-m-2 ml-auto p-2 text-muted-foreground hover:text-foreground lg:hidden"
                            :title="t('chat.show_members')"
                        >
                            <Users class="size-4" />
                            <span class="sr-only">{{ t('chat.members') }}</span>
                        </button>
                    </SheetTrigger>
                    <SheetContent side="right" class="w-72 gap-0 p-0">
                        <SheetHeader class="border-b">
                            <SheetTitle>{{ t('chat.members') }}</SheetTitle>
                            <SheetDescription class="sr-only">{{
                                t('chat.members')
                            }}</SheetDescription>
                        </SheetHeader>
                        <MemberList
                            variant="drawer"
                            :members="members"
                            :moderation="moderation"
                        />
                    </SheetContent>
                </Sheet>
                <slot name="actions" />
            </header>

            <InfiniteScroll
                :key="key"
                data="messages"
                reverse
                only-next
                preserve-url
                class="flex flex-1 flex-col justify-end py-2"
            >
                <template #next="{ loading, hasMore, fetch, manualMode }">
                    <p
                        v-if="loading"
                        class="px-4 py-2 text-center text-xs text-muted-foreground"
                    >
                        {{ t('chat.loading_older') }}
                    </p>
                    <button
                        v-else-if="hasMore && manualMode"
                        type="button"
                        class="mx-auto block py-2 text-xs text-muted-foreground underline"
                        @click="fetch"
                    >
                        {{ t('chat.load_older') }}
                    </button>
                    <p
                        v-else-if="!hasMore && history.length > 0"
                        class="px-4 pt-6 pb-2 text-sm text-muted-foreground"
                    >
                        {{ beginning }}
                    </p>
                </template>

                <template v-for="message in history" :key="message.id">
                    <div
                        v-if="message.id === firstUnreadId"
                        class="my-1 flex items-center gap-2 px-4 text-xs font-semibold text-red-600"
                        role="separator"
                    >
                        <span class="h-px flex-1 bg-red-600/40" />
                        {{ t('chat.new_messages') }}
                    </div>
                    <MessageItem
                        :message="message"
                        :conversation="conversation"
                        :can-post="canPost"
                        :can-react="canReact"
                        :can-moderate="mayModerate(message)"
                        @reply="replyTo = $event"
                        @edited="
                            (edited) =>
                                apply((all) => replaceMessage(all, edited))
                        "
                        @deleted="onDeleted"
                        @reactions="
                            (id, reactions) =>
                                apply((all) => setReactions(all, id, reactions))
                        "
                    />
                </template>

                <p
                    v-if="history.length === 0"
                    class="px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    {{ t('chat.no_messages') }}
                </p>
            </InfiniteScroll>

            <LiveMessages :key="key" :conversation="conversation" />

            <!-- Clear of the home indicator when installed on a phone. -->
            <div
                class="sticky bottom-0 bg-background pb-[env(safe-area-inset-bottom)]"
            >
                <TypingIndicator :key="key" :conversation="conversation" />
                <MessageComposer
                    v-if="canPost"
                    :key="key"
                    :conversation="conversation"
                    :placeholder="placeholder"
                    :reply-to="replyTo"
                    :can-attach="canAttach"
                    :attachment-rules="attachmentRules"
                    @posted="scrollToNewest"
                    @cancel-reply="replyTo = null"
                />
                <p
                    v-else
                    class="border-t px-4 py-4 text-center text-sm text-muted-foreground"
                >
                    {{ composerNotice }}
                </p>
            </div>
        </div>
        <MemberList
            v-if="showMembers"
            :members="members"
            :moderation="moderation"
        />
    </div>
</template>
