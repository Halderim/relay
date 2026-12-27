import { usePage } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import type { UnreadCount } from '@/types';

/**
 * Unread Messages and Mentions per Channel, for the sidebar. Every page load
 * brings the server's counts; live events adjust them in between.
 */
const counts = reactive(new Map<number, UnreadCount>());
let watching = false;

export function useUnread() {
    const page = usePage();

    if (!watching) {
        watching = true;
        watch(
            () => page.props.sidebar?.unread,
            (unread) => {
                counts.clear();

                for (const [id, count] of Object.entries(unread ?? {})) {
                    counts.set(Number(id), { ...count });
                }
            },
            { immediate: true },
        );
    }

    function get(channelId: number): UnreadCount {
        return counts.get(channelId) ?? { unread: 0, mentions: 0 };
    }

    function add(channelId: number, kind: keyof UnreadCount): void {
        const count = get(channelId);
        counts.set(channelId, { ...count, [kind]: count[kind] + 1 });
    }

    function clear(channelId: number): void {
        counts.delete(channelId);
    }

    return { get, add, clear };
}
