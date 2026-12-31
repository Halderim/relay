import { useEventListener } from '@vueuse/core';
import { computed, ref } from 'vue';
import type { Ref } from 'vue';
import { useCustomEmojis } from '@/composables/useCustomEmojis';
import { emojiQuery, findEmojis } from '@/lib/customEmojis';
import type { CustomEmoji } from '@/types';

const MAX_SUGGESTIONS = 8;

/**
 * Putting emojis into a textarea: inserting one from the picker, and suggesting
 * Custom Emojis while a name is typed (EmojiSuggestions.vue shows them).
 */
export function useEmojiInput(textarea: Ref<HTMLTextAreaElement | null>) {
    const { list } = useCustomEmojis();
    const query = ref<{ start: number; name: string } | null>(null);
    /** Where the suggestions were closed with Escape; typing on there keeps them closed. */
    const dismissed = ref<number | null>(null);
    const active = ref(0);

    const suggestions = computed(() =>
        query.value === null || query.value.start === dismissed.value
            ? []
            : findEmojis(list.value, query.value.name).slice(
                  0,
                  MAX_SUGGESTIONS,
              ),
    );

    function update(): void {
        const field = textarea.value;
        const next =
            field && field.selectionStart === field.selectionEnd
                ? emojiQuery(field.value, field.selectionStart)
                : null;

        if (next?.name !== query.value?.name) {
            active.value = 0;
        }

        if (next?.start !== dismissed.value) {
            dismissed.value = null;
        }

        query.value = next;
    }

    useEventListener(textarea, ['input', 'click', 'keyup'], update);
    useEventListener(textarea, 'blur', () => (query.value = null));

    function replace(start: number, end: number, text: string): void {
        const field = textarea.value;

        if (
            !field ||
            (field.maxLength >= 0 &&
                field.value.length - (end - start) + text.length >
                    field.maxLength)
        ) {
            return;
        }

        field.focus();
        field.setRangeText(text, start, end, 'end');
        // Tells v-model, like typing does.
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function insert(text: string): void {
        const field = textarea.value;

        if (field) {
            replace(field.selectionStart, field.selectionEnd, text);
        }
    }

    function choose(emoji: CustomEmoji): void {
        const field = textarea.value;

        if (!field || query.value === null) {
            return;
        }

        const end = field.selectionEnd;
        const space = /^\s/.test(field.value.slice(end)) ? '' : ' ';
        replace(query.value.start, end, `:${emoji.name}:${space}`);
        query.value = null;
    }

    /** Whether the key was for the suggestions and must do nothing else. */
    function onKeydown(event: KeyboardEvent): boolean {
        const count = suggestions.value.length;

        if (count === 0 || event.isComposing || event.shiftKey) {
            return false;
        }

        if (event.key === 'ArrowDown') {
            active.value = (active.value + 1) % count;
        } else if (event.key === 'ArrowUp') {
            active.value = (active.value + count - 1) % count;
        } else if (event.key === 'Enter' || event.key === 'Tab') {
            choose(suggestions.value[Math.min(active.value, count - 1)]);
        } else if (event.key === 'Escape') {
            dismissed.value = query.value?.start ?? null;
        } else {
            return false;
        }

        event.preventDefault();
        event.stopPropagation();

        return true;
    }

    return { suggestions, active, onKeydown, choose, insert };
}
