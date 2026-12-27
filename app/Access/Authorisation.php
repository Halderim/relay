<?php

namespace App\Access;

use App\Models\Channel;
use App\Models\ChannelOverride;
use App\Models\Member;
use App\Models\Role;
use WeakMap;

/**
 * The single place that answers "may this Member use this Permission here?", for
 * the whole Instance or one Channel (a Ban or Timeout taking some away), and "does Member A outrank Member B?". The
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
     * Resolution order: the union of the Permissions of the Member's Roles, Everyone
     * included. In a Channel, then Everyone's Channel Override, then the Channel
     * Overrides of the Member's other Roles, where an allow wins over a deny.
     */
    public function can(Member $member, Permission $permission, ?Channel $channel = null): bool
    {
        if ($member->isOwner()) {
            return true;
        }

        // A Ban takes everything; a Timeout takes what adds to conversations.
        if ($member->isBanned() || ($member->isInTimeout() && self::takenByTimeout($permission))) {
            return false;
        }

        $everyone = $this->everyone($member);
        $granted = $member->roles->contains(fn (Role $role): bool => $role->grants($permission))
            || $everyone->grants($permission);

        if ($channel === null || ! $permission->isChannelScoped()) {
            return $granted;
        }

        $overrides = $channel->overrides->keyBy('role_id');

        $own = $overrides->get($everyone->id);
        if ($own?->denies($permission)) {
            $granted = false;
        }
        if ($own?->allows($permission)) {
            $granted = true;
        }

        $others = $member->roles->map(fn (Role $role): ?ChannelOverride => $overrides->get($role->id))->filter();

        if ($others->contains(fn (ChannelOverride $override): bool => $override->allows($permission))) {
            return true;
        }

        if ($others->contains(fn (ChannelOverride $override): bool => $override->denies($permission))) {
            return false;
        }

        return $granted;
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

    public static function takenByTimeout(Permission $permission): bool
    {
        return in_array($permission, [Permission::PostMessages, Permission::AddReactions, Permission::AttachFiles], true);
    }

    private function everyone(Member $member): Role
    {
        self::$everyone ??= new WeakMap;

        return self::$everyone[$member] ??= Role::everyone();
    }
}
