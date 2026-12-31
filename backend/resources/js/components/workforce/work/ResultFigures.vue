<script setup>
/* The figures and tables of a result, each figure with its day and where it was read, and one that is not known with the reason. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import Untold from '../../ui/Untold.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import ResultValue from './ResultValue.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { tableOf } from '../../../lib/workforce/resultSays.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.work.result.${key}`);
const columns = computed(() => [
    { key: 'label', label: word('figure'), primary: true, prose: true }, { key: 'value', label: word('value'), numeric: true, sentence: true }, { key: 'as_of', label: word('asOf'), nowrap: true, nothing: (row) => !row.as_of },
]);
const figures = computed(() => props.result.figures.map((one, at) => ({ ...one, id: `${one.part}-${one.key}-${at}` })));
/** Without the columns nobody knows a row of, whose reason stands over the table, and those that repeat the currency of its amounts. */
const tables = computed(() => props.result.tables.map((table) => tableOf(table, locale.value, props.result.unknown ?? [], word('estimated'))));
</script>

<template>
  <div class="figures">
    <WorkforceRegion v-if="figures.length > 0" :title="word('figures')">
      <DataTable :columns="columns" :rows="figures" :most="12">
        <template #cell-label="{ row }">{{ isolateFigures(saidIn(row.label, locale)) }}</template>
        <template #cell-value="{ row }"><ResultValue :value="row" /><span v-if="row.said" class="figures__why">{{ isolateFigures(inLocale(row.said, 'text', locale)) }}</span></template>
        <template #cell-as_of="{ row }">{{ row.as_of ? formatDate(row.as_of, locale) : '' }}</template>
      </DataTable>
    </WorkforceRegion>
    <WorkforceRegion v-for="table in tables" :key="table.id" :title="table.title">
      <Untold :groups="table.gone" />
      <DataTable :columns="table.columns" :rows="table.rows" row-key="__row" :most="10">
        <template v-for="column in table.columns" :key="column.key" #[`cell-${column.key}`]="{ row }"><ResultValue :value="row[column.key]" :kind="column.kind" /></template>
      </DataTable>
    </WorkforceRegion>
  </div>
</template>

<style scoped>
.figures { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.figures__why { display: block; max-width: 46ch; margin-inline-start: auto; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); white-space: normal; }
</style>
