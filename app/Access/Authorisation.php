<?php

namespace App\Access;

use App\Models\Channel;
use App\Models\Member;
use App\Models\Role;
use Illuminate\Support\Collection;
use WeakMap;

/**
 * The single place that answers "may this Member use this Permission here?", for
 * the whole Instance or one Channel, and "does Member A outrank Member B?". The
 * Owner always may and always outranks everyone. The Vue client's controllers
 * and policies and the Admin Panel all ask through here (ADR 0002).
 */
class Authorisation
{
    /**
     * Everyone, looked up once per Member object, so a sidebar full of Channels
     * doesn't query it per Channel. A Member object lives for one request.
     *
     * @var WeakMap<Member, Role>|null
     */
    private static ?WeakMap $everyone = null;

    /**
     * The union of the Permissions of the Member's Roles, Everyone included. In a
     * Channel, its Channel Overrides will apply on top of that (ticket 07); until
     * then a Channel grants exactly what the Instance-wide Roles grant.
     */
    public function can(Member $member, Permission $permission, ?Channel $channel = null): bool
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
        self::$everyone ??= new WeakMap;
        self::$everyone[$member] ??= Role::everyone();

        return $member->roles->toBase()->push(self::$everyone[$member]);
    }
}
