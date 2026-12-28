/*
 * A column of a register that carries one and the same value on every row shown says nothing by standing in the grid:
 * it takes a sixth of the width to repeat itself twenty-five times. It is said once under the table instead, with its
 * own name and its own value, and the rows keep the width for what tells them apart.
 *
 *     const { columns, forAll } = sameForAll(block.columns, block.rows, { of, said });
 *
 * Nothing is dropped: a column that leaves the grid comes back as a line of `forAll`, and one that is the name of a row
 * or the only column there is never leaves. Two rows are the least it takes: of one row every column says the same.
 */

/** Below this a table is too short for "every row" to mean anything. */
const LEAST = 2;

/**
 * @param {object[]} columns as the server gives them, with `key`.
 * @param {object[]} rows with `cells`.
 * @param {{ of: (row, key) => unknown, said: (column, value) => string|null, keep?: (column) => boolean }} how
 *        `of` reads a cell, `said` writes the line for a column and its value (null leaves the column where it was),
 *        `keep` holds a column in the grid whatever it says.
 * @returns {{ columns: object[], forAll: { key: string, label: string, said: string }[] }}
 */
export const sameForAll = (columns, rows, { of, said, keep = () => false }) => {
    if (rows.length < LEAST || columns.length < LEAST) return { columns, forAll: [] };

    const same = new Set();
    const lines = [];
    // The first column names the row and stays, whatever it carries.
    for (const column of columns.slice(1)) {
        if (keep(column)) continue;
        const first = of(rows[0], column.key);
        if (first === null || first === undefined) continue;
        if (!rows.every((row) => alike(of(row, column.key), first))) continue;
        const line = said(column, first);
        if (line === null || line === undefined) continue;
        same.add(column.key);
        lines.push(line);
    }
    if (same.size === columns.length - 1) return { columns, forAll: [] };

    return { columns: columns.filter(({ key }) => !same.has(key)), forAll: lines };
};

/** Cells are the server's own shapes: a word, a day, a sentence in two languages, a state with its tone, a figure. */
const alike = (one, other) => one === other || JSON.stringify(one ?? null) === JSON.stringify(other ?? null);
