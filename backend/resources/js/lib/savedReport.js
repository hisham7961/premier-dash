/*
 * What a saved report setup is, on this side of the wire.
 *
 * The server stores a setup as configuration — which report, how it is cut, its sort, its
 * page size, how it is drawn and over which period — and validates every field against the
 * catalogue before writing it. These two functions are the only place the browser decides
 * what that shape is, so the page and the server cannot drift apart in two files.
 *
 * Deliberately not here: the page number. A page is where the reader got to, not what they
 * asked for, and a setup that reopened on page 7 would look broken.
 */

/**
 * The setup on screen, as the server takes one.
 *
 * @param {object} state  The page's own controls.
 * @returns {object} The payload for POST /reports/saved or /reports/schedules.
 */
export function definitionFrom(state) {
    const grain = state.grain ?? state.metaGrain ?? null;

    return {
        report: state.report,
        ...(state.grouping ? { dimensions: [state.grouping] } : {}),
        ...(grain ? { grain } : {}),
        ...(state.respondsToTax ? { tax: state.tax } : {}),
        ...(state.sort ? { sort: state.sort, direction: state.direction ?? 'desc' } : {}),
        per_page: state.perPage,
        ...(state.visualisation ? { visualisation: state.visualisation } : {}),
        range: state.range,
        ...(state.range === 'custom' ? { start: state.start, end: state.end } : {}),
    };
}

/**
 * A stored setup, read back as page state.
 *
 * `entry` is the catalogue's own record of the report, which is what decides how a setup
 * with no stored visualisation should open: a series as its shape, a ranking as its figures.
 *
 * @param {object} definition  As the server stored it.
 * @param {object} entry  The catalogue entry for definition.report.
 */
export function stateFrom(definition, entry) {
    const fallback = entry?.grain || entry?.auto_grain ? (entry?.visualisation ?? 'line') : 'table';

    return {
        report: definition.report,
        grouping: definition.dimensions?.[0] ?? null,
        grain: definition.grain ?? null,
        sort: definition.sort ?? null,
        direction: definition.direction ?? null,
        perPage: definition.per_page ?? 25,
        visualisation: definition.visualisation ?? fallback,
        tax: definition.tax ?? null,
        range: definition.range ?? null,
        start: definition.start ?? null,
        end: definition.end ?? null,
    };
}
