/*
 * How much of the largest in view a figure is, for the bar under it in a column.
 *
 *     const committed = computed(() => inView(rows.value, (row) => row.committed?.value));      { …, share: committed.value }
 *
 * The rows are those of the page, in one currency: `null` where a row has no figure, and for all of them where two currencies stand in the
 * column, since a bar would then set one against the other. A figure under nought has no bar.
 */
export function inView(rows, of, currencyOf = () => null) {
    const known = rows.map((row) => [row, of(row)]).filter(([, value]) => value !== null && value !== undefined && value !== '' && Number.isFinite(Number(value)));
    const largest = Math.max(0, ...known.map(([, value]) => Number(value)));
    const isOne = new Set(known.map(([row]) => currencyOf(row))).size <= 1;
    if (!isOne || largest === 0) return () => null;

    return (row) => {
        const value = of(row);
        return value === null || value === undefined || value === '' || !(Number(value) >= 0) ? null : Number(value) / largest;
    };
}
