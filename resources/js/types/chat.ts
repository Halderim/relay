export type SidebarChannel = {
    id: number;
    name: string;
};

export type SidebarCategory = {
    id: number;
    name: string;
    channels: SidebarChannel[];
};

export type SidebarDirectConversation = {
    id: number;
    /** The other participants' names. */
    title: string;
    /** Everyone but oneself. */
    participants: {
        id: number;
        display_name: string;
        avatar?: string | null;
    }[];
};

export type UnreadCount = { unread: number; mentions: number };

export type Sidebar = {
    categories: SidebarCategory[];
    /** Keyed by Channel id; only Channels with something unread. */
    unread: Record<string, UnreadCount>;
    /** Newest activity first. */
    directConversations: SidebarDirectConversation[];
    /** Keyed by Direct Conversation id; only those with something unread. */
    directUnread: Record<string, UnreadCount>;
    canStartDirect: boolean;
    /** Oneself included. */
    directMaxParticipants: number;
    /** Members the reader Blocked. */
    blockedIds: number[];
    /** One's own Username, Role ids and Role Mention names, Everyone included. */
    mentionables: { username: string; roleIds: number[]; roleNames: string[] };
    canManageChannels: boolean;
    canCreateInvites: boolean;
};

/** What the reader may moderate on a Conversation page. */
export type ModerationRights = {
    /** The reader's rank; only Members ranked below can be moderated. */
    rank: number;
    canDeleteOthers: boolean;
    canTimeout: boolean;
    canBan: boolean;
};

/** A Member in a Conversation's member list. */
export type ListedMember = {
    id: number;
    username: string;
    display_name: string;
    avatar?: string | null;
    rank: number;
};

export type Channel = {
    id: number;
    name: string;
    description: string | null;
};

export type MessageAuthor = {
    id: number;
    username: string;
    display_name: string;
    /** The current avatar's URL; null without one. */
    avatar?: string | null;
};

export type Message = {
    id: number;
    body: string;
    /** Null for the Deleted Member. */
    author: MessageAuthor | null;
    created_at: string;
    edited_at: string | null;
    /** True for a Reply, also when the original has since been deleted. */
    is_reply: boolean;
    /** The answered Message, shortened; null when it isn't a Reply or was deleted. */
    reply_to: {
        id: number;
        author: MessageAuthor | null;
        excerpt: string;
    } | null;
    reactions: ReactionGroup[];
    mentions: { member_ids: number[]; role_ids: number[] };
    attachments: Attachment[];
};

/** A file of a Message. Its URLs are signed and stop working at expires_at. */
export type Attachment = {
    id: number;
    name: string;
    size: number;
    /** An image the browser may show inline; width and height are then known. */
    is_image: boolean;
    width: number | null;
    height: number | null;
    url: string;
    /** Null until the queue has made one, and for images that don't need one. */
    thumbnail_url: string | null;
    expires_at: string;
};

/** What uploads are checked against, from the Settings. */
export type AttachmentRules = {
    /** Bytes per file. */
    maxSize: number;
    maxFiles: number;
    /** Bytes for all files of one Message together: what the server accepts in one request. */
    maxTotal: number;
    /** Allowed file extensions, lowercase. */
    types: string[];
};

/** One emoji on a Message, a Custom Emoji as :name:, with the Members who chose it, in order of first use. */
export type ReactionGroup = {
    emoji: string;
    member_ids: number[];
};

/** An image Members use as :name: in Messages and Reactions. */
export type CustomEmoji = {
    name: string;
    url: string;
    /** Without motion; the same as url for one that isn't animated. */
    still_url: string;
    width: number;
    height: number;
};
