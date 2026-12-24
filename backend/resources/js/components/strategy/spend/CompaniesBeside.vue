<script setup>
/* The budgets of several companies beside one another. Each has its own, so nothing is added up. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true } });
const { t, locale } = useI18n();

const columns = computed(() => ['company', 'state', 'spent', 'left', 'pages'].map((key) => ({ key, label: t(`strategy.spend.beside.${key}`), ...(['spent', 'left', 'pages'].includes(key) ? { align: 'end', numeric: true } : {}) })));
const state = (one) => (one.is_paused ? ['warning', 'paused'] : one.waiting > 0 ? ['warning', 'waiting'] : one.is_allowed ? ['positive', 'works'] : ['neutral', 'freeOnly']);
const count = (value) => formatNumber(value, { locale: locale.value });
const lines = computed(() => props.rows.map((one) => ({
    id: one.company.id, company: inLocale(one.company, 'name', locale.value), standing: state(one), spent: one.spent, left: one.left,
    pages: t('strategy.spend.limits.of', { taken: count(one.pages.taken), most: count(one.pages.most) }),
})));
</script>

<template>
  <PageSection framed :title="t('strategy.spend.beside.title')" :subtitle="t('strategy.spend.beside.note')">
    <DataTable :columns="columns" :rows="lines" state="ready" :row-to="(row) => ({ path: '/strategy/budget', query: { entity: String(row.id) } })">
      <template #cell-company="{ row }"><bdi>{{ row.company }}</bdi></template>
      <template #cell-state="{ row }"><StatusChip :tone="row.standing[0]" :label="t(`strategy.spend.beside.${row.standing[1]}`)" /></template>
      <template #cell-spent="{ row }"><FigureValue :metric="row.spent" /></template>
      <template #cell-left="{ row }"><FigureValue v-if="row.left" :metric="row.left" /></template>
    </DataTable>
  </PageSection>
</template>
