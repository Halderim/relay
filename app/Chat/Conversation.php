<?php

namespace App\Chat;

use App\Models\Member;
use App\Models\Message;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Where Messages are posted: a Channel or a Direct Conversation. Message
 * features (posting, editing, Replies, Reactions, Mentions, Attachments, unread
 * state, live delivery, typing) work through this, so they behave the same in both.
 *
 * Authorisation goes through the Gate with the concrete model (ChannelPolicy,
 * DirectConversationPolicy): view, post, react, attach.
 */
interface Conversation
{
    /**
     * @return HasMany<Message, covariant \Illuminate\Database\Eloquent\Model>
     */
    public function messages(): HasMany;

    /**
     * The private broadcast channel, without the "private-" prefix.
     */
    public function broadcastName(): string;

    /**
     * The column of `messages` and `read_markers` that points at this kind of Conversation.
     */
    public function foreignKeyColumn(): string;

    /**
     * How clients tell Conversations apart: "channel" or "direct", and the id.
     *
     * @return array{type: 'channel'|'direct', id: int}
     */
    public function reference(): array;

    /**
     * Its page, or the page scrolled to one Message.
     */
    public function url(?int $focusMessageId = null): string;

    /**
     * Its name as the Member sees it: "#general", or the other participants' names.
     */
    public function titleFor(Member $viewer): string;
}
