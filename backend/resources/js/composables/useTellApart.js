/*
 * The columns of a list that tell its rows apart. What every row says leaves the grid and is a line under the count, and
 * what most of them say is said there once and by a row only where it differs (`lib/sameForAll.js`).
 *
 *     const grid = useTellApart(columns, rows, { keep: ['title'], of: (row, key) => row[key] });
 *     <CenterRegister :notes="grid.notes" …><DataTable :columns="grid.columns" …>
 *         <template #cell-holder="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'holder') }">…</span></template>
 *
 * On a phone, where a row is a card, the line of a quiet cell is left out: a name with nothing beside it asks a question.
 */
import { computed, reactive, unref } from 'vue';
import { isolateFigures } from '../components/figureText.js';
import { isUsual, sameForAll } from '../lib/sameForAll.js';
import { useI18n } from '../i18n/index.js';

/** @param {{ keep?: string[], of?: (row: object, key: string) => string|null }} how `of` reads a cell in words; what it says nothing of stays as it is. */
export function useTellApart(columns, rows, { keep = [], of = (row, key) => row[key] } = {}) {
    const { t } = useI18n();
    const grid = computed(() => sameForAll(unref(columns), unref(rows), {
        of: (row, key) => (typeof of(row, key) === 'string' && of(row, key) !== '' ? of(row, key) : null),
        said: ({ label }, value, isUsualOne) => isolateFigures(t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label, value })),
        keep: ({ key }) => keep.includes(key),
    }));

    const isQuiet = (row, key) => isUsual(of(row, key), grid.value.usual[key]);

    return reactive({
        columns: computed(() => grid.value.columns.map((column) => ({ ...column, nothing: (row) => isQuiet(row, column.key) || Boolean(column.nothing?.(row)) }))),
        notes: computed(() => grid.value.forAll),
        isQuiet,
    });
}
