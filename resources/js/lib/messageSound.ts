/** After a sound, this long none plays, in any tab. */
export const QUIET_MS = 3_000;

/** What one tab of this browser says about a Message that just arrived. */
export type TabReport = {
    tab: string;
    /** The Message's conversation is on screen in that tab. */
    watched: boolean;
    /** The browser already lets that tab play audio. */
    audible: boolean;
};

/**
 * Whether the time falls into the quiet after the last sound. A sound played
 * while the tabs were still settling who plays counts too; one far in the
 * future is a clock that was set back, and doesn't.
 */
export function isQuiet(arrivedAt: number, lastPlayedAt: number): boolean {
    return Math.abs(arrivedAt - lastPlayedAt) < QUIET_MS;
}

/**
 * Whether this tab is the one to play the sound for a Message. None is if a tab
 * shows the conversation. Otherwise it is the first by id, so that all tabs
 * come to the same answer, preferring those the browser lets play.
 */
export function isPlayer(tab: string, reports: TabReport[]): boolean {
    if (reports.some((report) => report.watched)) {
        return false;
    }

    const audible = reports.filter((report) => report.audible);
    const candidates = audible.length > 0 ? audible : reports;

    return (
        candidates.some((report) => report.tab === tab) &&
        candidates.every((report) => tab <= report.tab)
    );
}
