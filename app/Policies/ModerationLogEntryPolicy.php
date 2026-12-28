<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Member;
use App\Models\ModerationLogEntry;

/**
 * The Moderation Log is for those who moderate; nobody changes it.
 */
class ModerationLogEntryPolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    public function viewAny(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::AccessAdminPanel)
            && ($this->authorisation->can($member, Permission::DeleteOthersMessages)
                || $this->authorisation->can($member, Permission::TimeoutMembers)
                || $this->authorisation->can($member, Permission::BanMembers));
    }

    public function view(Member $member, ModerationLogEntry $entry): bool
    {
        return $this->viewAny($member);
    }
}
