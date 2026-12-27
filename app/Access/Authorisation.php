<?php

namespace App\Access;

use App\Models\Member;
use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * The single place that answers "may this Member use this Permission?" and "does
 * Member A outrank Member B?". The Owner always may and always outranks everyone.
 * Ticket 06 adds the Channel-level question with Channel Overrides.
 */
class Authorisation
{
    /**
     * Instance-wide: the union of the Permissions of the Member's Roles, Everyone included.
     */
    public function can(Member $member, Permission $permission): bool
    {
        if ($member->isOwner()) {
            return true;
        }

        return $this->roles($member)->contains(fn (Role $role): bool => $role->grants($permission));
    }

    /**
     * The rank of the Member's highest Role: 0 with only Everyone, above every Role for the Owner.
     */
    public function rank(Member $member): int
    {
        if ($member->isOwner()) {
            return PHP_INT_MAX;
        }

        return (int) $member->roles->max('rank');
    }

    public function outranks(Member $member, Member $other): bool
    {
        return $this->rank($member) > $this->rank($other);
    }

    /**
     * Whether the Member ranks above the Role, which they need to assign, remove,
     * edit, delete or move it.
     */
    public function ranksAbove(Member $member, Role $role): bool
    {
        return $this->rank($member) > $role->rank;
    }

    /**
     * @return Collection<int, Role>
     */
    private function roles(Member $member): Collection
    {
        return $member->roles->toBase()->push(Role::everyone());
    }
}
