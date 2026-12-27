export type HighlightPart = { text: string; match: boolean };

/**
 * Split text into parts that match one of the query's words and parts that
 * don't, case-insensitively, so matches can be marked without rendering HTML.
 */
export function highlight(text: string, query: string): HighlightPart[] {
    const words = query
        .split(/\s+/u)
        .map((word) => word.replace(/[+\-<>()~*"@]/gu, ''))
        .filter((word) => word.length > 0)
        .map((word) => word.replace(/[.*+?^${}()|[\]\\]/gu, '\\$&'));

    if (words.length === 0) {
        return [{ text, match: false }];
    }

    const alternatives = words.join('|');
    const splitter = new RegExp(`(${alternatives})`, 'giu');
    const isMatch = new RegExp(`^(?:${alternatives})$`, 'iu');

    return text
        .split(splitter)
        .filter((part) => part !== '')
        .map((part) => ({ text: part, match: isMatch.test(part) }));
}
