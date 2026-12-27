<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Member;

/**
 * Member management in the Admin Panel.
 */
class MemberPolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    public function viewAny(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::ManageRoles);
    }

    /**
     * Changing a Member's Roles needs a rank above theirs, so nobody can change
     * the Roles of a superior, an equal or themselves.
     */
    public function update(Member $member, Member $target): bool
    {
        return $this->authorisation->can($member, Permission::ManageRoles)
            && $this->authorisation->outranks($member, $target);
    }
}
