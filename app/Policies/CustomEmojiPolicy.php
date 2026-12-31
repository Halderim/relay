<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\CustomEmoji;
use App\Models\Member;

/**
 * Every Administrator manages the Custom Emojis. None can be changed (ADR 0005).
 */
class CustomEmojiPolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    public function viewAny(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::AccessAdminPanel);
    }

    public function create(Member $member): bool
    {
        return $this->viewAny($member);
    }

    public function update(Member $member, CustomEmoji $emoji): bool
    {
        return false;
    }

    public function delete(Member $member, CustomEmoji $emoji): bool
    {
        return $this->viewAny($member);
    }
}
