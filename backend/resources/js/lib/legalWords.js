/*
 * What the pages about papers and letters say in words: a name in the reader's language, how long is
 * left, and why something was refused.
 */
import { decimalsOf, formatDecimal } from './money.js';
import { formatDate } from './format.js';
import { isAvailable } from './metric.js';

/** The words written for this language, or the other language's where there are none. */
export const inLanguage = (locale, english, arabic) => (locale === 'ar' ? arabic || english : english || arabic) || null;

/** A name inside a sentence: kept whole, and in its own direction whichever way the sentence runs. */
export const named = (name) => (name ? `\u2068${name}\u2069` : '');

export const nameOf = (thing, locale) => (thing ? inLanguage(locale, thing.name, thing.name_ar) : null);

/** A paper's title, or null where it names a party this reader may not see. */
export const titleOf = (row, locale) => (row?.masked ? null : inLanguage(locale, row?.title, row?.title_ar));

/** A letter's subject, or null where it is withheld from this reader. */
export const subjectOf = (row, locale) => (row?.masked ? null : inLanguage(locale, row?.subject, row?.subject_ar));

/** A count the server sent as a plain number, as the figure a strip prints. */
export const counted = (number) => (Number.isInteger(number) ? { state: 'ok', value: number } : null);

/**
 * Which of a list's views the filters in the address amount to: the most particular one they satisfy,
 * or null for a list narrowed in some way of the reader's own.
 *
 * @param {Record<string, Record<string, string>>} views what each view asks for
 */
export function viewOf(views, filters) {
    return Object.entries(views)
        .filter(([, asks]) => Object.entries(asks).every(([name, value]) => filters[name] === value))
        .sort(([, a], [, b]) => Object.keys(b).length - Object.keys(a).length)[0]?.[0] ?? null;
}

/** What a paper is, and whether anybody has settled it. `kind` is the name of its classification. */
export function kindText(row, kind, t) {
    if (!row.classification_is_suggested) return kind;

    return row.classification === 'unclassified' ? t('legal.document.unrecognised') : t('legal.document.suggested', { kind });
}

/** What became of a paper's file, as the last part of its key in `legal.document.file`. */
export const fileKey = (row) => (row?.bytes_discarded_at ? 'removed' : row?.extraction_state ?? 'none');

/** How a banner announces a file nobody can read, where it is not a warning. One whose time ended is as it should be. */
export const FILE_NOTE = { quarantined: { tone: 'danger' }, waiting: { tone: 'info', icon: 'i' }, removed: { tone: 'info', icon: 'i' } };

/** Shut for everybody: the malware scan found something in it, or has not looked at it yet. */
export const isShut = (row) => ['quarantined', 'waiting'].includes(row?.scan_state);

/** Days to a day, as a whole number, or null where no day is counted to. */
export function daysTo(metric) {
    return isAvailable(metric) ? Number(metric.value) : null;
}

/**
 * How long a paper still has, or why nobody can say.
 *
 * @returns {{text: string, tone: 'danger'|'warning'|null}}
 */
export function endsIn(expiry, { t, tn }) {
    if (!expiry?.expires_on) return { text: t('legal.document.ends.none'), tone: null };
    if (expiry.proposed) return { text: t('legal.document.ends.unconfirmed'), tone: 'warning' };

    const days = daysTo(expiry.days_remaining);
    const tone = { lapsed: 'danger', lapsing: 'warning' }[expiry.position] ?? null;

    if (days === null) return { text: t('legal.document.ends.none'), tone: null };
    if (days === 0) return { text: t('legal.document.ends.today'), tone };

    return { text: days > 0 ? tn('legal.document.ends.in', days) : tn('legal.document.ends.ago', -days), tone };
}

/**
 * Where a letter's answer stands: days left, days late, or why no day is counted.
 *
 * @returns {{text: string, tone: 'danger'|'warning'|null}}
 */
export function answerBy(deadline, { t, tn }, soon = 14) {
    const days = daysTo(deadline?.days_remaining);

    if (deadline?.position === 'overdue') return { text: tn('legal.letter.position.overdue', -days), tone: 'danger' };
    if (deadline?.position === 'due') {
        return {
            text: days === 0 ? t('legal.letter.position.today') : tn('legal.letter.position.due', days),
            tone: days <= soon ? 'warning' : null,
        };
    }

    const open = ['unconfirmed', 'not_counted', 'not_read', 'none_found'].includes(deadline?.position);

    return { text: t(`legal.letter.position.${deadline?.position ?? 'not_read'}`), tone: open ? 'warning' : null };
}

/** "21 calendar days from the day it was received", for a period a paper states. */
export function periodText(period, { t, tn }) {
    return `${tn(`legal.document.period.${period.day_type ?? 'unstated'}`, period.days)} ${t(`legal.document.runsFrom.${period.runs_from ?? 'unstated'}`)}`;
}

/** What a paper says of one thing, as a reader reads it. Null where the words are withheld. */
export function valueText(value, { t, tn, locale }) {
    if (!value) return null;
    if (value.date) return formatDate(value.date, locale);
    if (value.amount) return `${formatDecimal(value.amount, { decimals: decimalsOf(value.amount), locale })} ${value.currency}`;

    return value.days ? periodText(value, { t, tn }) : value.number ?? value.name ?? null;
}

/** Where in a paper something is written: "Clause 2.1: Page 2, line 4". */
export function placeOf({ cited_page: page, cited_line: line, cited_section: section }, t) {
    let place = null;

    if (page && line) place = t('legal.document.place.line', { page, line });
    else if (page) place = t('legal.document.place.page', { page });
    else if (line) place = t('legal.document.place.onlyLine', { line });

    return section && place ? t('legal.document.place.section', { section, place }) : place;
}
