/*
 * How the risk register and the case file put their records into words and colours.
 *
 * A colour here only ever repeats the word beside it.
 */
import { isolateFigures } from '../components/figureText.js';
import { daysIn } from './intl.js';

const ZONE = window.__PREMIER__?.timezone ?? 'Asia/Kuwait';

/* What each menu of the register offers, the gravest or the surest first. */
export const SEVERITIES = ['critical', 'high', 'medium', 'low', 'none'];
export const LIKELIHOODS = ['almost_certain', 'likely', 'possible', 'unlikely', 'rare'];
export const STANDINGS = ['possible', 'established', 'determined'];
export const EVIDENCE_KINDS = ['document', 'transaction', 'filing_receipt', 'correspondence', 'calculation', 'external_reference'];
/** Where a person says a thing comes from. The assistant's own mark is not theirs to give. */
export const SOURCES = ['observed', 'asserted', 'verified'];

export const SEVERITY_TONES = { critical: 'danger', high: 'warning', medium: 'info', low: 'neutral', none: 'neutral' };

export const STANDING_TONES = { possible: 'neutral', established: 'warning', determined: 'danger' };

/** The words written for this language, or the other language's where there are none. */
export const inLanguage = (locale, english, arabic) => (locale === 'ar' ? arabic || english : english || arabic) || null;

/** A record's own title, or null where it is withheld from this reader. */
export const titleOf = (row, locale) => (row?.masked ? null : inLanguage(locale, row?.title, row?.title_ar));

/**
 * A name, a title or a sentence somebody wrote, apart from the words around it and whichever way it
 * runs: its full stop stays at its end, and every figure in it in order.
 */
export const nameIn = (name) => (name ? `\u2068${isolateFigures(String(name))}\u2069` : '');

/** A count the server sent as a plain number, as the figure a strip prints. */
export const counted = (number) => (Number.isInteger(number) ? { state: 'ok', value: number } : null);

/** Today where the business is, as the server writes a day. */
export function today(now = new Date()) {
    return daysIn('en-CA', { timeZone: ZONE, year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
}

/** The first day of each stretch a reader may look back over. `any` is older than any record here. */
export function foundFrom(key, day = today()) {
    const [year, month] = day.split('-').map(Number);
    const pad = (number) => String(number).padStart(2, '0');

    if (key === 'year') return `${year}-01-01`;
    if (key === 'quarter') return `${year}-${pad(Math.floor((month - 1) / 3) * 3 + 1)}-01`;
    if (key === 'months12') return `${year - 1}-${pad(month)}-01`;

    return '2000-01-01';
}

/** `state` words for a menu: `[{ value, label }]`. */
export const choices = (values, t, prefix) => (values ?? []).map((value) => ({ value, label: t(`${prefix}.${value}`) }));
