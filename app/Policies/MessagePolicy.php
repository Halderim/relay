<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Member;
use App\Models\Message;

/**
 * What a Member may do with one Message. Seeing its Channel is checked first by
 * the routes (a Channel the Member can't see is not found).
 */
class MessagePolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    /**
     * Only the author edits, and only while they may still post in the Channel.
     */
    public function update(Member $member, Message $message): bool
    {
        return $message->member_id === $member->id
            && $this->authorisation->can($member, Permission::PostMessages, $message->channel);
    }

    /**
     * Authors may always erase what they wrote. Deleting others' Messages comes with moderation (ticket 18).
     */
    public function delete(Member $member, Message $message): bool
    {
        return $message->member_id === $member->id;
    }

    public function react(Member $member, Message $message): bool
    {
        return $member->can('react', $message->channel);
    }
}
