/*
 * How a table of records is read.
 *
 * A statement is lines under headings with totals below them. A ledger is entries under the account
 * they were posted to. Drawn as a plain table either one repeats the company and the account on
 * every row until the figures are out of sight, and shows a heading as a figure nobody has.
 */

export const STATEMENT = 'statement';
export const LEDGER = 'ledger';
export const RECORDS = 'records';

/** @param {Array<{id: string}>} columns as the report declares them */
export function shapeOf(columns) {
    const has = (id) => columns.some((column) => column.id === id);

    if (has('line')) return STATEMENT;

    return ['account', 'entry', 'debit', 'credit', 'balance'].every(has) ? LEDGER : RECORDS;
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
