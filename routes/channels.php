<?php

use App\Models\Channel;
use App\Models\Member;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.Member.{id}', function (Member $member, $id) {
    return (int) $member->id === (int) $id;
});

// The live Messages of one Channel, for the Members who may view it (ChannelPolicy::view).
Broadcast::channel('channels.{channel}', function (Member $member, Channel $channel) {
    return $member->can('view', $channel);
});

// Who is online, Instance-wide. What each Member shares with the others; idle
// is whispered by the clients themselves, with the user id Reverb vouches for.
Broadcast::channel('instance', function (Member $member) {
    if (! $member->hasVerifiedEmail()) {
        return false;
    }

    return ['id' => $member->id, 'username' => $member->username, 'display_name' => $member->display_name];
});

// Each Member's own channel: unread updates, Mentions and read markers from their other tabs.
Broadcast::channel('members.{id}', function (Member $member, $id) {
    return (int) $member->id === (int) $id;
});
