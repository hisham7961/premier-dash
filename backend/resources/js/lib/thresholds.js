/*
 * Reading `/legal/entities/{id}/thresholds` and its forecast: each limit the law sets, beside what
 * this business has done against it — V4 §10.
 */
import { isAvailable } from './metric.js';

/** An amount the server sends bare, as the figure a component prints. */
const amount = (value, row) => (value === null || value === undefined
    ? null
    : { state: 'ok', value, currency: row.currency, decimals: row.decimals });

/**
 * One row per limit.
 *
 * `share` is how much of the limit has been used, as a percentage; null where the two were not
 * compared, which is not the same as none of it. `room` is what is left, or, over the limit, by how
 * much it was passed.
 *
 * @param {object|null} position `data` of the thresholds answer
 * @param {object|null} forecast `data` of the forecast answer, null while it is not here
 */
export function limitRows(position, forecast = null) {
    const projected = new Map((forecast?.forecasts ?? []).map((row) => [row.rule_version_id, row]));

    return (position?.thresholds ?? []).map((row) => {
        const compared = row.crossed !== null && row.crossed !== undefined && isAvailable(row.figure);
        const limit = Number(row.amount);
        const over = compared && String(row.headroom ?? '').startsWith('-');

        return {
            ...row,
            limit: amount(row.amount, row),
            over,
            room: compared ? amount(over ? String(row.headroom).slice(1) : row.headroom, row) : null,
            share: compared && limit > 0 ? (Number(row.figure.value) / limit) * 100 : null,
            state: compared ? (row.crossed ? 'crossed' : 'under') : 'unknown',
            projected: projected.get(row.rule_version_id) ?? null,
        };
    });
}

/** The limit this business is nearest to, or the first one where none could be compared. */
export function nearestLimit(rows) {
    return rows.reduce((nearest, row) => ((row.share ?? -1) > (nearest?.share ?? -1) ? row : nearest), null) ?? rows[0] ?? null;
}
