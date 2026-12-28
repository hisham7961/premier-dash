<script setup>
/*
 * A table as `lib/scenarioTables.js` describes one: figures, words and answers, and beneath it why
 * a figure is missing, once for all the rows it is missing from.
 *
 * One with two columns fits a phone as it is, and stays a table there: a card for each row would
 * print the second heading as often as there are rows. It has no ground of its own: it stands in the part or the tile of
 * its page.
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
  <div>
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
.pair { width: 100%; border-collapse: collapse; font-size: var(--type-2); }
.pair th { padding: 0 0 var(--space-2); font-size: var(--type-0); font-weight: 400; text-align: start; color: var(--text-3); }
.pair td { padding: var(--space-2) 0; line-height: var(--leading-body); text-align: start; vertical-align: baseline; color: var(--text); }
.pair :is(th, td) + :is(th, td) { padding-inline-start: var(--space-4); text-align: var(--side-of-figures); }
.pair tfoot td { padding-block-start: var(--space-4); font-weight: 500; }
.after { margin: 0; padding-block-start: var(--space-3); }
</style>
