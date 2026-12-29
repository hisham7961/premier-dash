/*
 * What the server says about a record of the center, in the words and figures of its reader.
 *
 * A sentence arrives as `{ key, text, text_ar }`, the name of a method as `{ en, ar }`. A gap carries one under
 * `said`. Words a person or a model wrote are plain text and stay in the language they were written in.
 */
import { formatDate, formatDateRange, formatNumber, quantityDecimals } from '../format.js';
import { formatPercent } from '../money.js';

export const sentenceOf = (one, locale) => {
    if (typeof one === 'string') return one || null;
    if (!one) return null;

    return one.said ? sentenceOf(one.said, locale) : (locale === 'ar' ? one.text_ar || one.text : one.text || one.text_ar) || (locale === 'ar' ? one.ar || one.en : one.en || one.ar) || null;
};

/** One of them or several, without those that say nothing and each only once. */
export const sentencesOf = (list, locale) => [...new Set([list].flat().map((one) => sentenceOf(one, locale)).filter(Boolean))];

/** A share out of a hundred. Cut off and never rounded up: all of it is known only where all of it is. */
export const shareOf = (percent, locale) => (percent === null || percent === undefined || percent === ''
    ? null
    : formatPercent(String(Math.floor(Number(percent))), { locale, decimals: 0 }));

/** A score, which has one decimal at the most. */
export const pointsOf = (value, locale) => (value === null || value === undefined || value === ''
    ? null
    : formatNumber(value, { locale, decimals: Math.min(quantityDecimals(value), 1) }));

/** The days something is about: `{ start, end }`, a day, or null where it is about none. */
export function daysOf(days, locale) {
    if (!days) return null;
    if (typeof days === 'string') return formatDate(days, locale);
    if (!days.start && !days.end) return null;

    return days.start === days.end ? formatDate(days.start, locale) : formatDateRange(days.start, days.end, locale);
}

/** What a value on an axis or in a list is written as: `percent`, or a plain number. */
export const valueOf = (value, kind, locale) => (value === null || value === undefined || value === ''
    ? null
    : (kind === 'percent' ? formatPercent : formatNumber)(value, { locale, decimals: Math.min(quantityDecimals(value), 2) }));

/** The address of a page of the compliance center, however it was copied: with the name of the site before it or without. */
export function lawPath(typed) {
    const said = (typed ?? '').trim();
    try {
        const { pathname, search } = new URL(said, 'https://here.invalid');

        return pathname.startsWith('/legal/') ? `${pathname}${search}` : said;
    } catch {
        return said;
    }
}
