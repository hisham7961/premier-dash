/*
 * Shaping an engine answer into chart series — V3 §45.
 *
 * The engine answers a question that may carry both a time grain and a grouping: revenue,
 * by month, by category. Those rows are bucket × member pairs, and plotting them as one
 * flat run of bars draws four bars labelled "December" with no way to tell them apart. A
 * reader cannot read that, and worse, cannot tell that they are being shown four different
 * things. So a result with both is reshaped here into one series per member across the
 * buckets, which is the chart that answers the question asked.
 *
 * Which multi-series form is honest depends on the measure, not on taste:
 *
 *   - An ADDITIVE measure — money, a count of orders, a quantity — stacks. The segments
 *     genuinely sum to the bucket's total, so the stack height is a figure that exists.
 *   - Anything else — a margin, an average, a ratio — is GROUPED side by side. Stacking a
 *     margin paints a total margin nobody measured, which §58 forbids in as many words.
 *
 * The tail is handled the same way. Too many series make an unreadable chart, so only the
 * largest are drawn; but what happens to the rest is a question about arithmetic. For an
 * additive measure the remainder is summed into one honest "other" series. For a measure
 * that cannot be added, there is no such figure — averaging averages is fabrication — so
 * the tail is dropped and `omitted` says how many, for the chart to state in words.
 *
 * A sum is as sure as the least sure of its parts: a remainder with an estimate in it is an estimate,
 * and one with a part that is withheld is withheld, because without that part it is short by an amount
 * nobody knows.
 */
import { isEstimate } from './metric.js';

/** Beyond this a stack is a stripe and a group is a thicket. */
export const MAX_SERIES = 8;

/** The id reserved for the summed remainder. Never a real dimension member. */
export const OTHER = '__other__';

const value = (metric) => {
    if (!metric) return null;
    if (metric.state !== 'ok' && metric.state !== 'estimated') return null;

    const amount = Number(metric.value);

    return Number.isFinite(amount) ? amount : null;
};

/** What several parts of one bucket come to, in the envelope a figure of the server has. Null where none reported. */
function remainder(cells) {
    const there = cells.filter(Boolean);
    const withheld = there.find((cell) => cell.raw?.state === 'unavailable');
    if (withheld) return withheld.raw;

    const read = there.filter((cell) => cell.amount !== null);
    if (!read.length) return null;

    return {
        state: read.some((cell) => isEstimate(cell.raw)) ? 'estimated' : 'ok',
        value: read.reduce((sum, cell) => sum + cell.amount, 0),
    };
}

/**
 * @param {Array<object>} rows the engine's rows, each `{ bucket?, keys?, labels?, metrics }`
 * @param {object} options
 * @param {string} options.metric which figure to plot
 * @param {string|null} options.dimension the grouping that becomes the series; null for none
 * @param {boolean} options.additive whether the measure's parts may be added
 * @param {(row: object) => string} options.labelOf reads a row's member label
 * @param {(bucket: string) => string} options.bucketLabel reads a bucket's short label
 * @param {(bucket: string) => string} [options.bucketFull] reads a bucket's full label
 * @param {string} [options.otherLabel] the words for the summed remainder
 * @returns {{mode: string, categories: Array<object>, series: Array<object>, omitted: number}}
 */
export function shapeSeries(rows, options) {
    const {
        metric,
        dimension,
        additive,
        labelOf,
        bucketLabel = (bucket) => String(bucket),
        bucketFull = bucketLabel,
        otherLabel = 'Other',
    } = options;

    const list = rows ?? [];
    const bucketed = list.some((row) => row?.bucket);

    // One axis only: a plain run of points, which is what a ranking or a flat time series is.
    if (!bucketed || !dimension) {
        return {
            mode: 'single',
            categories: list.map((row, index) => ({
                key: index,
                key_raw: row?.bucket ?? null,
                label: row?.bucket ? bucketLabel(row.bucket) : labelOf(row),
                full: row?.bucket ? bucketFull(row.bucket) : labelOf(row),
            })),
            series: [
                {
                    id: metric,
                    label: null,
                    data: list.map((row) => value(row?.metrics?.[metric])),
                    raw: list.map((row) => row?.metrics?.[metric] ?? null),
                },
            ],
            omitted: 0,
        };
    }

    // Buckets read oldest to newest whatever order the table was sorted in: a series drawn
    // backwards is read backwards, and a rise looks like a fall.
    const buckets = [...new Set(list.map((row) => String(row.bucket)))].sort((a, b) => a.localeCompare(b));
    const index = new Map(buckets.map((bucket, position) => [bucket, position]));

    // Members ranked by how much of the measure they account for, so the chart leads with
    // the one that matters. An unreadable figure contributes nothing to the ranking.
    const members = new Map();

    for (const row of list) {
        const key = String(row?.keys?.[dimension] ?? labelOf(row) ?? '');
        const amount = value(row?.metrics?.[metric]);

        if (!members.has(key)) {
            members.set(key, { id: key, label: labelOf(row), weight: 0, cells: new Map() });
        }

        const member = members.get(key);
        member.weight += Math.abs(amount ?? 0);
        member.cells.set(String(row.bucket), { amount, raw: row?.metrics?.[metric] ?? null });
    }

    const ranked = [...members.values()].sort((a, b) => b.weight - a.weight);
    const kept = ranked.slice(0, MAX_SERIES);
    const tail = ranked.slice(MAX_SERIES);

    const series = kept.map((member) => ({
        id: member.id,
        label: member.label,
        data: buckets.map((bucket) => member.cells.get(bucket)?.amount ?? null),
        raw: buckets.map((bucket) => member.cells.get(bucket)?.raw ?? null),
    }));

    if (tail.length && additive) {
        // A bucket where no member of the tail reported anything has no remainder to show, which is a
        // gap and not a nought.
        const rest = buckets.map((bucket) => remainder(tail.map((member) => member.cells.get(bucket))));

        series.push({ id: OTHER, label: otherLabel, data: rest.map(value), raw: rest });
    }

    return {
        mode: additive ? 'stacked' : 'grouped',
        categories: buckets.map((bucket, position) => ({
            key: position,
            // The bucket as the server spelled it, so a caller can match it against anything
            // else the server said about that bucket — which of them are only part covered,
            // for one. The label is for reading and cannot be matched against.
            key_raw: bucket,
            label: bucketLabel(bucket),
            full: bucketFull(bucket),
        })),
        series,
        omitted: additive ? 0 : tail.length,
    };
}

/**
 * May this measure's parts be added together?
 *
 * Read off the server's own contract rather than guessed from the value type: `revenue` and
 * `gross_margin` are both money, and only one of them may be stacked.
 */
export function isAdditive(definition) {
    if (!definition) return false;
    if (typeof definition.totals_by_sum === 'boolean') return definition.totals_by_sum;

    return definition.aggregation === 'additive';
}
