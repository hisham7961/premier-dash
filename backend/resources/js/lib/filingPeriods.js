/*
 * The filing periods a tax screen may ask for.
 *
 * Two screens in the Legal Center take a period — the sales-tax position and the other tax types
 * — and both take the SAME one, because they are two halves of one filing question and a reader
 * comparing them across different windows is comparing nothing. This module is the single
 * derivation of that menu.
 *
 * ## Why a menu at all, and why these entries
 *
 * Every other screen in this product takes the shared analytics range. A tax figure does not:
 * "last 30 days" is not a period anybody files, and the server refuses to default the period at
 * all for the same reason — the first thing anybody does with a tax figure is copy it onto a
 * return, and a figure under a period nobody chose is the worst thing to copy.
 *
 * So the menu is calendar quarters and calendar years, newest first, and never a preset.
 *
 * ## Why the browser may derive it
 *
 * This is a menu and not an answer. The server validates what comes back — both dates required,
 * `to` not before `from`, and no span over 1,096 days — so a clock skewed by a day offers a
 * slightly different menu and never a wrong figure. Derived from a date the caller passes rather
 * than from the clock, so a test states the period it means instead of depending on the day it
 * runs; the handset's `FilingPeriod.around()` takes the same argument for the same reason.
 */

const pad = (n) => String(n).padStart(2, '0');

/**
 * The last eight calendar quarters and the last three calendar years, newest first.
 *
 * `from` and `to` are inclusive `Y-m-d` strings, which is the shape the server validates. A
 * quarter's last day is read off a real date rather than from a table of month lengths, so
 * February answers 28 or 29 without this module knowing which.
 *
 * @param {Date} [now] the day the menu is drawn for; defaults to this moment
 * @returns {Array<{key: string, kind: 'quarter'|'year', year: number, quarter?: number, from: string, to: string}>}
 */
export function filingPeriods(now = new Date()) {
    const year = now.getUTCFullYear();
    const quarter = Math.floor(now.getUTCMonth() / 3);
    const out = [];

    for (let back = 0; back < 8; back += 1) {
        const q = ((quarter - back) % 4 + 4) % 4;
        /*
         * `Math.floor` of a negative quotient, which is what carries the year back when the
         * count crosses January: in Q1, four steps back is Q1 of the previous year and not Q1 of
         * this one. Truncation towards zero would leave both in the same year and the menu would
         * offer the same quarter twice.
         */
        const y = year + Math.floor((quarter - back) / 4);
        const first = q * 3 + 1;
        const lastDay = new Date(Date.UTC(y, first + 2, 0)).getUTCDate();

        out.push({
            key: `${y}-Q${q + 1}`,
            kind: 'quarter',
            year: y,
            quarter: q + 1,
            from: `${y}-${pad(first)}-01`,
            to: `${y}-${pad(first + 2)}-${pad(lastDay)}`,
        });
    }

    for (let back = 0; back < 3; back += 1) {
        const y = year - back;
        out.push({ key: `${y}`, kind: 'year', year: y, from: `${y}-01-01`, to: `${y}-12-31` });
    }

    return out;
}

/**
 * One period as the reader reads it.
 *
 * A year is an identifier, not a quantity: `2026`, never `2,026`. The translations group digits —
 * which is right for every figure on these screens and wrong for the one number on them nobody
 * would ever add up — so the year is interpolated as it was written.
 *
 * @param {{kind: string, year: number, quarter?: number}} row
 * @param {(key: string, params?: Record<string, string>) => string} t
 */
export function filingPeriodLabel(row, t) {
    return row.kind === 'year'
        ? t('legal.tax.periodYear', { year: String(row.year) })
        : t('legal.tax.periodQuarter', { quarter: String(row.quarter), year: String(row.year) });
}

/**
 * The period a key names, or the newest one.
 *
 * Falling back to the newest rather than to nothing: a screen whose stored key has aged out of
 * the menu — a bookmark from four quarters ago — shows the current quarter instead of an empty
 * figure region, and the heading above the figures says which period it is.
 *
 * @param {Array<{key: string}>} periods
 * @param {string|null} key
 */
export function filingPeriodFor(periods, key) {
    return periods.find((row) => row.key === key) ?? periods[0];
}
