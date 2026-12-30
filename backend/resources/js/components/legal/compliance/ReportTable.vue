<script setup>
/*
 * The rows of one report, in the columns somebody chose: what the file holds is what is shown here. A column that says one thing in
 * every line is said once under them, so that the others have its room.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import ListNotes from '../ListNotes.vue';
import TablePager from '../../TablePager.vue';
import { useI18n } from '../../../i18n/index.js';
import { useQuietColumns } from '../../../composables/useQuietColumns.js';
import { pagerOf, said } from '../../../lib/compliance.js';
import { formatDate, formatNumber } from '../../../lib/format.js';

const props = defineProps({
    /** `{ data: { columns, rows }, meta }` as the server answers it. */
    answer: { type: Object, required: true },
});
defineEmits(['page', 'per-page']);

const { t, tn, locale } = useI18n();

/** What a line is called: its own title. The company and the area before it are said of many lines alike, and name one only where nothing else does. */
const naming = computed(() => {
    const keys = props.answer.data.columns.map(({ key }) => key);

    return ['title', 'label', 'document'].find((key) => keys.includes(key)) ?? keys.find((key) => key !== 'entity');
});
const { columns, same } = useQuietColumns(() => props.answer.data.columns.map((column, index) => ({
    key: column.key, label: said(column, locale.value), numeric: column.type === 'number', primary: column.key === naming.value,
    mono: column.key === 'reference', type: column.type,
    // Whole titles get room to be read; everything shorter stays on one line, so a row is a row.
    ...(props.answer.data.rows.some((cells) => String(words(column, cells[index])).length > 28) ? { prose: true } : { nowrap: true }),
    ...(column.key === naming.value || column.key === 'entity' ? {} : { of: (row) => words(column, row[column.key]) || null }),
})), () => rows.value);
const rows = computed(() => props.answer.data.rows.map((cells, row) => ({
    id: row, ...Object.fromEntries(props.answer.data.columns.map((column, index) => [column.key, cells[index]])),
})));

/** What the list does not hold, and why: a list with lines missing is not to be read as all of them. */
const leftOut = computed(() => ['undated', 'withheld'].filter((why) => props.answer.meta[why] > 0)
    .map((why) => tn(`legal.compliance.report.${why}`, props.answer.meta[why], { n: formatNumber(props.answer.meta[why], { locale: locale.value }) })));

function words(column, cell) {
    if (cell === null || cell === undefined || cell === '') return '';
    if (typeof cell === 'boolean') return t(cell ? 'legal.compliance.yes' : 'legal.compliance.no');
    if (typeof cell === 'object') return cell[locale.value === 'ar' ? 'ar' : 'en'] ?? cell.en ?? cell.ar;
    if (column.type === 'date') return formatDate(cell, locale.value);
    if (column.type === 'number') return formatNumber(cell, { locale: locale.value });

    return cell;
}
</script>

<template>
  <div>
    <DataTable :columns="columns" :rows="rows" :empty-text="t('legal.compliance.report.none')">
      <template v-for="column in columns" :key="column.key" #[`cell-${column.key}`]="{ value }">
        <!-- A fingerprint is copied and compared, never read out: its start is enough to find it by. -->
        <span v-if="column.key === 'sha256' && value" class="mono" :title="value">{{ value.slice(0, 12) }}</span>
        <bdi v-else>{{ words(column, value) }}</bdi>
      </template>
    </DataTable>
    <ListNotes v-if="same.length > 0" class="left" :notes="same" />
    <ListNotes v-if="leftOut.length > 0" class="left" :notes="leftOut" />
    <TablePager v-if="answer.meta.pages > 1" :meta="pagerOf(answer.meta)" @page="$emit('page', $event)" @per-page="$emit('per-page', $event)" />
  </div>
</template>

<style scoped>
.left { margin: 0; padding: var(--space-3) var(--space-3); border-block-start: 1px solid var(--border); }
/* On a phone a row is a card, and a column with nothing in it is not a line of that card. */
@media (max-width: 640px) { :deep(td:has(> bdi:empty)) { display: none; } }
</style>
