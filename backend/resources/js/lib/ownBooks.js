/*
 * The books a company keeps here, as its page and the phone say them: who had a record in hand, how far
 * it is on its way, and how far a month is known to be complete. A colour only repeats the word beside it.
 */
import { formatBucket, formatDate, formatDateRange, formatNumber } from './format.js';
import { asWritten } from './bilingual.js';
import { inLanguage, nameIn } from './legalRisk.js';

export const TONES = {
    draft: 'neutral', read: 'info', handed_in: 'info', reviewed: 'info', sent_back: 'warning', accepted: 'positive', discarded: 'neutral', withdrawn: 'neutral',
    no_data: 'warning', partial: 'warning', unverified: 'warning', reconciled: 'info', approved: 'positive',
};

export const BOOKS_RIGHTS = ['prepare', 'record', 'review', 'approve', 'export', 'view_statements', 'view_sensitive'].map((one) => `books.${one}`);

const account = (one) => [one?.name, one?.code].filter(Boolean).join(' ');
export const monthName = (month, locale) => formatBucket(`${month}-01`, 'month', locale, { long: true });
export const paperName = (document, { t, locale }) => (document ? (document.title_masked ? t('legal.record.paperWithheld') : inLanguage(locale, document.title, document.title_ar)) : null);

/** What a record is called in a list of records of every kind. */
export function recordName(one, { t, locale }) {
    if (one.kind === 'file') return one.file_name;
    if (one.kind === 'nothing_booked') return t('legal.books.hand.nothing', { days: formatDateRange(one.from, one.to, locale) });

    return one.description ?? t('legal.books.entry.between', { debit: one.debit?.name, credit: one.credit?.name });
}

/** Who had it in hand so far, each with the day, and what they said when they sent it back. */
export function wayOf(one, { t, locale }) {
    const said = (key, who, at, more = {}) => (at ? t(`legal.books.hand.${key}`, { who: nameIn(who), on: formatDate(at, locale), ...more }) : null);

    return [
        one.prepared_by ? t('legal.books.hand.preparedBy', { who: nameIn(one.prepared_by) }) : null,
        said('reviewedBy', one.reviewed_by, one.reviewed_at),
        said('approvedBy', one.approved_by, one.approved_at),
        one.before_the_rule ? t('legal.books.hand.beforeTheRule') : null,
        one.sent_back ? { text: said('sentBackBy', one.sent_back.by, one.sent_back.at, { why: asWritten(one.sent_back.reason) }), tone: 'danger' } : null,
        one.is_there_already ? { text: t('legal.books.hand.thereAlready'), tone: 'danger' } : null,
    ].filter(Boolean);
}

/** An entry, its days or its lines, and what it rests on. */
export function contentsOf(one, words) {
    const { t, tn, locale } = words;
    const rests = [one.source_note, paperName(one.document, words)].filter(Boolean).map((what) => t('legal.books.entry.restsOn', { what }));

    if (one.kind === 'file') {
        return [one.from ? formatDateRange(one.from, one.to, locale) : null, tn('legal.books.lines', one.rows.new, { n: formatNumber(one.rows.new, { locale }) }), ...rests].filter(Boolean);
    }

    if (one.kind === 'nothing_booked') return rests;

    return [
        t('legal.books.entry.sides', { debit: account(one.debit), credit: account(one.credit) }),
        one.reference ? t('legal.books.entry.numbered', { on: formatDate(one.date, locale), number: one.reference }) : formatDate(one.date, locale),
        one.reverses ? t('legal.books.entry.reverses', { on: formatDate(one.reverses.date, locale), why: one.reversal_reason }) : null,
        ...rests,
    ].filter(Boolean);
}
