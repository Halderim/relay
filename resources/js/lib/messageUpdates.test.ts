import { describe, expect, it } from 'vitest';
import {
    addReaction,
    dropReactions,
    excerpt,
    removeMessage,
    removeReaction,
    replaceMessage,
    setReactions,
} from '@/lib/messageUpdates';
import type { Message } from '@/types';

function message(id: number, overrides: Partial<Message> = {}): Message {
    return {
        id,
        body: `Message ${id}`,
        author: { id: 1, username: 'ada', display_name: 'Ada' },
        created_at: '2026-12-27T12:00:00+00:00',
        edited_at: null,
        is_reply: false,
        reply_to: null,
        reactions: [],
        mentions: { member_ids: [], role_ids: [] },
        attachments: [],
        ...overrides,
    };
}

describe('replaceMessage', () => {
    it('replaces the Message and refreshes the excerpt in its Replies', () => {
        const reply = message(2, {
            is_reply: true,
            reply_to: { id: 1, author: null, excerpt: 'Message 1' },
        });
        const edited = message(1, {
            body: 'Fixed',
            edited_at: '2026-12-27T12:05:00+00:00',
        });

        const result = replaceMessage([reply, message(1)], edited);

        expect(result[1]).toEqual(edited);
        expect(result[0].reply_to?.excerpt).toBe('Fixed');
    });
});

describe('removeMessage', () => {
    it('drops the Message and marks Replies to it as answering a deleted one', () => {
        const reply = message(2, {
            is_reply: true,
            reply_to: { id: 1, author: null, excerpt: 'Message 1' },
        });

        const result = removeMessage([reply, message(1)], 1);

        expect(result).toHaveLength(1);
        expect(result[0].reply_to).toBeNull();
        expect(result[0].is_reply).toBe(true);
    });

    it('is idempotent', () => {
        const messages = [message(1)];

        expect(removeMessage(removeMessage(messages, 1), 1)).toEqual([]);
    });
});

describe('Reactions', () => {
    it('adds a new emoji at the end and a Member to an existing one, once', () => {
        let reactions = addReaction([], '👍', 1);
        reactions = addReaction(reactions, '🎉', 2);
        reactions = addReaction(reactions, '👍', 3);
        reactions = addReaction(reactions, '👍', 3);

        expect(reactions).toEqual([
            { emoji: '👍', member_ids: [1, 3] },
            { emoji: '🎉', member_ids: [2] },
        ]);
    });

    it('removes a Member and drops an emoji nobody chose any more', () => {
        const reactions = [
            { emoji: '👍', member_ids: [1, 3] },
            { emoji: '🎉', member_ids: [2] },
        ];

        expect(
            removeReaction(removeReaction(reactions, '🎉', 2), '👍', 1),
        ).toEqual([{ emoji: '👍', member_ids: [3] }]);
    });

    it('sets the grouped Reactions of one Message', () => {
        const result = setReactions([message(1), message(2)], 2, [
            { emoji: '👍', member_ids: [5] },
        ]);

        expect(result[0].reactions).toEqual([]);
        expect(result[1].reactions).toEqual([{ emoji: '👍', member_ids: [5] }]);
    });

    it('drops those of a deleted Custom Emoji from every Message', () => {
        const wave = { emoji: ':wave:', member_ids: [1] };
        const thumb = { emoji: '👍', member_ids: [1] };
        const result = dropReactions(
            [
                message(1, { reactions: [wave, thumb] }),
                message(2, { reactions: [wave] }),
                message(3, { reactions: [thumb] }),
            ],
            ':wave:',
        );

        expect(result.map(({ reactions }) => reactions)).toEqual([
            [thumb],
            [],
            [thumb],
        ]);
    });
});

describe('excerpt', () => {
    it('shortens long bodies by characters, not code units', () => {
        expect(excerpt('😀'.repeat(201))).toBe(`${'😀'.repeat(200)}...`);
        expect(excerpt('short')).toBe('short');
    });
});
