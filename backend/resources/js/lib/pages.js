/*
 * Which pages a reader has, as the server said with `/auth/me`.
 *
 * `pages` names every page that is theirs by the name of its route, and leaves the others out:
 *
 *     'orders': { state: 'open' }
 *     'sales': { state: 'partial', parts: [{ part: 'analysis', name: { en, ar }, needs: [{ permission, name: { en, ar } }] }] }
 *     'legal.taxPosition': { state: 'open', companies: [3] }        // held for these companies only
 *     'legal.risks': { state: 'off' }                               // turned off for every company of theirs
 *     'legal.taxLedger': { state: 'open', resting: true }           // turned off, and still read
 *
 * Nothing here protects anything. The server asks for each permission again when it is asked.
 */

/** Drawn for anybody who gets there, and behind no permission. */
export const IN_NO_TABLE = ['login', 'password', 'unreached', 'forbidden', 'not-found', undefined];

/** Whether something held only for these companies covers every company being looked at. */
export const covers = (companies, chosen) => chosen.length > 0 && chosen.every((id) => companies.includes(id));

/**
 * The section of a page that is closed to its reader while these companies are chosen, or null where
 * it is open.
 *
 * @param {?object} page an entry of `pages`
 * @param {string} part
 * @param {...number[]} chosen the companies at the top, or those behind the legal entity on show
 */
export function closedPart(page, part, ...chosen) {
    const closed = page?.parts?.find((one) => one.part === part) ?? null;

    return closed !== null && chosen.some((ids) => covers(closed.companies ?? [], ids)) ? null : closed;
}

/** Whether a section of a page is open to its reader for any company at all. */
export const opensPart = (page, part) => {
    const closed = page?.parts?.find((one) => one.part === part);

    return closed === undefined || (closed.companies ?? []).length > 0;
};

/** What a page is made of, for whoever draws the way to it: never an entry for one that is not theirs, or is turned off. */
export const isOffered = (page) => page !== null && page !== undefined && page.state !== 'off';
