import { describe, expect, it } from 'vitest';
import { highlight } from './search';

describe('highlight', () => {
    it('marks every occurrence of each word, ignoring case', () => {
        expect(highlight('Deploy now, deployment later', 'deploy')).toEqual([
            { text: 'Deploy', match: true },
            { text: ' now, ', match: false },
            { text: 'deploy', match: true },
            { text: 'ment later', match: false },
        ]);
    });

    it('treats the query as text, not as a pattern', () => {
        expect(highlight('a.b axb', 'a.b')).toEqual([
            { text: 'a.b', match: true },
            { text: ' axb', match: false },
        ]);
    });

    it('leaves text without query words alone', () => {
        expect(highlight('hello', '  ')).toEqual([
            { text: 'hello', match: false },
        ]);
    });
});
