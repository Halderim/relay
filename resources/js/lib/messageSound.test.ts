import { describe, expect, it } from 'vitest';
import { isPlayer, isQuiet, QUIET_MS } from './messageSound';
import type { TabReport } from './messageSound';

const tab = (id: string, rest: Partial<TabReport> = {}): TabReport => ({
    tab: id,
    watched: false,
    audible: true,
    ...rest,
});

const players = (reports: TabReport[]): string[] =>
    reports.map((r) => r.tab).filter((id) => isPlayer(id, reports));

describe('isPlayer', () => {
    it('lets a single tab play, even if the browser may refuse', () => {
        expect(players([tab('a')])).toEqual(['a']);
        expect(players([tab('a', { audible: false })])).toEqual(['a']);
    });

    it('picks exactly one of several tabs, whatever the order', () => {
        expect(players([tab('c'), tab('a'), tab('b')])).toEqual(['a']);
    });

    it('picks none if the conversation is on screen in any tab', () => {
        expect(players([tab('a'), tab('b', { watched: true })])).toEqual([]);
    });

    it('prefers a tab the browser lets play', () => {
        expect(
            players([tab('a', { audible: false }), tab('b'), tab('c')]),
        ).toEqual(['b']);
    });
});

describe('isQuiet', () => {
    it('covers the time after a sound', () => {
        expect(isQuiet(10_000, 10_000 - QUIET_MS + 1)).toBe(true);
        expect(isQuiet(10_000, 10_000 - QUIET_MS)).toBe(false);
        expect(isQuiet(10_000, 0)).toBe(false);
    });

    it('covers a sound played just after the Message arrived', () => {
        expect(isQuiet(10_000, 10_300)).toBe(true);
    });

    it('ignores a sound from a clock that was ahead', () => {
        expect(isQuiet(10_000, 500_000)).toBe(false);
    });
});
