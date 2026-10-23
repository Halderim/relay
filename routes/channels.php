<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.Member.{id}', function ($member, $id) {
    return (int) $member->id === (int) $id;
});
