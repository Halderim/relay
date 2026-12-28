export type Member = {
    id: number;
    username: string;
    display_name: string;
    /** Null follows the Instance default language. */
    locale: string | null;
    email: string;
    /** The current avatar's URL; null without one. */
    avatar?: string | null;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    /** Set while in Timeout, and after it ended until lifted. */
    timeout_until?: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    member: Member;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
