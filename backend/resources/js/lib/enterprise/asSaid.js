/*
 * What a source keeps as a code, in the words of its reader.
 *
 * The server passes on what a shop, a platform or a carrier wrote about a thing, and some of them write codes. Those of the views
 * named here that have words are given them; whatever else was written stays as it is. The name of a connected system loses the
 * code of its connector where that stands after it, and nothing of the name. How grave something is begins like every other state.
 */
const CODES = {
    'supply.returns': ['did_not_like', 'faulty', 'wrong_size', 'arrived_late', 'damaged', 'changed_mind', 'wrong_item'],
    'supply.delivery': ['refused', 'home', 'gulf'],
    'marketing.campaigns': ['active'],
    'marketing.claims': ['last_click', 'any_touch'],
    'marketing.funnel': ['paid_search', 'paid_social', 'organic', 'direct', 'email'],
    'treasury.gateways': ['declined'],
    'excellence.today': ['returning'],
    'excellence.holdups': ['returning', 'confirmed'],
};
/** Figures that are named a share and come with no unit: each is so many of a hundred. */
const SHARES = { 'tower.areas': ['supply', 'technology'], 'treasury.gateways': ['payment_failure_rate', 'payment_fee_rate'], 'treasury.fees': ['payment_fee_rate'] };
const OF_HUNDRED = ['value', 'before'];
const AS_TOLD = /\.as_told$/;
const NAMED = /\.connected\.named$/;
const GRAVE = /\.severity\.[a-z]+$/;
/** A word of small letters with a line between them, after the last comma. */
const CODE_AT_THE_END = /[,،] [a-z0-9]+(?:_[a-z0-9]+)+$/;
/** How long after a click or a look an order still counts: `7d_click_1d_view`. */
const WINDOW = /^\d+d_(?:click|view)(?:_\d+d_(?:click|view))*$/;
const upper = (text) => text.charAt(0).toUpperCase() + text.slice(1);

/**
 * @param {object} answer what a view was answered with, or a part of it.
 * @param {string} view its key.
 * @param {(code: string, days: number|null) => string} say the words of a code; of a window its `click` or `view` with the days.
 * @param {(all: string[]) => string} join several of them in one line.
 */
export function asSaid(answer, view, say, join) {
    const codes = CODES[view] ?? [];
    const wordOf = (text) => (codes.includes(text) ? say(text, null) : view === 'marketing.claims' && WINDOW.test(text) ? join([...text.matchAll(/(\d+)d_(click|view)/g)].map(([, days, what]) => say(what, Number(days)))) : null);
    const shares = SHARES[view] ?? [];
    const isShare = (one) => shares.includes(one.key) && OF_HUNDRED.some((name) => one[name]?.value !== undefined && !one[name].currency && !one[name].meta?.unit);
    const inHundred = (one) => (one?.value === undefined || one.currency || one.meta?.unit ? one : { ...one, meta: { ...one.meta, unit: 'percent' } });
    const cell = (value) => (typeof value === 'string' ? wordOf(value) ?? value : read(value));
    const read = (one) => {
        if (Array.isArray(one)) return one.map(read);
        if (one === null || typeof one !== 'object') return one;
        if (isShare(one)) return { ...one, ...Object.fromEntries(OF_HUNDRED.filter((name) => name in one).map((name) => [name, inHundred(one[name])])) };
        if (typeof one.key !== 'string' || typeof one.text !== 'string') return Object.fromEntries(Object.entries(one).map(([name, value]) => [name, name === 'cells' ? Object.fromEntries(Object.entries(value).map(([key, its]) => [key, cell(its)])) : read(value)]));
        const words = AS_TOLD.test(one.key) ? wordOf(one.text) : null;
        if (words !== null) return { ...one, text: words, text_ar: words };
        if (NAMED.test(one.key)) return { ...one, text: one.text.replace(CODE_AT_THE_END, ''), text_ar: one.text_ar?.replace(CODE_AT_THE_END, '') ?? null };

        return GRAVE.test(one.key) ? { ...one, text: upper(one.text) } : one;
    };

    return read(answer);
}
