/*
 * Reading what the audit answers: the words written for this reader, each reason once, and what
 * became of each check.
 */
import { formatDate, formatDateRange, formatFacts, formatList, formatNumber } from './format.js';
import { daysIn } from './intl.js';
import { lengthOf } from './recoveries.js';

export const inLanguage = (locale, english, arabic) => (locale === 'ar' ? arabic || english : english || arabic) || null;

export const counted = (number) => ({ state: 'ok', value: number });

/**
 * What became of each check over one stretch of the books, kept apart: finding nothing, having
 * nothing to look at, and not being able to look are three different answers.
 */
export function outcomesOf(checks) {
    const of = (state) => checks.filter((check) => check.state === state);
    const unread = of('not_checked');

    return {
        found: of('found'),
        clean: of('clean'),
        nothingOfTheKind: unread.filter((check) => check.code === 'nothing_to_examine'),
        notMade: unread.filter((check) => check.code !== 'nothing_to_examine'),
        notReached: of('not_attempted'),
    };
}

/** A stretch no record is held for: every check says so of itself, and there is one thing to tell. */
export const holdsNothing = ({ checks }) => checks.length > 0 && checks.every(({ state, code }) => state === 'not_checked' && code === 'outside_coverage');

/** How many of the checks looked at these books, whatever they found there. */
export const madeCount = (checks) => checks.filter((check) => check.state === 'found' || check.state === 'clean').length;

/**
 * Things that share a reason, under it once.
 *
 * @template T
 * @param {T[]} rows each with `reason` and `reason_ar`
 * @returns {Array<{reason: string, rows: T[]}>} the reason most rows share first
 */
export function byReason(rows, locale) {
    const groups = new Map();

    for (const row of rows) {
        const reason = inLanguage(locale, row.reason, row.reason_ar) ?? '';
        const group = groups.get(reason) ?? { reason, rows: [] };
        group.rows.push(row);
        groups.set(reason, group);
    }

    return [...groups.values()].sort((a, b) => b.rows.length - a.rows.length);
}

/** What several rows all say, to be said once over them. Null where they differ, or there is only one. */
export function saidByAll(rows, said) {
    const words = rows.length > 1 ? said(rows[0]) : null;

    return words && rows.every((row) => said(row) === words) ? words : null;
}

/** `2024` for a whole year, and the days themselves for part of one. */
export function stretchLabel({ from, to }, locale) {
    const year = String(from).slice(0, 4);

    return from === `${year}-01-01` && to === `${year}-12-31` ? year : formatDateRange(from, to, locale);
}

/** `2024-Q3`, `2024-03` or `2024`, as a person writes it. */
export function periodLabel(key, { t, locale }) {
    const [year, part] = String(key).split('-');

    if (part === undefined) return year;
    if (part.startsWith('Q')) return t('legal.tax.periodQuarter', { quarter: part.slice(1), year });

    return monthLabel(key, locale);
}

/** What the past can be compared for, in the order somebody is asked. */
export const SUBJECTS = ['sales_tax', 'purchase_tax', 'withholding_tax', 'profit_tax', 'duties'];

/** How long a period of one may be. Nothing to choose where there is one length only. */
export const lengthsFor = (subject) => (['profit_tax', 'duties'].includes(subject) ? [] : ['month', 'quarter', 'year']);

/** The tax on sales goes forward while somebody looks at it. The server carries the others by itself. */
export const goesOnAlone = (subject) => subject !== 'sales_tax';

/**
 * What the periods of one comparison are called: `(key) => string`.
 *
 * The key of a company's own financial year names no days, and two companies begin theirs on different
 * ones, so such a year is called by its first and last day.
 */
export function periodNames({ period_frequency: by, periods }, { t, locale }) {
    const own = new Map(by === 'financial_year' ? periods.map(({ key, start, end }) => [key, stretchLabel({ from: start, to: end }, locale)]) : []);

    return (key) => own.get(key) ?? periodLabel(key, { t, locale });
}

const dayAfter = (day) => new Date(Date.parse(`${day}T00:00:00Z`) + 86_400_000).toISOString().slice(0, 10);
const monthOf = (day) => Number(day.slice(0, 4)) * 12 + Number(day.slice(5, 7)) - 1;

/** The days a duty was about: a month, a quarter or a year by its name where they are a whole one. */
export function daysLabel({ from, to }, { t, locale }) {
    const next = dayAfter(to);
    const months = from.endsWith('-01') && next.endsWith('-01') ? monthOf(next) - monthOf(from) : null;

    if (months === 1) return monthLabel(from.slice(0, 7), locale);
    if (months === 3 && monthOf(from) % 3 === 0) return periodLabel(`${from.slice(0, 4)}-Q${(monthOf(from) % 12) / 3 + 1}`, { t, locale });

    return stretchLabel({ from, to }, locale);
}

