import { describe, expect, it } from 'vitest';
import { isAtNewest } from './newestMessage';

describe('isAtNewest', () => {
    it('is true at the end of the page and slightly above it', () => {
        expect(isAtNewest(2_000, 2_000, 2_000)).toBe(true);
        expect(isAtNewest(1_850, 2_000, 2_000)).toBe(true);
    });

    it('is false once the reader has scrolled up', () => {
        expect(isAtNewest(1_849, 2_000, 2_000)).toBe(false);
    });

    it('ignores what was added below since the reader scrolled', () => {
        expect(isAtNewest(2_000, 2_000, 2_450)).toBe(true);
        expect(isAtNewest(1_500, 2_000, 2_450)).toBe(false);
    });

    it('stays true when the page got shorter', () => {
        expect(isAtNewest(1_600, 2_000, 1_600)).toBe(true);
    });
});
