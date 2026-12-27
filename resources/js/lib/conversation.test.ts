import { describe, expect, it } from 'vitest';
import {
    broadcastName,
    conversationKey,
    conversationRoutes,
} from '@/lib/conversation';

describe('conversation', () => {
    it('names the broadcast channel of each kind', () => {
        expect(broadcastName({ type: 'channel', id: 3 })).toBe('channels.3');
        expect(broadcastName({ type: 'direct', id: 3 })).toBe('direct.3');
    });

    it('keeps a Channel and a Direct Conversation with the same id apart', () => {
        expect(conversationKey({ type: 'channel', id: 3 })).not.toBe(
            conversationKey({ type: 'direct', id: 3 }),
        );
    });

    it('routes Messages to the matching endpoints', () => {
        const channel = conversationRoutes({ type: 'channel', id: 3 });
        const direct = conversationRoutes({ type: 'direct', id: 7 });

        expect(channel.storeMessage().url).toBe('/channels/3/messages');
        expect(direct.storeMessage().url).toBe('/direct/7/messages');
        expect(direct.updateMessage(9).url).toBe('/direct/7/messages/9');
        expect(direct.addReaction(9).url).toBe(
            '/direct/7/messages/9/reactions',
        );
        expect(direct.attachments(9).url).toBe(
            '/direct/7/messages/9/attachments',
        );
        expect(direct.typing().url).toBe('/direct/7/typing');
        expect(direct.read().url).toBe('/direct/7/read');
        expect(direct.show().url).toBe('/direct/7');
    });
});
