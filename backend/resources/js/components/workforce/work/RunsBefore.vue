<script setup>
/* The attempts before the last one: when each was, for which aim, how it ended and why. */
import { computed } from 'vue';
import CostLine from './RunCost.vue';
import DataTable from '../../DataTable.vue';
import StateMark from '../shared/StateMark.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ runs: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.step.${key}`, values);
const hasCosts = computed(() => props.runs.some(({ cost }) => cost !== null));
const columns = computed(() => [
    { key: 'number', label: t('workforce.work.runs.number') }, { key: 'began', label: t('workforce.work.runs.began') }, { key: 'state', label: t('workforce.work.runs.ended'), primary: true },
    { key: 'steps', label: t('workforce.work.runs.steps'), numeric: true, sentence: true }, { key: 'aim', label: t('workforce.work.runs.aim'), numeric: true },
    ...(hasCosts.value ? [{ key: 'cost', label: t('workforce.work.runs.cost'), numeric: true, sentence: true }] : []),
]);
</script>

<template>
  <DataTable framed :columns="columns" :rows="runs" :most="5">
    <template #cell-number="{ row }">{{ isolateFigures(word('attempt', { n: row.number })) }}</template>
    <template #cell-began="{ row }">{{ row.began_at ? formatDateTime(row.began_at, locale) : t('workforce.work.runs.never') }}</template>
    <template #cell-state="{ row }"><StateMark of="run" :state="row.outcome ?? row.state" :why="row.why" /></template>
    <template #cell-steps="{ row }">{{ isolateFigures(row.steps_known === null ? formatNumber(row.steps_done, { locale }) : t('workforce.work.runs.of', { done: row.steps_done, known: row.steps_known })) }}</template>
    <template #cell-aim="{ row }">{{ row.plan_version }}</template>
    <template #cell-cost="{ row }"><CostLine :cost="row.cost" /></template>
  </DataTable>
</template>
