<?php

namespace App\Policies;

use App\Models\Channel;
use App\Models\Member;

/**
 * Who may do what with Channels. Owner-only management and open viewing and
 * posting are placeholders until the authorisation interface (tickets 05 and 06)
 * answers these through Roles, Permissions and Channel Overrides.
 */
class ChannelPolicy
{
    /**
     * Creating Channels and Categories (the manage Channels Permission).
     */
    public function manage(Member $member): bool
    {
        return $member->isOwner();
    }

    public function view(Member $member, Channel $channel): bool
    {
        return true;
    }

    public function post(Member $member, Channel $channel): bool
    {
        return true;
    }
}
