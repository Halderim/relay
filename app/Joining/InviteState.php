<?php

namespace App\Joining;

/**
 * Whether an Invite can still be used, and if not, why not.
 */
enum InviteState: string
{
    case Usable = 'usable';
    case Revoked = 'revoked';
    case Expired = 'expired';
    case UsedUp = 'used_up';

    public function message(): string
    {
        return __('joining.invite_states.'.$this->value);
    }
}
