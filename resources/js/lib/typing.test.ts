import { describe, expect, it } from 'vitest';
import { stillTyping, typingText } from './typing';

const t = (key: string, replace: Record<string, string | number> = {}) =>
    `${key} ${JSON.stringify(replace)}`;

describe('stillTyping', () => {
    it('drops typists whose indicator expired', () => {
        const typists = new Map([
            [1, { name: 'Ada', until: 1_000 }],
            [2, { name: 'Bob', until: 3_000 }],
        ]);

        expect([...stillTyping(typists, 2_000).keys()]).toEqual([2]);
    });
});

describe('typingText', () => {
    it('names one or two typists and counts more', () => {
        expect(typingText([], t)).toBe('');
        expect(typingText(['Ada'], t)).toBe('chat.typing_one {"name":"Ada"}');
        expect(typingText(['Ada', 'Bob'], t)).toBe(
            'chat.typing_two {"first":"Ada","second":"Bob"}',
        );
        expect(typingText(['Ada', 'Bob', 'Cy'], t)).toBe('chat.typing_many {}');
    });
});
