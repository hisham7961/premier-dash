/*
 * A column of a register that says the same thing on row after row says nothing by standing in the grid: it takes a
 * sixth of the width to repeat itself twenty-five times, and the eye has to read all of it to find the one row where it
 * differs. The repeated value is said once under the table, with its own name, and the grid keeps the width for what
 * tells the rows apart.
 *
 *     const { columns, forAll, usual } = sameForAll(block.columns, block.rows, { of, said });
 *
 * Two answers come back, by how far a column repeats itself:
 *
 *   every row says it      the column leaves the grid; `forAll` carries its name and its value
 *   most rows say it       the column stays, and `usual` holds the value its cells need not print again
 *
 * Nothing is lost either way. A column that leaves comes back as a line; a cell that does not print the usual value
 * still carries it for whoever hears the page, and the line under the table says what an empty cell there means. The
 * column that names a row never leaves, and nor does one the rows are in the order of.
 */

/** Below this a table is too short for "every row" to mean anything. */
export const LEAST = 2;
/** The least rows, and the least share of them, before one value counts as the usual one of a column. */
export const USUAL_LEAST = 4;
export const USUAL_SHARE = 0.75;

/**
 * Pass the WHOLE column list, the columns of acts included: what is counted here is what the table draws, so a list
 * trimmed to the columns `of` can read makes a table of three look like a table of two.
 *
 * @param {object[]} columns as the server gives them, with `key`.
 * @param {object[]} rows with `cells`.
 * @param {{ of: (row, key) => unknown, said: (column, value, isUsual: boolean) => string|null, keep?: (column) => boolean }} how
 *        `of` reads a cell, `said` writes the line for a column and its value (null leaves the column alone),
 *        `keep` holds a column in the grid whatever it says.
 * @returns {{ columns: object[], forAll: string[], usual: Record<string, unknown> }}
 */
export const sameForAll = (columns, rows, { of, said, keep = () => false }) => {
    if (rows.length < LEAST || columns.length < LEAST) return { columns, forAll: [], usual: {} };

    const same = new Set();
    const lines = [];
    const usual = {};
    // The first column names the row and stays, whatever it carries.
    for (const column of columns.slice(1)) {
        if (keep(column)) continue;
        const [value, times] = mostSaid(rows.map((row) => of(row, column.key)));
        if (value === null || value === undefined) continue;

        const isEvery = times === rows.length;
        if (!isEvery && (rows.length < USUAL_LEAST || times / rows.length < USUAL_SHARE)) continue;
        const line = said(column, value, !isEvery);
        if (line === null || line === undefined) continue;

        lines.push(line);
        if (isEvery) same.add(column.key);
        else usual[column.key] = value;
    }
    // Every column may go: what is left is the column that names the rows, and the lines say what the others held. That is
    // the point of the rule, and it is what a table of two columns needs most, since one of its two is the naming one.

    return { columns: columns.filter(({ key }) => !same.has(key)), forAll: lines, usual };
};

/** The value most of the rows carry, and how many carry it. Cells are the server's own shapes, so they are weighed as written. */
function mostSaid(values) {
    const times = new Map();
    for (const value of values) {
        if (value === null || value === undefined) continue;
        const written = JSON.stringify(value);
        times.set(written, (times.get(written) ?? 0) + 1);
    }
    let best = [null, 0];
    for (const [written, count] of times) if (count > best[1]) best = [JSON.parse(written), count];

    return best;
}

/**
 * The one standing most of a list of rows share, where there are enough of them for "most" to mean anything.
 *
 *     const usual = theUsual(rows.map((row) => row.state));   // 'holds', or null where they differ
 *
 * A list is the same question as a table's column: a word printed on row after row hides the row where it differs, so
 * the usual one is said once under the list and only what is not ordinary carries a word. Null where no value reaches
 * the share, so that a list of genuinely different standings keeps every one of them.
 *
 * @param {unknown[]} values one per row, in the order they are shown.
 * @returns {unknown|null}
 */
export const theUsual = (values) => {
    if (values.length < LEAST) return null;
    const [value, times] = mostSaid(values);
    if (value === null || value === undefined) return null;
    if (times === values.length) return value;

    return values.length >= USUAL_LEAST && times / values.length >= USUAL_SHARE ? value : null;
};

/** Whether a cell says no more than the value its column usually carries. */
export const isUsual = (value, usual) => usual !== undefined && JSON.stringify(value ?? null) === JSON.stringify(usual ?? null);
