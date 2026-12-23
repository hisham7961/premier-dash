/*
 * What is to be said of one tax of the ledger beside its figures: where the figure comes from, what
 * was added to it or taken off, and how the cash forecast counts it. A sentence each.
 */
import { figure } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange, formatNumber } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { decimalSign, decimalsOf, formatDecimal } from '../../../lib/money.js';

/** The colour beside the word for what kind of liability a tax is. */
export const KIND_TONES = { recorded_liability: 'warning', estimated_obligation: 'info', settled_liability: 'positive', owed_back: 'neutral' };

/** @param {{t: Function, tn: Function, locale: string, period: {from: string, to: string}}} of the page's words and the period it shows */
export function balanceRemarks(row, { t, tn, locale, period }) {
    const word = (key, params) => t(`legal.taxLedger.balances.${key}`, params);
    const day = (on) => formatDate(on, locale);
    const said = ({ value, currency }) => figure(formatDecimal(value, { decimals: decimalsOf(value), locale }), currency);
    const amount = (key, metric) => isAvailable(metric) && decimalSign(metric.value) !== 0 && word(key, { amount: said(metric) });
    const handedIn = row.filing?.submitted_on;

    return [
        (row.period.from !== period.from || row.period.to !== period.to) && word('forDays', { days: formatDateRange(row.period.from, row.period.to, locale) }),
        row.basis === 'assessed' && row.assessment && word('assessed', { on: day(row.assessment.happened_on) }),
        row.basis === 'filed' && handedIn && word('filed', { on: day(handedIn) }),
        row.basis === 'worked_out' && (handedIn ? word('filedSilent', { on: day(handedIn) }) : word('workedOut')),
        row.turned_down && word('turnedDown'),
        row.duty?.applies === 'unknown' && word('open'),
        row.in_books && word(row.in_books.waits ? 'named' : 'inBooks', { number: asWritten(row.in_books.number) }),
        inLocale({ said: row.in_books?.said?.en, said_ar: row.in_books?.said?.ar }, 'said', locale),
        row.beyond_books && amount('beyondBooks', row.beyond_books),
        ...(row.entries_offered ?? []).map((entry) => word('offered', { number: asWritten(entry.number), on: day(entry.dated), amount: said({ value: entry.amount, currency: entry.currency }) })),
        amount('saidPaid', row.said_paid),
        amount('charged', row.charged),
        amount('charge', row.charge),
        amount('removed', row.removed),
        amount('givenBack', row.given_back),
        amount('awaited', row.awaited),
        row.waiting > 0 && tn('legal.taxLedger.balances.waiting', row.waiting, { n: formatNumber(row.waiting, { locale }) }),
        ['beyond_its_parts', 'in_its_parts', 'in_a_longer_period'].includes(row.counted_how) && word(`counted.${row.counted_how}`),
        row.overlaps && word('overlaps'),
        row.known_later && word('knownLater'),
    ].filter(Boolean);
}
