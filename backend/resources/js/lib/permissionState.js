/*
 * The arithmetic behind the permission centre — V3 §28.
 *
 * It lives here rather than inside the page because it is the part that can be wrong without
 * looking wrong: a row that says "Not allowed" about somebody who can in fact see the figure is
 * a worse defect than a broken layout, and it is invisible in a screenshot. One of these was
 * caught only by photographing the owner's matrix, which reported nought of thirty-eight.
 *
 * The server sends, for every permission: `from_role`, `override` ('granted' | 'revoked' | null),
 * `effective`, `source` ('owner' | 'engagement' | 'role' | 'override' | 'companies' | 'none'), and
 * `refines`, the permissions of which one has to be held for this one to open anything. What
 * follows answers what the state WOULD be with the administrator's unsaved edits applied — which is
 * not the same question, and is the one the screen is asking.
 */

export const INHERIT = 'inherit';
export const GRANT = 'grant';
export const DENY = 'deny';

/** Where a row sits before anybody touches it. */
export function stateOf(row) {
    if (row.override === 'granted') return GRANT;
    if (row.override === 'revoked') return DENY;

    return INHERIT;
}

/** Held by who somebody is, which nothing decided about a role or an account changes. */
const isGivenElsewhere = (row) => row.source === 'owner' || row.source === 'engagement';

/**
 * Would this person hold the permission, if the pending edits were saved?
 *
 * The owner is answered first and from the account, never from a role: `is_owner` short-circuits
 * `User::permissionKeys()` on the server, and a matrix that read the role instead told the
 * truth about nothing — the owner has no role, so every row came back "not allowed". What an adviser
 * from outside may do is in their engagements, and is answered the same way.
 */
export function wouldHold(row, state = stateOf(row)) {
    if (isGivenElsewhere(row)) return true;
    if (state === GRANT) return true;
    if (state === DENY) return false;

    return Boolean(row.from_role);
}

/**
 * Would it open anything, if the pending edits were saved? Tax in finance opens nothing for somebody
 * who may not see finance, however it was given to them.
 *
 * @param rows     every permission of this person, among which what it refines is looked up
 * @param stateFor a function from row to its pending state
 */
export function wouldOpen(row, rows, stateFor = stateOf) {
    if (isGivenElsewhere(row)) return true;
    if (!wouldHold(row, stateFor(row))) return false;

    const refines = row.refines ?? [];

    return refines.length === 0 || rows.some((one) => refines.includes(one.key) && wouldOpen(one, rows, stateFor));
}

/** Does a pending state disagree with the role? The owner never does: there is no role to differ from. */
export function conflicts(row, state = stateOf(row)) {
    if (isGivenElsewhere(row) || state === INHERIT) return false;

    return (state === GRANT) !== Boolean(row.from_role);
}

/**
 * The four figures above the matrix, counted over the rows as they are shown.
 *
 * @param rows   the server's permission rows
 * @param stateFor  a function from row to its pending state
 */
export function summarise(rows, stateFor = stateOf) {
    const counts = { total: rows.length, held: 0, sensitive: 0, overridden: 0, conflicts: 0 };

    rows.forEach((row) => {
        const state = stateFor(row);

        if (wouldOpen(row, rows, stateFor)) {
            counts.held++;

            if (row.sensitive) counts.sensitive++;
        }

        if (state !== INHERIT) counts.overridden++;
        if (conflicts(row, state)) counts.conflicts++;
    });

    return counts;
}
