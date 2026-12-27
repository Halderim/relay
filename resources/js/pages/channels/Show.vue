<script setup lang="ts">
import { Head, InfiniteScroll, Link, router, usePage } from '@inertiajs/vue3';
import ChannelController from '@/actions/App/Http/Controllers/Chat/ChannelController';
import { Hash, Settings, Users } from '@lucide/vue';
import { computed, nextTick, ref } from 'vue';
import LiveMessages from '@/components/chat/LiveMessages.vue';
import MemberList from '@/components/chat/MemberList.vue';
import MessageComposer from '@/components/chat/MessageComposer.vue';
import TypingIndicator from '@/components/chat/TypingIndicator.vue';
import MessageItem from '@/components/chat/MessageItem.vue';
import { useTranslations } from '@/composables/useTranslations';
import {
    removeMessage,
    replaceMessage,
    setReactions,
} from '@/lib/messageUpdates';
import type { AttachmentRules, Channel, Message } from '@/types';

const props = defineProps<{
    channel: Channel;
    canPost: boolean;
    canManage: boolean;
    canReact: boolean;
    canAttach: boolean;
    members: {
        id: number;
        username: string;
        display_name: string;
        avatar?: string | null;
    }[];
    attachmentRules: AttachmentRules;
    /** The last Message read before opening the Channel; 0 without a read marker. */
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

// Remembered across Channels and visits.
const showMembers = ref(localStorage.getItem('chat.showMembers') !== '0');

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

const { t } = useTranslations();

// The server sends history newest first and appends older pages; shown oldest first.
const history = computed(() => {
    const seen = new Set<number>();

    return props.messages.data
        .filter((message) => !seen.has(message.id) && seen.add(message.id))
        .reverse();
});

async function scrollToNewest(): Promise<void> {
    await nextTick();
    window.scrollTo({ top: document.documentElement.scrollHeight });
}
</script>

<template>
    <Head :title="`#${channel.name}`" />

    <div class="flex flex-1">
        <div class="flex min-w-0 flex-1 flex-col">
            <header
                class="flex items-center gap-2 border-b px-4 py-3 text-sm"
                :title="channel.description ?? undefined"
            >
                <Hash class="size-4 text-muted-foreground" />
                <h1 class="font-semibold">{{ channel.name }}</h1>
                <p
                    v-if="channel.description"
                    class="truncate border-l pl-2 text-muted-foreground"
                >
                    {{ channel.description }}
                </p>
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
                <Link
                    v-if="canManage"
                    :href="ChannelController.settings(channel.id)"
                    class="text-muted-foreground hover:text-foreground"
                    :title="t('chat.channel_settings')"
                >
                    <Settings class="size-4" />
                    <span class="sr-only">{{
                        t('chat.channel_settings')
                    }}</span>
                </Link>
            </header>

            <InfiniteScroll
                :key="channel.id"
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
                        {{ t('chat.beginning', { channel: channel.name }) }}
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
                        :channel-id="channel.id"
                        :can-post="canPost"
                        :can-react="canReact"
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

            <LiveMessages :key="channel.id" :channel-id="channel.id" />

            <div class="sticky bottom-0 bg-background">
                <TypingIndicator :key="channel.id" :channel-id="channel.id" />
                <MessageComposer
                    v-if="canPost"
                    :key="channel.id"
                    :channel="channel"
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
                    {{ t('chat.cannot_post') }}
                </p>
            </div>
        </div>
        <MemberList v-if="showMembers" :members="members" />
    </div>
</template>
