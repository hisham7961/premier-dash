/*
 * Dates, times and plain numbers.
 *
 * The business timezone is Asia/Kuwait and every timestamp from the API is UTC ISO-8601.
 * Formatting always names the timezone explicitly, so a laptop set to another zone still
 * shows the same "today" the backend used to compute the figures.
 */

import { shallowRef } from 'vue';
import { roundDecimalString } from './money.js';
import { daysIn, listsIn, numbersIn } from './intl.js';

const TZ = globalThis.window?.__PREMIER__?.timezone ?? 'Asia/Kuwait';

/**
 * The clock moments are told by: that of the business, and inside the AI Workforce Center that of the office in view,
 * for every page, part and dialog in it. Only its frame says so, and takes it back when it is left. A figure is
 * still counted by the days of the business, so `toApiDate` keeps to those.
 */
const toldBy = shallowRef(TZ);

/** @param {string|null|undefined} zone the zone of the office somebody stands in, or nothing outside of one */
export const tellBy = (zone) => { toldBy.value = zone || TZ; };

/** By which clock a moment is told, and typed, just now. */
export const clockInView = () => toldBy.value;

function dtf(locale, options, zone = toldBy.value) {
    return daysIn(locale, { timeZone: zone, ...options });
}

/**
 * A bucket is business-local wall clock, not an instant.
 *
 * The engine writes `date_trunc(..., date_order AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Kuwait')`
 * and serialises it with no zone at all, so "2026-12-18 14:00:00" means two in the afternoon in
 * Kuwait and nowhere else. `new Date()` on that form reads it in the *browser's* zone, and
 * converting the result into Asia/Kuwait then adds the offset a second time: a reader in London
 * saw an hourly axis drawn three hours late, which is the one thing naming the timezone
 * explicitly was supposed to prevent.
 *
 * So: a string that named a zone is an instant and is shown in the business zone. A string that
 * did not is read as UTC and shown as UTC, which makes the fields displayed the fields written,
 * whatever the reader's machine is set to.
 */
function wallClock(value) {
    const text = String(value).trim();

    if (/([Zz]|[+-]\d{2}:?\d{2})$/.test(text)) return { at: new Date(text), zone: toldBy.value };

    return { at: new Date(`${text.replace(' ', 'T')}Z`), zone: 'UTC' };
}

/**
 * 13 Dec 2026.
 *
 * A date-only value is a calendar date, not an instant, and is shown in UTC for the reason
 * `wallClock` states one paragraph above: `new Date('2026-06-12')` is midnight UTC, so drawing
 * it in a zone behind UTC prints the day before. An invoice date, a due date and a payment date
 * all arrive as `->toDateString()`, so every one of them would have shifted — the handset has
 * always been right about this, which is the kind of disagreement nobody notices until two
 * screens are read side by side.
 *
 * Asia/Kuwait, the shipped default, is ahead of UTC and so was never wrong. That makes this a
 * latent bug rather than one the owner can see today, and it is fixed on those terms.
 */
export function formatDate(value, locale = 'en') {
    if (!value) return '—';

    const dateOnly = /^\d{4}-\d{2}-\d{2}$/.test(String(value).trim());

    return dtf(locale, { day: 'numeric', month: 'short', year: 'numeric' }, dateOnly ? 'UTC' : toldBy.value)
        .format(new Date(value));
}

/**
 * A calendar day beside others: `13 Dec`, and `13 Dec 2027` where its year would be missed. It is read rightly without it in the year
 * being lived, and within two months of today on the other side of the turn of the year; a day of this year that could be taken for
 * such a one, ten months away, keeps its year. The app writes its lists by the same rule (`Formats.goesWithoutYear`).
 */
export function formatDay(value, locale = 'en') {
    if (!value) return '—';
    const [day, today] = [String(value).slice(0, 10), dayIn(new Date())], apart = Math.abs(Date.parse(day) - Date.parse(today)) / 86_400_000;

    return apart <= (day.slice(0, 4) === today.slice(0, 4) ? 300 : 60) ? dtf(locale, { day: 'numeric', month: 'short' }, 'UTC').format(new Date(day)) : formatDate(value, locale);
}

/**
 * Two calendar dates as one range: "Dec 23, 2025 – Dec 22, 2026".
 *
 * One string rather than two dates with a mark between them, because in Arabic the paragraph's
 * direction would decide which of the two comes first.
 */
