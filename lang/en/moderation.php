<?php

return [
    'banned' => 'This account is banned.',
    'timed_out' => ':member is in Timeout.',
    'banned_member' => ':member is banned.',
    'timeout_lifted' => 'The Timeout of :member is lifted.',
    'ban_lifted' => 'The Ban of :member is lifted.',
    'in_timeout_until' => 'You are in Timeout until :time. You can read, but not post or react.',

    'log' => 'Moderation Log',
    'log_entry' => 'Moderation Log entry',
    'time' => 'Time',
    'action' => 'Action',
    'actor' => 'By',
    'target' => 'Member',
    'reason' => 'Reason',
    'until' => 'Until',
    'deleted_member' => 'Deleted Member',

    'actions' => [
        'delete_message' => 'Deleted a Message',
        'timeout' => 'Timeout',
        'lift_timeout' => 'Lifted Timeout',
        'ban' => 'Ban',
        'lift_ban' => 'Lifted Ban',
    ],

    'status' => 'Status',
    'status_banned' => 'Banned',
    'status_timeout' => 'Timeout until :time',
    'lift_timeout' => 'Lift Timeout',
    'lift_ban' => 'Lift Ban',
    'lift_timeout_description' => ':member can post and react again right away.',
    'lift_ban_description' => ':member can log in again. Their revoked Invites stay revoked.',

    // Chat client
    'moderate' => 'Moderate',
    'timeout_member' => 'Timeout…',
    'ban_member' => 'Ban…',
    'timeout_title' => 'Put :member in Timeout',
    'timeout_description' => 'They can still read, but can\'t post or react until the Timeout ends.',
    'ban_title' => 'Ban :member',
    'ban_description' => 'Their account is locked, their Invites are revoked and they are logged out everywhere.',
    'duration' => 'Duration',
    'durations' => [
        '10m' => '10 minutes',
        '1h' => '1 hour',
        '1d' => '1 day',
        '1w' => '1 week',
        'custom' => 'Until…',
    ],
    'reason_optional' => 'Reason (optional, recorded in the Moderation Log)',
    'delete_reason_prompt' => 'Delete this Message for good? You can give a reason for the Moderation Log (optional).',
];
