/*
 * The word that opens the page, which stands behind the `#` of the link.
 *
 * A browser sends that part to nobody. It is taken out of the address as soon as the page is there,
 * so that no bookmark, no history and no picture of the window has it, and kept for this tab alone,
 * because a reload would otherwise ask for the link again.
 */
import { boot } from '../boot.js';

const KEPT = `premier.outside.${boot.page}`;

/** What the word was given in exchange for, where a page goes on after its link is used up. No address has it. */
const NEXT = `${KEPT}.next`;

export function takeSecret() {
    const given = window.location.hash.slice(1);

    try {
        if (given) {
            sessionStorage.setItem(KEPT, given);
            // A link opened now outranks whatever an earlier one had led to.
            sessionStorage.removeItem(NEXT);
        }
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
        sessionStorage.removeItem(NEXT);
    } catch {
        // Nothing was kept.
    }
}

/** The link is used up, and this goes on in its place: a phone may drop the page while its reader is in another app. */
export function exchangeSecret(next) {
    forgetSecret();

    try {
        sessionStorage.setItem(NEXT, next);
    } catch {
        // No storage in this window. The page goes on for as long as it stays open.
    }
}

export function exchangedSecret() {
    try {
        return sessionStorage.getItem(NEXT);
    } catch {
        return null;
    }
}
