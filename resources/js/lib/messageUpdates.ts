import type { Message, ReactionGroup } from '@/types';

/*
 * Pure updates of a Channel's loaded history, used both for the acting Member's
 * own responses and for broadcasts from others. Each is idempotent, since a
 * Member gets both for their own changes.
 */

export function replaceMessage(
    messages: Message[],
    updated: Message,
): Message[] {
    return messages.map((message) => {
        if (message.id === updated.id) {
            return updated;
        }

        // Replies show an excerpt of the edited Message.
        if (message.reply_to?.id === updated.id) {
            return {
                ...message,
                reply_to: {
                    ...message.reply_to,
                    excerpt: excerpt(updated.body),
                },
            };
        }

        return message;
    });
}

export function removeMessage(messages: Message[], id: number): Message[] {
    return messages
        .filter((message) => message.id !== id)
        .map((message) =>
            message.reply_to?.id === id
                ? { ...message, reply_to: null }
                : message,
        );
}

export function setReactions(
    messages: Message[],
    messageId: number,
    reactions: ReactionGroup[],
): Message[] {
    return messages.map((message) =>
        message.id === messageId ? { ...message, reactions } : message,
    );
}

export function addReaction(
    reactions: ReactionGroup[],
    emoji: string,
    memberId: number,
): ReactionGroup[] {
    const group = reactions.find((reaction) => reaction.emoji === emoji);

    if (!group) {
        return [...reactions, { emoji, member_ids: [memberId] }];
    }

    if (group.member_ids.includes(memberId)) {
        return reactions;
    }

    return reactions.map((reaction) =>
        reaction === group
            ? { emoji, member_ids: [...reaction.member_ids, memberId] }
            : reaction,
    );
}

export function removeReaction(
    reactions: ReactionGroup[],
    emoji: string,
    memberId: number,
): ReactionGroup[] {
    return reactions
        .map((reaction) =>
            reaction.emoji === emoji
                ? {
                      emoji,
                      member_ids: reaction.member_ids.filter(
                          (id) => id !== memberId,
                      ),
                  }
                : reaction,
        )
        .filter((reaction) => reaction.member_ids.length > 0);
}

export function updateReactions(
    messages: Message[],
    messageId: number,
    update: (reactions: ReactionGroup[]) => ReactionGroup[],
): Message[] {
    return messages.map((message) =>
        message.id === messageId
            ? { ...message, reactions: update(message.reactions) }
            : message,
    );
}

/** Without the Reactions of a deleted Custom Emoji, given as :name:. */
export function dropReactions(messages: Message[], emoji: string): Message[] {
    return messages.map((message) =>
        message.reactions.some((group) => group.emoji === emoji)
            ? {
                  ...message,
                  reactions: message.reactions.filter(
                      (group) => group.emoji !== emoji,
                  ),
              }
            : message,
    );
}

/** The same shortening as the server's Reply excerpt (200 characters). */
export function excerpt(body: string): string {
    const characters = Array.from(body);

    return characters.length > 200
        ? `${characters.slice(0, 200).join('')}...`
        : body;
}
