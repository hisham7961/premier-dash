/*
 * How a table of records is read.
 *
 * A statement is lines under headings with totals below them, and so is a list of what was done with
 * one party after another. A ledger is entries under the account they were posted to. Drawn as a
 * plain table either one repeats the company and the account on every row until the figures are out
 * of sight, and shows a heading as a figure nobody has.
 */

import { asWritten } from './bilingual.js';

export const STATEMENT = 'statement';
export const LEDGER = 'ledger';
export const RECORDS = 'records';

/** @param {Array<{id: string}>} columns as the report declares them */
export function shapeOf(columns) {
    const has = (id) => columns.some((column) => column.id === id);

    if (has('line') || has('party')) return STATEMENT;

    return ['account', 'entry', 'debit', 'credit', 'balance'].every(has) ? LEDGER : RECORDS;
}

/**
 * The lines of a statement. Where every row names the party it was with, so that a file can be read
 * from any row of it, that party is a heading over its rows and is not said again on each.
 *
 * @param {Array<{id: string}>} columns
 * @param {object[]} rows
 * @returns {{ columns: Array<{id: string}>, rows: object[] }}
 */
export function linesOf(columns, rows) {
    if (columns.some(({ id }) => id === 'line')) return { columns, rows };

    const lines = [];
    let over = null;

    for (const { party, party_ar, basis, basis_ar, document, document_ar, note, note_ar, ...row } of rows) {
        const whose = party ? JSON.stringify([row.company, party]) : null;

        if (whose && whose !== over) {
            lines.push({ company: row.company, level: 'heading', line: asWritten(party), line_ar: asWritten(party_ar), note: basis, note_ar: basis_ar });
        }

        over = whose;
        // What the list could not cover is a line of its own words.
        lines.push(document ? { ...row, line: document, line_ar: document_ar, note, note_ar } : { ...row, line: note, line_ar: note_ar });
    }

    return {
        columns: columns
            .filter(({ id }) => !['party', 'basis'].includes(id))
            .map((column) => (column.id === 'document' ? { ...column, id: 'line' } : column)),
        rows: lines,
    };
}

/**
 * The rows as each company's own, in the order they came, with the currency where all of them share
 * one. A company whose rows are in two has none here, and each figure then says its own.
 *
 * @param {object[]} rows
 * @returns {Array<{ key: number, company: string|null, currency: string|null, rows: object[] }>}
 */
export function booksOf(rows) {
    const books = [];

    for (const [at, row] of rows.entries()) {
        if (books.at(-1)?.company !== row.company) books.push({ key: at, company: row.company, rows: [] });

        books.at(-1).rows.push({ ...row, key: at });
    }

    return books.map((book) => {
        const currencies = new Set(book.rows.map((row) => row.currency).filter(Boolean));

        return { ...book, currency: currencies.size === 1 ? [...currencies][0] : null };
    });
}

/** A company's entries under the accounts they were posted to, in the order they came. */
export function accountsOf(entries) {
    const accounts = [];

    for (const entry of entries) {
        const last = accounts.at(-1);

        if (last?.code !== entry.account || last?.name !== entry.account_name) {
            accounts.push({ key: entry.key, code: entry.account, name: entry.account_name, entries: [] });
        }

        accounts.at(-1).entries.push(entry);
    }

    return accounts;
}

/** A total the platform names itself, by the sentence it sends in English whatever the reader's language: `Total assets`, `Total equity`. */
export const isWhole = (row) => row.level === 'total' && /^Total /.test(row.line ?? '');

/** What the books lack to agree with themselves. It is an answer to nothing and a thing to be looked at. */
const LACKS = ['Books out of balance by', 'Movement with no other side'];
export const isLack = (row) => LACKS.includes(row.line) && Number(row.amount) !== 0;

/**
 * What is owned against what is owed, out of the lines of a balance sheet: the groups of the assets on the one side, the liabilities and what
 * is the owners' on the other. Null where the lines are not those of one balance sheet.
 *
 * @param {object[]} rows of one owner in one currency
 */
export function sidesOf(rows) {
    const total = (line) => rows.find((row) => row.level === 'total' && row.line === line && row.amount != null) ?? null;
    const [owned, all, owed, own] = ['Total assets', 'Total liabilities and equity', 'Total liabilities', 'Total equity'].map(total);
    if (!owned || !all || !owed || !own) return null;

    return { owned, all, parts: rows.slice(0, rows.indexOf(owned)).filter((row) => row.level === 'total' && row.amount != null), owed, own };
}

/** How the cash went from its start to its end: the two stands and, between them, what each heading came to. Null for any other statement. */
export function passageOf(rows) {
    const from = rows.findIndex(({ line }) => line === 'Bank and cash at the start of the period');
    const to = rows.findIndex(({ line }) => line === 'Bank and cash at the end of the period');
    if (from < 0 || to < 0 || rows[from].amount == null || rows[to].amount == null) return null;

    return { start: rows[from], end: rows[to], moves: rows.slice(from + 1, to).filter((row) => row.level === 'total' && row.amount != null && row.line !== 'Net movement' && Number(row.amount) !== 0) };
}

/**
 * What stands in a cell of words: in the reader's language where the server says it in both, and else as it is written. The name
 * a tax has in the books is in one language only, and stands in every reader's.
 */
export const cellWords = (row, { id, localised }, locale) => (localised && locale === 'ar' ? row[`${id}_ar`] : null) ?? row[id];
