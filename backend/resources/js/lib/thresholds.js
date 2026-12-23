/*
 * Reading `/legal/entities/{id}/thresholds` and its forecast: each limit the law sets, beside what
 * this business has done against it — V4 §10.
 */
import { isAvailable } from './metric.js';

/** An amount the server sends bare, as the figure a component prints. */
const amount = (value, row) => (value === null || value === undefined
    ? null
    : { state: 'ok', value, currency: row.currency, decimals: row.decimals });

/** The server says where a limit stands, and from which share of it on it calls it near. */
const STATES = { below: 'under', approaching: 'near', crossed: 'crossed' };

/**
 * One row per limit.
 *
 * `share` is how much of the limit has been used, as a percentage; null where the two were not
 * compared, which is not the same as none of it. `room` is what is left, or, over the limit, by how
 * much it was passed. `atLeast` says that some of what is measured is missing: the share is then this
 * much or more, and whether the limit was passed may be unknown. `upTo` is the most it can be, where
 * somebody can say, and what is left is then counted from there.
 *
 * @param {object|null} position `data` of the thresholds answer
 * @param {object|null} forecast `data` of the forecast answer, null while it is not here
 */
export function limitRows(position, forecast = null) {
    const projected = new Map((forecast?.forecasts ?? []).map((row) => [row.rule_version_id, row]));

    return (position?.thresholds ?? []).map((row) => {
        const compared = Object.hasOwn(STATES, row.position ?? '') && isAvailable(row.figure);
        const over = compared && String(row.headroom ?? '').startsWith('-');
        const atLeast = row.at_least === true && isAvailable(row.figure);

        return {
            ...row,
            limit: amount(row.amount, row),
            over,
            atLeast,
            upTo: atLeast ? amount(row.up_to, row) : null,
            room: compared ? amount(over ? String(row.headroom).slice(1) : row.headroom, row) : null,
            share: (compared || atLeast) && row.share_used !== null ? Number(row.share_used) : null,
            state: compared ? STATES[row.position] : 'unknown',
            projected: projected.get(row.rule_version_id) ?? null,
        };
    });
}

/** The limit this business is nearest to, or the first one where none could be compared. */
export function nearestLimit(rows) {
    return rows.reduce((nearest, row) => ((row.share ?? -1) > (nearest?.share ?? -1) ? row : nearest), null) ?? rows[0] ?? null;
}
