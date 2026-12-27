<?php

namespace App\Access;

/**
 * A single capability granted through Roles.
 */
enum Permission: string
{
    case ViewChannel = 'view_channel';
    case PostMessages = 'post_messages';
    case AddReactions = 'add_reactions';
    case AttachFiles = 'attach_files';
    case MentionRoles = 'mention_roles';
    case ManageChannels = 'manage_channels';
    case DeleteOthersMessages = 'delete_others_messages';
    case TimeoutMembers = 'timeout_members';
    case BanMembers = 'ban_members';
    case ManageRoles = 'manage_roles';
    case CreateInvites = 'create_invites';
    case StartDirectConversations = 'start_direct_conversations';
    case AccessAdminPanel = 'access_admin_panel';

    /**
     * Whether a Channel Override can allow or deny it. The others only make sense
     * for the whole Instance.
     */
    public function isChannelScoped(): bool
    {
        return match ($this) {
            self::ViewChannel,
            self::PostMessages,
            self::AddReactions,
            self::AttachFiles,
            self::MentionRoles,
            self::DeleteOthersMessages => true,
            default => false,
        };
    }

    /**
     * @return list<self>
     */
    public static function channelScoped(): array
    {
        return array_values(array_filter(self::cases(), fn (self $permission): bool => $permission->isChannelScoped()));
    }

    public function label(): string
    {
        return __('access.permissions.'.$this->value);
    }

    /**
     * Every Permission's label, keyed by value, in declaration order.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $permission) {
            $options[$permission->value] = $permission->label();
        }

        return $options;
    }
}
