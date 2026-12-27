<?php

namespace App\Policies;

use App\Models\Member;
use App\Models\Message;
use App\Moderation\Moderation;

/**
 * What a Member may do with one Message. Seeing its Channel or Direct
 * Conversation is checked first by the routes (one the Member can't see is not found).
 */
class MessagePolicy
{
    /**
     * Only the author edits, and only while they may still post where it is.
     */
    public function update(Member $member, Message $message): bool
    {
        return $message->member_id === $member->id
            && $member->can('post', $message->conversation());
    }

    public function __construct(private readonly Moderation $moderation) {}

    /**
     * Authors may always erase what they wrote; moderators others' Messages, by rank.
     */
    public function delete(Member $member, Message $message): bool
    {
        return $message->member_id === $member->id
            || $this->moderation->mayDeleteMessage($member, $message);
    }

    public function react(Member $member, Message $message): bool
    {
        return $member->can('react', $message->conversation());
    }
}
