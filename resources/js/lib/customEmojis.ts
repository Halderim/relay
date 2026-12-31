import type { CustomEmoji } from '@/types';

/** The standard emojis offered beside the Custom Emojis. */
export const PALETTE = [
    '👍',
    '👎',
    '😂',
    '❤️',
    '🎉',
    '😮',
    '😢',
    '🙏',
    '🔥',
    '👀',
    '✅',
    '❌',
    '🤔',
    '😅',
    '🙌',
    '💯',
];

export type EmojiMap = ReadonlyMap<string, CustomEmoji>;

export type EmojiPart = { text: string } | { emoji: CustomEmoji };

/** Code and URLs, which keep a name as text, or a name between colons. */
const CANDIDATE =
    /(`+)[^`](?:[\s\S]*?[^`])??\1(?!`)|https?:\/\/\S+|:([a-z0-9_]{2,32}):/g;

/**
 * Plain text split where it names a Custom Emoji, for places that show an
 * excerpt without the rest of the Markdown.
 */
export function splitEmojis(text: string, emojis: EmojiMap): EmojiPart[] {
    const parts: EmojiPart[] = [];
    let rest = 0;
    let match: RegExpExecArray | null;
    CANDIDATE.lastIndex = 0;

    while ((match = CANDIDATE.exec(text)) !== null) {
        const name = match[2];

        if (name === undefined) {
            continue;
        }

        const emoji = emojis.get(name);

        if (!emoji) {
            // Its closing colon may open the next name.
            CANDIDATE.lastIndex--;
            continue;
        }

        if (match.index > rest) {
            parts.push({ text: text.slice(rest, match.index) });
        }

        parts.push({ emoji });
        rest = CANDIDATE.lastIndex;
    }

    if (rest < text.length) {
        parts.push({ text: text.slice(rest) });
    }

    return parts;
}

/**
 * The beginning of a name being typed right before the cursor: a colon and at
 * least two characters, not inside a word, a time such as 12:30 or a URL.
 */
export function emojiQuery(
    text: string,
    cursor: number,
): { start: number; name: string } | null {
    const match = /(?:^|[^\p{L}\p{N}_:/]):([a-z0-9_]{2,32})$/iu.exec(
        text.slice(Math.max(0, cursor - 40), cursor),
    );

    return match
        ? {
              start: cursor - match[1].length - 1,
              name: match[1].toLowerCase(),
          }
        : null;
}

/** Those whose name contains the text, first the ones that begin with it. */
export function findEmojis(
    emojis: readonly CustomEmoji[],
    text: string,
): CustomEmoji[] {
    const wanted = text.trim().replace(/^:|:$/g, '').toLowerCase();
    const found = emojis.filter(({ name }) => name.includes(wanted));

    return [
        ...found.filter(({ name }) => name.startsWith(wanted)),
        ...found.filter(({ name }) => !name.startsWith(wanted)),
    ];
}

/** The list with new ones added, by name; one of the same name is replaced. */
export function addEmojis(
    emojis: readonly CustomEmoji[],
    added: readonly CustomEmoji[],
): CustomEmoji[] {
    const names = new Set(added.map(({ name }) => name));

    return [...emojis.filter(({ name }) => !names.has(name)), ...added].sort(
        (a, b) => (a.name < b.name ? -1 : 1),
    );
}
