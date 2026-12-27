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
};
