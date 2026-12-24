/*
 * What the center can be narrowed to beside a company. A page says which of these its answers follow
 * (`takes` in its list), and only those are offered on it, stand in its address and go with its requests.
 */

/** In the order they are offered in. */
export const FILTERS = ['days', 'activity', 'brand', 'product', 'category', 'market', 'country', 'basis', 'currency'];

/** Things of one company: a brand of this one is none of the next, and several beside one another have none in common. */
export const OF_A_COMPANY = ['activity', 'brand', 'product', 'category', 'market'];

/** What the center keeps itself. The days, the tax basis and the currency are those of the whole application. */
export const KEPT_HERE = [...OF_A_COMPANY, 'country'];

/** Which names each of them has in an address. */
export const inAddress = (filter) => (filter === 'days' ? ['range', 'start', 'end'] : [filter]);

const isDay = (value) => /^\d{4}-\d{2}-\d{2}$/.test(value ?? '');
const once = (value) => (Array.isArray(value) ? value[0] : value);

/** A value as it may stand in an address, or null for one that nobody could have chosen. */
export function readable(filter, value) {
    const said = once(value);
    if (typeof said !== 'string') return null;
    if (filter === 'country' || filter === 'currency') return (filter === 'country' ? /^[A-Z]{2}$/ : /^[A-Z]{3}$/).test(said) ? said : null;
    if (filter === 'basis') return ['excluding_tax', 'including_tax'].includes(said) ? said : null;

    return said.trim() !== '' && said.length <= 120 ? said : null;
}

/** The days an address names, or null: one of the usual spans, or a first and a last day. */
export function daysIn(query, presets) {
    const range = once(query.range);
    if (range === 'custom') {
        const [start, end] = [once(query.start), once(query.end)];

        return isDay(start) && isDay(end) && start <= end ? { range, start, end } : null;
    }

    return presets.includes(range) ? { range } : null;
}

/** The companies `?entities=3,7` names. */
export const companiesIn = (value) => {
    const ids = String(once(value) ?? '').split(',').filter((one) => /^[1-9]\d*$/.test(one)).map(Number);

    return ids.length > 0 ? [...new Set(ids)].sort((a, b) => a - b) : null;
};
