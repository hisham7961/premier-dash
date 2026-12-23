/*
 * What is laid over the page, and the keyboard while it is there.
 *
 * Tab goes round inside it and never into the page behind, which its reader cannot see. Of several
 * dialogs only the one on top answers: the question for the password stands over a form, and Escape
 * in it closes the question and not the form as well, with everything typed there.
 */

/** The dialogs that are open, the last one on top. */
const open = [];

export function standsOver(dialog) {
    if (!open.includes(dialog)) open.push(dialog);
}

/** @returns {boolean} whether another one is still open */
export function goesAway(dialog) {
    if (open.includes(dialog)) open.splice(open.indexOf(dialog), 1);

    return open.length > 0;
}

export const isOnTop = (dialog) => open.length > 0 && open.at(-1) === dialog;

const REACHABLE = 'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), summary, [tabindex]:not([tabindex="-1"])';

/** What is folded away or not shown is not reached by Tab, though it is in the document. */
const isShown = (one) => one.checkVisibility?.() ?? one.getClientRects().length > 0;

/** The choices of one group are a single stop for Tab, whichever of them is chosen. */
const isSameStop = (one, other) => one === other
    || (one?.type === 'radio' && other?.type === 'radio' && Boolean(one.name) && one.name === other.name);

/** From the last thing in the box Tab goes to the first, and back the same way. */
export function keepTabInside(event, box, active = document.activeElement) {
    if (event.key !== 'Tab') return;

    const reachable = [...box.querySelectorAll(REACHABLE)].filter(isShown);
    const first = reachable[0] ?? box;
    const last = reachable.at(-1) ?? box;
    const wouldLeave = !box.contains(active) || reachable.length === 0
        || (event.shiftKey ? active === box || isSameStop(active, first) : isSameStop(active, last));

    if (!wouldLeave) return;

    event.preventDefault();
    (event.shiftKey ? last : first).focus();
}
