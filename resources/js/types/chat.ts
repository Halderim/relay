export type SidebarChannel = {
    id: number;
    name: string;
};

export type SidebarCategory = {
    id: number;
    name: string;
    channels: SidebarChannel[];
};

export type Sidebar = {
    categories: SidebarCategory[];
    canManageChannels: boolean;
    canCreateInvites: boolean;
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
};

/** One emoji on a Message, with the Members who chose it, in order of first use. */
export type ReactionGroup = {
    emoji: string;
    member_ids: number[];
};
