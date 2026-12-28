<script setup>
/*
 * A table as `lib/scenarioTables.js` describes one: figures, words and answers, and beneath it why
 * a figure is missing, once for all the rows it is missing from.
 *
 * One with two columns fits a phone as it is, and stays a table there: a card for each row would
 * print the second heading as often as there are rows.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import ListNotes from '../ListNotes.vue';
import TableCell from './TableCell.vue';
import { figureNotes } from '../../../lib/figureNotes.js';
import { reasonSaidAbove } from '../../../composables/useEstimates.js';
import { formatList } from '../../../lib/format.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ columns, rows, total?, notes?, said? }`. `named` on a row says which one it is where `what` alone would not. */
    table: { type: Object, required: true },
});

const { t, locale } = useI18n();
const saidAbove = reasonSaidAbove();

const FIGURES = ['money', 'count', 'percent'];
const columns = computed(() => props.table.columns.map((column) => ({ ...column, numeric: column.numeric ?? FIGURES.includes(column.kind) })));
const measured = computed(() => columns.value.filter(({ kind }) => FIGURES.includes(kind)));
const isAPair = computed(() => columns.value.length === 2);

const notes = computed(() => {
    const { rows, total } = props.table;
    const lines = [...rows, ...(total ? [total] : [])];
    const missing = lines.flatMap((row) => {
        const metric = measured.value.map(({ key }) => row[key]).find((one) => one?.state === 'unavailable');

        return metric ? [{ label: row.named ?? row.what, metric }] : [];
    });

    return [
        ...figureNotes(missing, { t, locale: locale.value }).filter(({ text }) => text !== saidAbove.value && !props.table.said?.includes(text)).map(({ text, labels }) => (
            labels.length === lines.length ? text : `${formatList(labels.map(nameIn), locale.value)}: ${text}`
        )),
        ...(props.table.notes ?? []).filter(Boolean),
    ];
});
</script>

<template>
  <div class="frame" :class="{ 'frame--pair': isAPair }">
    <table v-if="isAPair" class="pair">
      <thead>
        <tr><th v-for="column in columns" :key="column.key" scope="col">{{ column.label }}</th></tr>
      </thead>
      <tbody>
        <tr v-for="row in table.rows" :key="row.key">
          <td v-for="column in columns" :key="column.key"><TableCell :row="row" :column="column" /></td>
        </tr>
      </tbody>
      <tfoot v-if="table.total">
        <tr><td v-for="column in columns" :key="column.key"><TableCell :row="table.total" :column="column" /></td></tr>
      </tfoot>
    </table>
    <DataTable v-else :columns="columns" :rows="table.rows" row-key="key" :totals="table.total" :totals-label="table.total?.what">
      <template v-for="column in columns" :key="column.key" #[`cell-${column.key}`]="{ row }"><TableCell :row="row" :column="column" /></template>
    </DataTable>
    <ListNotes :notes="notes" class="after" />
  </div>
</template>

<style scoped>
.pair { width: 100%; border-collapse: collapse; font-size: var(--type-1); }
.pair th { padding: var(--space-3) var(--space-3); font-size: var(--type-0); font-weight: 500; text-align: start; color: var(--text-muted); background: var(--surface-sunken); }
.pair td { padding: var(--space-3) var(--space-3); text-align: start; vertical-align: middle; color: var(--text); border-block-start: 1px solid var(--border); }
.pair th:last-child, .pair td:last-child { text-align: var(--side-of-figures); }
.pair tfoot td { font-weight: 500; background: var(--surface-sunken); }
.frame--pair { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
.frame--pair .after { margin: 0; padding: var(--space-3); background: var(--surface-sunken); border-block-start: 1px solid var(--border); }
/* On a phone the rows of a wider table are cards with borders of their own, and the notes stand beneath them. */
@media (min-width: 641px) {
    .frame { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
    .after { margin: 0; padding: var(--space-3); background: var(--surface-sunken); border-block-start: 1px solid var(--border); }
}
</style>
