type Translate = (
    key: string,
    replace?: Record<string, string | number>,
) => string;

/** How long an indicator stays without a new typing event; clients send one every few seconds. */
export const TYPING_TIMEOUT_MS = 6_000;

/** How often a typing client tells the others. */
export const TYPING_INTERVAL_MS = 3_000;

export type Typist = { name: string; until: number };

/**
 * The Members still typing at a moment, in the order they started.
 */
export function stillTyping(
    typists: Map<number, Typist>,
    now: number,
): Map<number, Typist> {
    return new Map([...typists].filter(([, typist]) => typist.until > now));
}

/**
 * "Ada is typing…", "Ada and Bob are typing…", or "Several people are typing…".
 */
export function typingText(names: string[], t: Translate): string {
    if (names.length === 0) {
        return '';
    }

    if (names.length === 1) {
        return t('chat.typing_one', { name: names[0] });
    }

    if (names.length === 2) {
        return t('chat.typing_two', { first: names[0], second: names[1] });
    }

    return t('chat.typing_many');
}
