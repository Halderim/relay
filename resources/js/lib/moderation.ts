export type TimeoutDuration = '10m' | '1h' | '1d' | '1w' | 'custom';

const MINUTE = 60_000;
const LENGTHS: Record<Exclude<TimeoutDuration, 'custom'>, number> = {
    '10m': 10 * MINUTE,
    '1h': 60 * MINUTE,
    '1d': 24 * 60 * MINUTE,
    '1w': 7 * 24 * 60 * MINUTE,
};

/**
 * When a Timeout of the chosen length ends, counted from now; for "Until…" the
 * picked local date and time. Null when nothing valid was picked.
 */
export function timeoutEnd(
    duration: TimeoutDuration,
    now: Date,
    custom = '',
): Date | null {
    if (duration !== 'custom') {
        return new Date(now.getTime() + LENGTHS[duration]);
    }

    const picked = new Date(custom);

    return Number.isNaN(picked.getTime()) ? null : picked;
}
