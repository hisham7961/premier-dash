/*
 * Helpers for table columns that carry money.
 *
 * A money column with no currency beside it is a lie waiting to happen: two companies
 * keep their books in two currencies, and 157.270 means nothing until you know whether
 * it is dinars or dirhams. Where every loaded row agrees on one currency, the heading
 * can carry it once — "Sale price (KWD)" — and the cells stay quiet. Where they differ,
 * the cells have to say it themselves, row by row.
 */

/**
 * The currency every row agrees on, or null when they disagree or none say.
 *
 * @param {Array<Object>} rows
 * @param {string} key the field on each row that names its currency
 * @returns {string|null}
 */
export function sharedCurrency(rows, key = 'currency') {
    const seen = new Set();

    for (const row of rows ?? []) {
        const currency = row?.[key];
        if (currency) {
            seen.add(currency);
        }
    }

    return seen.size === 1 ? [...seen][0] : null;
}
