import { usePage } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import { conversationKey } from '@/lib/conversation';
import type { ConversationRef } from '@/lib/conversation';
import type { UnreadCount } from '@/types';

/**
 * Unread Messages and Mentions per Channel and Direct Conversation, for the
 * sidebar. Every page load brings the server's counts; live events adjust
 * them in between.
 */
const counts = reactive(new Map<string, UnreadCount>());
let watching = false;

export function useUnread() {
    const page = usePage();

    if (!watching) {
        watching = true;
        watch(
            () => [
                page.props.sidebar?.unread,
                page.props.sidebar?.directUnread,
            ],
            ([channels, direct]) => {
                counts.clear();

                for (const [id, count] of Object.entries(channels ?? {})) {
                    counts.set(
                        conversationKey({ type: 'channel', id: Number(id) }),
                        { ...count },
                    );
                }

                for (const [id, count] of Object.entries(direct ?? {})) {
                    counts.set(
                        conversationKey({ type: 'direct', id: Number(id) }),
                        { ...count },
                    );
                }
            },
            { immediate: true },
        );
    }

    function get(ref: ConversationRef): UnreadCount {
        return counts.get(conversationKey(ref)) ?? { unread: 0, mentions: 0 };
    }

    function add(ref: ConversationRef, kind: keyof UnreadCount): void {
        const count = get(ref);
        counts.set(conversationKey(ref), { ...count, [kind]: count[kind] + 1 });
    }

    function clear(ref: ConversationRef): void {
        counts.delete(conversationKey(ref));
    }

    return { get, add, clear };
}
