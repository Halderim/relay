import { describe, expect, it } from 'vitest';
import { timeoutEnd } from './moderation';

describe('timeoutEnd', () => {
    const now = new Date('2026-12-28T10:00:00Z');

    it('counts preset lengths from now', () => {
        expect(timeoutEnd('10m', now)?.toISOString()).toBe(
            '2026-12-28T10:10:00.000Z',
        );
        expect(timeoutEnd('1d', now)?.toISOString()).toBe(
            '2026-12-29T10:00:00.000Z',
        );
        expect(timeoutEnd('1w', now)?.toISOString()).toBe(
            '2027-01-04T10:00:00.000Z',
        );
    });

    it('takes the picked time for a custom end, and nothing without one', () => {
        expect(timeoutEnd('custom', now, '2027-01-01T12:00')).toEqual(
            new Date('2027-01-01T12:00'),
        );
        expect(timeoutEnd('custom', now, '')).toBeNull();
    });
});
