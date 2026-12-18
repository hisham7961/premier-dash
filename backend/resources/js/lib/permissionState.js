/*
 * The arithmetic behind the permission centre — V3 §28.
 *
 * It lives here rather than inside the page because it is the part that can be wrong without
 * looking wrong: a row that says "Not allowed" about somebody who can in fact see the figure is
 * a worse defect than a broken layout, and it is invisible in a screenshot. One of these was
 * caught only by photographing the owner's matrix, which reported nought of thirty-eight.
 *
 * The server sends, for every permission: `from_role`, `override` ('granted' | 'revoked' | null),
 * `effective`, and `source` ('owner' | 'role' | 'override' | 'none'). What follows answers what
 * the state WOULD be with the administrator's unsaved edits applied — which is not the same
 * question, and is the one the screen is asking.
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

/**
 * Would this person hold the permission, if the pending edits were saved?
 *
 * The owner is answered first and from the account, never from a role: `is_owner` short-circuits
 * `User::permissionKeys()` on the server, and a matrix that read the role instead told the
 * truth about nothing — the owner has no role, so every row came back "not allowed".
 */
export function wouldHold(row, state = stateOf(row)) {
    if (row.source === 'owner') return true;
    if (state === GRANT) return true;
    if (state === DENY) return false;

    return Boolean(row.from_role);
}

/** Does a pending state disagree with the role? The owner never does: there is no role to differ from. */
export function conflicts(row, state = stateOf(row)) {
    if (row.source === 'owner' || state === INHERIT) return false;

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

        if (wouldHold(row, state)) {
            counts.held++;

            if (row.sensitive) counts.sensitive++;
        }

        if (state !== INHERIT) counts.overridden++;
        if (conflicts(row, state)) counts.conflicts++;
    });

    return counts;
}
