import { describe, expect, it } from 'vitest';
import {
    acceptFiles,
    extensionOf,
    formatSize,
    isPlainClick,
    stepImage,
} from './attachments';

const rules = {
    maxSize: 1024 * 1024,
    maxFiles: 2,
    maxTotal: 10 * 1024 * 1024,
    types: ['png', 'pdf'],
};
const t = (key: string, replace: Record<string, string | number> = {}) =>
    `${key} ${JSON.stringify(replace)}`;

function file(name: string, size = 10): File {
    return new File([new Uint8Array(size)], name);
}

describe('formatSize', () => {
    it('reads like people write sizes', () => {
        expect(formatSize(512)).toBe('512 B');
        expect(formatSize(1024)).toBe('1 KB');
        expect(formatSize(1536)).toBe('1.5 KB');
        expect(formatSize(10 * 1024 * 1024)).toBe('10 MB');
    });
});

describe('extensionOf', () => {
    it('takes the last extension, lowercase', () => {
        expect(extensionOf('Report.Final.PDF')).toBe('pdf');
        expect(extensionOf('README')).toBe('');
        expect(extensionOf('.env')).toBe('');
    });
});

describe('acceptFiles', () => {
    it('keeps allowed files and explains the rest', () => {
        const { files, errors } = acceptFiles(
            [],
            [file('a.png'), file('b.exe'), file('c.pdf', 2 * 1024 * 1024)],
            rules,
            t,
        );

        expect(files.map((f) => f.name)).toEqual(['a.png']);
        expect(errors).toEqual([
            'chat.attachment_type_not_allowed {"name":"b.exe"}',
            'chat.attachment_too_large {"name":"c.pdf","size":"1 MB"}',
        ]);
    });

    it('stops at the maximum number of files', () => {
        const { files, errors } = acceptFiles(
            [file('a.png')],
            [file('b.png'), file('c.png')],
            rules,
            t,
        );

        expect(files).toHaveLength(2);
        expect(errors).toEqual(['chat.attachment_too_many {"count":2}']);
    });

    it("keeps all files of one Message within the server's request limit", () => {
        const { files, errors } = acceptFiles(
            [file('a.png', 600)],
            [file('b.png', 500), file('c.png', 300)],
            { ...rules, maxFiles: 5, maxTotal: 1000 },
            t,
        );

        expect(files.map((f) => f.name)).toEqual(['a.png', 'c.png']);
        expect(errors).toEqual([
            'chat.attachments_too_large_total {"size":"1000 B"}',
        ]);
    });
});

describe('stepImage', () => {
    it('moves to the next or previous image', () => {
        expect(stepImage(0, 1, 3)).toBe(1);
        expect(stepImage(2, -1, 3)).toBe(1);
    });

    it('stays on the first and the last image', () => {
        expect(stepImage(0, -1, 3)).toBe(0);
        expect(stepImage(2, 1, 3)).toBe(2);
        expect(stepImage(0, 1, 1)).toBe(0);
    });
});

describe('isPlainClick', () => {
    const click = (init: Partial<Parameters<typeof isPlainClick>[0]> = {}) => ({
        button: 0,
        ctrlKey: false,
        metaKey: false,
        shiftKey: false,
        altKey: false,
        ...init,
    });

    it('takes a plain left click', () => {
        expect(isPlainClick(click())).toBe(true);
    });

    it('leaves a modified or middle click to the browser', () => {
        expect(isPlainClick(click({ ctrlKey: true }))).toBe(false);
        expect(isPlainClick(click({ metaKey: true }))).toBe(false);
        expect(isPlainClick(click({ shiftKey: true }))).toBe(false);
        expect(isPlainClick(click({ altKey: true }))).toBe(false);
        expect(isPlainClick(click({ button: 1 }))).toBe(false);
    });
});
