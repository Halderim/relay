<?php

namespace App\Joining;

/**
 * How someone becomes a Member. Invites work under every Join Policy.
 */
enum JoinPolicy: string
{
    // Registration with email verification; needs an SMTP setup that passed a test send.
    case Open = 'open';
    case InviteOnly = 'invite_only';
    case Approval = 'approval';

    public function label(): string
    {
        return __('joining.policies.'.$this->value);
    }
}
