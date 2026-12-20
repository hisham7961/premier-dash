/*
 * What the company scope of an answer is called.
 *
 * The dashboard's hero named the scope with one expression:
 *
 *     if (!scope.length || scope.length === auth.companies.length) return t('filters.allCompanies');
 *
 * `!scope.length || scope.length === granted.length` is true when both sides are empty, so
 * "nothing is selected" and "everything is selected" returned the same words. On the
 * product's landing page the most prominent line therefore asserted the widest possible
 * scope at the exact moment the scope was empty, with "—" and "Nothing here yet" beneath it:
 * an owner glancing at it reads "across all companies, nothing was sold" where the truth is
 * "no company is selected". That is a measured nought standing in for an unasked question,
 * against one of this platform's four stated invariants.
 *
 * The two cases are separated here, as a function, so they can be tested apart from a page.
 */

/**
 * Which label a scope takes.
 *
 * @param {?number[]} scope the companies the answer covers, as `meta.companies` reports them
 * @param {?Array<{id: number, name?: string}>} granted the companies the reader may see
 * @returns {{kind: 'none'|'all'|'one'|'some', count: number, id: ?number}}
 *   `none` — nothing is selected and nothing was asked.
 *   `all`  — every company the reader may see.
 *   `one`  — a single company, named by `id`.
 *   `some` — a subset, of `count` companies.
 */
export function scopeNaming(scope, granted) {
    const selected = Array.isArray(scope) ? scope : [];
    const available = Array.isArray(granted) ? granted : [];

    // Nothing selected is its own answer, and the first thing this function exists to say.
    if (selected.length === 0) return { kind: 'none', count: 0, id: null };

    // "All" only where there is something to be all of: a reader whose grant has not arrived
    // yet has `granted.length === 0`, and a selection is not "all" of nothing.
    if (available.length > 0 && selected.length === available.length) {
        return { kind: 'all', count: selected.length, id: null };
    }

    if (selected.length === 1) return { kind: 'one', count: 1, id: selected[0] };

    return { kind: 'some', count: selected.length, id: null };
}
