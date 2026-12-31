/** How far above the end of the page still counts as being at the newest Message. */
export const NEWEST_TOLERANCE_PX = 150;

/**
 * Whether the reader is at the newest Message, given where the window's lower
 * edge is on the page. The page may have grown since the reader last scrolled,
 * such as by a Message that just arrived, so the height it had before counts.
 * If it has shrunk since, the browser has moved the window up with it.
 */
export function isAtNewest(
    windowBottom: number,
    heightBefore: number,
    height: number,
): boolean {
    return windowBottom >= Math.min(heightBefore, height) - NEWEST_TOLERANCE_PX;
}
