/*
 * Reading what the audit answers: the words written for this reader, each reason once, and what
 * became of each check.
 */
import { formatDateRange, formatList, formatNumber } from './format.js';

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

/** How many periods could not be compared, or that none could, where there is anything to say of it. */
export function notComparedLine({ total, examined, not_checked: notCompared }, { tn, locale }) {
    if (notCompared === 0) return null;

    return tn(`legal.audit.law.${examined === 0 && notCompared === total ? 'noneCompared' : 'someNotCompared'}`, notCompared, {
        n: formatNumber(notCompared, { locale }),
    });
}

/** `2026-03` as "Mar 2026". */
export function monthLabel(key, locale) {
    return new Intl.DateTimeFormat(locale, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${key}-01T00:00:00Z`));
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

/** What the books call the record: a month in words, and nothing where a finding is about no record. */
export const recordName = ({ kind, reference }, locale) => (kind === 'month' && reference ? monthLabel(reference, locale) : reference) || null;

/** A document is known by its number. An account, a month and a product go by a name, and a name is read as words. */
const NAMED_IN_WORDS = ['account', 'account_month', 'month', 'product'];

export const knownByNumber = ({ kind, reference }) => Boolean(reference) && !NAMED_IN_WORDS.includes(kind);

export const SEVERITY_TONES = { urgent: 'danger', notable: 'warning', informational: 'neutral' };

/** The page of the record a finding is about. */
const RECORD_PAGES = { invoice: '/invoices', payment: '/payments', order: '/orders', purchase_order: '/purchase-orders', product: '/legal/products' };

export const recordPage = (link) => (link && RECORD_PAGES[link.type] ? `${RECORD_PAGES[link.type]}/${link.id}` : null);
