<script setup>
/*
 * Open risks counted by how bad and how likely: a grid to read at a glance, and the same figures as
 * a list beneath it.
 *
 * The count is printed in every cell, and the shade only repeats it. A cell nothing was recorded in
 * stays blank, because a nought there would say that somebody looked and found nothing.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ grid: { type: Object, required: true } });
defineEmits(['open']);

const { t, tn, locale } = useI18n();

const count = (number) => formatNumber(number, { locale: locale.value });
const across = computed(() => props.grid.axis_values.map(({ key }) => ({ key, label: t(`legal.risk.likelihood.${key}`) })));

/** Three shades, and never the darkest for one or two risks: there is little to compare. */
const shade = computed(() => {
    const most = Math.max(3, ...props.grid.cells.map((cell) => cell.count));

    return (cell) => (cell.count === 0 ? 0 : Math.max(1, Math.ceil((cell.count / most) * 3)));
});

function remarks(cell) {
    return [
        cell.proposed > 0 && (cell.count > 0 ? null : tn('legal.risk.heatProposed', cell.proposed)),
        cell.overdue > 0 && tn('legal.risk.heatLate', cell.overdue),
    ].filter(Boolean);
}

const rows = computed(() => props.grid.severities.map((severity) => ({
    severity,
    label: t(`legal.risk.severity.${severity}`),
    cells: across.value.map(({ key, label }) => ({ key, label, cell: props.grid.cells.find((one) => one.severity === severity && one.axis === key) ?? null })),
})).filter(({ severity, cells }) => severity !== 'none' || cells.some(({ cell }) => cell)));

const said = (row, label, cell) => inOneLine([row.label, label, count(cell.count), ...remarks(cell)], locale.value);

const columns = computed(() => [
    { key: 'where', label: `${t('legal.risk.severityLabel')} / ${t('legal.risk.likelihoodLabel')}`, primary: true },
    { key: 'count', label: t('legal.risk.risks'), numeric: true },
    { key: 'settled', label: t('legal.risk.confirmed'), numeric: true },
    { key: 'overdue', label: t('legal.risk.passed'), numeric: true },
    { key: 'proposed', label: t('legal.risk.proposals'), numeric: true },
]);

const list = computed(() => rows.value.flatMap((row) => row.cells.filter(({ cell }) => cell).map(({ key, label, cell }) => ({
    ...cell, id: `${row.severity}-${key}`, where: `${row.label} / ${label}`,
}))));
</script>

<template>
  <div class="grid">
    <table class="grid__table hue-sky">
      <caption class="sr-only">{{ t('legal.risk.heat') }}</caption>
      <thead>
        <tr>
          <th scope="col" class="grid__corner"><span class="sr-only">{{ t('legal.risk.severityLabel') }}</span></th>
          <th v-for="column in across" :key="column.key" scope="col">{{ column.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.severity">
          <th scope="row">{{ row.label }}</th>
          <td v-for="{ key, label, cell } in row.cells" :key="key">
            <button v-if="cell" type="button" class="cell" :class="[`cell--${shade(cell)}`, { 'cell--late': cell.overdue > 0 }]" :aria-label="said(row, label, cell)" @click="$emit('open', cell.filter)">
              <span v-if="cell.count > 0" class="cell__count num">{{ count(cell.count) }}</span>
              <span v-else-if="cell.proposed > 0" class="cell__count cell__count--proposed num">{{ count(cell.proposed) }}</span>
              <span v-for="remark in remarks(cell)" :key="remark" class="cell__remark figures">{{ remark }}</span>
            </button>
            <span v-else class="sr-only">{{ t('legal.risk.heatNothing') }}</span>
          </td>
        </tr>
      </tbody>
    </table>

    <ExplainNotes :title="t('legal.risk.asTable')" :notes="[inLanguage(locale, grid.note, grid.note_ar)]">
      <DataTable :columns="columns" :rows="list">
        <template #cell-count="{ value }">{{ count(value) }}</template>
        <template #cell-settled="{ value }">{{ count(value) }}</template>
        <template #cell-overdue="{ value }">{{ count(value) }}</template>
        <template #cell-proposed="{ value }">{{ count(value) }}</template>
      </DataTable>
    </ExplainNotes>
  </div>
</template>

<style scoped>
.grid { display: grid; gap: var(--space-4); container-type: inline-size; }
.grid__table { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: var(--space-1); font-size: var(--type-1); }
.grid__corner { width: 6rem; }
.grid__table thead th { padding: 0 var(--space-1) var(--space-1); font-size: var(--type-0); line-height: var(--leading-head); font-weight: 400; text-align: center; vertical-align: bottom; color: var(--text-3); }
.grid__table tbody th { padding-inline-end: var(--space-2); font-weight: 400; text-align: start; color: var(--text-2); }
.grid__table td { height: var(--space-8); padding: 0; background: var(--up); border-radius: var(--corner-inner); }
.cell {
    display: grid;
    place-content: center;
    justify-items: center;
    width: 100%;
    height: 100%;
    min-height: var(--space-8);
    padding: var(--space-1);
    font: inherit;
    line-height: var(--leading-head);
    color: var(--text);
    background: transparent;
    border: 1px solid transparent;
    border-radius: var(--corner-inner);
    cursor: pointer;
}
.cell--0 { border: 1px dashed var(--control); }
.cell--1 { background: color-mix(in srgb, var(--hue) 20%, var(--tile)); }
.cell--2 { background: color-mix(in srgb, var(--hue) 42%, var(--tile)); }
.cell--3 { color: var(--sky-on); background: var(--hue); }
.cell:hover { border-color: var(--text-3); }
.cell:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.cell__count { font-size: var(--type-4); font-weight: 400; }
.cell__count--proposed { display: none; color: var(--text-3); }
.cell__remark { font-size: var(--type-0); text-align: center; }
.cell--late { box-shadow: inset 0 0 0 2px var(--critical); }

/* Where a cell is no wider than a word its number stands alone; the table under it says the rest. */
@container (max-width: 400px) {
    .grid__corner { width: 3.25rem; }
    .grid__table thead th { padding-inline: 0; }
    .cell__count--proposed { display: inline; }
    .cell__remark { display: none; }
}
</style>