export function formatDateRange(from, to, locale = 'en') {
    if (!from || !to) return formatDate(from || to, locale);

    return dtf(locale, { day: 'numeric', month: 'short', year: 'numeric' }, 'UTC')
        .formatRange(new Date(from), new Date(to));
}

/** Two months as one range, for a period of whole months that is no quarter: "Feb – Apr 2026". */
export function formatMonthRange(from, to, locale = 'en') {
    return dtf(locale, { month: 'short', year: 'numeric' }, 'UTC')
        .formatRange(new Date(`${from}-01`), new Date(`${to}-01`));
}

/**
 * A time bucket, named at the grain it was aggregated to.
 *
 * A monthly bucket is a month, not the first day of one: "Dec 2026" is what the figure is
 * about, and "01 Dec 2026" invites a reader to think the whole month's revenue landed on
 * the first. `long` spells the month out where the label stands alone in a sentence.
 *
 * @param {string|null} value
 * @param {string|null} grain  hour | day | week | month | quarter | year
 * @param {string} locale
 * @param {{ long?: boolean }} options
 */
export function formatBucket(value, grain, locale = 'en', { long = false } = {}) {
    if (!value) return '';
    const { at, zone } = wallClock(value);

    if (grain === 'hour') return dtf(locale, { hour: 'numeric' }, zone).format(at);
    if (grain === 'year') return String(value).slice(0, 4);
    if (grain === 'month' || grain === 'quarter') {
        return dtf(locale, { month: long ? 'long' : 'short', year: long ? 'numeric' : '2-digit' }, zone).format(at);
    }
    return dtf(locale, { day: 'numeric', month: long ? 'long' : 'short' }, zone).format(at);
}

/** Jan: under a drawing of one year, which says the year once. */
export const formatMonthOfYear = (value, locale = 'en') => dtf(locale, { month: 'short' }, 'UTC').format(new Date(`${String(value).slice(0, 10)}T00:00:00Z`));

/** 13 Dec 2026, 15:04 */
export function formatDateTime(value, locale = 'en', zone = toldBy.value) {
    if (!value) return '—';
    return dtf(locale, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }, zone).format(new Date(value));
}

