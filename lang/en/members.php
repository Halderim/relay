<?php

return [
    'username' => 'Username',
    'username_hint' => 'Lowercase letters, digits and underscores. Others Mention you with @username.',
    'display_name' => 'Display name',
    'display_name_hint' => 'Shown next to your Messages. It does not have to be unique.',
    'profile_description' => 'Update your Username, Display Name and email address',
    'avatar' => 'Avatar',
    'avatar_hint' => 'A JPG, PNG, GIF or WebP image up to :max MB. It is cropped to a square.',
    'avatar_upload' => 'Upload avatar',
    'avatar_replace' => 'Replace avatar',
    'avatar_remove' => 'Remove avatar',
    'avatar_updated' => 'Avatar updated.',
    'avatar_removed' => 'Avatar removed.',
    'avatar_unreadable' => 'The image couldn\'t be read. Try another file.',

    'ownership' => [
        'hand_over' => 'Make Owner',
        'hand_over_description' => ':member becomes the Owner, with every Permission. You keep only your Roles, and can\'t take ownership back yourself. Confirm with your password.',
        'handed_over' => ':member is now the Owner.',
        'not_owner' => 'Only the Owner can hand over ownership.',
        'cannot_receive' => 'Only a verified Member who isn\'t banned can become the Owner.',
        'password' => 'Your password',
    ],

    'deletion' => [
        'owner_first' => 'As the Owner, hand over ownership to another Member in the Admin Panel before deleting your account.',
        'deleted' => 'Your account has been deleted.',
        'confirm_title' => 'Are you sure you want to delete your account?',
        'confirm_description' => 'Your profile, email address, avatar and attachments are erased for good. Enter your password to confirm.',
        'messages' => 'Your messages',
        'keep_messages' => 'Keep them, shown as written by :member, so conversations stay readable.',
        'deleted_member' => 'Deleted Member',
        'delete_messages' => 'Delete all of them as well.',
    ],

    'export' => [
        'title' => 'Export your data',
        'description' => 'Download your profile and every Message you wrote as a JSON file. It is prepared in the background and kept for :days days.',
        'start' => 'Prepare export',
        'again' => 'Prepare a new export',
        'pending' => 'Your export is being prepared…',
        'ready' => 'Your export is ready, available until :date.',
        'download' => 'Download',
        'failed' => 'The export failed. Try again.',
        'started' => 'Your export is being prepared. It will appear here when it is ready.',
    ],
];
