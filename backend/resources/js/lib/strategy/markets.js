/*
 * Words and colours of markets. The server names every kind and state itself, as `{ value, label }`; here
 * is how a number is written with what it is counted in, and what stands around those names.
 */
import { amountOf } from './know.js';
import { formatDate, formatDateRange, formatNumber, quantityDecimals } from '../format.js';
import { formatPercent } from '../money.js';
import { sentenceOf } from './words.js';

export const STATE_TONES = {
    suggested: 'info', followed: 'positive', confirmed: 'positive', set_aside: 'neutral', gone: 'neutral', excluded: 'neutral', rejected: 'neutral',
    draft: 'info', ready: 'positive', settled: 'positive', open: 'warning', not_needed: 'neutral', yes: 'positive', no: 'danger', unknown: 'neutral',
};

/** How sure a basis makes something: a paper, an offer, a look, a saying, a guess. */
export const BASIS_TONES = { verified: 'positive', quoted: 'info', observed: 'info', stated: 'neutral', assumed: 'warning' };

export const labelOf = (coded, locale) => sentenceOf(coded?.label, locale);

/** What the server lets somebody choose from, for a field or a filter. */
export const optionsFrom = (list, locale, only = null) => (list ?? []).filter(({ value }) => only === null || only.includes(value)).map((one) => ({ value: one.value, label: labelOf(one, locale) }));

/** The page numbers of these lists as `TablePager` reads them. */
export const pagerOf = (meta, size) => (meta && meta.pages > 1 ? { page: meta.page, last_page: meta.pages, total: meta.total, per_page: size } : null);

const plain = (value, locale) => formatNumber(value, { locale, decimals: quantityDecimals(value) });

/** One value with what it is counted in, as precise as it was written and no more. */
function inUnits(value, { unit, currency }, { t, tn, locale }) {
    if (currency) return amountOf(value, currency, locale);
    if (unit === 'percent') return formatPercent(value, { locale, decimals: quantityDecimals(value) });
    if (unit === 'count' || !unit) return plain(value, locale);
    if (unit === 'days') return tn('strategy.markets.units.days', Number(value), { n: plain(value, locale) });
    const [key, name] = [`strategy.markets.units.${unit}`, unit.replaceAll('_', ' ')];
    const said = t(key, { n: plain(value, locale) });

    return said === key ? `${plain(value, locale)} ${name}` : said;
}

/** The number of a fact, a range where it has an upper end, or null where it is written in words. */
export function numberOf(fact, words) {
    if (fact.value === null || fact.value === undefined) return null;
    const from = inUnits(fact.value, fact, words);

    return fact.value_to ? words.t('strategy.markets.fromTo', { from, to: inUnits(fact.value_to, fact, words) }) : from;
}

/** Which time a fact is about: a year by its number, other days as days, or null. */
export function timeOf({ about_from: from, about_to: to }, locale) {
    if (!from && !to) return null;
    if (from && to && from.slice(0, 4) === to.slice(0, 4) && from.endsWith('-01-01') && to.endsWith('-12-31')) return from.slice(0, 4);

    return from && from !== to ? formatDateRange(from, to, locale) : formatDate(to, locale);
}

/** Months of a line of a plan, told in one sentence: once, each month alike, or month by month. */
export function spanWords({ amounts, currency }, { t, locale }) {
    const months = Object.entries(amounts ?? {}).map(([month, amount]) => [Number(month), amount]);
    const known = months.filter(([, amount]) => amount !== null).map(([, amount]) => amount);
    const word = (key, values) => t(`strategy.markets.lines.${key}`, values);
    if (known.length === 0) return word('noAmount');
    const [first, last] = [months[0][0], months.at(-1)[0]];
    const amount = amountOf(known[0], currency, locale);
    if (months.length === 1) return first === 0 ? word('atStart', { amount }) : word('once', { amount, month: plain(first, locale) });
    if (known.length === months.length && known.every((one) => one === known[0])) return word('each', { amount, from: plain(first, locale), to: plain(last, locale) });

    return word('differs', { from: plain(first, locale), to: plain(last, locale) });
}

/** Only an address of the web is a link, whatever was kept as one. */
export const webAddress = (address) => (/^https?:\/\//i.test(address ?? '') ? address : null);
