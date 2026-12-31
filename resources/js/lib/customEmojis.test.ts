import { describe, expect, it } from 'vite-plus/test';
import {
    addEmojis,
    emojiQuery,
    findEmojis,
    splitEmojis,
} from '@/lib/customEmojis';

const emoji = (name: string, url = `/${name}`) => ({
    name,
    url,
    still_url: url,
    width: 32,
    height: 32,
});
const list = ['cat', 'copycat', 'party_cat', 'wave'].map((name) => emoji(name));
const emojis = new Map(list.map((one) => [one.name, one]));

describe('splitEmojis', () => {
    const show = (text: string) =>
        splitEmojis(text, emojis).map((part) =>
            'emoji' in part ? [part.emoji.name] : part.text,
        );

    it('splits text at the names of Custom Emojis', () => {
        expect(show('a :cat: b')).toEqual(['a ', ['cat'], ' b']);
        expect(show(':cat::wave:')).toEqual([['cat'], ['wave']]);
        expect(show('x:nope:cat:')).toEqual(['x:nope', ['cat']]);
        expect(show('')).toEqual([]);
    });

    it('keeps names in code, URLs and cut off ones as text', () => {
        for (const text of [
            '`:cat:`',
            '```\n:cat: `x`\n```',
            'https://example.com/:cat:',
            'end :ca...',
        ]) {
            expect(show(text)).toEqual([text]);
        }
    });
});

describe('emojiQuery', () => {
    const at = (text: string) => emojiQuery(text, text.length);

    it('finds the name being typed before the cursor', () => {
        expect(at(':ca')).toEqual({ start: 0, name: 'ca' });
        expect(at('hi :Ca')).toEqual({ start: 3, name: 'ca' });
        expect(at('(:ca')).toEqual({ start: 1, name: 'ca' });
        expect(emojiQuery('a :cat b', 5)).toEqual({ start: 2, name: 'ca' });
        expect(at(`${'x '.repeat(50)}:ca`)).toEqual({ start: 100, name: 'ca' });
    });

    it('needs two characters and no word, time or URL around it', () => {
        for (const text of [
            ':c',
            '12:30',
            'word:ca',
            'std::ca',
            'https://ca',
            ': ca',
            ':cat:',
        ]) {
            expect(at(text)).toBeNull();
        }
    });
});

describe('the list', () => {
    const names = (found: { name: string }[]) => found.map(({ name }) => name);

    it('finds by any part of the name, beginnings first', () => {
        expect(names(findEmojis(list, 'Ca'))).toEqual([
            'cat',
            'copycat',
            'party_cat',
        ]);
        expect(names(findEmojis(list, 'cat'))[0]).toBe('cat');
        expect(findEmojis(list, ':wave:')).toHaveLength(1);
        expect(findEmojis(list, '')).toHaveLength(4);
    });

    it('adds new ones by name and replaces one of the same name', () => {
        const added = addEmojis(list, [emoji('bee'), emoji('wave', '/new')]);

        expect(names(added)).toEqual([
            'bee',
            'cat',
            'copycat',
            'party_cat',
            'wave',
        ]);
        expect(added[4].url).toBe('/new');
    });
});
