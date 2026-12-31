import type { Directive } from 'vue';
import type { Translations } from '@/composables/useTranslations';
import type { Auth } from '@/types/auth';
import type { CustomEmoji, Sidebar } from '@/types/chat';

export type Branding = {
    /** A versioned URL of the uploaded logo, or null for the built-in mark. */
    logoUrl: string | null;
    /** A #rrggbb colour, or null for the built-in theme. */
    accentColor: string | null;
};

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            translations: Translations;
            /** The resolved language: the Member's own, else the Instance default (en or de). */
            locale: string;
            branding: Branding;
            /** Null for guests. */
            reverb: { key: string } | null;
            /** Null for guests. */
            presence: { idleAfterMinutes: number } | null;
            /** Null for guests. */
            sidebar: Sidebar | null;
            /** By name; null for guests. */
            customEmojis: CustomEmoji[] | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
