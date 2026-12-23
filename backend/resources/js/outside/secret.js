/*
 * The word that opens the page, which stands behind the `#` of the link.
 *
 * A browser sends that part to nobody. It is taken out of the address as soon as the page is there,
 * so that no bookmark, no history and no picture of the window has it, and kept for this tab alone,
 * because a reload would otherwise ask for the link again.
 */
import { boot } from '../boot.js';

const KEPT = `premier.outside.${boot.page}`;

export function takeSecret() {
    const given = window.location.hash.slice(1);

    try {
        if (given) sessionStorage.setItem(KEPT, given);
        window.history.replaceState(null, '', window.location.pathname);

        return given || sessionStorage.getItem(KEPT);
    } catch {
        // No storage in this window. The page opens, and a reload needs the link again.
        return given || null;
    }
}

export function forgetSecret() {
    try {
        sessionStorage.removeItem(KEPT);
    } catch {
        // Nothing was kept.
    }
}
