/*
 * What several figures of one part do not say, and for one reason. The same sentence under six names reads as six matters and
 * is one: the reason is written once, with the names it holds for. A figure that alone has its reason keeps it in its place.
 */
import { isAvailable, isRange, unavailableText } from './metric.js';

/**
 * @param {Array<{ name: string, metric: object }>} items in the order they stand on the page
 * @param {{ t: Function, locale: string, least?: number }} options from how many on a reason is said once for all of them
 * @returns {{ told: Array, untold: Array<{ why: string, names: string[] }> }}
 */
export function untoldOf(items, { t, locale, least = 2 }) {
    const by = new Map();
    for (const one of items) {
        if (isAvailable(one.metric) || isRange(one.metric)) continue;
        const why = unavailableText(one.metric, t, locale);
        by.set(why, [...(by.get(why) ?? []), one]);
    }
    const shared = [...by].filter(([, ones]) => ones.length >= least);
    const gone = new Set(shared.flatMap(([, ones]) => ones));

    return { told: items.filter((one) => !gone.has(one)), untold: shared.map(([why, ones]) => ({ why, names: ones.map(({ name }) => name) })) };
}
