<?php

namespace App\Policies;

use App\Access\Authorisation;
use App\Access\Permission;
use App\Models\Channel;
use App\Models\Member;
use Illuminate\Auth\Access\Response;

/**
 * Viewing, posting in and managing Channels, answered by the authorisation interface.
 */
class ChannelPolicy
{
    public function __construct(private readonly Authorisation $authorisation) {}

    /**
     * Creating Channels and managing Categories.
     */
    public function manage(Member $member): bool
    {
        return $this->authorisation->can($member, Permission::ManageChannels);
    }

    /**
     * Editing, moving, deleting and setting the Channel Overrides of one Channel,
     * which also needs to see it.
     */
    public function update(Member $member, Channel $channel): Response
    {
        $this->view($member, $channel)->authorize();

        return $this->manage($member) ? Response::allow() : Response::deny();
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

    public function react(Member $member, Channel $channel): bool
    {
        return $this->authorisation->can($member, Permission::AddReactions, $channel);
    }

    public function attach(Member $member, Channel $channel): bool
    {
        return $this->post($member, $channel)
            && $this->authorisation->can($member, Permission::AttachFiles, $channel);
    }
}
