<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\DirectConversation;
use App\Models\Member;
use Illuminate\Auth\Access\Response;

/**
 * Direct Conversations belong to their participants: to anyone else they don't
 * exist. The Message Permissions apply Instance-wide, since there are no Channel
 * Overrides here.
 */
class DirectConversationPolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    /**
     * Starting one needs the Permission, which Everyone holds by default.
     */
    public function create(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::StartDirectConversations);
    }

    public function view(Member $member, DirectConversation $conversation): Response
    {
        return $conversation->hasParticipant($member) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Posting, and with it editing (MessagePolicy::update), ends once the
     * conversation is an archive.
     */
    public function post(Member $member, DirectConversation $conversation): bool
    {
        return $conversation->hasParticipant($member)
            && ! $conversation->isArchived()
            && $this->authorisation->can($member, Permission::PostMessages);
    }

    public function react(Member $member, DirectConversation $conversation): bool
    {
        return $conversation->hasParticipant($member)
            && ! $conversation->isArchived()
            && $this->authorisation->can($member, Permission::AddReactions);
    }

    public function attach(Member $member, DirectConversation $conversation): bool
    {
        return $this->post($member, $conversation)
            && $this->authorisation->can($member, Permission::AttachFiles);
    }

    /**
     * Any participant may add others; there is no owner. Adding Members starts a
     * conversation with them, so it takes the same Permission, and an archive
     * can't be revived. The limit is checked when adding.
     */
    public function addParticipants(Member $member, DirectConversation $conversation): bool
    {
        return $conversation->hasParticipant($member)
            && ! $conversation->isArchived()
            && $this->authorisation->can($member, Permission::StartDirectConversations);
    }

    public function leave(Member $member, DirectConversation $conversation): bool
    {
        return $conversation->hasParticipant($member);
    }
}
