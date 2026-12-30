/*
 * Where a value stands in a picture. Everything is a share of the height, from 0 at the top to 1 at the
 * bottom, so that no drawing has to be measured before it can be drawn and none is drawn again when the
 * window changes.
 *
 * A figure nobody measured is `null` from the first step to the last. It is never turned into a nought.
 */

/** A figure of the server as a number: a decimal string, a number, or nothing. */
export function known(value) {
    if (value === null || value === undefined || value === '' || typeof value === 'boolean') return null;
    const amount = Number(value);

    return Number.isFinite(amount) ? amount : null;
}

/** Round steps for an axis from `low` to `high`: 1, 2, 2.5 or 5 of some power of ten. */
export function ticksOf(low, high, most = 4) {
    if (!(high > low)) return [];
    const raw = (high - low) / Math.max(1, most);
    const power = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].map((one) => one * power).find((one) => one >= raw * 0.999999);
    const out = [];
    for (let at = Math.ceil(low / step - 1e-9); at * step <= high + step * 1e-9; at += 1) out.push(Number((at * step).toPrecision(12)));

    return out;
}

/**
 * The stretch a set of figures needs. With `zero` it holds nought, which every comparison of sizes needs;
 * without it the caller says in words that the axis begins elsewhere.
 *
 * @returns {{low: number, high: number, span: number, ticks: number[], isEmpty: boolean}}
 */
export function reach(values, { zero = true, most = 4, low: least = null, high: top = null, round = true } = {}) {
    const there = values.map(known).filter((value) => value !== null);
    const all = zero ? [0, ...there] : there;
    let [low, high] = all.length > 0 ? [Math.min(...all), Math.max(...all)] : [0, 1];
    if (least !== null) low = least;
    if (top !== null) high = top;
    if (!zero && high > low) {
        // Room above and below: a line that touches both edges looks cut off.
        const room = (high - low) * 0.08;
        [low, high] = [least ?? low - room, top ?? high + room];
    }
    // Nothing but noughts, or one figure without nought beside it: a stretch of its own size, so that it can stand somewhere.
    if (high === low) [low, high] = zero || low === 0 ? [Math.min(0, low), Math.max(0, high) || 1] : [low - Math.abs(low) * 0.1, high + Math.abs(high) * 0.1];

    // Nothing but noughts has one step to be read against.
    let ticks = zero && there.length > 0 && there.every((value) => value === 0) ? [0] : ticksOf(low, high, most);
    if (round && zero && ticks.length > 1) {
        // The axis ends on a step that is written, if that costs less than an eighth of the height.
        const step = ticks[1] - ticks[0];
        const [below, above] = [Math.floor(low / step + 1e-9) * step, Math.ceil(high / step - 1e-9) * step];
        if (least === null && low - below < (high - low) * 0.125) low = below;
        if (top === null && above - high < (high - low) * 0.125) high = above;
        ticks = ticksOf(low, high, most);
    }

    return { low, high, span: high - low, ticks, isEmpty: there.length === 0 };
}

/** How far down a value stands, 0 to 1, or null where there is none. */
export function down(value, scale) {
    const amount = known(value);

    return amount === null ? null : (scale.high - amount) / scale.span;
}

/** A mark from one value to another: where it begins and how long it is, as shares. Never thinner than `least`, and nothing at all where nothing lies between them. */
export function stretch(from, to, scale, least = 0) {
    const [one, other] = [down(from, scale), down(to, scale)];
    if (one === null || other === null) return null;
    const [top, bottom] = [Math.min(one, other), Math.max(one, other)];
    const length = bottom > top ? Math.max(bottom - top, least) : 0;

    // A thin one keeps its foot where it stands and grows to the side it points to.
    return { at: other <= one ? bottom - length : top, length };
}

export const percent = (share) => `${(share * 100).toFixed(3)}%`;

/** Widths differ by letter; for asking whether names fit beside each other a mean is enough. */
export const wideAs = (text, each = 7.2) => String(text ?? '').length * each;

/**
 * Which names under a picture are written, so that none runs into the next. Always the last, because that is the
 * one a reader looks for, and from there back in even steps.
 *
 * @returns {Set<number>}
 */
export function thinned(names, width, { room = 14, least = 1 } = {}) {
    const count = names.length;
    if (count === 0) return new Set();
    const need = Math.max(...names.map((name) => wideAs(name))) * 1.15 + room;
    const step = Math.max(least, Math.ceil((need * count) / Math.max(width, 1)));
    const nice = [1, 2, 3, 4, 5, 6, 7, 10, 12, 14, 15, 20, 24, 28, 30, 50, 60, 100].find((one) => one >= step) ?? step;
    const shown = new Set();
    for (let at = count - 1; at >= 0; at -= nice) shown.add(at);

    return shown;
}

/** The places of a row a finger at `share` of its width points to. */
export const slotAt = (share, count) => Math.min(count - 1, Math.max(0, Math.floor(share * count)));

/** How thick a column stands: as a finger where there is room, never wider than a thumb, and always a line of ground between two. */
export function thickness(count, width) {
    const slot = width / Math.max(count, 1);

    return Math.max(1, Math.min(76, slot - (slot > 34 ? 10 : slot > 16 ? 5 : slot > 7 ? 2 : 1)));
}
/** How round it may be at its cap: a thin one all the way, a thicker one by the corners of the scale. */
export const roundness = (count, width) => { const thick = thickness(count, width); return thick <= 12 ? Math.max(1, Math.round(thick / 2)) : thick < 24 ? 6 : thick < 44 ? 12 : 20; };

/** A step of an axis is round, so of what is written only what tells it from the next stays: 100K, and 2.5M where it is a half. */
export const asStep = (written) => String(written).replace(/[^\d]0(?=[KMB]$)/, '');
