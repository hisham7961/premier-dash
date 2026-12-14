/*
 * Turning a URL's query string back into list state.
 *
 * Separate from the composable because the interesting part has nothing to do with Vue: it
 * is the question of which keys to believe. A list page declares its page size and its sort
 * up front, but its filters are added as they are used — `search`, `overdue`,
 * `warehouse_id` — and a reader of the shape alone cannot tell those from noise.
 *
 * The answer is that on a list page the query string belongs to the list, so every key in it
 * is adopted. Reading only the declared keys is how a link to "overdue invoices, page 3"
 * opens on page 1 of everything, which is the opposite of what sharing a link is for.
 */

/**
 * @param {Record<string, unknown>} source the route's query
 * @param {Record<string, unknown>} shape the page's declared defaults, for types
 * @returns {Record<string, unknown>}
 */
export function adoptQuery(source, shape = {}) {
    const out = {};

    Object.entries(source ?? {}).forEach(([key, value]) => {
        // A repeated parameter arrives as an array. The pages send one value per filter, so
        // the first is the one meant; keeping the array would send `?state=a,b` next time.
        const single = Array.isArray(value) ? value[0] : value;
        if (single === null || single === undefined) return;

        // Numbers stay numbers — `page` must not become the string "3", or the pager would
        // compare it against a number and never match.
        out[key] = typeof shape[key] === 'number' ? Number(single) || shape[key] : single;
    });

    return out;
}
