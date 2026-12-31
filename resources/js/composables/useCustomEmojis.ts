import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { EmojiMap } from '@/lib/customEmojis';
import type { CustomEmoji } from '@/types';

const none: CustomEmoji[] = [];
/** One map per list, shared by every Message on the page. */
const maps = new WeakMap<readonly CustomEmoji[], EmojiMap>();

function byName(list: readonly CustomEmoji[]): EmojiMap {
    let map = maps.get(list);

    if (!map) {
        map = new Map(list.map((emoji) => [emoji.name, emoji]));
        maps.set(list, map);
    }

    return map;
}

/**
 * The Instance's Custom Emojis, sorted by name. PresenceTracker keeps the list
 * current while the page is open.
 */
export function useCustomEmojis() {
    const page = usePage();
    const list = computed(() => page.props.customEmojis ?? none);
    const emojis = computed(() => byName(list.value));

    return { list, emojis };
}