/** The calendar day a moment falls on by the clock in view: `2026-12-29`. */
export const dayIn = (moment) => dtf('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date(moment));

/**
 * The calendar day something lies on: a moment by the clock in view, and a day stays the day it is. A moment that is cut after its
 * tenth letter is the day in London, which is a day early here until three in the morning.
 */
export const dayOn = (value) => (String(value).length > 10 ? dayIn(value) : String(value));

/** 15:04 — used where the date is already obvious from context. */
export function formatTime(value, locale = 'en', zone = toldBy.value) {
    if (!value) return '—';
    return dtf(locale, { hour: '2-digit', minute: '2-digit', hour12: false }, zone).format(new Date(value));
}

/** Y-m-d in the business timezone, for sending back to the API. */
export function toApiDate(date) {
    const parts = daysIn('en-CA', {
        timeZone: TZ,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(date);
    const get = (type) => parts.find((p) => p.type === type).value;
    return `${get('year')}-${get('month')}-${get('day')}`;
}

/**
 * "4 minutes ago" — used only for freshness, where the age matters more than the clock
 * time. Everything else shows an absolute timestamp.
 *
 * Takes `tn`, not `t`: "1 min ago" is wrong in English and "قبل 1 دقيقة" is worse in Arabic.
 */
export function formatAge(seconds, tn) {
    if (seconds === null || seconds === undefined) return tn('freshness.never', 0);
    const s = Math.max(0, Math.round(seconds));
    if (s < 60) return tn('freshness.secondsAgo', s);
    if (s < 3600) return tn('freshness.minutesAgo', Math.round(s / 60));
    if (s < 86400) return tn('freshness.hoursAgo', Math.round(s / 3600));
    return tn('freshness.daysAgo', Math.round(s / 86400));
}

/** Counts and quantities: grouped, no currency, locale separators. */
export function formatNumber(value, { locale = 'en', decimals = 0 } = {}) {
    if (value === null || value === undefined || value === '') return '—';
    const asString = String(value);
    // Quantities also arrive as decimal strings ("3269.000000"); trim to the places asked
    // for rather than parsing, so a six-decimal quantity does not render as 3269.000000.
    if (asString.includes('.')) {
        const [int, frac] = asString.split('.');
        const trimmed = decimals > 0 ? `${int}.${frac.slice(0, decimals).padEnd(decimals, '0')}` : int;
        return numbersIn(locale, {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals,
        }).format(Number(trimmed));
    }
    return numbersIn(locale, {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }).format(Number(asString));
}

/**
 * How many decimals a quantity is written with: those that carry a digit, never more than three, and
 * beyond them only as many as it takes for what is there not to read as nothing.
 *
 * The server names the decimals of an amount and not those of a quantity, which Odoo keeps at six
 * places. Written with none, two and a half kilograms read as two and half a kilogram as nothing.
 */
export function quantityDecimals(value, most = 3) {
    const [, fraction = ''] = String(value ?? '').split('.');
    const carried = fraction.replace(/0+$/, '').length;
    let places = Math.min(carried, most);
    while (places < carried && !/[1-9]/.test(roundDecimalString(String(value), places))) places += 1;

    return places;
}

/**
 * Add decimal strings exactly, in minor units.
 *
 * Money arrives from the API as a decimal string precisely so that nothing on the way to the
 * screen has to go through a binary float. A total built with `+` reopens that door — three
 * KWD buckets can add up to 94912.09999999999 — so the parts are scaled to integers, summed
 * as BigInt and written back out. Anything that is not a plain decimal makes the whole sum
 * null, because a total missing one of its parts reads as a smaller debt than the real one.
 *
 * @param {Array<string|number>} values
 * @param {number} decimals Places to keep, the currency's own precision.
 * @returns {string|null}
 */
export function sumDecimalStrings(values, decimals = 2) {
    const scale = 10n ** BigInt(decimals);
    let total = 0n;

    for (const value of values) {
        const match = /^(-?)(\d+)(?:\.(\d*))?$/.exec(String(value ?? '').trim());
        if (!match) return null;

        const [, sign, whole, fraction = ''] = match;
        const digits = fraction.slice(0, decimals).padEnd(decimals, '0');
        const minor = BigInt(whole) * scale + BigInt(digits || '0');
        total += sign === '-' ? -minor : minor;
    }

    const negative = total < 0n;
    const digits = (negative ? -total : total).toString().padStart(decimals + 1, '0');
    const whole = digits.slice(0, digits.length - decimals);
    const fraction = decimals > 0 ? `.${digits.slice(digits.length - decimals)}` : '';

    return `${negative ? '-' : ''}${whole}${fraction}`;
}

/** Clamp a percentage string to 0–100 for a progress bar's width. */
export function progressWidth(percentString) {
    const n = Number(percentString);
    if (!Number.isFinite(n)) return 0;
    return Math.min(100, Math.max(0, n));
}

/** Facts of different kinds as one string, a city and its country: a comma and never an "and". */
export function formatFacts(facts, locale = 'en') {
    return facts.filter(Boolean).join(locale === 'ar' ? '، ' : ', ');
}

/**
 * Join items into a list in the reader's language.
 *
 * English separates with a comma, Arabic joins the last pair with و, and hard-coding either
 * leaves the other language reading like a translation nobody finished. Intl knows both.
 *
 * @param {Array<string|null|undefined>} items
 * @param {string} locale
 * @returns {string}
 */
export function formatList(items, locale = 'en') {
    return joined(items, locale, { style: 'short', type: 'unit' });
}

/** The same where it is one of them and nobody knows which: "A, B or C". */
export function formatChoice(items, locale = 'en') {
    return joined(items, locale, { style: 'long', type: 'disjunction' });
}

/**
 * A name in Latin letters stands apart in an Arabic list, or the word that joins it to the next is drawn on its wrong side. A list that
 * begins with one says first that it is read from the right, for a cell that asks its first letter would turn all of it round. In English
 * the names may come set apart already, and a list keeps the way it is read.
 */
function joined(items, locale, how) {
    const clean = (items ?? []).filter((item) => item !== null && item !== undefined && item !== '').map(String)
        .map((item) => (locale === 'ar' && /^[A-Za-z]/.test(item) ? `\u2068${item}\u2069` : item));

    try {
        const list = listsIn(locale, how).format(clean);

        return locale === 'ar' && clean.length > 1 && list.startsWith('\u2068') ? `\u200f${list}` : list;
    } catch {
        return clean.join(', ');
    }
}
