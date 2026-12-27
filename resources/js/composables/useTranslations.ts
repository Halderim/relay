import { usePage } from '@inertiajs/vue3';

export type Translations = { [key: string]: string | Translations };

export type Replacements = Record<string, string | number>;

export type UseTranslationsReturn = {
    t: (key: string, replacements?: Replacements) => string;
    /** A line with Laravel's plural forms, like trans_choice(); :count is filled in. */
    choice: (key: string, count: number, replacements?: Replacements) => string;
    /** The page's language (en or de), for Intl and toLocaleString(). */
    locale: () => string;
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

/**
 * Pick the form of a Laravel plural line for count: "apple|apples", or forms
 * with conditions such as "{0} none|{1} one|[2,*] :count". With plain forms the
 * first is singular, the rest plural (English and German alike).
 */
export function pluralForm(line: string, count: number): string {
    const forms = line.split('|');

    for (const form of forms) {
        const match = form.match(
            /^\s*(\{\s*(-?\d+)\s*\}|\[\s*(-?\d+|\*)\s*,\s*(-?\d+|\*)\s*\])\s?([\s\S]*)$/,
        );

        if (!match) {
            continue;
        }

        const [, , exact, from, to, text] = match;
        const matches =
            exact !== undefined
                ? Number(exact) === count
                : (from === '*' || count >= Number(from)) &&
                  (to === '*' || count <= Number(to));

        if (matches) {
            return text;
        }
    }

    const plain = forms.map((form) =>
        form.replace(/^\s*(\{[^}]*\}|\[[^\]]*\])\s?/, ''),
    );

    return count === 1 || plain.length === 1 ? plain[0] : plain[1];
}

export function useTranslations(): UseTranslationsReturn {
    const page = usePage();
    const t = (key: string, replacements?: Replacements) =>
        translate(page.props.translations, key, replacements);

    return {
        t,
        choice: (key, count, replacements = {}) => {
            const line = translate(page.props.translations, key);

            return translate({ line: pluralForm(line, count) }, 'line', {
                count,
                ...replacements,
            });
        },
        locale: () => page.props.locale ?? 'en',
    };
}
