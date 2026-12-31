/*
 * The columns of a register that say something, and a line for each that says one and the same thing on every row.
 *
 *     const { columns, same, isUsual } = useQuietColumns(() => [{ key, label, of: (row) => words, usual: true }, …], () => rows);
 *     <DataTable :columns="columns" … />   <ListNotes :notes="same" />
 *
 * Only a column with `of`, which gives the words of its cell, may leave the grid; the one that names the row and the one
 * the rows are in the order of have none. "Nobody" on eleven rows of eleven is one line under them. A column that says
 * `usual` also lets go of a value most of its rows share: its cell asks `isUsual(key, row)` and is then carried unseen,
 * for whoever hears the page, and the line says what an empty cell there means.
 */
import { computed } from 'vue';
import { sameForAll } from '../lib/sameForAll.js';
import { useI18n } from '../i18n/index.js';

/** Under this many rows a column is read cell by cell, and a line under them would cost more than it spares. */
const FEW = 3;

/** @param {() => object[]} columns @param {() => object[]} rows @param {{ least?: number }} how from how many rows on: two are enough for a day all of them share. */
export function useQuietColumns(columns, rows, { least = FEW } = {}) {
    const { t } = useI18n();
    const grid = computed(() => {
        const all = columns();
        if (rows().length < least) return { columns: all, forAll: [], usual: {} };

        return sameForAll(all, rows(), {
            of: (row, key) => all.find((column) => column.key === key).of?.(row) ?? null,
            said: ({ label, usual }, value, isMost) => (isMost && !usual ? null : t(isMost ? 'legal.frame.sameForMost' : 'legal.frame.sameForAll', { name: label, value })),
        });
    });

    const isUsual = (key, row) => key in grid.value.usual && columns().find((column) => column.key === key).of(row) === grid.value.usual[key];

    return {
        // Folded on a phone, a line whose value is the usual one is left out of the card.
        columns: computed(() => grid.value.columns.map((column) => (column.key in grid.value.usual ? { ...column, nothing: (row) => isUsual(column.key, row) } : column))),
        same: computed(() => grid.value.forAll),
        isUsual,
    };
}
