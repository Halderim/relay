<?php

namespace App\Members;

use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Handing ownership of the Instance to another Member. There is always exactly
 * one Owner; the former Owner keeps only their Roles.
 */
class Ownership
{
    /**
     * Who can become Owner: a verified Member who isn't Banned and isn't the Owner already.
     */
    public function canReceive(Member $member): bool
    {
        return ! $member->isOwner()
            && ! $member->isBanned()
            && $member->email_verified_at !== null;
    }

    /**
     * @throws ValidationException
     */
    public function handOver(Member $owner, Member $successor): void
    {
        if (! $owner->isOwner()) {
            throw ValidationException::withMessages(['successor' => __('members.ownership.not_owner')]);
        }

        if (! $this->canReceive($successor)) {
            throw ValidationException::withMessages(['successor' => __('members.ownership.cannot_receive')]);
        }

        DB::transaction(function () use ($owner, $successor): void {
            // is_owner is unique: the old Owner gives it up before the new one takes it.
            $owner->forceFill(['is_owner' => null])->save();
            $successor->forceFill(['is_owner' => true, 'timeout_until' => null])->save();
        });
    }
}
