<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\JoinRequest;
use App\Models\Member;

/**
 * Join Requests are decided by Administrators, the Members with access to the Admin Panel.
 */
class JoinRequestPolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    public function viewAny(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::AccessAdminPanel);
    }

    public function decide(Member $member, JoinRequest $joinRequest): bool
    {
        return $this->viewAny($member) && $joinRequest->isPending();
    }

    public function delete(Member $member, JoinRequest $joinRequest): bool
    {
        return $this->viewAny($member);
    }
}
