<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Channel;
use App\Models\Member;
use Illuminate\Auth\Access\Response;

/**
 * Viewing and posting in Channels, answered by the authorisation interface.
 * Channel management stays Owner-only until ticket 07 puts it behind the manage
 * Channels Permission.
 */
class ChannelPolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    /**
     * Creating Channels and Categories.
     */
    public function manage(Member $member): bool
    {
        return $member->isOwner();
    }

    /**
     * A Channel the Member may not view answers as if it didn't exist, so its
     * name and existence don't leak.
     */
    public function view(Member $member, Channel $channel): Response
    {
        return $this->authorisation->can($member, Permission::ViewChannel, $channel)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function post(Member $member, Channel $channel): bool
    {
        return $this->authorisation->can($member, Permission::ViewChannel, $channel)
            && $this->authorisation->can($member, Permission::PostMessages, $channel);
    }
}
