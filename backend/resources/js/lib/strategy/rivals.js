/*
 * What the pages about competitors share: how an amount and a distance are written, how prices of single
 * days become a line by month, and what the four ways of knowing something look like.
 */
import { figure, isolateFigures, sentenceIn } from '../../components/figureText.js';
import { formatDate } from '../format.js';
import { isAvailable, isRange } from '../metric.js';
import { formatDecimal, formatPercent } from '../money.js';
import { sentenceOf } from './words.js';

/** What was seen, what does not fit, what is assumed and what is worked out ahead never look alike. The word stands in each as well. */
export const NATURE_TONES = { observed_change: 'info', anomaly: 'warning', hypothesis: 'neutral', forecast: 'brand', to_watch: 'neutral' };
export const WEIGHT_TONES = { material: 'warning', notable: 'info', minor: 'neutral' };
export const PARTY_TONES = { suggested: 'warning', confirmed: 'positive', excluded: 'neutral', rejected: 'neutral', merged: 'neutral' };
export const RESPONSE_TONES = { chosen: 'info', carried_out: 'warning', looked_at: 'positive', dropped: 'neutral' };

/** Whoever is up against us is at our cost, a substitute is to be watched, a model is of the world outside, and nobody said of the rest. */
export const KIND_HUES = { direct: 'coral', indirect: 'amber', aspirational: 'sky', open: 'graphite' };

export const DIMENSIONS = ['product', 'price', 'marketing', 'customers', 'market', 'technology', 'claims'];
export const SIGHTINGS = {
    product: ['availability', 'launch'],
    marketing: ['campaign', 'advertisement', 'content', 'message', 'channel', 'announcement'],
    customers: ['rating', 'praise', 'complaint'],
    market: ['place', 'segment', 'distribution', 'expansion'],
    technology: ['version', 'release_note', 'platform', 'integration'],
    claims: ['claim'],
};

/** `{ amount, currency, decimals }` in one piece that a sentence of either direction leaves as it is. */
export const moneyOf = (money, locale) => (money ? figure(formatDecimal(money.amount, { decimals: money.decimals, locale }), money.currency) : null);

/** A coded value of the server in the language of its reader. */
export const labelOf = (coded, locale) => sentenceOf(coded?.label, locale);

/** The size of a distance, without its sign: which way it goes is said in words. */
/** A distance has one place after the point, and none where it is whole. */
const placesOf = (percent) => (/\.0*$/.test(String(percent)) || !String(percent).includes('.') ? 0 : 1);
export const distanceOf = (percent, locale) => {
    return formatPercent(String(percent).replace('-', ''), { locale, decimals: placesOf(percent) });
};
export const wayOf = (percent) => (Number(percent) === 0 ? 'same' : Number(percent) < 0 ? 'below' : 'above');

const monthOf = (day) => `${day.slice(0, 7)}-01`;
const next = (month) => { const [year, at] = month.split('-').map(Number); return at === 12 ? `${year + 1}-01-01` : `${year}-${String(at + 1).padStart(2, '0')}-01`; };

/**
 * The last reading of each month, from the first month of all lines to their last. A month in which nobody
 * looked has none, and stays a gap: nothing is carried on and nothing is made up between two readings.
 *
 * @param {Array<{ key: string, name: string, points: Array<{ day: string, money: object|null }> }>} lines days ascending
 */
export function byMonth(lines) {
    const months = lines.flatMap(({ points }) => points.filter(({ money }) => money).map(({ day }) => monthOf(day))).sort();
    if (months.length === 0) return [];
    const all = [months[0]];
    while (all.at(-1) < months.at(-1)) all.push(next(all.at(-1)));

    return lines.map(({ key, name, points }) => {
        const last = new Map(points.filter(({ money }) => money).map(({ day, money }) => [monthOf(day), money]));

        return { key, name, points: all.map((bucket) => ({ bucket, value: last.get(bucket)?.amount ?? null })) };
    });
}

/** The one currency all of them are in, or null. */
export const oneCurrency = (amounts) => { const all = new Set(amounts.filter(Boolean).map(({ currency }) => currency)); return all.size === 1 ? [...all][0] : null; };

/**
 * The prices of one item for a line: as they were recorded where all are in one currency, and otherwise as
 * they were worth on their days. Prices of an offer are another line than list prices.
 */
export function historyOf(prices, kind = 'list') {
    const some = prices.filter((price) => price.kind === kind && price.doubts.length === 0);
    const recorded = oneCurrency(some.map(({ amount }) => amount));
    const worth = (price) => (recorded ? price.amount : price.base);

    return { currency: recorded ?? oneCurrency(some.map(({ base }) => base)), isConverted: recorded === null, points: some.map((price) => ({ day: price.seen_on, money: worth(price) })) };
}

/** `?offers=a,b` as a list. */
export const listIn = (said) => String(said ?? '').split(',').filter(Boolean);

export const hasFigure = (metric) => isAvailable(metric) || isRange(metric);

/** Whether other cases can be tried: only where at least one figure of ours is known. */
export const hasCases = (effect) => [...effect.accounts, ...(effect.subscriptions ? [effect.subscriptions] : [])].some(({ cases }) => cases.some((one) => Object.values(one).some((metric) => metric?.state && hasFigure(metric))));

/** A sentence that begins with the name of a competitor in the other alphabet, and still runs the way the page does. */
export const inTheWayOfThePage = (sentence, locale) => (sentence ? `${locale === 'ar' ? '\u200F' : '\u200E'}${sentence}` : sentence);

/** A change at one of them as a matter of `NeedsYou`: a price is named by how far it moved, whatever else changed by its sentence. */
export const changeAsMatter = (one, locale, kind) => ({
    key: one.id, one, kind, when: formatDate(one.seen_on, locale), title: sentenceIn(sentenceOf(one.said, locale), locale), to: `/strategy/changes?change=${one.id}`,
    figure: one.percent === null || one.percent === undefined ? null : { metric: { state: 'ok', value: one.percent }, kind: 'percent', decimals: placesOf(one.percent) },
});
