<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Invite;
use App\Models\Member;

class InvitePolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    public function create(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::CreateInvites);
    }

    /**
     * Members revoke the Invites they created, even after losing the Permission to
     * create more, so they can always stop a leaked link.
     */
    public function revoke(Member $member, Invite $invite): bool
    {
        return $invite->creator_id === $member->id;
    }
}
