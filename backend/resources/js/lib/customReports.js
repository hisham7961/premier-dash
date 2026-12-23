/*
 * A report put together here, in words: what it shows, how it is split and over which days.
 */
import { inLocale } from './bilingual.js';
import { formatDateRange, formatList } from './format.js';

/** The periods an authority asks about. The report may hold another one, set elsewhere. */
export const PERIODS = ['last_month', 'last_quarter', 'last_year', 'this_month', 'this_quarter', 'this_year'];

export const periodWords = ({ range, start, end }, { t, locale }) => (range === 'custom' ? formatDateRange(start, end, locale) : t(`range.${range}`));

/** Read by a program, which is told what the file looks like by its schema. */
export const isForAProgram = (format) => ['xml', 'json'].includes(format);

/** What a role does not open is counted among the figures and not named. */
const named = (rows, { t, locale }) => formatList(rows.map((row) => (row.withheld ? t('legal.filing.reports.withheld') : inLocale(row, 'label', locale))), locale);

export function madeOf(report, words) {
    const figures = named(report.figures, words);

    return report.grouping.length > 0
        ? words.t('legal.filing.reports.by', { figures, grouping: named(report.grouping, words) })
        : figures;
}

/** A figure as the server wrote it. Anything else in its place is the reason there is none. */
export const isFigure = (cell) => /^-?\d+(\.\d+)?$/.test(String(cell ?? ''));