/** How a duty of a past year can stand, what wants a look first. */
export const STANDS = ['nothing_on_record', 'not_met', 'after_its_day', 'not_settled', 'on_record', 'not_due_yet', 'excused', 'not_reached'];

export const STANDS_TONES = { nothing_on_record: 'warning', not_met: 'danger', after_its_day: 'warning', on_record: 'positive' };

const TO_LOOK_AT = STANDS.slice(0, 4);

export const wantsALook = ({ compared }) => TO_LOOK_AT.some((state) => (compared?.counts[state] ?? 0) > 0);

/** How long the work has taken, and while it goes on, about how long it still needs. */
export function timeLines({ state, time: { spent_seconds: spent, left_seconds: left } }, { t, tn }) {
    const time = spent < 60 ? t('legal.audit.law.time.short') : lengthOf(Math.round(spent / 60), tn);

    return state === 'open'
        ? [
            t('legal.audit.law.time.spent', { time }),
            ...(left === null ? [] : [t('legal.audit.law.time.left', { time: lengthOf(Math.max(1, Math.ceil(left / 60)), tn) })]),
        ]
        : [t('legal.audit.law.time.took', { time })];
}

/** How many periods could not be compared, or that none could, where there is anything to say of it. */
export function notComparedLine({ total, examined, not_checked: notCompared }, { tn, locale }) {
    if (notCompared === 0) return null;

    return tn(`legal.audit.law.${examined === 0 && notCompared === total ? 'noneCompared' : 'someNotCompared'}`, notCompared, {
        n: formatNumber(notCompared, { locale }),
    });
}

/** `2026-03` as "Mar 2026". */
export function monthLabel(key, locale) {
    return daysIn(locale, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${key}-01T00:00:00Z`));
}

const after = (month) => new Date(Date.UTC(Number(month.slice(0, 4)), Number(month.slice(5)), 1)).toISOString().slice(0, 7);

/** The months a finding is about, each unbroken run of three or more by its first and last. */
export function monthsLabel(months, { t, locale }) {
    const runs = [];

    for (const month of months) {
        if (runs.length > 0 && after(runs.at(-1).at(-1)) === month) runs.at(-1).push(month);
        else runs.push([month]);
    }

    return formatList(runs.flatMap((run) => (run.length < 3
        ? run.map((month) => monthLabel(month, locale))
        : [t('legal.audit.finding.span', { from: monthLabel(run[0], locale), to: monthLabel(run.at(-1), locale) })])), locale);
}

const ACCOUNT_THEN = /^(\S+) (\d{4}-\d{2})(-\d{2})?$/;

/** What the books call the record: a month in words, and nothing where a finding is about no record. */
export const recordName = ({ kind, reference }, locale) => {
    if (kind === 'month' && reference) return monthLabel(reference, locale);
    // An account and its month, or its statement and the day of it: the server writes both as one, and a day is read as a day.
    const [, account, month, day] = ACCOUNT_THEN.exec(reference ?? '') ?? [];
    if (!account) return reference || null;

    // In Arabic the line begins from the right, or the Latin letters of the account would turn the date behind it round.
    return formatFacts([locale === 'ar' ? `\u200f${account}\u200f` : account, day ? formatDate(month + day, locale) : monthLabel(month, locale)], locale);
};

/** A document is known by its number. An account, a month and a product go by a name, and a name is read as words. */
const NAMED_IN_WORDS = ['account', 'account_month', 'month', 'product'];

export const knownByNumber = ({ kind, reference }) => Boolean(reference) && !NAMED_IN_WORDS.includes(kind) && !ACCOUNT_THEN.test(reference);

export const SEVERITY_TONES = { urgent: 'danger', notable: 'warning', informational: 'neutral' };

/** The page of the record a finding is about. */
const RECORD_PAGES = { invoice: '/invoices', payment: '/payments', order: '/orders', purchase_order: '/purchase-orders', product: '/legal/products' };

export const recordPage = (link) => (link && RECORD_PAGES[link.type] ? `${RECORD_PAGES[link.type]}/${link.id}` : null);

/** What there is to say of a tax no finding is about, in both languages where the server has the words. Null where a finding says it. */
export function restOfTax(line, t) {
    if (line.reason) return line.reason;
    // A comparison of an earlier version says the same of a tax on record beside nothing.
    if (line.stands === 'no_tax_came_out' || (line.stands === 'on_record' && line.beside === null)) return { en: t('legal.audit.law.nothingAsked') };
    if (line.stands !== 'on_record') return null;

    return { en: t(`legal.audit.law.beside.${line.beside}`) };
}
