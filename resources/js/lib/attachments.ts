import type { AttachmentRules } from '@/types';

type Translate = (
    key: string,
    replace?: Record<string, string | number>,
) => string;

/**
 * Sizes as people read them: 1.4 MB, 12 KB, 512 B.
 */
export function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const units = ['KB', 'MB', 'GB'];
    let value = bytes / 1024;
    let unit = 0;

    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${value < 10 ? value.toFixed(1).replace(/\.0$/, '') : Math.round(value)} ${units[unit]}`;
}

export function extensionOf(name: string): string {
    const dot = name.lastIndexOf('.');

    return dot <= 0 ? '' : name.slice(dot + 1).toLowerCase();
}

/**
 * The files that may be added to those already chosen, and why the others
 * may not: the same rules the server checks (StoreMessageRequest), so most
 * mistakes show before anything is uploaded.
 */
export function acceptFiles(
    chosen: File[],
    added: File[],
    rules: AttachmentRules,
    t: Translate,
): { files: File[]; errors: string[] } {
    const files = [...chosen];
    const errors: string[] = [];
    let total = files.reduce((sum, file) => sum + file.size, 0);

    for (const file of added) {
        if (!rules.types.includes(extensionOf(file.name))) {
            errors.push(
                t('chat.attachment_type_not_allowed', { name: file.name }),
            );
        } else if (file.size > rules.maxSize) {
            errors.push(
                t('chat.attachment_too_large', {
                    name: file.name,
                    size: formatSize(rules.maxSize),
                }),
            );
        } else if (files.length >= rules.maxFiles) {
            errors.push(
                t('chat.attachment_too_many', { count: rules.maxFiles }),
            );
            break;
        } else if (total + file.size > rules.maxTotal) {
            errors.push(
                t('chat.attachments_too_large_total', {
                    size: formatSize(rules.maxTotal),
                }),
            );
        } else {
            files.push(file);
            total += file.size;
        }
    }

    return { files, errors };
}

/**
 * The image shown after stepping by delta (-1 or 1) through a Message's
 * images: the first and the last stay put rather than wrap around.
 */
export function stepImage(index: number, delta: number, count: number): number {
    return Math.min(Math.max(index + delta, 0), count - 1);
}

/**
 * A plain left click: modified and middle clicks are left to the browser,
 * so they still open the link in a new tab or window.
 */
export function isPlainClick(
    event: Pick<
        MouseEvent,
        'button' | 'ctrlKey' | 'metaKey' | 'shiftKey' | 'altKey'
    >,
): boolean {
    return (
        event.button === 0 &&
        !event.ctrlKey &&
        !event.metaKey &&
        !event.shiftKey &&
        !event.altKey
    );
}
