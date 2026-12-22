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
