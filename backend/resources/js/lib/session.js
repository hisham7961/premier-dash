/*
 * How long is left of this sign-in, and when to say so.
 *
 * The server returns `expires_at` at sign-in and the client stored it and never read it, so a
 * session ended mid-sentence with no warning (SEC-09). A token lasts a week and cannot be
 * renewed, so the only honest thing to offer is notice: these two functions decide when.
 */

/** Fifteen minutes: long enough to save a report, short enough not to become wallpaper. */
export const SESSION_WARNING_MS = 15 * 60 * 1000;

/**
 * Milliseconds until the session ends, or null when the server named no end.
 *
 * Negative once it has passed, which is deliberate: an expired session is not an ending one,
 * and the caller distinguishes them rather than this guessing on its behalf.
 */
export function remainingMs(endsAt, now = Date.now()) {
    if (!endsAt) return null;
    const end = Date.parse(endsAt);
    return Number.isNaN(end) ? null : end - now;
}

/** Whether to show the warning: inside the window, and not already past. */
export function isEnding(remaining, warningMs = SESSION_WARNING_MS) {
    return remaining !== null && remaining > 0 && remaining <= warningMs;
}

/**
 * The warning's number, in whole minutes, never below one.
 *
 * Rounded up, because "ends in 0 minutes" on a session with forty seconds left is both untrue
 * and useless. One minute left reads as one minute.
 */
export function minutesLeft(remaining) {
    return Math.max(1, Math.ceil((remaining ?? 0) / 60000));
}
