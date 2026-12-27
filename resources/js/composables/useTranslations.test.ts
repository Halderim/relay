import { describe, expect, it } from 'vitest';
import { pluralForm, translate } from './useTranslations';

describe('pluralForm', () => {
    it('picks singular and plural from plain forms', () => {
        expect(pluralForm('apple|apples', 1)).toBe('apple');
        expect(pluralForm('apple|apples', 0)).toBe('apples');
        expect(pluralForm('apple|apples', 3)).toBe('apples');
    });

    it('follows exact and range conditions', () => {
        const line = '{0} none|{1} one hour|[2,*] :count hours';

        expect(pluralForm(line, 0)).toBe('none');
        expect(pluralForm(line, 1)).toBe('one hour');
        expect(pluralForm(line, 5)).toBe(':count hours');
    });

    it('keeps a line without forms', () => {
        expect(pluralForm('always', 4)).toBe('always');
    });
});

describe('translate', () => {
    it('fills replacements and returns unknown keys unchanged', () => {
        const lines = { chat: { hi: 'Hi :name' } };

        expect(translate(lines, 'chat.hi', { name: 'Ada' })).toBe('Hi Ada');
        expect(translate(lines, 'chat.missing')).toBe('chat.missing');
    });
});
