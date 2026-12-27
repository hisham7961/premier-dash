/*
 * A figure of a view, in the unit it is counted in.
 *
 * An amount carries its currency, a whole number without a unit is a number of things, and everything
 * else says its unit beside it (`Enterprise\Views\Unit` on the server). Nothing is worked out here.
 */
import { isolate } from '../../components/figureText.js';
import { formatNumber, quantityDecimals } from '../format.js';
import { isAvailable, isRange, rangeOf } from '../metric.js';
import { decimalSign, decimalsOf, formatDecimal, formatPercent, formatPoints } from '../money.js';

/** Units that are words, and are therefore part of a sentence and no bare figure. */
const IN_WORDS = ['minutes', 'hours', 'days', 'times'];

/** @returns {'money'|'percent'|'percentage_points'|'times'|'minutes'|'hours'|'days'|'count'|'quantity'} */
export function unitOf(metric) {
    if (metric?.currency) return 'money';
    if (metric?.meta?.unit) return metric.meta.unit;

    return Number.isInteger(metric?.value ?? metric?.low) ? 'count' : 'quantity';
}

export const isInWords = (metric) => IN_WORDS.includes(unitOf(metric));

/** One value of the unit another figure is counted in, `reader` being `{ t, tn, locale }`. */
export function valueIn(value, metric, { t, tn, locale }, { compact = false, signed = false } = {}) {
    const unit = unitOf(metric);
    if (unit === 'money') {
        const amount = formatDecimal(value, { decimals: compact ? 1 : metric.decimals ?? 2, locale, compact, signed });

        return isolate(`${amount} ${metric.currency}`);
    }
    if (unit === 'percent') return isolate(formatPercent(value, { locale, signed, decimals: quantityDecimals(value, 2) }));
    if (unit === 'percentage_points') return isolate(formatPoints(value, { locale, signed, unit: t('metric.pointsUnit'), decimals: Math.max(2, quantityDecimals(value, 2)) }));

    const number = formatNumber(value, { locale, decimals: unit === 'count' ? 0 : quantityDecimals(value, 2) });
    const said = isolate(signed && decimalSign(value) > 0 ? `+${number}` : number);

    return IN_WORDS.includes(unit) ? tn(`enterprise.ground.unit.${unit}`, Number(value), { n: said }) : said;
}

/** A figure in one line, for a table, a tooltip and somebody who hears the page. Where there is none, two words say so. */
export function written(metric, reader, options = {}) {
    if (isAvailable(metric)) return valueIn(metric.value, metric, reader, options);
    if (!isRange(metric)) return reader.t('metric.unavailable');
    const { low, high } = rangeOf(metric);

    return reader.t('metric.rangeSpan', { low: valueIn(low, metric, reader, options), high: valueIn(high, metric, reader, options) });
}

/** What a figure is counted in, as an axis and the head of a column say it, or null where it is a number of things. */
export function nameOfUnit(metric, t) {
    const unit = unitOf(metric);
    if (unit === 'money') return metric.currency;
    if (unit === 'percent') return '%';
    if (unit === 'percentage_points') return t('metric.pointsUnit');

    return IN_WORDS.includes(unit) ? t(`enterprise.ground.axis.${unit}`) : null;
}

/** How many signs the longest number in it has: a line may end before a currency or a word, and never inside a number. */
export const longestPiece = (metric, reader) => (isAvailable(metric) || isRange(metric)
    ? Math.max(0, ...written(metric, reader).split(/\s+/).map((piece) => piece.replace(/[\u2060\u2066-\u2069]/g, '')).filter((piece) => /\d/.test(piece)).map(({ length }) => length))
    : 0);

/** Where a figure stands in a picture. One that is not known stands nowhere, and least of all at nought. */
export function placeOf(metric) {
    if (!isAvailable(metric)) return null;
    const place = Number(metric.value);

    return Number.isFinite(place) ? place : null;
}

/** How long a bar is, of the longest beside it: a share for the style of a bar, null where there is no figure. */
export function lengthOf(metric, longest) {
    const place = placeOf(metric);
    if (place === null) return null;
    if (place === 0 || longest === 0) return 0;

    return Math.max(1, Math.round((Math.abs(place) / longest) * 1000) / 10);
}

export const longestOf = (metrics) => Math.max(0, ...metrics.map(placeOf).filter((place) => place !== null).map(Math.abs));

/** Whether a movement is welcome: true, false, or null where nobody said which way is better or nothing moved. */
export function isWelcome(change, isMoreBetter) {
    if (!isAvailable(change) || typeof isMoreBetter !== 'boolean') return null;
    const sign = decimalSign(change.value);

    return sign === 0 ? null : (sign > 0) === isMoreBetter;
}

/** An amount without its sign, for a picture that shows the way by the side a bar is on. */
export const withoutSign = (value) => String(value).replace(/^[-−]/, '');

export const placesOf = (metric) => metric?.decimals ?? Math.min(3, decimalsOf(metric?.value, 0));
