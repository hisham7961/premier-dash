/*
 * What the pages about duties, dates and official texts say in words, from what the server sends.
 */
import { formatBucket, formatDate, formatDateRange, formatMonthRange } from './format.js';

/** `{ en, ar }` as the server words it, in the reader's language, or the other where that one is missing. */
export const said = (words, locale) => (words ? (locale === 'ar' ? words.ar || words.en : words.en || words.ar) || null : null);

/** Between two things said one after the other. */
export const comma = (locale) => (locale === 'ar' ? '، ' : ', ');

/** Several things about one record on one line, without those that are missing. They are not a list, so no "and". */
export const inOneLine = (parts, locale) => parts.filter(Boolean).join(comma(locale));

/** A count the server sent as a plain number, as the figure a strip prints. */
export const counted = (number) => (Number.isInteger(number) ? { state: 'ok', value: number } : null);

/** Every status, in the order that asks for attention first. */
export const STATUSES = ['non_compliant', 'at_risk', 'under_review', 'unknown', 'pending', 'compliant', 'not_applicable'];

export const STATUS_TONES = {
    non_compliant: 'danger', at_risk: 'warning', under_review: 'info', compliant: 'positive',
    unknown: 'neutral', pending: 'neutral', not_applicable: 'neutral',
};

/** Statuses whose reason adds nothing to the status itself. */
const SAYS_IT_ALL = ['compliant', 'not_applicable', 'under_review', 'pending'];

/** Of a period that was over before anybody looked, with nothing recorded about it since. Nobody says that it was missed. */
export const isUntold = (row) => row.status === 'unknown' && row.because?.code === 'nothing_is_recorded_about_it';

/** Why a duty stands as it does, where the status alone does not say it. */
export const reasonOf = (row, locale) => (SAYS_IT_ALL.includes(row.status) ? null : said(row.because, locale));

/**
 * The period a duty is for, as a reader names it: `2026-Q3`, `2026-07`, `2026-H1`, `2026`, `FY2026`,
 * a part of the company's own year (`FY2026-Q3`), or days an authority chose (`2026-02-to-2026-04`).
 *
 * A key nobody foresaw is printed as it is. Guessing at it would name the wrong period.
 */
export function periodName(key, { t, locale }) {
    const text = String(key ?? '');
    const [, year, part] = text.match(/^(\d{4})-(Q[1-4]|H[12]|\d{2})$/) ?? [];
    const [, own, half, quarter] = text.match(/^FY(\d{4})-(?:H([12])|Q([1-4]))$/) ?? [];
    const [, from, to] = text.match(/^(\d{4}-\d{2}(?:-\d{2})?)-to-(\d{4}-\d{2}(?:-\d{2})?)$/) ?? [];

    if (text === 'once') return t('legal.duty.period.once');
    if (/^\d{4}$/.test(text)) return text;
    if (/^FY\d{4}$/.test(text)) return t('legal.duty.period.fiscal', { year: text.slice(2) });
    if (quarter) return t('legal.duty.period.fiscalQuarter', { quarter, year: own });
    if (half) return t(`legal.duty.period.fiscalHalf${half}`, { year: own });
    if (from && from.length === to.length) return from.length === 7 ? formatMonthRange(from, to, locale) : formatDateRange(from, to, locale);
    if (/^\d{4}-\d{2}-\d{2}$/.test(text)) return formatDate(text, locale);
    if (part?.startsWith('Q')) return t('legal.tax.periodQuarter', { quarter: part.slice(1), year });
    if (part?.startsWith('H')) return t(`legal.duty.period.half${part.slice(1)}`, { year });

    return year ? formatBucket(`${text}-01`, 'month', locale, { long: true }) : text;
}

/** "Kuwait, Q3 2026": where a duty is owed and for when. */
export function placeAndPeriod(place, key, { t, locale }) {
    const period = periodName(key, { t, locale });

    return place ? t('legal.duty.placeAndPeriod', { place, period }) : period;
}

/** Whole days from one day to another, `2026-12-22` to `2026-12-31`. Neither has an hour. */
export const daysBetween = (from, to) => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000);

/** "In 9 days", "Today", "3 days ago". */
export function howFar(days, { t, tn }) {
    if (days === 0) return t('legal.when.today');

    return days > 0 ? tn('legal.when.ahead', days) : tn('legal.when.ago', -days);
}

/** How long evidence still holds, where it was said to end. */
export function lastsFor({ days_left: left } = {}, { t, tn }) {
    if (left === null || left === undefined || left < 0) return null;

    return left === 0 ? t('legal.duty.runsOutToday') : tn('legal.duty.runsOut', left);
}

/** A piece nobody recorded, by the name its rule gives it, or by what the entity's page calls it. */
export function pieceName(piece, { t, locale }) {
    if (piece.called) return said(piece.called, locale);
    if (piece.fact_key) return t(`legal.entities.fact.${piece.fact_key}`, {}, piece.input);

    return piece.stops === 'date' && !piece.input ? t('legal.duty.dueDate') : piece.input;
}

/** Where a missing piece is supplied, by the start of the address the server names for it. */
const SUPPLIED_ON = [
    ['/legal/entities', 'openEntity'], ['/legal/jurisdictions', 'openPlaces'], ['/legal/rules', 'openRules'],
    ['/legal/cross-border/classifications', 'openKinds'], ['/legal/cross-border/related-parties', 'openParties'], ['/legal/cross-border', 'openSupplies'],
];

/** What the link to that page says. */
export function wayOut(path, t) {
    const [, name] = SUPPLIED_ON.find(([start]) => path.startsWith(start)) ?? [null, 'openSources'];

    return t(`legal.duty.${name}`);
}

/** Choices for a menu: the codes given, under the words of one family. */
export const optionsOf = (codes, t, family) => codes.map((value) => ({ value, label: t(`${family}.${value}`) }));
