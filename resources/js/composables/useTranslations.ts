import { usePage } from '@inertiajs/vue3';

export type Translations = { [key: string]: string | Translations };

export type Replacements = Record<string, string | number>;

export type UseTranslationsReturn = {
    t: (key: string, replacements?: Replacements) => string;
};

/**
 * Look up "group.key" in the shared translations (lang/{locale}/group.php) and
 * fill in Laravel-style ":placeholder" replacements. Unknown keys come back
 * unchanged, the same as Laravel's __().
 */
export function translate(
    translations: Translations | undefined,
    key: string,
    replacements: Replacements = {},
): string {
    let value: string | Translations | undefined = translations;

    for (const segment of key.split('.')) {
        if (value === undefined || typeof value === 'string') {
            value = undefined;
            break;
        }

        value = value[segment];
    }

    if (typeof value !== 'string') {
        return key;
    }

    return Object.entries(replacements).reduce(
        (line, [name, replacement]) =>
            line.replaceAll(`:${name}`, String(replacement)),
        value,
    );
}

export function useTranslations(): UseTranslationsReturn {
    const page = usePage();

    return {
        t: (key, replacements) =>
            translate(page.props.translations, key, replacements),
    };
}
