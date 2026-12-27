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

// Each Member's own channel: unread updates, Mentions and read markers from their other tabs.
Broadcast::channel('members.{id}', function (Member $member, $id) {
    return (int) $member->id === (int) $id;
});
