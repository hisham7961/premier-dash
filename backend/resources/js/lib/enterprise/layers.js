/*
 * The places of activities in a picture that is read from the beginning to the end.
 *
 * Only the ways that are planned, or that lead on, decide where something stands. A way back stays a way and moves
 * nothing, or a parcel that was packed twice would push packing behind itself.
 */

/**
 * @param {Array<{key: string}>} activities in the order the server gives them, the beginning first
 * @param {Array<{from: string, to: string}>} ways
 * @returns {{columns: Array<Array<object>>, forward: Array<object>, back: Array<object>}}
 */
export function layersOf(activities, ways) {
    const place = new Map(activities.map(({ key }, at) => [key, at]));
    const known = ways.filter(({ from, to }) => place.has(from) && place.has(to) && from !== to);
    const forward = known.filter(({ from, to }) => place.get(from) < place.get(to));
    const column = new Map(activities.map(({ key }) => [key, 0]));

    // In the order of the server every way on leads to a later one, so one walk is enough.
    for (const { key } of activities) {
        for (const { from, to } of forward) if (from === key) column.set(to, Math.max(column.get(to), column.get(key) + 1));
    }

    const columns = [];
    for (const activity of activities) (columns[column.get(activity.key)] ??= []).push(activity);

    return { columns: columns.filter(Boolean), forward, back: ways.filter((way) => !forward.includes(way)) };
}
